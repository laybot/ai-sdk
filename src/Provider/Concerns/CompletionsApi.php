<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\Concerns;

use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\DTO\ChatResult;
use LayBot\Ai\DTO\ChatStreamResult;
use LayBot\Ai\Support\ChatCallbackDispatcher;
use LayBot\Ai\Support\ChatRequestMode;
use LayBot\Request\Contract\AsyncHandleInterface;

trait CompletionsApi
{
    public function completions(
        array|ChatRequest $request,
        array $callbacks = [],
        array $options = []
    ): ChatResult|ChatStreamResult {
        $dispatcher = new ChatCallbackDispatcher(
            $callbacks
        );

        if (!ChatRequestMode::streamRequested($request)) {
            try {
                $result = $this->create(
                    $request,
                    $options
                );
            } catch (\Throwable $error) {
                $dispatcher->error($error);
                throw $error;
            }

            $dispatcher->complete($result);

            return $result;
        }

        try {
            $result = $this->createStreamed(
                request: $request,
                onEvent: $dispatcher->onEvent(...),
                options: $options
            );
        } catch (\Throwable $error) {
            $dispatcher->error($error);
            throw $error;
        }

        $dispatcher->complete($result);

        return $result;
    }

    public function completionsAsync(
        array|ChatRequest $request,
        array $callbacks = [],
        array $options = []
    ): AsyncHandleInterface {
        $dispatcher = new ChatCallbackDispatcher(
            $callbacks
        );

        if (!ChatRequestMode::streamRequested($request)) {
            return $this->createAsync(
                request: $request,
                onComplete: $dispatcher->complete(...),
                onError: $dispatcher->error(...),
                options: $options
            );
        }

        return $this->createStreamedAsync(
            request: $request,
            onEvent: $dispatcher->onEvent(...),
            onComplete: $dispatcher->complete(...),
            onError: $dispatcher->error(...),
            options: $options
        );
    }

    public function stream(
        array|ChatRequest $request,
        callable $onEvent,
        array $options = []
    ): ChatStreamResult {
        return $this->createStreamed(
            $request,
            $onEvent,
            $options
        );
    }

    public function streamAsync(
        array|ChatRequest $request,
        callable $onEvent,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface {
        return $this->createStreamedAsync(
            $request,
            $onEvent,
            $onComplete,
            $onError,
            $options
        );
    }
}
