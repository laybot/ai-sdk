<?php
declare(strict_types=1);

namespace LayBot\Ai\Contract;

use LayBot\Ai\DTO\Tts\TtsRequest;
use LayBot\Ai\DTO\Tts\TtsResult;
use LayBot\Ai\DTO\Tts\TtsStreamEvent;
use LayBot\Request\Contract\AsyncHandleInterface;

interface TtsClientInterface
{
    /**
     * HTTP SSE 同步阻塞流式合成。
     *
     * @param callable(TtsStreamEvent):void $onEvent
     */
    public function streamSse(
        array|TtsRequest $request,
        callable $onEvent,
        array $options = []
    ): TtsResult;

    /**
     * HTTP SSE Webman 异步流式合成。
     *
     * @param callable(TtsStreamEvent):void $onEvent
     * @param callable(TtsResult):void $onComplete
     * @param callable(\Throwable):void $onError
     */
    public function streamSseAsync(
        array|TtsRequest $request,
        callable $onEvent,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface;

    /**
     * HTTP Chunked/JSON Lines 同步流式合成。
     *
     * @param callable(TtsStreamEvent):void $onEvent
     */
    public function streamChunked(
        array|TtsRequest $request,
        callable $onEvent,
        array $options = []
    ): TtsResult;

    /**
     * HTTP Chunked/JSON Lines Webman 异步流式合成。
     */
    public function streamChunkedAsync(
        array|TtsRequest $request,
        callable $onEvent,
        callable $onComplete,
        callable $onError,
        array $options = []
    ): AsyncHandleInterface;
}
