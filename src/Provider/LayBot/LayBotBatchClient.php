<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\LayBot;

use LayBot\Ai\DTO\ProviderResponse;
use LayBot\Ai\Resource\AbstractResourceClient;
use LayBot\Ai\Resource\OpenAI\OpenAIFilesClient;

final class LayBotBatchClient extends AbstractResourceClient
{
    public function uploadJsonl(
        string $file,
        array $options = []
    ): ProviderResponse {
        return (new OpenAIFilesClient($this->config))
            ->upload($file, 'batch', $options);
    }

    public function create(
        string $inputFileId,
        string $targetEndpoint =
        '/v1/chat/completions',
        string $completionWindow = '24h',
        array $metadata = [],
        array $options = []
    ): ProviderResponse {
        if (trim($inputFileId) === '') {
            throw new \InvalidArgumentException(
                'input file ID is required'
            );
        }

        return $this->call(
            'POST',
            $options['endpoint']
            ?? $this->endpoint('chat', '/v1/chat'),
            [
                'json' => [
                    'capability' => 'batch',
                    'input_file_id' => $inputFileId,
                    'target_endpoint' =>
                        $targetEndpoint,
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
            '/v1/batch/' . self::encodePath($batchId),
            [],
            $options,
            true
        );
    }

    public function list(
        int $limit = 20,
        array $options = []
    ): ProviderResponse {
        return $this->call(
            'GET',
            '/v1/batch',
            [
                'query' => [
                    'limit' => max(1, min(100, $limit)),
                ],
            ],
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
            '/v1/batch/'
            . self::encodePath($batchId)
            . '/cancel',
            [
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
}
