<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO;

use LayBot\Ai\Enum\CapabilitySupport;
use LayBot\Ai\Exception\UnsupportedCapabilityException;

final class ModelCapabilities
{
    /**
     * @param list<string> $supportedImageMimeTypes
     * @param list<string> $supportedFileMimeTypes
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $model,
        public readonly CapabilitySupport $supportsText,
        public readonly CapabilitySupport $supportsStream,
        public readonly CapabilitySupport $supportsVision,
        public readonly CapabilitySupport $supportsImageUrl,
        public readonly CapabilitySupport $supportsImageBase64,
        public readonly CapabilitySupport $supportsFile,
        public readonly CapabilitySupport $supportsFileUpload,
        public readonly CapabilitySupport $supportsUsageInStream,
        public readonly CapabilitySupport $supportsSystemMessage,
        public readonly CapabilitySupport $supportsJsonOutput,
        public readonly CapabilitySupport $supportsTools,
        public readonly CapabilitySupport $supportsReasoning,
        public readonly ?int $maxContextTokens = null,
        public readonly ?int $maxOutputTokens = null,
        public readonly ?int $maxImageCount = null,
        public readonly ?int $maxImageBytes = null,
        public readonly array $supportedImageMimeTypes = [],
        public readonly array $supportedFileMimeTypes = [],
    ) {
    }

    public static function unknown(
        string $provider,
        string $model
    ): self {
        return new self(
            provider: $provider,
            model: $model,
            supportsText: CapabilitySupport::UNKNOWN,
            supportsStream: CapabilitySupport::UNKNOWN,
            supportsVision: CapabilitySupport::UNKNOWN,
            supportsImageUrl: CapabilitySupport::UNKNOWN,
            supportsImageBase64: CapabilitySupport::UNKNOWN,
            supportsFile: CapabilitySupport::UNKNOWN,
            supportsFileUpload: CapabilitySupport::UNKNOWN,
            supportsUsageInStream: CapabilitySupport::UNKNOWN,
            supportsSystemMessage: CapabilitySupport::UNKNOWN,
            supportsJsonOutput: CapabilitySupport::UNKNOWN,
            supportsTools: CapabilitySupport::UNKNOWN,
            supportsReasoning: CapabilitySupport::UNKNOWN,
        );
    }

    /**
     * UNKNOWN 默认不阻断新模型。
     */
    public function require(
        CapabilitySupport $support,
        string $capability,
        bool $strictUnknown = false
    ): void {
        if ($support === CapabilitySupport::YES) {
            return;
        }

        if (
            $support === CapabilitySupport::UNKNOWN
            && !$strictUnknown
        ) {
            return;
        }

        $state = $support === CapabilitySupport::NO
            ? 'is not supported'
            : 'has not been registered';

        throw new UnsupportedCapabilityException(sprintf(
            'model "%s" of provider "%s": capability "%s" %s',
            $this->model,
            $this->provider,
            $capability,
            $state
        ));
    }

