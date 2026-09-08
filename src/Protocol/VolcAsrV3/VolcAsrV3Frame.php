<?php
declare(strict_types=1);

namespace LayBot\Ai\Protocol\VolcAsrV3;

use LayBot\Ai\Enum\VolcAsrV3Compression;
use LayBot\Ai\Enum\VolcAsrV3MessageType;
use LayBot\Ai\Enum\VolcAsrV3Serialization;
use LayBot\Ai\Exception\ProtocolException;

final class VolcAsrV3Frame
{
    public function __construct(
        public readonly int $version,
        public readonly int $headerSizeBytes,
        public readonly VolcAsrV3MessageType $messageType,
        public readonly int $flags,
        public readonly VolcAsrV3Serialization $serialization,
        public readonly VolcAsrV3Compression $compression,
        public readonly ?int $sequence,
        public readonly ?int $event,
        public readonly bool $lastPackage,
        public readonly string $payload,
        public readonly int $payloadSize,
        public readonly int $code = 0,
    ) {
    }

    public function jsonPayload(): array
    {
        if (
            $this->serialization
            !== VolcAsrV3Serialization::JSON
        ) {
            throw new ProtocolException(
                'ASR frame payload is not JSON'
            );
        }

        if ($this->payload === '') {
            return [];
        }

        try {
            $value = json_decode(
                $this->payload,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $error) {
            throw new ProtocolException(
                'invalid ASR JSON payload: '
                . $error->getMessage(),
                previous: $error
            );
        }

        if (!is_array($value)) {
            throw new ProtocolException(
                'ASR JSON payload must be an object'
            );
        }

        return $value;
    }
}
