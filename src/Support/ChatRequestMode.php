<?php
declare(strict_types=1);

namespace LayBot\Ai\Support;

use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\Exception\ValidationException;

final class ChatRequestMode
{
    public static function streamRequested(
        array|ChatRequest $request
    ): bool {
        $value = self::streamValue($request);

        return $value ?? false;
    }

    public static function assertNonStreaming(
        array|ChatRequest $request,
        string $method = 'create'
    ): void {
        if (self::streamValue($request) !== true) {
            return;
        }

        throw new ValidationException(sprintf(
            '%s() does not accept stream=true; '
            . 'use completions(), createStreamed() or stream()',
            $method
        ));
    }

    public static function assertStreaming(
        array|ChatRequest $request,
        string $method = 'createStreamed'
    ): void {
        if (self::streamValue($request) !== false) {
            return;
        }

        throw new ValidationException(sprintf(
            '%s() does not accept stream=false; '
            . 'use completions() or create()',
            $method
        ));
    }

    private static function streamValue(
        array|ChatRequest $request
    ): ?bool {
        if ($request instanceof ChatRequest) {
            if (!array_key_exists(
                'stream',
                $request->parameters
            )) {
                return null;
            }

            $value = $request->parameters['stream'];
        } else {
            if (!array_key_exists('stream', $request)) {
                return null;
            }

            $value = $request['stream'];
        }

        if (!is_bool($value)) {
            throw new ValidationException(
                'chat stream must be a boolean'
            );
        }

        return $value;
    }

    private function __construct()
    {
    }
}
