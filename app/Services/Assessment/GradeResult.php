<?php

namespace App\Services\Assessment;

/**
 * Hasil nilai satu butir. `points` dan `isCorrect` null = belum dinilai (writing, dinilai terpisah di Run 10).
 */
final readonly class GradeResult
{
    public function __construct(
        public ?float $points,
        public float $max,
        public ?bool $isCorrect,
    ) {}

    public static function correct(float $max): self
    {
        return new self($max, $max, true);
    }

    public static function wrong(float $max): self
    {
        return new self(0.0, $max, false);
    }
}
