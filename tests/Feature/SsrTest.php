<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SsrTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installCms();
        config(['inertia.ssr.enabled' => true, 'inertia.ssr.ensure_bundle_exists' => false]);
    }

    public function test_front_pages_are_server_rendered_with_the_template_bundle(): void
    {
        Http::fake(['*/render' => Http::response(['head' => ['<meta name="x-ssr" content="1">'], 'body' => '<div id="app" data-page="{}"><h1>Rendered on the server</h1></div>'])]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<h1>Rendered on the server</h1>', $html);
        $this->assertStringContainsString('<meta name="x-ssr" content="1">', $html);
        // Laravel's own title, description and JSON-LD are still printed.
        $this->assertSame(1, substr_count($html, '<title'));
        $this->assertStringContainsString('application/ld+json', $html);

        Http::assertSent(function (Request $request) {
            $scripts = $request['_ssr']['scripts'] ?? [];

            return $request['component'] === 'Front/Template'
                && collect($scripts)->contains(fn ($s) => $s['slug'] === 'aurora' && str_ends_with($s['file'], 'aurora/dist/template.js'))
                && isset($request['_ssr']['i18n']['locale']);
        });
    }

    public function test_the_ssr_payload_never_reaches_the_page(): void
    {
        Http::fake(['*/render' => Http::response(null, 500)]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('_ssr', $html);
        $this->assertStringContainsString('<div id="app" data-page=', $html);
    }

    public function test_admin_and_sign_in_pages_are_not_sent_to_the_ssr_service(): void
    {
        Http::fake();

        $this->get('/login')->assertOk();
        $this->actingAs(\App\Models\User::where('username', 'admin')->first())->get('/admin')->assertOk();

        // (The dashboard may check for updates; only the SSR service matters here.)
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/render'));
    }

    public function test_ssr_is_off_unless_enabled(): void
    {
        config(['inertia.ssr.enabled' => false]);
        Http::fake();

        $this->get('/')->assertOk();

        Http::assertNothingSent();
    }
}
