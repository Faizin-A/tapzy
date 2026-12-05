<?php

namespace Tests\Feature;

use App\Support\CorsOriginConfiguration;
use Tests\TestCase;

class CorsAndSecurityHeadersTest extends TestCase
{
    public function test_local_spa_origin_receives_cors_credentials_on_preflight(): void
    {
        config([
            'cors.paths' => ['api/*', 'sanctum/csrf-cookie'],
            'cors.allowed_origins' => ['http://localhost:3000'],
            'cors.allowed_methods' => ['*'],
            'cors.allowed_headers' => ['*'],
            'cors.supports_credentials' => true,
        ]);

        $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'content-type,x-xsrf-token',
        ])->options('/api/v1/auth/login')
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_unconfigured_origin_receives_no_cors_permission(): void
    {
        config([
            'cors.paths' => ['api/*'],
            'cors.allowed_origins' => ['http://localhost:3000'],
            'cors.supports_credentials' => true,
        ]);

        $response = $this->withHeader('Origin', 'https://unapproved.example.test')
            ->getJson('/api/v1/health')
            ->assertOk();

        // The CORS package emits the configured singleton origin; it must not
        // echo the unapproved request Origin, so the browser rejects access.
        $this->assertNotSame('https://unapproved.example.test', $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_origin_configuration_rejects_wildcards_and_malformed_values(): void
    {
        $this->assertSame([], CorsOriginConfiguration::parse('*'));
        $this->assertSame([], CorsOriginConfiguration::parse('https://good.example.test,not-an-origin'));
        $this->assertSame(
            ['http://localhost:3000', 'https://tapzy.example.test'],
            CorsOriginConfiguration::parse('HTTP://LOCALHOST:3000/, https://tapzy.example.test'),
        );
    }

    public function test_security_headers_are_added_and_csp_remains_report_only_opt_in(): void
    {
        config(['security_headers.csp_report_only' => false]);
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeaderMissing('Strict-Transport-Security');

        config(['security_headers.csp_report_only' => true]);
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertHeader('Content-Security-Policy-Report-Only')
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeaderMissing('Strict-Transport-Security');
    }
}
