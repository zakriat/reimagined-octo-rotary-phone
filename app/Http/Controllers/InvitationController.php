<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** A new user sets their own first password from the emailed invitation link. */
class InvitationController extends Controller
{
    public function show(Request $r, string $token)
    {
        return view('invitation', ['token' => $token, 'email' => (string) $r->query('email')]);
    }

    public function store(Request $r)
    {
        $data = $r->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', Password::min(12)],
        ]);
        $status = PasswordBroker::broker('invitations')->reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'invited_at' => null])->save();
        });
        if ($status !== PasswordBroker::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'This invitation link is not valid or has expired. Ask an administrator to send a new one.']);
        }
        $user = User::where('email', $data['email'])->first();

        return redirect('/login')->with('success', $user?->active
            ? 'Password set. You can now sign in.'
            : 'Password set. You can sign in once an administrator approves your account.');
    }
}
