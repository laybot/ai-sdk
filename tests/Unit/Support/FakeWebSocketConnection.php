<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Unit\Support;

use LayBot\Request\Contract\WebSocketConnectionInterface;
use LayBot\Request\Enum\WebSocketState;

final class FakeWebSocketConnection implements
    WebSocketConnectionInterface
{
    /**
     * @var list<string>
     */
    public array $binaryFrames = [];

    /**
     * @var list<string>
     */
    public array $textFrames = [];

    private WebSocketState $state =
        WebSocketState::OPEN;

    public function sendText(string $payload): bool
    {
        if (!$this->isOpen()) {
            return false;
        }

        $this->textFrames[] = $payload;

        return true;
    }

    public function sendBinary(string $payload): bool
    {
        if (!$this->isOpen()) {
            return false;
        }

        $this->binaryFrames[] = $payload;

        return true;
    }

    public function ping(string $payload = ''): bool
    {
        return $this->isOpen();
    }

    public function close(
        int $code = 1000,
        string $reason = ''
    ): void {
        $this->state = WebSocketState::CLOSED;
    }

    public function cancel(
        ?string $reason = null
    ): void {
        $this->state = WebSocketState::CLOSED;
    }

    public function state(): WebSocketState
    {
        return $this->state;
    }

    public function isOpen(): bool
    {
        return $this->state === WebSocketState::OPEN;
    }

    public function bufferedBytes(): int
    {
        return 0;
    }
}
