<?php
declare(strict_types=1);

namespace LayBot\Ai\Support;

use LayBot\Ai\DTO\ChatResult;
use LayBot\Ai\DTO\ChatStreamResult;
use LayBot\Ai\DTO\StreamEvent;
use LayBot\Ai\Enum\StreamEventType;
use LayBot\Ai\Exception\ValidationException;

final class ChatCallbackDispatcher
{
    /**
     * @var array<string,\Closure>
     */
    private array $callbacks = [];

    /**
     * @param array<string,callable> $callbacks
     */
    public function __construct(array $callbacks = [])
    {
        $allowed = [
            'on_event',
            'on_start',
            'on_text_delta',
            'on_reasoning_delta',
            'on_encrypted_reasoning',
            'on_tool_call_delta',
            'on_usage',
            'on_finish',
            'on_complete',
            'on_error',
        ];

        foreach ($callbacks as $name => $callback) {
            if (!in_array($name, $allowed, true)) {
                throw new ValidationException(
                    "unsupported Chat callback: {$name}"
                );
            }

            if (!is_callable($callback)) {
                throw new ValidationException(
                    "Chat callback {$name} is not callable"
                );
            }

            $this->callbacks[$name] =
                \Closure::fromCallable($callback);
        }
    }

    public function onEvent(StreamEvent $event): void
    {
        $this->invoke('on_event', $event);

        switch ($event->type) {
            case StreamEventType::START:
                $this->invoke('on_start', $event);
                break;

            case StreamEventType::TEXT_DELTA:
                $this->invoke(
                    'on_text_delta',
                    $event->textDelta
                );
                break;

            case StreamEventType::REASONING_DELTA:
                $this->invoke(
                    'on_reasoning_delta',
                    $event->textDelta
                );
                break;

            case StreamEventType::ENCRYPTED_REASONING:
                $this->invoke(
                    'on_encrypted_reasoning',
                    $event->rawMetadata
                );
                break;

            case StreamEventType::TOOL_CALL_DELTA:
                $this->invoke(
                    'on_tool_call_delta',
                    $event->rawMetadata
                );
                break;

            case StreamEventType::USAGE:
                if ($event->usage !== null) {
                    $this->invoke(
                        'on_usage',
                        $event->usage
                    );
                }
                break;

            case StreamEventType::FINISH:
                $this->invoke(
                    'on_finish',
                    $event->finishReason
                );
                break;

            case StreamEventType::ERROR:
                /*
                 * ERROR StreamEvent 仍会交给 on_event。
                 *
                 * on_error 由最终异步/同步错误边界调用，
                 * 防止同一个错误被通知两次。
                 */
                break;
        }
    }

    public function complete(
        ChatResult|ChatStreamResult $result
    ): void {
        $this->invoke('on_complete', $result);
    }

    public function error(\Throwable $error): void
    {
        $this->invoke('on_error', $error);
    }

    private function invoke(
        string $name,
        mixed $value
    ): void {
        $callback = $this->callbacks[$name] ?? null;

        if ($callback !== null) {
            $callback($value);
        }
    }
}
