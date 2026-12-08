<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_sends_security_headers(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');

        $csp = $response->headers->get('Content-Security-Policy-Report-Only');
        $this->assertNotNull($csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString('https://cdn.jsdelivr.net', $csp);
        $this->assertStringContainsString('report-uri /csp-report', $csp);
        $this->assertFalse($response->headers->has('Content-Security-Policy'));
    }

    public function test_existing_header_is_not_overwritten(): void
    {
        \Illuminate\Support\Facades\Route::middleware('web')->get('/_test/frame', function () {
            return response('ok')->header('X-Frame-Options', 'DENY');
        });

        $this->get('/_test/frame')->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_csp_report_is_accepted_without_csrf_token_and_logged(): void
    {
        $channel = \Mockery::mock();
        $channel->shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                return $message === 'csp' && strlen($context['payload']) === 2048;
            });
        Log::shouldReceive('channel')->with('daily')->andReturn($channel);

        $body = json_encode(['csp-report' => ['blocked-uri' => str_repeat('a', 5000)]]);

        $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], $body)
            ->assertNoContent();
    }
}
