<?php

namespace Tests\Unit\Assessment;

use App\Services\Writing\CorrectionHighlighter;
use Tests\TestCase;

class CorrectionHighlighterTest extends TestCase
{
    public function test_highlights_exact_quotes_and_preserves_newlines(): void
    {
        $essay = "Nowadays, peoples believe that technology have changed life.\nSecond line here.";
        $corrections = [
            ['quote' => 'peoples', 'suggestion' => 'people', 'note' => 'Uncountable plural'],
            ['quote' => 'technology have', 'suggestion' => 'technology has', 'note' => 'Subject-verb agreement'],
        ];

        $html = CorrectionHighlighter::highlight($essay, $corrections);

        $this->assertStringContainsString('<mark class="rs-wr-mark" data-correction-index="0"', $html);
        $this->assertStringContainsString('>peoples</mark>', $html);
        $this->assertStringContainsString('<mark class="rs-wr-mark" data-correction-index="1"', $html);
        $this->assertStringContainsString('>technology have</mark>', $html);
        $this->assertStringContainsString('<br>', $html);
    }

    public function test_escapes_html_in_essay_and_correction_attributes_against_xss(): void
    {
        $essay = 'Bad <script>alert(1)</script> text and "quoted" phrase.';
        $corrections = [
            [
                'quote' => '<script>alert(1)</script>',
                'suggestion' => '<img src=x onerror=alert(2)>',
                'note' => '" onmouseover="alert(3)',
            ],
        ];

        $html = CorrectionHighlighter::highlight($essay, $corrections);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('<mark class="rs-wr-mark" data-correction-index="0"', $html);
    }

    public function test_handles_empty_missing_and_overlapping_quotes_safely(): void
    {
        $essay = 'Many people think that people should read more.';
        $corrections = [
            ['quote' => '', 'suggestion' => 'x', 'note' => 'empty'],
            ['quote' => 'not in essay', 'suggestion' => 'y', 'note' => 'missing'],
            ['quote' => 'Many people think', 'suggestion' => 'A', 'note' => 'first'],
            ['quote' => 'people think', 'suggestion' => 'B', 'note' => 'overlaps first'],
        ];

        $html = CorrectionHighlighter::highlight($essay, $corrections);

        $this->assertSame(1, substr_count($html, '<mark '));
        $this->assertStringContainsString('data-correction-index="2"', $html);
        $this->assertStringNotContainsString('data-correction-index="3"', $html);
    }
}
