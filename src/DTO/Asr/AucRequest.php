<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO\Asr;

use LayBot\Ai\Exception\ValidationException;

final class AucRequest
{
    /**
     * @param array<string,mixed> $requestOptions
     * @param array<string,mixed> $extraAudio
     */
    public function __construct(
        public readonly string $audioUrl,
        public readonly AsrAudioConfig $audio,
        public readonly string $resourceId =
        'volc.seedasr.auc',
        public readonly ?string $requestId = null,
        public readonly array $requestOptions = [],
        public readonly array $extraAudio = [],
        public readonly ?string $callback = null,
        public readonly ?string $callbackData = null,
    ) {
        if (trim($this->audioUrl) === '') {
            throw new ValidationException(
                'AUC audio URL is required'
            );
        }

        if (!filter_var($this->audioUrl, FILTER_VALIDATE_URL)) {
            throw new ValidationException(
                'AUC audio URL is invalid'
            );
        }

        if (trim($this->resourceId) === '') {
            throw new ValidationException(
                'AUC resource ID is required'
            );
        }
    }

    public static function fromArray(array $values): self
    {
        $audioValues = $values['audio'] ?? [];

        if (!is_array($audioValues)) {
            throw new ValidationException(
                'AUC audio must be an object'
            );
        }

        $audio = $audioValues['config'] ?? $audioValues;

        $audioConfig = $audio instanceof AsrAudioConfig
            ? $audio
            : AsrAudioConfig::fromArray(
                is_array($audio) ? $audio : []
            );

        $url = (string)(
            $audioValues['url']
            ?? $values['audio_url']
            ?? ''
        );

        $knownAudio = [
            'url',
            'config',
            'language',
            'format',
            'codec',
            'rate',
            'sample_rate',
            'bits',
            'channel',
            'channels',
        ];

        return new self(
            audioUrl: $url,
            audio: $audioConfig,
            resourceId: (string)(
                $values['resource_id']
                ?? 'volc.seedasr.auc'
            ),
            requestId: self::nullableString(
                $values['request_id'] ?? null
            ),
            requestOptions: is_array(
                $values['request'] ?? null
            )
                ? $values['request']
                : [],
            extraAudio: array_diff_key(
                $audioValues,
                array_flip($knownAudio)
            ),
            callback: self::nullableString(
                $values['callback'] ?? null
            ),
            callbackData: self::nullableString(
                $values['callback_data'] ?? null
            ),
        );
    }

    public function effectiveRequestId(): string
    {
        return $this->requestId ?? self::uuidV4();
    }

    public function toPayload(): array
    {
        $request = array_replace(
            [
                'model_name' => 'bigmodel',
            ],
            $this->normalizeRequestOptions(
                $this->requestOptions
            )
        );

        $audio = array_replace(
            $this->audio->toArray(),
            $this->extraAudio
        );

        $audio['url'] = $this->audioUrl;

        $payload = [
            'audio' => $audio,
            'request' => $request,
        ];

        if ($this->callback !== null) {
            $payload['callback'] = $this->callback;
        }

        if ($this->callbackData !== null) {
            $payload['callback_data'] =
                $this->callbackData;
        }

        return $payload;
    }

    private function normalizeRequestOptions(
        array $options
    ): array {
        if (
            isset($options['sensitive_words_filter'])
            && is_array(
                $options['sensitive_words_filter']
            )
        ) {
            $options['sensitive_words_filter'] =
                self::jsonString(
                    $options['sensitive_words_filter']
                );
        }

        if (is_array($options['corpus'] ?? null)) {
            $corpus = $options['corpus'];

            if (
                isset($corpus['context'])
                && is_array($corpus['context'])
            ) {
                $corpus['context'] = self::jsonString(
                    $corpus['context']
                );
            }

            $options['corpus'] = $corpus;
        }

        return $options;
    }

    private static function jsonString(
        mixed $value
    ): string {
        return json_encode(
            $value,
            JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
        );
    }

    private static function nullableString(
        mixed $value
    ): ?string {
        if ($value === null) {
            return null;
        }

        $value = trim((string)$value);

        return $value === '' ? null : $value;
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);

        $bytes[6] = chr(
            (ord($bytes[6]) & 0x0f) | 0x40
        );

        $bytes[8] = chr(
            (ord($bytes[8]) & 0x3f) | 0x80
        );

        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20)
        );
    }
}
