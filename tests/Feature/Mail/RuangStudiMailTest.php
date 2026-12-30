<?php

namespace Tests\Feature\Mail;

use App\Mail\AssignmentRevisionRequired;
use App\Mail\ContactReplyMail;
use App\Mail\InstructorApproved;
use App\Mail\InstructorRejected;
use App\Models\AssignmentSubmission;
use App\Models\ContactMessage;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonAssignment;
use App\Models\Module;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class RuangStudiMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_notification_renders_branded_indonesian_html_and_text(): void
    {
        $user = User::factory()->create(['name' => 'Budi Santoso']);
        $notification = new QueuedResetPassword('test-reset-token-123');

        $this->assertNotInstanceOf(ShouldQueue::class, $notification);

        $mail = $notification->toMail($user);
        $this->assertSame('Atur Ulang Kata Sandi - Ruang Studi', $mail->subject);

        [$html, $text] = $this->renderNotification($mail);

        $this->assertBrandedIndonesianEmail($html, $text);
        $this->assertStringContainsString('Halo, Budi Santoso!', $html);
        $this->assertStringContainsString('Atur Ulang Kata Sandi', $html);
        $this->assertStringContainsString('salin dan tempel tautan berikut', $html);
        $this->assertStringContainsString('test-reset-token-123', $html);
        $this->assertStringContainsString('Atur Ulang Kata Sandi', $text);
    }

    public function test_verify_email_notification_renders_branded_indonesian_html_and_text(): void
    {
        $user = User::factory()->create(['name' => 'Siti Aminah', 'email_verified_at' => null]);
        $notification = new QueuedVerifyEmail;

        $this->assertNotInstanceOf(ShouldQueue::class, $notification);

        $mail = $notification->toMail($user);
        $this->assertSame('Verifikasi Alamat Email - Ruang Studi', $mail->subject);

        [$html, $text] = $this->renderNotification($mail);

        $this->assertBrandedIndonesianEmail($html, $text);
        $this->assertStringContainsString('Halo, Siti Aminah!', $html);
        $this->assertStringContainsString('Verifikasi Alamat Email', $html);
        $this->assertStringContainsString('salin dan tempel tautan berikut', $html);
        $this->assertStringContainsString('Verifikasi Alamat Email', $text);
    }

    public function test_instructor_approved_mailable_is_clean_branded_and_indonesian(): void
    {
        $user = User::factory()->create(['name' => 'Dina Wijaya']);
        $mailable = new InstructorApproved($user);

        $this->assertSame('Selamat! Pengajuan Instruktur Anda Disetujui - Ruang Studi', $mailable->envelope()->subject);

        $html = $mailable->render();
        $text = $this->renderMailableText($mailable);

        $this->assertBrandedIndonesianEmail($html, $text);
        $this->assertStringContainsString('Halo, Dina Wijaya!', $html);
        $this->assertStringContainsString('Masuk ke Dasbor Instruktur', $html);
        $this->assertStringContainsString('salin dan tempel tautan berikut', $html);
    }

    public function test_instructor_rejected_mailable_is_clean_branded_and_indonesian(): void
    {
        $user = User::factory()->create(['name' => 'Rudi Hartono']);
        $mailable = new InstructorRejected($user);

        $this->assertSame('Pembaruan Status Pengajuan Instruktur - Ruang Studi', $mailable->envelope()->subject);

        $html = $mailable->render();
        $text = $this->renderMailableText($mailable);

        $this->assertBrandedIndonesianEmail($html, $text);
        $this->assertStringContainsString('Halo, Rudi Hartono,', $html);
        $this->assertStringContainsString('belum dapat menyetujui pengajuan Anda', $html);
    }

    public function test_assignment_revision_required_mailable_is_clean_branded_and_indonesian(): void
    {
        $student = User::factory()->create(['name' => 'Andi Pratama']);
        $course = new Course(['title' => 'IELTS Writing Mastery', 'slug' => 'ielts-writing-mastery']);
        $module = new Module(['title' => 'Modul 1']);
        $module->setRelation('course', $course);
        $lesson = new Lesson(['title' => 'Task 1 Bar Chart']);
        $lesson->setRelation('module', $module);
        $assignment = new LessonAssignment;
        $assignment->setRelation('lesson', $lesson);
        $submission = new AssignmentSubmission([
            'grade' => 65,
            'feedback' => 'Perjelas perbandingan data utama pada paragraf kedua.',
        ]);
        $submission->setRelation('user', $student);
        $submission->setRelation('assignment', $assignment);

        $mailable = new AssignmentRevisionRequired($submission);

        $this->assertSame('Tugas Anda Memerlukan Revisi - Ruang Studi', $mailable->envelope()->subject);

        $html = $mailable->render();
        $text = $this->renderMailableText($mailable);

        $this->assertBrandedIndonesianEmail($html, $text);
        $this->assertStringContainsString('Halo, Andi Pratama!', $html);
        $this->assertStringContainsString('65 / 100', $html);
        $this->assertStringContainsString('Perjelas perbandingan data utama pada paragraf kedua.', $html);
        $this->assertStringContainsString('Lihat Tugas Sekarang', $html);
        $this->assertStringContainsString('salin dan tempel tautan berikut', $html);
    }

    public function test_contact_reply_mailable_is_clean_branded_and_indonesian(): void
    {
        $contact = new ContactMessage([
            'name' => 'Nadia Kusuma',
            'email' => 'nadia@example.com',
            'subject' => 'Pertanyaan Kelas IELTS',
            'message' => 'Apakah ada jadwal kelas malam?',
        ]);
        $mailable = new ContactReplyMail($contact, 'Halo Nadia, kelas malam tersedia setiap Selasa dan Kamis.');

        $this->assertSame('Balasan Pesan Anda: Pertanyaan Kelas IELTS - Ruang Studi', $mailable->envelope()->subject);

        $html = $mailable->render();
        $text = $this->renderMailableText($mailable);

        $this->assertBrandedIndonesianEmail($html, $text);
        $this->assertStringContainsString('Halo, Nadia Kusuma!', $html);
        $this->assertStringContainsString('kelas malam tersedia setiap Selasa dan Kamis.', $html);
        $this->assertStringNotContainsString('#007bff', $html);
    }

    public function test_forgot_password_and_verify_email_send_immediately_without_queueing(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email_verified_at' => null]);

        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
        $user->sendEmailVerificationNotification();

        Notification::assertSentTo($user, QueuedResetPassword::class);
        Notification::assertSentTo($user, QueuedVerifyEmail::class);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_password_reset_failure_logs_safely_without_leaking_token(): void
    {
        $user = User::factory()->create();
        $secretToken = 'super-secret-reset-token-xyz987';

        $channelManager = $this->mock(ChannelManager::class);
        $channelManager->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('SMTP connection refused'));

        Log::shouldReceive('error')
            ->once()
            ->withArgs(function (string $message, array $context) use ($user, $secretToken): bool {
                $serialized = json_encode($context);

                return str_contains($message, 'Gagal mengirim email atur ulang kata sandi')
                    && ($context['user_id'] ?? null) === $user->id
                    && ($context['message'] ?? null) === 'SMTP connection refused'
                    && is_string($serialized)
                    && ! str_contains($serialized, $secretToken);
            });

        $this->expectException(RuntimeException::class);
        $user->sendPasswordResetNotification($secretToken);
    }

    public function test_failover_mailer_is_configured_with_primary_and_fallback_smtp_mailers(): void
    {
        $failover = config('mail.mailers.failover');
        $primary = config('mail.mailers.smtp_primary');
        $fallback = config('mail.mailers.smtp_fallback');
        $single = config('mail.mailers.smtp');

        $this->assertSame('failover', $failover['transport'] ?? null);
        $this->assertSame(['smtp_primary', 'smtp_fallback'], $failover['mailers'] ?? null);

        $this->assertSame('smtp', $primary['transport'] ?? null);
        $this->assertSame(15, (int) ($primary['timeout'] ?? 0));

        $this->assertSame('smtp', $fallback['transport'] ?? null);
        $this->assertSame(15, (int) ($fallback['timeout'] ?? 0));

        $this->assertSame('smtp', $single['transport'] ?? null);
        $this->assertSame(15, (int) ($single['timeout'] ?? 0));

        $this->assertNotNull(Mail::mailer('failover'));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function renderNotification(\Illuminate\Notifications\Messages\MailMessage $mail): array
    {
        /** @var Markdown $markdown */
        $markdown = app(Markdown::class);
        $markdown->theme(config('mail.markdown.theme', 'ruangstudi'));

        $html = (string) $markdown->render($mail->markdown, $mail->data());
        $text = (string) $markdown->renderText($mail->markdown, $mail->data());

        return [$html, $text];
    }

    private function renderMailableText(\Illuminate\Mail\Mailable $mailable): string
    {
        /** @var Markdown $markdown */
        $markdown = app(Markdown::class);
        $markdown->theme(config('mail.markdown.theme', 'ruangstudi'));

        return (string) $markdown->renderText($mailable->content()->markdown, $mailable->buildViewData());
    }

    private function assertBrandedIndonesianEmail(string $html, string $text): void
    {
        // Branding Ruang Studi & warna primer
        $this->assertStringContainsString('Ruang Studi', $html);
        $this->assertStringContainsString('Seluruh hak cipta dilindungi.', $html);
        $this->assertStringContainsString('#1266e4', $html);
        $this->assertStringContainsString('Ruang Studi', $text);
        $this->assertStringContainsString('Seluruh hak cipta dilindungi.', $text);

        // 0 tag rusak & tidak ada teks lama/default Inggris Laravel
        $forbidden = [
            'google.com/search',
            '<x-mail::',
            '</x-mail::',
            'LMS 2025',
            'Hello!',
            'Reset Password Notification',
            'Verify Email Address',
            'You are receiving this email because',
            'All rights reserved.',
            "If you're having trouble clicking",
            'Regards,',
        ];

        foreach ($forbidden as $needle) {
            $this->assertStringNotContainsString($needle, $html, "HTML email masih mengandung teks terlarang: {$needle}");
            $this->assertStringNotContainsString($needle, $text, "Plain-text email masih mengandung teks terlarang: {$needle}");
        }
    }
}
