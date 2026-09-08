<?php
declare(strict_types=1);

namespace LayBot\Ai\Resource\OpenAI;

use LayBot\Ai\DTO\ProviderResponse;
use LayBot\Ai\Resource\AbstractResourceClient;
use LayBot\Ai\Support\ExceptionMapper;

final class OpenAIFilesClient extends AbstractResourceClient
{
    public function upload(
        string $file,
        string $purpose,
        array $options = []
    ): ProviderResponse {
        if (
            !is_file($file)
            || !is_readable($file)
        ) {
            throw new \InvalidArgumentException(
                "file is not readable: {$file}"
            );
        }

        if (trim($purpose) === '') {
            throw new \InvalidArgumentException(
                'file purpose is required'
            );
        }

        $stream = fopen($file, 'rb');

        if ($stream === false) {
            throw new \RuntimeException(
                "unable to open file: {$file}"
            );
        }

        try {
            return $this->call(
                'POST',
                $options['endpoint']
                ?? $this->endpoint('files', '/v1/files'),
                [
                    'multipart' => [
                        [
                            'name' => 'purpose',
                            'contents' => $purpose,
                        ],
                        [
                            'name' => 'file',
                            'contents' => $stream,
                            'filename' => basename($file),
                        ],
                    ],
                ],
                [
                    ...$options,
                    'retry' => false,
                ]
            );
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function retrieve(
        string $fileId,
        array $options = []
    ): ProviderResponse {
        return $this->call(
            'GET',
            $this->filePath($fileId),
            [],
            $options,
            true
        );
    }

    public function list(
        ?string $purpose = null,
        ?string $after = null,
        int $limit = 20,
        array $options = []
    ): ProviderResponse {
        $query = [
            'limit' => max(1, min(10_000, $limit)),
        ];

        if ($purpose !== null && $purpose !== '') {
            $query['purpose'] = $purpose;
        }

        if ($after !== null && $after !== '') {
            $query['after'] = $after;
        }

        return $this->call(
            'GET',
            $options['endpoint']
            ?? $this->endpoint('files', '/v1/files'),
            ['query' => $query],
            $options,
            true
        );
    }

    public function delete(
        string $fileId,
        array $options = []
    ): ProviderResponse {
        return $this->call(
            'DELETE',
            $this->filePath($fileId),
            [],
            [
                ...$options,
                'retry' => false,
            ]
        );
    }

    public function downloadTo(
        string $fileId,
        string $saveTo,
        array $options = []
    ): string {
        if (trim($saveTo) === '') {
            throw new \InvalidArgumentException(
                'download destination is required'
            );
        }

        $directory = dirname($saveTo);

        if (
            $directory !== '.'
            && !is_dir($directory)
            && !mkdir($directory, 0775, true)
            && !is_dir($directory)
        ) {
            throw new \RuntimeException(
                "unable to create directory: {$directory}"
            );
        }

        $maxBytes = (int)(
            $options['max_bytes']
            ?? 536_870_912
        );

        if ($maxBytes < 1) {
            throw new \InvalidArgumentException(
                'max_bytes must be greater than zero'
            );
        }

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare([
                ...$options,
                'retry' => false,
            ]);

        $temporary = $saveTo . '.part';

        if (is_file($temporary) || is_link($temporary)) {
            @unlink($temporary);
        }

        try {
            $http->request(
                'GET',
                $this->filePath($fileId) . '/content',
                array_merge(
                    $httpOptions,
                    [
                        'sink' => $temporary,
                        'max_response_bytes' => $maxBytes,
                    ]
                )
            );

            if (!rename($temporary, $saveTo)) {
                throw new \RuntimeException(
                    'unable to atomically move downloaded file'
                );
            }

            return realpath($saveTo) ?: $saveTo;
        } catch (\Throwable $error) {
            if (is_file($temporary) || is_link($temporary)) {
                @unlink($temporary);
            }

            throw ExceptionMapper::provider(
                $effective->name,
                $error
            );
        }
    }


    private function filePath(string $fileId): string
    {
        if (trim($fileId) === '') {
            throw new \InvalidArgumentException(
                'file ID is required'
            );
        }

        return $this->endpoint('files', '/v1/files')
            . '/'
            . self::encodePath($fileId);
    }
}
