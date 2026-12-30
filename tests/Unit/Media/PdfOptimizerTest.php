<?php

namespace Tests\Unit\Media;

use App\Services\Media\PdfOptimizer;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PdfOptimizerTest extends TestCase
{
    /** @var array<int, string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    public function test_build_command_uses_safe_array_arguments_with_d_safer(): void
    {
        $optimizer = new PdfOptimizer('/usr/bin/gs', 60, 5.0, '/ebook');
        $cmd = $optimizer->buildCommand('/tmp/in file; rm -rf /.pdf', '/tmp/out.pdf');

        $this->assertSame([
            '/usr/bin/gs',
            '-sDEVICE=pdfwrite',
            '-dCompatibilityLevel=1.4',
            '-dPDFSETTINGS=/ebook',
            '-dNOPAUSE',
            '-dQUIET',
            '-dBATCH',
            '-dSAFER',
            '-sOutputFile=/tmp/out.pdf',
            '/tmp/in file; rm -rf /.pdf',
        ], $cmd);
    }

    public function test_protected_certificates_folder_is_skipped(): void
    {
        Storage::fake('local');
        $path = 'certificates/LMS-1-cert.pdf';
        Storage::disk('local')->put($path, $this->fakePdfBytes(4096));

        $optimizer = new PdfOptimizer('/usr/bin/gs');
        $this->assertTrue($optimizer->isProtectedPath($path));
        $this->assertTrue($optimizer->isProtectedPath('private/certificates/LMS-1-cert.pdf'));
        $this->assertFalse($optimizer->isProtectedPath('assignment_submissions/1/2/file.pdf'));

        $result = $optimizer->optimizeStorageFile('local', $path, apply: true);

        $this->assertSame('skipped', $result['status']);
        $this->assertSame('protected_folder', $result['reason']);
        $this->assertFalse($result['applied']);
    }

    public function test_replaces_file_atomically_when_output_is_valid_pdf_and_smaller(): void
    {
        $fakeGs = $this->createFakeGsScript(<<<'SH'
#!/bin/sh
OUT=""
for arg in "$@"; do
  case "$arg" in
    -sOutputFile=*) OUT="${arg#-sOutputFile=}" ;;
  esac
done
printf '%%PDF-1.4\n%%optimized-small\n%%%%EOF\n' > "$OUT"
exit 0
SH);

        $input = $this->createTempFile('pdf_in_', $this->fakePdfBytes(4096));
        $optimizer = new PdfOptimizer($fakeGs, 30, 5.0, '/ebook');

        // Dry-run tidak mengubah file asli
        $dry = $optimizer->optimizeFile($input, apply: false);
        $this->assertSame('optimized', $dry['status']);
        $this->assertFalse($dry['applied']);
        $this->assertSame(4096, filesize($input));

        // Apply + keep-originals mengganti file asli secara atomik dan menyisakan .orig
        $applied = $optimizer->optimizeFile($input, apply: true, keepOriginals: true);
        $this->assertSame('optimized', $applied['status']);
        $this->assertTrue($applied['applied']);
        $this->assertGreaterThan(50.0, $applied['saved_percent']);
        $this->assertStringStartsWith('%PDF-1.4', (string) file_get_contents($input));
        $this->assertLessThan(4096, filesize($input));
        $this->assertFileExists($input.'.orig');
        $this->assertSame(4096, filesize($input.'.orig'));
        $this->tempFiles[] = $input.'.orig';
    }

    public function test_skips_and_preserves_original_when_output_is_not_smaller_enough(): void
    {
        $fakeGs = $this->createFakeGsScript(<<<'SH'
#!/bin/sh
OUT=""
for arg in "$@"; do
  case "$arg" in
    -sOutputFile=*) OUT="${arg#-sOutputFile=}" ;;
  esac
done
printf '%%PDF-1.4\n' > "$OUT"
dd if=/dev/zero bs=4096 count=1 2>/dev/null | tr '\0' 'A' >> "$OUT"
exit 0
SH);

        $original = $this->fakePdfBytes(2048);
        $input = $this->createTempFile('pdf_bigout_', $original);
        $optimizer = new PdfOptimizer($fakeGs, 30, 5.0, '/ebook');

        $result = $optimizer->optimizeFile($input, apply: true);

        $this->assertSame('skipped', $result['status']);
        $this->assertSame('insufficient_savings', $result['reason']);
        $this->assertFalse($result['applied']);
        $this->assertSame($original, file_get_contents($input));
    }

    public function test_fallback_safe_on_corrupt_input_missing_binary_gs_failure_and_invalid_output(): void
    {
        // 1. Input rusak (bukan %PDF-)
        $corrupt = $this->createTempFile('pdf_corrupt_', 'bukan-pdf-sama-sekali');
        $optimizer = new PdfOptimizer('/usr/bin/gs');
        $resCorrupt = $optimizer->optimizeFile($corrupt, apply: true);
        $this->assertSame('failed', $resCorrupt['status']);
        $this->assertSame('invalid_input_pdf', $resCorrupt['reason']);
        $this->assertSame('bukan-pdf-sama-sekali', file_get_contents($corrupt));

        // 2. Binary gs tidak ada
        $validBytes = $this->fakePdfBytes(2048);
        $valid = $this->createTempFile('pdf_valid_', $validBytes);
        $missingGs = new PdfOptimizer('/nonexistent/path/to/gs');
        $resMissing = $missingGs->optimizeFile($valid, apply: true);
        $this->assertSame('skipped', $resMissing['status']);
        $this->assertSame('gs_unavailable', $resMissing['reason']);
        $this->assertSame($validBytes, file_get_contents($valid));

        // 3. GS keluar dengan error (mis. PDF terenkripsi/rusak)
        $failingGs = $this->createFakeGsScript("#!/bin/sh\necho 'Error: encrypted pdf' >&2\nexit 1\n");
        $resFail = (new PdfOptimizer($failingGs))->optimizeFile($valid, apply: true);
        $this->assertSame('failed', $resFail['status']);
        $this->assertSame('gs_failed', $resFail['reason']);
        $this->assertSame($validBytes, file_get_contents($valid));

        // 4. GS menulis output bukan %PDF-
        $badOutGs = $this->createFakeGsScript(<<<'SH'
#!/bin/sh
OUT=""
for arg in "$@"; do
  case "$arg" in
    -sOutputFile=*) OUT="${arg#-sOutputFile=}" ;;
  esac
done
printf 'NOT-A-PDF' > "$OUT"
exit 0
SH);
        $resBadOut = (new PdfOptimizer($badOutGs))->optimizeFile($valid, apply: true);
        $this->assertSame('failed', $resBadOut['status']);
        $this->assertSame('invalid_output', $resBadOut['reason']);
        $this->assertSame($validBytes, file_get_contents($valid));
    }

    private function createFakeGsScript(string $body): string
    {
        $path = $this->createTempFile('fake_gs_', $body);
        chmod($path, 0755);

        return $path;
    }

    private function createTempFile(string $prefix, string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);
        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function fakePdfBytes(int $size): string
    {
        $header = "%PDF-1.4\n";
        $footer = "\n%%EOF\n";
        $pad = max(0, $size - strlen($header) - strlen($footer));

        return $header.str_repeat('0', $pad).$footer;
    }
}
