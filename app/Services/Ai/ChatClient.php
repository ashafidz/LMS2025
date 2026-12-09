<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Klien HTTP format OpenAI chat/completions untuk beberapa provider (NVIDIA NIM, OpenRouter, dll).
 * Memisahkan error rate_limited (429 / limiter lokal), timeout, server (5xx), dan bad_response.
 */
class ChatClient
{
    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $opts  provider, base_url, api_key, model, rpm, timeout, temperature, supports_json_format, disable_thinking
     */
    public static function complete(array $messages, array $opts = []): ChatResult
    {
        $provider = (string) ($opts['provider'] ?? 'default');
        $config = is_array(config("ai.providers.{$provider}")) ? config("ai.providers.{$provider}") : [];

        $baseUrl = rtrim((string) ($opts['base_url'] ?? $config['base_url'] ?? ''), '/');
        $apiKey = (string) ($opts['api_key'] ?? $config['api_key'] ?? '');
        $model = (string) ($opts['model'] ?? $config['model'] ?? '');
        $rpm = (int) ($opts['rpm'] ?? $config['rpm'] ?? 0);
        $timeout = (int) ($opts['timeout'] ?? config('ai.timeout', 40));
        $temperature = (float) ($opts['temperature'] ?? config('ai.temperature', 0));
        $supportsJson = (bool) ($opts['supports_json_format'] ?? $config['supports_json_format'] ?? false);
        $disableThinking = (bool) ($opts['disable_thinking'] ?? $config['disable_thinking'] ?? false);

        if ($baseUrl === '' || $apiKey === '' || $model === '') {
            return ChatResult::failure(ChatResult::ERROR_BAD_RESPONSE, "Konfigurasi provider AI '{$provider}' belum lengkap.");
        }

        if ($rpm > 0) {
            $allowed = RateLimiter::attempt("ai:{$provider}", $rpm, fn () => true, 60);
            if (! $allowed) {
                return ChatResult::failure(ChatResult::ERROR_RATE_LIMITED, "Batas permintaan per menit provider '{$provider}' tercapai.");
            }
        }

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => $temperature,
        ];

        if ($supportsJson) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        if ($disableThinking) {
            $payload['chat_template_kwargs'] = ['enable_thinking' => false];
        }

        try {
            $response = Http::timeout($timeout)
                ->withToken($apiKey)
                ->acceptJson()
                ->post("{$baseUrl}/chat/completions", $payload);
        } catch (ConnectionException $e) {
            return ChatResult::failure(ChatResult::ERROR_TIMEOUT, $e->getMessage());
        }

        $status = $response->status();
        $rawBody = $response->body();

        if ($status === 429) {
            return ChatResult::failure(ChatResult::ERROR_RATE_LIMITED, "Provider '{$provider}' mengembalikan 429.", $rawBody, $status);
        }

        if ($status >= 500) {
            return ChatResult::failure(ChatResult::ERROR_SERVER, "Provider '{$provider}' mengembalikan HTTP {$status}.", $rawBody, $status);
        }

        if (! $response->successful()) {
            return ChatResult::failure(ChatResult::ERROR_BAD_RESPONSE, "Provider '{$provider}' mengembalikan HTTP {$status}.", $rawBody, $status);
        }

        $json = $response->json();
        $content = is_array($json) ? ($json['choices'][0]['message']['content'] ?? null) : null;

        if (! is_string($content) || trim($content) === '') {
            return ChatResult::failure(ChatResult::ERROR_BAD_RESPONSE, "Balasan provider '{$provider}' tidak memuat choices[0].message.content.", $rawBody, $status);
        }

        return ChatResult::success($content, $rawBody, $status);
    }
}
