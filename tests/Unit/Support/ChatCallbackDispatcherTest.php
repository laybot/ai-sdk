<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Support;

use LayBot\Ai\DTO\StreamEvent;
use LayBot\Ai\Enum\StreamEventType;
use LayBot\Ai\Support\ChatCallbackDispatcher;
use PHPUnit\Framework\TestCase;

final class ChatCallbackDispatcherTest extends TestCase
{
    public function testDispatchesTextWithoutEnumForCaller(): void
    {
        $received = '';

        $dispatcher = new ChatCallbackDispatcher([
            'on_text_delta' => static function (
                string $text
            ) use (&$received): void {
                $received .= $text;
            },
        ]);

        $dispatcher->onEvent(new StreamEvent(
            type: StreamEventType::TEXT_DELTA,
            sequence: 1,
            provider: 'openai',
            textDelta: '你好',
        ));

        self::assertSame('你好', $received);
    }

    public function testAlsoDispatchesAdvancedEvent(): void
    {
        $eventReceived = null;

        $dispatcher = new ChatCallbackDispatcher([
            'on_event' => static function (
                StreamEvent $event
            ) use (&$eventReceived): void {
                $eventReceived = $event;
            },
        ]);

        $event = new StreamEvent(
            type: StreamEventType::START,
            sequence: 1,
            provider: 'openai',
        );

        $dispatcher->onEvent($event);

        self::assertSame($event, $eventReceived);
    }
}
