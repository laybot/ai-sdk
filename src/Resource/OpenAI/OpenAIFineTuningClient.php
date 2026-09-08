<?php
declare(strict_types=1);

namespace LayBot\Ai\Resource\OpenAI;

use LayBot\Ai\DTO\ProviderResponse;
use LayBot\Ai\Resource\AbstractResourceClient;

final class OpenAIFineTuningClient extends
    AbstractResourceClient
{
    public function create(
        array $request,
        array $options = []
    ): ProviderResponse {
        if (
            !isset($request['model'])
            || !isset($request['training_file'])
        ) {
            throw new \InvalidArgumentException(
                'fine-tuning model and training_file are required'
            );
        }

        return $this->call(
            'POST',
            $options['endpoint']
            ?? $this->endpoint(
            'fine_tuning',
            '/v1/fine_tuning/jobs'
        ),
            ['json' => $request],
            [
                ...$options,
                'retry' => false,
            ]
        );
    }

    public function retrieve(
        string $jobId,
        array $options = []
    ): ProviderResponse {
        return $this->call(
            'GET',
            $this->jobPath($jobId),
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
            'fine_tuning',
            '/v1/fine_tuning/jobs'
        ),
            ['query' => $query],
            $options,
            true
        );
    }

    public function cancel(
        string $jobId,
        array $options = []
    ): ProviderResponse {
        return $this->call(
            'POST',
            $this->jobPath($jobId) . '/cancel',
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

    private function jobPath(string $jobId): string
    {
        if (trim($jobId) === '') {
            throw new \InvalidArgumentException(
                'fine-tuning job ID is required'
            );
        }

        return $this->endpoint(
                'fine_tuning',
                '/v1/fine_tuning/jobs'
            )
            . '/'
            . self::encodePath($jobId);
    }
}
