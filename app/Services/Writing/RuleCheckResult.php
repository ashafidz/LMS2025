<?php

namespace App\Services\Writing;

final readonly class RuleCheckResult
{
    public function __construct(
        public bool $matched,
        public int $wordCount,
        public int $rawWordCount,
        public int $copiedWordCount,
        /** @var array<string, int>|null */
        public ?array $criteria = null,
        public ?float $taskScore = null,
        public ?string $feedback = null,
        public ?string $reason = null,
    ) {}
}
