<?php

namespace Tests\Feature\Impersonation;

use App\Models\Course;
use App\Models\ImpersonationLog;
use App\Models\Order;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Impersonation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    private function startAs(User $actor, User $target, string $activeRole = 'superadmin')
    {
        return $this->actingAs($actor)
            ->withSession(['active_role' => $activeRole])
            ->post(route('impersonate.start', $target));
    }

    public function test_superadmin_can_start_impersonating_a_student(): void
    {
        SiteSetting::create(['site_name' => 'Ruang Studi', 'impersonation_minutes' => 45]);
        Carbon::setTestNow('2026-11-26 08:00:00');
        $superadmin = $this->makeSuperadmin();
        $student = $this->makeStudent();

        $this->startAs($superadmin, $student)
            ->assertRedirect(route('student.dashboard'));

        $this->assertAuthenticatedAs($student);
        $this->assertSame('student', session('active_role'));
        $this->assertSame($superadmin->id, session(Impersonation::SESSION_IMPERSONATOR_ID));

        $log = ImpersonationLog::sole();
        $this->assertSame($superadmin->id, $log->impersonator_id);
        $this->assertSame($student->id, $log->impersonated_id);
        $this->assertSame('2026-11-26 08:45:00', $log->expires_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame($log->expires_at->timestamp, session(Impersonation::SESSION_EXPIRES_AT));
        $this->assertNull($log->ended_at);
    }

    public function test_instructor_target_lands_on_instructor_dashboard(): void
    {
        $superadmin = $this->makeSuperadmin();
        $instructor = $this->makeInstructor();

        $this->startAs($superadmin, $instructor)
            ->assertRedirect(route('instructor.dashboard'));

        $this->assertSame('instructor', session('active_role'));
    }

    public function test_admin_needs_can_impersonate(): void
    {
        $student = $this->makeStudent();

        $admin = $this->makeAdmin();
        $this->startAs($admin, $student, 'admin')->assertForbidden();
        $this->assertAuthenticatedAs($admin);

        $allowed = $this->makeAdmin(['can_impersonate' => true]);
        $this->startAs($allowed, $student, 'admin')->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($student);
    }

    public function test_instructor_and_student_cannot_impersonate(): void
    {
        $target = $this->makeStudent();

        $instructor = $this->makeInstructor(['can_impersonate' => true]);
        $this->startAs($instructor, $target, 'instructor')->assertForbidden();

        $student = $this->makeStudent(['can_impersonate' => true]);
        $this->startAs($student, $target, 'student')->assertForbidden();

        $this->assertSame(0, ImpersonationLog::count());
    }

    public function test_admin_superadmin_dual_role_and_self_cannot_be_targets(): void
    {
        $superadmin = $this->makeSuperadmin();

        $this->startAs($superadmin, $this->makeAdmin())->assertForbidden();
        $this->startAs($superadmin, $this->makeSuperadmin())->assertForbidden();

        $studentAdmin = $this->makeStudent();
        $studentAdmin->assignRole('admin');
        $this->startAs($superadmin, $studentAdmin)->assertForbidden();

        $this->startAs($superadmin, $superadmin)->assertForbidden();

        $this->assertSame(0, ImpersonationLog::count());
    }

    public function test_cannot_nest_impersonation(): void
    {
        $superadmin = $this->makeSuperadmin();
        $student = $this->makeStudent();
        $other = $this->makeStudent();

        $this->startAs($superadmin, $student);

        // Blocked route list answers first: back with a message, nothing started
        $this->post(route('impersonate.start', $other))->assertRedirect();
        $this->assertAuthenticatedAs($student);
        $this->assertSame(1, ImpersonationLog::count());

        // The controller also refuses on its own
        $this->assertTrue(in_array('impersonate.start', \App\Http\Middleware\ImpersonationGuard::BLOCKED_ROUTES, true));
        $this->withoutMiddleware(\App\Http\Middleware\ImpersonationGuard::class)
            ->post(route('impersonate.start', $other))
            ->assertForbidden();
    }

    public function test_stop_returns_to_impersonator_and_restores_role(): void
    {
        $superadmin = $this->makeSuperadmin();
        $student = $this->makeStudent();

        $this->startAs($superadmin, $student);

        $this->post(route('impersonate.stop'))
            ->assertRedirect(route('superadmin.dashboard'))
            ->assertSessionHas('success', 'Kembali ke akun Anda.');

        $this->assertAuthenticatedAs($superadmin);
        $this->assertSame('superadmin', session('active_role'));
        $this->assertFalse(session()->has(Impersonation::SESSION_IMPERSONATOR_ID));

        $log = ImpersonationLog::sole();
        $this->assertSame(ImpersonationLog::REASON_MANUAL, $log->end_reason);
        $this->assertNotNull($log->ended_at);
    }

    public function test_stop_without_active_session_is_404(): void
    {
        $this->actingAs($this->makeSuperadmin())
            ->post(route('impersonate.stop'))
            ->assertNotFound();
    }

    public function test_expired_session_returns_to_impersonator(): void
    {
        $admin = $this->makeAdmin(['can_impersonate' => true]);
        $student = $this->makeStudent();

        $this->startAs($admin, $student, 'admin');

        $this->travel(31)->minutes();

        $this->get(route('student.dashboard'))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('warning', 'Waktu masuk sebagai user sudah habis.');

        $this->assertAuthenticatedAs($admin);
        $this->assertSame('admin', session('active_role'));
        $this->assertSame(ImpersonationLog::REASON_EXPIRED, ImpersonationLog::sole()->end_reason);
    }

    public function test_expired_session_answers_json_with_409(): void
    {
        $superadmin = $this->makeSuperadmin();
        $this->startAs($superadmin, $this->makeStudent());

        $this->travel(31)->minutes();

        $this->getJson(route('student.dashboard'))
            ->assertStatus(409)
            ->assertJson(['message' => 'Waktu masuk sebagai user sudah habis.']);

        $this->assertAuthenticatedAs($superadmin);
    }

    public function test_blocked_routes_do_not_change_data(): void
    {
        $superadmin = $this->makeSuperadmin();
        $student = $this->makeStudent(['name' => 'Nama Asli', 'diamond_balance' => 0]);
        $course = Course::factory()->create();

        $this->startAs($superadmin, $student);

        $this->from(route('student.dashboard'))
            ->put(route('user.profile.update'), ['name' => 'Nama Palsu', 'email' => $student->email])
            ->assertRedirect(route('student.dashboard'))
            ->assertSessionHas('error', 'Aksi ini tidak tersedia saat masuk sebagai user.');
        $this->assertSame('Nama Asli', $student->fresh()->name);

        $ordersBefore = Order::count();
        $this->from(route('student.cart.index'))
            ->post(route('checkout.process'))
            ->assertRedirect(route('student.cart.index'))
            ->assertSessionHas('error', 'Aksi ini tidak tersedia saat masuk sebagai user.');
        $this->assertSame($ordersBefore, Order::count());

        $this->postJson(route('student.course.convert_points', $course))
            ->assertForbidden()
            ->assertJson(['message' => 'Aksi ini tidak tersedia saat masuk sebagai user.']);
        $this->assertSame(0, (int) $student->fresh()->diamond_balance);

        $this->assertAuthenticatedAs($student);
    }

    public function test_normal_pages_work_and_show_banner(): void
    {
        $superadmin = $this->makeSuperadmin(['name' => 'Super Satu']);
        $student = $this->makeStudent(['name' => 'Siswa Dua']);

        $this->startAs($superadmin, $student);

        $this->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('Anda masuk sebagai')
            ->assertSee('Siswa Dua')
            ->assertSee('Super Satu')
            ->assertSee(route('impersonate.stop'), false)
            ->assertSee('Kembali ke akun saya');
    }

    public function test_banner_is_hidden_without_impersonation(): void
    {
        $this->actingAs($this->makeStudent())
            ->withSession(['active_role' => 'student'])
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertDontSee('Anda masuk sebagai');
    }

    public function test_logout_while_impersonating_logs_out_fully(): void
    {
        $superadmin = $this->makeSuperadmin();
        $this->startAs($superadmin, $this->makeStudent());

        $this->post(route('logout'))->assertRedirect();

        $this->assertGuest();
        $log = ImpersonationLog::sole();
        $this->assertSame(ImpersonationLog::REASON_LOGOUT, $log->end_reason);
        $this->assertNotNull($log->ended_at);
    }

    public function test_impersonation_minutes_setting_is_validated(): void
    {
        $superadmin = $this->makeSuperadmin();
        SiteSetting::create(['site_name' => 'Ruang Studi']);

        $payload = [
            'site_name' => 'Ruang Studi',
            'vat_percentage' => 11,
            'transaction_fee_fixed' => 0,
            'transaction_fee_percentage' => 0,
            'points_for_article' => 1,
            'points_for_video' => 1,
            'points_for_document' => 1,
            'points_for_quiz' => 1,
            'points_for_assignment' => 1,
            'points_for_polling' => 1,
            'points_for_wordcloud' => 1,
            'point_to_diamond_rate' => 100,
            'diamonds_for_purchase' => 0,
        ];

        foreach ([4, 241, null] as $bad) {
            $this->actingAs($superadmin)
                ->withSession(['active_role' => 'superadmin'])
                ->put(route('superadmin.settings.update'), $payload + ['impersonation_minutes' => $bad])
                ->assertSessionHasErrors('impersonation_minutes');
        }

        $this->actingAs($superadmin)
            ->put(route('superadmin.settings.update'), $payload + ['impersonation_minutes' => 60])
            ->assertSessionHasNoErrors();
        $this->assertSame(60, (int) SiteSetting::first()->impersonation_minutes);
    }

    public function test_admin_cannot_change_impersonation_minutes(): void
    {
        SiteSetting::create(['site_name' => 'Ruang Studi', 'impersonation_minutes' => 30]);

        $this->actingAs($this->makeAdmin(['can_impersonate' => true]))
            ->withSession(['active_role' => 'admin'])
            ->put(route('admin.settings.update'), [
                'site_name' => 'Ruang Studi',
                'vat_percentage' => 11,
                'transaction_fee_fixed' => 0,
                'transaction_fee_percentage' => 0,
                'points_for_article' => 1,
                'points_for_video' => 1,
                'points_for_document' => 1,
                'points_for_quiz' => 1,
                'points_for_assignment' => 1,
                'points_for_polling' => 1,
                'points_for_wordcloud' => 1,
                'point_to_diamond_rate' => 100,
                'diamonds_for_purchase' => 0,
                'impersonation_minutes' => 240,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(30, (int) SiteSetting::first()->impersonation_minutes);
    }

    public function test_superadmin_can_toggle_admin_permission(): void
    {
        $superadmin = $this->makeSuperadmin();
        $admin = $this->makeAdmin(['name' => 'Admin Satu', 'email' => 'admin1@example.test']);

        $this->actingAs($superadmin)
            ->withSession(['active_role' => 'superadmin'])
            ->put(route('superadmin.admins.update', $admin->id), [
                'name' => 'Admin Satu',
                'email' => 'admin1@example.test',
                'can_impersonate' => '1',
            ])
            ->assertRedirect(route('superadmin.admins.index'));
        $this->assertTrue($admin->fresh()->can_impersonate);

        $this->actingAs($superadmin)
            ->put(route('superadmin.admins.update', $admin->id), [
                'name' => 'Admin Satu',
                'email' => 'admin1@example.test',
            ]);
        $this->assertFalse($admin->fresh()->can_impersonate);
    }

    public function test_impersonate_button_and_log_page(): void
    {
        $superadmin = $this->makeSuperadmin();
        $student = $this->makeStudent(['name' => 'Siswa Log']);

        $this->actingAs($superadmin)
            ->withSession(['active_role' => 'superadmin'])
            ->get(route('superadmin.manajemen-student.index'))
            ->assertOk()
            ->assertSee(route('impersonate.start', $student), false)
            ->assertSee('Masuk sebagai');

        $plainAdmin = $this->makeAdmin();
        $this->actingAs($plainAdmin)
            ->withSession(['active_role' => 'admin'])
            ->get(route('admin.manajemen-student.index'))
            ->assertOk()
            ->assertDontSee(route('impersonate.start', $student), false);

        ImpersonationLog::create([
            'impersonator_id' => $superadmin->id,
            'impersonated_id' => $student->id,
            'started_at' => now()->subHours(2),
            'expires_at' => now()->subHour(),
        ]);

        $this->actingAs($superadmin)
            ->withSession(['active_role' => 'superadmin'])
            ->get(route('superadmin.impersonation-logs.index'))
            ->assertOk()
            ->assertSee('Siswa Log')
            ->assertSee('Kedaluwarsa (tidak tercatat berhenti)');

        $this->actingAs($plainAdmin)
            ->get(route('superadmin.impersonation-logs.index'))
            ->assertForbidden();
    }
}
