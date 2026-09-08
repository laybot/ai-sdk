<?php
declare(strict_types=1);

namespace LayBot\Ai\Contract;

use LayBot\Ai\DTO\ChatRequest;
use LayBot\Ai\DTO\ChatResult;
use LayBot\Ai\DTO\ChatStreamResult;
use LayBot\Ai\DTO\StreamEvent;
use LayBot\Request\Contract\AsyncHandleInterface;

interface ChatClientInterface
{
    /**
     * 主流统一入口。
     *
     * request.stream=false：
     *   返回 ChatResult。
     *
     * request.stream=true：
     *   同步消费流并返回 ChatStreamResult。
     *
     * @param array<string,callable> $callbacks
     */
    public function completions(
        array|ChatRequest $request,
        array $callbacks = [],
        array $options = []
    ): ChatResult|ChatStreamResult;

    /**
     * Webman/Workerman 异步统一入口。
     *
     * request.stream=false：
     *   异步普通 HTTP 请求。
     *
     * request.stream=true：
     *   异步 SSE 请求。
     *
     * @param array<string,callable> $callbacks
     */
    public function completionsAsync(
        array|ChatRequest $request,
        array $callbacks = [],
        array $options = []
    ): AsyncHandleInterface;

    /**
     * 明确的非流式同步调用。
     *
     * request.stream=true 时抛出 ValidationException。
     */
    public function create(
        array|ChatRequest $request,
        array $options = []
    ): ChatResult;

    /**
     * 明确的非流式异步调用。
     *
     * @param callable(ChatResult):void $onComplete
     * @param callable(\Throwable):void $onError
     */
    public function createAsync(
        array|ChatRequest $request,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface;

    /**
     * 明确的同步阻塞流式调用。
     *
     * request.stream=false 时抛出 ValidationException。
     *
     * @param callable(StreamEvent):void $onEvent
     */
    public function createStreamed(
        array|ChatRequest $request,
        callable $onEvent,
        array $options = []
    ): ChatStreamResult;

    /**
     * 明确的 Webman 异步流式调用。
     *
     * @param callable(StreamEvent):void $onEvent
     * @param callable(ChatStreamResult):void $onComplete
     * @param callable(\Throwable):void $onError
     */
    public function createStreamedAsync(
        array|ChatRequest $request,
        callable $onEvent,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface;

    /**
     * createStreamed() 的简短别名。
     */
    public function stream(
        array|ChatRequest $request,
        callable $onEvent,
        array $options = []
    ): ChatStreamResult;

    /**
     * createStreamedAsync() 的简短别名。
     */
    public function streamAsync(
        array|ChatRequest $request,
        callable $onEvent,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface;
}
