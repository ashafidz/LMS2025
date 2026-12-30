<?php

namespace Tests\Feature\Security;

use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['services.recaptcha.site_key' => null, 'services.recaptcha.secret_key' => null]);
        RateLimiter::clear('forgot-password|127.0.0.1');
        RateLimiter::clear('reset-password|127.0.0.1');
    }

    public function test_forgot_password_is_rate_limited_per_ip(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $response = $this->post(route('password.email'), [
                'email' => "user{$i}@example.com",
            ]);
            $this->assertNotSame(429, $response->status(), "Attempt {$i} should not be throttled.");
        }

        $this->post(route('password.email'), [
            'email' => 'user6@example.com',
        ])->assertStatus(429);
    }

    public function test_reset_password_is_rate_limited_per_ip(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $response = $this->post(route('password.update'), [
                'token' => 'invalid-token',
                'email' => "user{$i}@example.com",
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ]);
            $this->assertNotSame(429, $response->status(), "Attempt {$i} should not be throttled.");
        }

        $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => 'user11@example.com',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertStatus(429);
    }

    public function test_sensitive_assessment_and_public_mutation_routes_have_throttle_middleware(): void
    {
        $namedRoutes = [
            'contact.store',
            'student.assessment.begin',
            'student.assessment.answers',
            'student.assessment.part.enter',
            'student.assessment.part.finish',
            'student.assessment.audio.start',
            'student.assessment.part.audio.start',
            'student.assessment.submit',
            'student.assessment.tab_violation',
            'instructor.assessment-audio.uploads.store',
            'instructor.assessment-images.uploads.store',
        ];

        foreach ($namedRoutes as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "Route {$name} must exist.");
            $middlewares = implode(',', $route->gatherMiddleware());
            $this->assertStringContainsString('throttle:', $middlewares, "Route {$name} must have throttle middleware.");
        }
    }

    public function test_sitemap_lists_public_pages_and_published_courses_only(): void
    {
        $published = Course::factory()->create([
            'status' => 'published',
            'slug' => 'kursus-ielts-publik',
        ]);
        Course::factory()->create([
            'status' => 'draft',
            'slug' => 'kursus-rahasia-draft',
        ]);

        $response = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));
        $body = $response->getContent();
        $this->assertStringContainsString('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', $body);
        $this->assertStringContainsString(route('home'), $body);
        $this->assertStringContainsString(route('courses.show', $published->slug), $body);
        $this->assertStringNotContainsString('kursus-rahasia-draft', $body);
    }

    public function test_custom_error_pages_render_without_exceptions(): void
    {
        $this->get('/halaman-tidak-ada-xyz-404')->assertNotFound()->assertSee('Kode 404');

        foreach (['404', '419', '429', '500', '503'] as $code) {
            $html = view("errors.{$code}")->render();
            $this->assertStringContainsString("Kode {$code}", $html);
        }
    }

    public function test_robots_txt_disallows_private_areas_and_declares_sitemap(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertIsString($robots);
        $this->assertStringContainsString('Disallow: /admin', $robots);
        $this->assertStringContainsString('Disallow: /instructor', $robots);
        $this->assertStringContainsString('Disallow: /student', $robots);
        $this->assertStringContainsString('Sitemap:', $robots);
    }
}
