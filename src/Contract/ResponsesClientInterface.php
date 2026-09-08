<?php
declare(strict_types=1);

namespace LayBot\Ai\Contract;

use LayBot\Ai\DTO\ResponsesResult;
use LayBot\Ai\DTO\ResponsesStreamResult;
use LayBot\Ai\DTO\StreamEvent;
use LayBot\Request\Contract\AsyncHandleInterface;

interface ResponsesClientInterface
{
    /**
     * @param array<string,mixed> $request
     * @param array<string,mixed> $options
     */
    public function create(
        array $request,
        array $options = []
    ): ResponsesResult;

    /**
     * 同步阻塞式流。
     *
     * @param array<string,mixed> $request
     * @param callable(StreamEvent):void $onEvent
     * @param array<string,mixed> $options
     */
    public function stream(
        array $request,
        callable $onEvent,
        array $options = []
    ): ResponsesStreamResult;

    /**
     * Webman/Workerman 事件循环异步流。
     *
     * @param array<string,mixed> $request
     * @param callable(StreamEvent):void $onEvent
     * @param callable(ResponsesStreamResult):void $onComplete
     * @param callable(\Throwable):void $onError
     * @param array<string,mixed> $options
     */
    public function streamAsync(
        array $request,
        callable $onEvent,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface;
}