    public function withOverrides(array $values): self
    {
        return new self(
            provider: $this->provider,
            model: $this->model,
            supportsText: self::support(
                $values['supports_text'] ?? null,
                $this->supportsText
            ),
            supportsStream: self::support(
                $values['supports_stream'] ?? null,
                $this->supportsStream
            ),
            supportsVision: self::support(
                $values['supports_vision'] ?? null,
                $this->supportsVision
            ),
            supportsImageUrl: self::support(
                $values['supports_image_url'] ?? null,
                $this->supportsImageUrl
            ),
            supportsImageBase64: self::support(
                $values['supports_image_base64'] ?? null,
                $this->supportsImageBase64
            ),
            supportsFile: self::support(
                $values['supports_file'] ?? null,
                $this->supportsFile
            ),
            supportsFileUpload: self::support(
                $values['supports_file_upload'] ?? null,
                $this->supportsFileUpload
            ),
            supportsUsageInStream: self::support(
                $values['supports_usage_in_stream'] ?? null,
                $this->supportsUsageInStream
            ),
            supportsSystemMessage: self::support(
                $values['supports_system_message'] ?? null,
                $this->supportsSystemMessage
            ),
            supportsJsonOutput: self::support(
                $values['supports_json_output'] ?? null,
                $this->supportsJsonOutput
            ),
            supportsTools: self::support(
                $values['supports_tools'] ?? null,
                $this->supportsTools
            ),
            supportsReasoning: self::support(
                $values['supports_reasoning'] ?? null,
                $this->supportsReasoning
            ),
            maxContextTokens: self::nullableInt(
                $values,
                'max_context_tokens',
                $this->maxContextTokens
            ),
            maxOutputTokens: self::nullableInt(
                $values,
                'max_output_tokens',
                $this->maxOutputTokens
            ),
            maxImageCount: self::nullableInt(
                $values,
                'max_image_count',
                $this->maxImageCount
            ),
            maxImageBytes: self::nullableInt(
                $values,
                'max_image_bytes',
                $this->maxImageBytes
            ),
            supportedImageMimeTypes: isset(
                $values['supported_image_mime_types']
            )
                ? array_values(array_map(
                    'strval',
                    (array)$values[
                    'supported_image_mime_types'
                    ]
                ))
                : $this->supportedImageMimeTypes,
            supportedFileMimeTypes: isset(
                $values['supported_file_mime_types']
            )
                ? array_values(array_map(
                    'strval',
                    (array)$values[
                    'supported_file_mime_types'
                    ]
                ))
                : $this->supportedFileMimeTypes,
        );
    }

    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'model' => $this->model,
            'supports_text' => $this->supportsText->value,
            'supports_stream' => $this->supportsStream->value,
            'supports_vision' => $this->supportsVision->value,
            'supports_image_url' =>
                $this->supportsImageUrl->value,
            'supports_image_base64' =>
                $this->supportsImageBase64->value,
            'supports_file' => $this->supportsFile->value,
            'supports_file_upload' =>
                $this->supportsFileUpload->value,
            'supports_usage_in_stream' =>
                $this->supportsUsageInStream->value,
            'supports_system_message' =>
                $this->supportsSystemMessage->value,
            'supports_json_output' =>
                $this->supportsJsonOutput->value,
            'supports_tools' => $this->supportsTools->value,
            'supports_reasoning' =>
                $this->supportsReasoning->value,
            'max_context_tokens' => $this->maxContextTokens,
            'max_output_tokens' => $this->maxOutputTokens,
            'max_image_count' => $this->maxImageCount,
            'max_image_bytes' => $this->maxImageBytes,
            'supported_image_mime_types' =>
                $this->supportedImageMimeTypes,
            'supported_file_mime_types' =>
                $this->supportedFileMimeTypes,
        ];
    }

    private static function support(
        mixed $value,
        CapabilitySupport $default
    ): CapabilitySupport {
        if ($value === null) {
            return $default;
        }

        if ($value instanceof CapabilitySupport) {
            return $value;
        }

        if (is_bool($value)) {
            return $value
                ? CapabilitySupport::YES
                : CapabilitySupport::NO;
        }

        return match (strtolower(trim((string)$value))) {
            '1', 'true', 'yes', 'supported' =>
            CapabilitySupport::YES,

            '0', 'false', 'no', 'unsupported' =>
            CapabilitySupport::NO,

            'unknown', '' =>
            CapabilitySupport::UNKNOWN,

            default => throw new \InvalidArgumentException(
                "invalid capability support value: {$value}"
            ),
        };
    }

    private static function nullableInt(
        array $values,
        string $key,
        ?int $default
    ): ?int {
        if (!array_key_exists($key, $values)) {
            return $default;
        }

        return $values[$key] === null
            ? null
            : (int)$values[$key];
    }
}
