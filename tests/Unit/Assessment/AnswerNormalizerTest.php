<?php

namespace Tests\Unit\Assessment;

use App\Services\Assessment\AnswerNormalizer;
use PHPUnit\Framework\TestCase;

class AnswerNormalizerTest extends TestCase
{
    public function test_lowercases_and_trims(): void
    {
        $this->assertSame('london bridge', AnswerNormalizer::normalize('  London Bridge  '));
    }

    public function test_collapses_inner_whitespace(): void
    {
        $this->assertSame('river side park', AnswerNormalizer::normalize("river \t side   park"));
    }

    public function test_drops_trailing_punctuation_only(): void
    {
        $this->assertSame('st. paul', AnswerNormalizer::normalize('St. Paul.'));
        $this->assertSame('yes', AnswerNormalizer::normalize('yes!?'));
        $this->assertSame('london', AnswerNormalizer::normalize('London .'));
        $this->assertSame('a, b', AnswerNormalizer::normalize('a, b;'));
    }

    public function test_curly_apostrophes_become_straight(): void
    {
        $this->assertSame("children's", AnswerNormalizer::normalize("Children\u{2019}s"));
        $this->assertSame("'tis", AnswerNormalizer::normalize("\u{2018}tis"));
    }

    public function test_does_not_merge_british_and_american_spelling(): void
    {
        $this->assertNotSame(AnswerNormalizer::normalize('colour'), AnswerNormalizer::normalize('color'));
    }

    public function test_hyphenated_word_counts_as_one(): void
    {
        $this->assertSame(1, AnswerNormalizer::wordCount('check-in'));
        $this->assertSame(2, AnswerNormalizer::wordCount('late check-in.'));
        $this->assertSame(0, AnswerNormalizer::wordCount('  . '));
    }

    public function test_keys_from_text_drop_blank_and_duplicate_lines(): void
    {
        $this->assertSame(
            ['colour', 'color'],
            AnswerNormalizer::keysFromText("colour\r\n\n  Colour. \ncolor\n"),
        );
        $this->assertSame([], AnswerNormalizer::keysFromText(" \n . \n"));
    }
}
