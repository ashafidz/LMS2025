<?php

namespace App\Services\Writing;

final readonly class ValidationResult
{
    public function __construct(
        public bool $ok,
        /** @var array<string, int>|null */
        public ?array $criteria = null,
        public ?string $feedback = null,
        /** @var list<array{quote: string, suggestion: string, note: string}> */
        public array $corrections = [],
        public ?string $error = null,
    ) {}

    /**
     * @param  array<string, int>  $criteria
     * @param  list<array{quote: string, suggestion: string, note: string}>  $corrections
     */
    public static function valid(array $criteria, string $feedback, array $corrections): self
    {
        return new self(true, $criteria, $feedback, $corrections, null);
    }

    public static function invalid(string $error): self
    {
        return new self(false, null, null, [], $error);
    }
}
