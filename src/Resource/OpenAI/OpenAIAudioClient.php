<?php
declare(strict_types=1);

namespace LayBot\Ai\Resource\OpenAI;

use LayBot\Ai\DTO\ProviderResponse;
use LayBot\Ai\Resource\AbstractResourceClient;
use LayBot\Ai\Support\ExceptionMapper;
use LayBot\Request\DTO\Response;

final class OpenAIAudioClient extends AbstractResourceClient
{
    /**
     * 文本转语音，音频直接返回内存。
     *
     * 大音频优先使用 speechToFile()。
     */
    public function speech(
        array $request,
        array $options = []
    ): Response {
        if (
            !isset($request['model'])
            || !isset($request['voice'])
            || !isset($request['input'])
        ) {
            throw new \InvalidArgumentException(
                'audio model, voice and input are required'
            );
        }

        return $this->callRaw(
            'POST',
            $options['endpoint']
            ?? '/v1/audio/speech',
            ['json' => $request],
            [
                ...$options,
                'retry' => false,
                'max_response_bytes' => (int)(
                    $options['max_response_bytes']
                    ?? 67_108_864
                ),
            ]
        );
    }

    public function speechToFile(
        array $request,
        string $saveTo,
        array $options = []
    ): string {
        if (
            !isset($request['model'])
            || !isset($request['voice'])
            || !isset($request['input'])
        ) {
            throw new \InvalidArgumentException(
                'audio model, voice and input are required'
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

        [$http, $httpOptions, $effective] =
            $this->runtime->prepare([
                ...$options,
                'retry' => false,
            ]);

        $temporary = $saveTo . '.part';
        @unlink($temporary);

        try {
            $http->request(
                'POST',
                $options['endpoint'] ?? '/v1/audio/speech',
                array_merge(
                    $httpOptions,
                    [
                        'json' => $request,
                        'sink' => $temporary,
                        'max_response_bytes' => (int)(
                            $options['max_bytes']
                            ?? 536_870_912
                        ),
                    ]
                )
            );

            if (!rename($temporary, $saveTo)) {
                throw new \RuntimeException(
                    'unable to move generated audio file'
                );
            }

            return realpath($saveTo) ?: $saveTo;
        } catch (\Throwable $error) {
            @unlink($temporary);

            throw ExceptionMapper::provider(
                $effective->name,
                $error
            );
        }
    }


    public function transcribe(
        string $file,
        array $request,
        array $options = []
    ): ProviderResponse {
        return $this->multipartAudio(
            '/v1/audio/transcriptions',
            $file,
            $request,
            $options
        );
    }

    public function translate(
        string $file,
        array $request,
        array $options = []
    ): ProviderResponse {
        return $this->multipartAudio(
            '/v1/audio/translations',
            $file,
            $request,
            $options
        );
    }

    private function multipartAudio(
        string $defaultEndpoint,
        string $file,
        array $request,
        array $options
    ): ProviderResponse {
        if (
            !is_file($file)
            || !is_readable($file)
        ) {
            throw new \InvalidArgumentException(
                "audio file is not readable: {$file}"
            );
        }

        if (!isset($request['model'])) {
            throw new \InvalidArgumentException(
                'audio transcription model is required'
            );
        }

        $stream = fopen($file, 'rb');

        if ($stream === false) {
            throw new \RuntimeException(
                "unable to open audio file: {$file}"
            );
        }

        $multipart = [[
            'name' => 'file',
            'contents' => $stream,
            'filename' => basename($file),
        ]];

        foreach ($request as $name => $value) {
            $multipart[] = [
                'name' => (string)$name,
                'contents' => is_scalar($value)
                || $value === null
                    ? (string)$value
                    : json_encode(
                        $value,
                        JSON_THROW_ON_ERROR
                        | JSON_UNESCAPED_UNICODE
                        | JSON_UNESCAPED_SLASHES
                    ),
            ];
        }

        try {
            return $this->call(
                'POST',
                $options['endpoint']
                ?? $defaultEndpoint,
                ['multipart' => $multipart],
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
}
