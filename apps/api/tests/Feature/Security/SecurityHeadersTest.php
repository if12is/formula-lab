<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** U-06 (A05): every response carries the security headers; the CSP fits the Inertia layout (nonce on its inline scripts, no unsafe-inline for scripts). */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_html_page_has_the_full_header_set(): void
    {
        $response = $this->get('/')->assertOk();

        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
        $this->assertStringContainsString('camera=()', (string) $response->headers->get('Permissions-Policy'));
        $this->assertSame('same-origin', $response->headers->get('Cross-Origin-Opener-Policy'));
    }

    public function test_the_csp_has_frame_ancestors_no_unsafe_script_and_a_nonce_that_the_inline_scripts_carry(): void
    {
        $response = $this->get('/')->assertOk();
        $csp = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        preg_match('/script-src ([^;]*)/', $csp, $script);
        $this->assertStringNotContainsString('unsafe-inline', $script[1]);
        $this->assertStringNotContainsString('unsafe-eval', $script[1]);

        preg_match("/'nonce-([A-Za-z0-9+\/=_-]+)'/", $csp, $nonce);
        $this->assertNotEmpty($nonce[1]);
        $html = $response->getContent();
        // Every inline <script> of the page (theme paint, Ziggy routes) carries this request's nonce.
        preg_match_all('/<script(?![^>]*\bsrc=)([^>]*)>/', $html, $inline);
        $this->assertNotEmpty($inline[1]);
        foreach ($inline[1] as $attributes) {
            if (str_contains($attributes, 'type="application/json"')) {
                continue;
            }
            $this->assertStringContainsString('nonce="'.$nonce[1].'"', $attributes);
        }
    }

    public function test_the_nonce_changes_on_every_request(): void
    {
        $first = (string) $this->get('/')->headers->get('Content-Security-Policy');
        $second = (string) $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertNotSame($first, $second);
    }

    public function test_a_json_or_streamed_response_only_gets_frame_ancestors_in_its_csp(): void
    {
        $response = $this->getJson('/health/live')->assertOk();

        $this->assertSame("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_an_error_page_is_covered_too(): void
    {
        $response = $this->get('/no-such-page')->assertNotFound();

        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertNotNull($response->headers->get('Content-Security-Policy'));
    }

    public function test_hsts_is_sent_over_https_only_and_can_be_switched_off(): void
    {
        $this->assertNull($this->get('/')->headers->get('Strict-Transport-Security'));
        $this->assertStringContainsString('max-age=', (string) $this->get('https://localhost/')->headers->get('Strict-Transport-Security'));

        config(['security.headers.hsts.enabled' => false]);
        $this->assertNull($this->get('https://localhost/')->headers->get('Strict-Transport-Security'));
    }

    public function test_report_only_mode_sends_the_report_only_header_instead(): void
    {
        config(['security.csp.report_only' => true]);

        $response = $this->get('/')->assertOk();

        $this->assertNull($response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $response->headers->get('Content-Security-Policy-Report-Only'));
    }

    public function test_the_vite_dev_server_is_allowed_only_while_the_hot_file_exists(): void
    {
        $hot = public_path('hot');
        $this->assertFileDoesNotExist($hot);
        file_put_contents($hot, 'http://localhost:5173');

        try {
            $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');
        } finally {
            unlink($hot);
        }

        $this->assertStringContainsString('http://localhost:5173', $csp);
        $this->assertStringContainsString('ws://localhost:5173', $csp);
        $this->assertStringNotContainsString('localhost:5173', (string) $this->get('/')->headers->get('Content-Security-Policy'));
    }
}
