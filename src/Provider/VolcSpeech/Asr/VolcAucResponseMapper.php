<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\VolcSpeech\Asr;

use LayBot\Ai\DTO\Asr\AsrUtterance;
use LayBot\Ai\DTO\Asr\AucResult;
use LayBot\Ai\DTO\Asr\AucSubmitResult;
use LayBot\Ai\Enum\AucTaskState;
use LayBot\Ai\Exception\ProtocolException;
use LayBot\Ai\Exception\ProviderException;
use LayBot\Request\DTO\Response;

final class VolcAucResponseMapper
{
    public function submit(
        Response $response,
        string $requestId,
        string $resourceId,
        string $provider
    ): AucSubmitResult {
        $json = $this->json($response);
        $statusCode = $this->statusCode(
            $response,
            $json
        );

        $message = $this->message(
            $response,
            $json
        );

        /*
         * AUC Submit 的 20000000 表示提交已接受，
         * 不表示识别任务已经完成。
         *
         * 某些兼容网关可能不返回业务状态码，
         * HTTP 2xx 且存在任务ID时也可视为接受。
         */
        $explicitlyAccepted =
            $statusCode === '20000000';

        if (
            $statusCode !== null
            && $statusCode !== ''
            && !$explicitlyAccepted
        ) {
            throw $this->providerError(
                $provider,
                $statusCode,
                $message,
                $response,
                false
            );
        }

        $taskId = $this->findString(
            $json,
            ['task_id', 'id']
        );

        if ($taskId === null) {
            $taskId = $response->headerLine(
                'X-Api-Request-Id'
            ) ?: $requestId;
        }

        if ($taskId === '') {
            throw new ProtocolException(
                'AUC submit response has no task ID'
            );
        }

        return new AucSubmitResult(
            taskId: $taskId,
            resourceId: $resourceId,
            accepted: $explicitlyAccepted
            || $response->status >= 200
            && $response->status < 300,
            statusCode: $statusCode,
            message: $message,
            providerLogId:
            $response->headerLine('X-Tt-Logid')
                ?: null,
            raw: $json,
        );
    }


    public function result(
        Response $response,
        string $taskId,
        string $resourceId,
        string $provider
    ): AucResult {
        $json = $this->json($response);
        $statusCode = $this->statusCode($response, $json);
        $state = AucTaskState::fromStatusCode($statusCode);
        $message = $this->message($response, $json);

        if ($state === AucTaskState::FAILED) {
            throw $this->providerError(
                $provider,
                $statusCode,
                $message,
                $response,
                false
            );
        }

        $result = $this->resultObject($json);
        $utterances = [];

        foreach (
            is_array($result['utterances'] ?? null)
                ? $result['utterances']
                : []
            as $utterance
        ) {
            if (is_array($utterance)) {
                $utterances[] =
                    AsrUtterance::fromArray($utterance);
            }
        }

        return new AucResult(
            taskId: $taskId,
            resourceId: $resourceId,
            state: $state,
            text: (string)($result['text'] ?? ''),
            utterances: $utterances,
            statusCode: $statusCode,
            message: $message,
            providerLogId:
            $response->headerLine('X-Tt-Logid')
                ?: null,
            translatedText: is_string(
                $result['translated_text'] ?? null
            )
                ? $result['translated_text']
                : null,
            raw: $json,
        );
    }

    private function json(Response $response): array
    {
        if ($response->body === '') {
            return [];
        }

        return $response->jsonArray();
    }

    private function statusCode(
        Response $response,
        array $json
    ): ?string {
        $header = $response->headerLine(
            'X-Api-Status-Code'
        );

        if ($header !== '') {
            return trim($header);
        }

        foreach (['code', 'status_code'] as $field) {
            if (isset($json[$field])) {
                return (string)$json[$field];
            }
        }

        /*
         * HTTP 2xx 且没有业务码时，不武断认定失败。
         */
        return null;
    }

    private function message(
        Response $response,
        array $json
    ): ?string {
        $header = $response->headerLine(
            'X-Api-Message'
        );

        if ($header !== '') {
            return $header;
        }

        return is_string($json['message'] ?? null)
            ? $json['message']
            : null;
    }

    private function resultObject(array $json): array
    {
        $result = $json['result'] ?? [];

        if (!is_array($result)) {
            return [];
        }

        if (array_is_list($result)) {
            $first = $result[0] ?? [];

            return is_array($first) ? $first : [];
        }

        return $result;
    }

    private function findString(
        array $json,
        array $fields
    ): ?string {
        foreach ($fields as $field) {
            if (
                is_string($json[$field] ?? null)
                && trim($json[$field]) !== ''
            ) {
                return $json[$field];
            }
        }

        if (is_array($json['data'] ?? null)) {
            return $this->findString(
                $json['data'],
                $fields
            );
        }

        return null;
    }

    private function providerError(
        string $provider,
        ?string $statusCode,
        ?string $message,
        Response $response,
        bool $partial
    ): ProviderException {
        return new ProviderException(
            message: $message
                ?: 'Volcengine AUC request failed',
            provider: $provider,
            providerCode: $statusCode,
            requestId: $response->requestId(),
            httpStatus: $response->status,
            retryable:
            $statusCode === '55000031'
            || (
                $statusCode !== null
                && str_starts_with(
                    $statusCode,
                    '55'
                )
            ),
            partialOutputReceived: $partial,
            possiblyCharged: false,
        );
    }
}
