<?php
declare(strict_types=1);

namespace LayBot\Ai\Protocol\VolcTtsV3;

use LayBot\Ai\Enum\VolcV3Compression;
use LayBot\Ai\Enum\VolcV3MessageType;
use LayBot\Ai\Enum\VolcV3Serialization;
use LayBot\Ai\Exception\ProtocolException;

final class VolcV3Frame
{
    public function __construct(
        public readonly int $version,
        public readonly int $headerSizeBytes,
        public readonly VolcV3MessageType $messageType,
        public readonly int $flags,
        public readonly VolcV3Serialization $serialization,
        public readonly VolcV3Compression $compression,
        public readonly ?int $sequence,
        public readonly ?int $event,
        public readonly ?string $sessionId,
        public readonly string $payload,
        public readonly ?int $errorCode = null,

        /**
         * ConnectionStarted、ConnectionFailed、
         * ConnectionFinished 携带的供应商连接 ID。
         */
        public readonly ?string $connectionId = null,
    ) {
    }

    public function hasEvent(): bool
    {
        return $this->event !== null;
    }

    public function isLast(): bool
    {
        return ($this->flags & 0x02) !== 0;
    }

    /**
     * @return array<string,mixed>
     */
    public function jsonPayload(): array
    {
        if ($this->serialization !== VolcV3Serialization::JSON) {
            throw new ProtocolException(
                'Volc V3 payload is not JSON'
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
                'invalid Volc V3 JSON payload: '
                . $error->getMessage(),
                previous: $error
            );
        }

        if (!is_array($value)) {
            throw new ProtocolException(
                'Volc V3 JSON payload must be an object'
            );
        }

        return $value;
    }
}
