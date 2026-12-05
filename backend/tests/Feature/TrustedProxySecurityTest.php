<?php

namespace Tests\Feature;

use App\Support\TrustedProxyConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxySecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_tests/trusted-proxy', function (Request $request) {
            return response()->json([
                'ip' => $request->ip(),
                'secure' => $request->isSecure(),
                'host' => $request->getHost(),
            ]);
        });
    }

    public function test_forwarded_headers_from_direct_untrusted_request_are_ignored(): void
    {
        config(['trustedproxy.proxies' => []]);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.8'])
            ->withHeaders([
                'X-Forwarded-For' => '198.51.100.99',
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-Host' => 'spoofed.example.test',
            ])
            ->getJson('/_tests/trusted-proxy')
            ->assertOk()
            ->assertJsonPath('ip', '192.0.2.8')
            ->assertJsonPath('secure', false)
            ->assertJsonPath('host', 'localhost');
    }

    public function test_forwarded_headers_are_used_only_when_remote_address_matches_explicit_proxy_config(): void
    {
        config(['trustedproxy.proxies' => ['192.0.2.0/24']]);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.8'])
            ->withHeaders([
                'X-Forwarded-For' => '198.51.100.99',
                'X-Forwarded-Proto' => 'https',
            ])
            ->getJson('/_tests/trusted-proxy')
            ->assertOk()
            ->assertJsonPath('ip', '198.51.100.99')
            ->assertJsonPath('secure', true);
    }

    public function test_forwarded_headers_from_non_allowlisted_remote_address_remain_untrusted(): void
    {
        config(['trustedproxy.proxies' => ['192.0.2.0/24']]);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.8'])
            ->withHeaders([
                'X-Forwarded-For' => '198.51.100.99',
                'X-Forwarded-Proto' => 'https',
            ])
            ->getJson('/_tests/trusted-proxy')
            ->assertOk()
            ->assertJsonPath('ip', '203.0.113.8')
            ->assertJsonPath('secure', false);
    }

    public function test_wildcard_and_invalid_proxy_values_fail_closed(): void
    {
        $this->assertSame([], TrustedProxyConfiguration::parse('*'));
        $this->assertSame([], TrustedProxyConfiguration::parse('192.0.2.1,not-an-ip'));
        $this->assertSame(['192.0.2.0/24', '2001:db8::/32'], TrustedProxyConfiguration::parse('192.0.2.0/24, 2001:db8::/32'));
    }
}
