<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class WebsiteInstructionsController extends OnlineInstructionsController
{
    public function signIn(Request $request): JsonResponse
    {
        $this->requireWebsite($request);
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        abort_unless(Auth::once([...$credentials, 'active' => true]), 401, 'Sign-in failed.');
        $firm = $this->instructingParty($request);
        $user = $request->user();
        $token = Str::random(64);

        Cache::put($this->cacheKey($token), $user->id, now()->addHour());

        return response()->json([
            'token' => $token,
            'firm' => $firm->data['name'] ?? $firm->title,
            'handler' => $user->name,
            'sample_only' => $user->email === self::SAMPLE_EMAIL,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function submit(Request $request): JsonResponse
    {
        $this->requireWebsite($request);
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/^[A-Za-z0-9]{64}$/D', $token), 401);
        $ownerId = Cache::get($this->cacheKey($token));
        $owner = $ownerId ? User::query()->whereKey($ownerId)->where('active', true)->first() : null;
        abort_unless($owner, 401, 'Sign in again to send your instruction.');
        $request->setUserResolver(fn () => $owner);

        return $this->store($request);
    }

    private function requireWebsite(Request $request): void
    {
        $origin = config('online_intake.website_origin');
        abort_unless(config('online_intake.enabled') && $origin && $request->header('Origin') === $origin, 404);
    }

    private function cacheKey(string $token): string
    {
        return 'website-instruction:'.hash('sha256', $token);
    }
}
