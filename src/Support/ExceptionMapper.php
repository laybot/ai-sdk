<?php
declare(strict_types=1);

namespace LayBot\Ai\Support;

use LayBot\Ai\Exception\ProviderException;
use LayBot\Request\Exception\HttpException;
use LayBot\Request\Exception\RequestException;

final class ExceptionMapper
{
    public static function provider(
        string $provider,
        \Throwable $error,
        bool $partialOutputReceived = false
    ): ProviderException {
        if ($error instanceof ProviderException) {
            return $error;
        }

        $status = $error instanceof HttpException
            ? $error->getStatusCode()
            : null;

        $requestId = $error instanceof RequestException
            ? $error->getRequestId()
            : null;

        $retryable = $error instanceof RequestException
            && $error->isRetryable();

        $providerCode = null;
        $message = $error->getMessage();

        if ($error instanceof HttpException) {
            $body = $error->getResponseBody();

            try {
                $json = json_decode(
                    $body,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                if (is_array($json)) {
                    $providerError = $json['error'] ?? $json;

                    if (is_array($providerError)) {
                        $providerCode = isset(
                            $providerError['code']
                        )
                            ? (string)$providerError['code']
                            : null;

                        $providerMessage =
                            $providerError['message'] ?? null;

                        if (is_string($providerMessage)) {
                            $message = $providerMessage;
                        }
                    }
                }
            } catch (\Throwable) {
                // 保留 request-sdk 提供的脱敏异常信息。
            }
        }

        return new ProviderException(
            message: $message,
            provider: $provider,
            providerCode: $providerCode,
            requestId: $requestId,
            httpStatus: $status,
            retryable: $retryable
            && !$partialOutputReceived,
            partialOutputReceived: $partialOutputReceived,
            possiblyCharged: $partialOutputReceived || $requestId !== null,
            previous: $error,
        );
    }

    private function __construct()
    {
    }
}
