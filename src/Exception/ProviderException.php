<?php

declare(strict_types=1);

namespace LayBot\Ai\Exception;

class ProviderException extends AiException
{
    public function __construct(
        string                   $message,
        private readonly string  $provider,
        private readonly ?string $providerCode = null,
        private readonly ?string $requestId = null,
        private readonly ?int    $httpStatus = null,
        private readonly bool    $retryable = false,
        private readonly bool    $partialOutputReceived = false,
        private readonly bool    $possiblyCharged = false,
        ?\Throwable              $previous = null,
    )
    {
        parent::__construct(
            $message,
            $httpStatus ?? 0,
            $previous
        );
    }

    public function provider(): string
    {
        return $this->provider;
    }

    public function providerCode(): ?string
    {
        return $this->providerCode;
    }

    public function requestId(): ?string
    {
        return $this->requestId;
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }

    public function retryable(): bool
    {
        return $this->retryable;
    }

    public function partialOutputReceived(): bool
    {
        return $this->partialOutputReceived;
    }

    public function possiblyCharged(): bool
    {
        return $this->possiblyCharged;
    }
}
