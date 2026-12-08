<?php

namespace App\Services\Ai;

final readonly class ChatResult
{
    public const ERROR_RATE_LIMITED = 'rate_limited';

    public const ERROR_TIMEOUT = 'timeout';

    public const ERROR_SERVER = 'server';

    public const ERROR_BAD_RESPONSE = 'bad_response';

    public function __construct(
        public bool $ok,
        public ?string $content,
        public ?string $rawBody,
        public ?string $errorType,
        public ?string $errorMessage,
        public ?int $statusCode = null,
    ) {}

    public static function success(string $content, ?string $rawBody = null, int $statusCode = 200): self
    {
        return new self(true, $content, $rawBody, null, null, $statusCode);
    }

    public static function failure(string $errorType, string $errorMessage, ?string $rawBody = null, ?int $statusCode = null): self
    {
        return new self(false, null, $rawBody, $errorType, $errorMessage, $statusCode);
    }
}
