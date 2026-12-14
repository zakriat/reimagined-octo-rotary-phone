<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Behind Coolify's proxy the app must see the visitor's real IP (for login rate limits) and HTTPS. */
class ProxyTrustTest extends TestCase
{
    public function test_forwarded_ip_and_https_from_the_proxy_are_used(): void
    {
        Route::get('/_proxy-check', fn () => ['ip' => request()->ip(), 'secure' => request()->isSecure()]);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.5'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https'])
            ->get('/_proxy-check')
            ->assertExactJson(['ip' => '203.0.113.9', 'secure' => true]);
    }
}
