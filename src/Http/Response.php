<?php

declare(strict_types=1);

namespace App\Http;

final class Response
{
    /** Sent with every response. */
    private const array SECURITY_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'same-origin',
        // No other site may show the app in a frame.
        'Content-Security-Policy' => "frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'",
    ];

    private function __construct(
        public readonly int $status,
        public readonly string $body,
        private readonly array $headers,
    ) {
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self($status, json_encode($data) ?: 'null', ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($status, $html, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function javascript(string $js): self
    {
        return new self(200, $js, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    public static function text(string $text, int $status = 200): self
    {
        return new self($status, $text, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self($status, '', ['Location' => $location]);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach (self::SECURITY_HEADERS + $this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->body;
    }
}
