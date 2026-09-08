<?php
declare(strict_types=1);

namespace LayBot\Ai\Resource\OpenAI;

use LayBot\Ai\DTO\ProviderResponse;
use LayBot\Ai\Resource\AbstractResourceClient;

final class OpenAIBatchesClient extends AbstractResourceClient
{
    public function create(
        string $inputFileId,
        string $endpoint,
        string $completionWindow = '24h',
        array $metadata = [],
        array $options = []
    ): ProviderResponse {
        if (
            trim($inputFileId) === ''
            || trim($endpoint) === ''
        ) {
            throw new \InvalidArgumentException(
                'input file ID and target endpoint are required'
            );
        }

        return $this->call(
            'POST',
            $options['endpoint']
            ?? $this->endpoint('batches', '/v1/batches'),
            [
                'json' => [
                    'input_file_id' => $inputFileId,
                    'endpoint' => $endpoint,
                    'completion_window' =>
                        $completionWindow,
                    'metadata' => $metadata,
                ],
            ],
            [
                ...$options,
                'retry' => false,
            ]
        );
    }

    public function retrieve(
        string $batchId,
        array $options = []
    ): ProviderResponse {
        return $this->call(
            'GET',
            $this->batchPath($batchId),
            [],
            $options,
            true
        );
    }

    public function list(
        int $limit = 20,
        ?string $after = null,
        array $options = []
    ): ProviderResponse {
        $query = [
            'limit' => max(1, min(100, $limit)),
        ];

        if ($after !== null && $after !== '') {
            $query['after'] = $after;
        }

        return $this->call(
            'GET',
            $options['endpoint']
            ?? $this->endpoint(
            'batches',
            '/v1/batches'
        ),
            ['query' => $query],
            $options,
            true
        );
    }

    public function cancel(
        string $batchId,
        array $options = []
    ): ProviderResponse {
        return $this->call(
            'POST',
            $this->batchPath($batchId) . '/cancel',
            [
                /*
                 * 强制生成 JSON 对象而不是空数组。
                 */
                'body' => '{}',
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
            ],
            [
                ...$options,
                'retry' => false,
            ]
        );
    }

    private function batchPath(string $batchId): string
    {
        if (trim($batchId) === '') {
            throw new \InvalidArgumentException(
                'batch ID is required'
            );
        }

        return $this->endpoint('batches', '/v1/batches')
            . '/'
            . self::encodePath($batchId);
    }
}
