<?php
declare(strict_types=1);

namespace LayBot\Ai\Tests\Support;

use LayBot\Request\Contract\ClientInterface;
use LayBot\Request\Contract\WebSocketConnectionInterface;
use LayBot\Request\Contract\WebSocketListenerInterface;
use LayBot\Request\DTO\JsonLine;
use LayBot\Request\DTO\Response;
use LayBot\Request\DTO\ResponseHead;
use LayBot\Request\DTO\SseEvent;
use LayBot\Request\DTO\StreamResult;
use LayBot\Request\DTO\WebSocketRequest;
use LayBot\Request\Enum\StreamTermination;
use LayBot\Request\Stream\AsyncRequestHandle;

final class FakeRequestClient implements ClientInterface
{
    /**
     * @var list<array{
     *     method:string,
     *     path:string,
     *     options:array
     * }>
     */
    public array $requests = [];

    /** @var list<SseEvent> */
    public array $sseEvents = [];

    /** @var list<JsonLine> */
    public array $jsonLines = [];

    /** @var list<string> */
    public array $rawChunks = [];

    public ?Response $response = null;

    public ?\Throwable $error = null;

    public StreamTermination $streamTermination =
        StreamTermination::DONE_TOKEN;

    public function request(
        string $method,
        string $path,
        array $options = []
    ): Response {
        $this->record($method, $path, $options);

        if ($this->error !== null) {
            throw $this->error;
        }

        return $this->response ?? new Response(
            status: 200,
            headers: [],
            body: '{}',
            url: 'https://fake.local' . $path,
            durationMs: 1.0,
        );
    }

    public function requestAsync(
        string $method,
        string $path,
        array $options,
        callable $onComplete,
        callable $onError
    ): AsyncRequestHandle {
        $handle = new AsyncRequestHandle();
        $handle->markRunning();

        try {
            $response = $this->request(
                $method,
                $path,
                $options
            );

            $onComplete($response);
            $handle->markCompleted();
        } catch (\Throwable $error) {
            $handle->markFailed();

            try {
                $onError($error);
            } catch (\Throwable) {
            }
        }

        return $handle;
    }

    public function streamRaw(
        string $method,
        string $path,
        array $options,
        callable $onChunk
    ): StreamResult {
        $this->record($method, $path, $options);

        if ($this->error !== null) {
            throw $this->error;
        }

        $bytes = 0;

        foreach ($this->rawChunks as $chunk) {
            $bytes += strlen($chunk);

            if ($onChunk($chunk) === false) {
                return $this->streamResult(
                    $path,
                    $bytes,
                    StreamTermination::CALLBACK_STOP
                );
            }
        }

        return $this->streamResult(
            $path,
            $bytes,
            $this->streamTermination
        );
    }

    public function streamRawAsync(
        string $method,
        string $path,
        array $options,
        callable $onOpen,
        callable $onChunk,
        callable $onComplete,
        callable $onError
    ): AsyncRequestHandle {
        $handle = new AsyncRequestHandle();
        $handle->markRunning();

        try {
            $onOpen($this->head($path));

            $result = $this->streamRaw(
                $method,
                $path,
                $options,
                $onChunk
            );

            $onComplete($result);
            $handle->markCompleted();
        } catch (\Throwable $error) {
            $handle->markFailed();

            try {
                $onError($error);
            } catch (\Throwable) {
            }
        }

        return $handle;
    }

    public function streamSse(
        string $method,
        string $path,
        array $options,
        callable $onEvent,
        ?string $doneToken = null
    ): StreamResult {
        $this->record($method, $path, $options);

        if ($this->error !== null) {
            throw $this->error;
        }

        foreach ($this->sseEvents as $event) {
            $onEvent($event);
        }

        return $this->streamResult(
            $path,
            array_sum(array_map(
                static fn (SseEvent $event): int =>
                strlen($event->data),
                $this->sseEvents
            )),
            $this->streamTermination
        );
    }

    public function streamSseAsync(
        string $method,
        string $path,
        array $options,
        callable $onOpen,
        callable $onEvent,
        callable $onComplete,
        callable $onError,
        ?string $doneToken = null
    ): AsyncRequestHandle {
        $handle = new AsyncRequestHandle();
        $handle->markRunning();

        try {
            $onOpen($this->head($path));

            $result = $this->streamSse(
                $method,
                $path,
                $options,
                $onEvent,
                $doneToken
            );

            $onComplete($result);
            $handle->markCompleted();
        } catch (\Throwable $error) {
            $handle->markFailed();

            try {
                $onError($error);
            } catch (\Throwable) {
            }
        }

        return $handle;
    }

    public function streamJsonLines(
        string $method,
        string $path,
        array $options,
        callable $onLine
    ): StreamResult {
        $this->record($method, $path, $options);

        if ($this->error !== null) {
            throw $this->error;
        }

        foreach ($this->jsonLines as $line) {
            $onLine($line);
        }

        return $this->streamResult(
            $path,
            0,
            StreamTermination::MESSAGE_COMPLETE
        );
    }

    public function streamJsonLinesAsync(
        string $method,
        string $path,
        array $options,
        callable $onOpen,
        callable $onLine,
        callable $onComplete,
        callable $onError
    ): AsyncRequestHandle {
        $handle = new AsyncRequestHandle();
        $handle->markRunning();

        try {
            $onOpen($this->head($path));

            $result = $this->streamJsonLines(
                $method,
                $path,
                $options,
                $onLine
            );

            $onComplete($result);
            $handle->markCompleted();
        } catch (\Throwable $error) {
            $handle->markFailed();

            try {
                $onError($error);
            } catch (\Throwable) {
            }
        }

        return $handle;
    }

    public function connectWebSocketAsync(
        WebSocketRequest $request,
        WebSocketListenerInterface $listener
    ): WebSocketConnectionInterface {
        throw new \LogicException(
            'FakeRequestClient WebSocket fixture is not configured'
        );
    }

    private function record(
        string $method,
        string $path,
        array $options
    ): void {
        $this->requests[] = [
            'method' => strtoupper($method),
            'path' => $path,
            'options' => $options,
        ];
    }

    private function head(string $path): ResponseHead
    {
        return new ResponseHead(
            status: 200,
            headers: [],
            url: 'https://fake.local' . $path
        );
    }

    private function streamResult(
        string $path,
        int $bytes,
        StreamTermination $termination
    ): StreamResult {
        return new StreamResult(
            status: 200,
            headers: [],
            url: 'https://fake.local' . $path,
            termination: $termination,
            bytesReceived: $bytes,
            durationMs: 1.0,
        );
    }
}
