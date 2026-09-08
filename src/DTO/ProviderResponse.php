<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO;

use LayBot\Request\DTO\Response;

final class ProviderResponse
{
    /**
     * @param array<string,mixed> $data
     * @param array<string,list<string>> $headers
     */
    public function __construct(
        public readonly string $provider,
        public readonly array $data,
        public readonly ?string $requestId,
        public readonly int $httpStatus,
        public readonly array $headers,
        public readonly float $durationMs,
    ) {
    }

    public static function fromHttp(
        string $provider,
        Response $response
    ): self {
        return new self(
            provider: $provider,
            data: $response->body === ''
                ? []
                : $response->jsonArray(),
            requestId: $response->requestId(),
            httpStatus: $response->status,
            headers: $response->headers,
            durationMs: $response->durationMs,
        );
    }

    public function id(): ?string
    {
        $id = $this->data['id'] ?? null;

        return is_string($id) && $id !== ''
            ? $id
            : null;
    }

    public function get(
        string $key,
        mixed $default = null
    ): mixed {
        return $this->data[$key] ?? $default;
    }

    public function toArray(): array
    {
        return $this->data;
    }
}
