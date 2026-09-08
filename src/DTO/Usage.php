<?php
declare(strict_types=1);

namespace LayBot\Ai\DTO;

final class Usage
{
    /**
     * @param array<string,mixed> $raw
     */
    public function __construct(
        public readonly int $promptTokens = 0,
        public readonly int $completionTokens = 0,
        public readonly int $totalTokens = 0,
        public readonly int $cachedTokens = 0,
        public readonly int $reasoningTokens = 0,
        public readonly int $audioTokens = 0,
        public readonly int $audioCachedTokens = 0,
        public readonly array $raw = [],
    ) {
    }

    public static function fromOpenAi(array $usage): self
    {
        $promptDetails = is_array(
            $usage['prompt_tokens_details'] ?? null
        )
            ? $usage['prompt_tokens_details']
            : [];

        $completionDetails = is_array(
            $usage['completion_tokens_details'] ?? null
        )
            ? $usage['completion_tokens_details']
            : [];

        return new self(
            promptTokens: (int)($usage['prompt_tokens'] ?? 0),
            completionTokens:
            (int)($usage['completion_tokens'] ?? 0),
            totalTokens: (int)($usage['total_tokens'] ?? 0),
            cachedTokens:
            (int)($promptDetails['cached_tokens'] ?? 0),
            reasoningTokens:
            (int)($completionDetails['reasoning_tokens'] ?? 0),
            audioTokens:
            (int)($promptDetails['audio_tokens'] ?? 0),
            audioCachedTokens:
            (int)($promptDetails['audio_cached_tokens'] ?? 0),
            raw: $usage,
        );
    }

    public static function fromResponses(array $usage): self
    {
        $inputDetails = is_array(
            $usage['input_tokens_details'] ?? null
        )
            ? $usage['input_tokens_details']
            : [];

        $outputDetails = is_array(
            $usage['output_tokens_details'] ?? null
        )
            ? $usage['output_tokens_details']
            : [];

        return new self(
            promptTokens: (int)($usage['input_tokens'] ?? 0),
            completionTokens:
            (int)($usage['output_tokens'] ?? 0),
            totalTokens: (int)($usage['total_tokens'] ?? 0),
            cachedTokens:
            (int)($inputDetails['cached_tokens'] ?? 0),
            reasoningTokens:
            (int)($outputDetails['reasoning_tokens'] ?? 0),
            audioTokens:
            (int)($inputDetails['audio_tokens'] ?? 0),
            audioCachedTokens:
            (int)($inputDetails['audio_cached_tokens'] ?? 0),
            raw: $usage,
        );
    }

    /**
     * Gemini generateContent usageMetadata。
     */
    public static function fromGemini(array $usage): self
    {
        $prompt = (int)(
            $usage['promptTokenCount']
            ?? $usage['prompt_token_count']
            ?? 0
        );

        $completion = (int)(
            $usage['candidatesTokenCount']
            ?? $usage['candidates_token_count']
            ?? 0
        );

        $reasoning = (int)(
            $usage['thoughtsTokenCount']
            ?? $usage['thoughts_token_count']
            ?? 0
        );

        $total = (int)(
            $usage['totalTokenCount']
            ?? $usage['total_token_count']
            ?? ($prompt + $completion + $reasoning)
        );

        return new self(
            promptTokens: $prompt,
            completionTokens: $completion,
            totalTokens: $total,
            cachedTokens: (int)(
                $usage['cachedContentTokenCount']
                ?? $usage['cached_content_token_count']
                ?? 0
            ),
            reasoningTokens: $reasoning,
            raw: $usage,
        );
    }

    /**
     * Anthropic：
     *
     * input_tokens
     * output_tokens
     * cache_creation_input_tokens
     * cache_read_input_tokens
     */
    public static function fromAnthropic(array $usage): self
    {
        $prompt = (int)($usage['input_tokens'] ?? 0);
        $completion = (int)($usage['output_tokens'] ?? 0);

        return new self(
            promptTokens: $prompt,
            completionTokens: $completion,
            totalTokens: $prompt + $completion,
            cachedTokens: (int)(
                $usage['cache_read_input_tokens'] ?? 0
            ),
            raw: $usage,
        );
    }

    public function mergeAnthropic(array $usage): self
    {
        $prompt = array_key_exists('input_tokens', $usage)
            ? (int)$usage['input_tokens']
            : $this->promptTokens;

        $completion = array_key_exists('output_tokens', $usage)
            ? (int)$usage['output_tokens']
            : $this->completionTokens;

        $cached = array_key_exists(
            'cache_read_input_tokens',
            $usage
        )
            ? (int)$usage['cache_read_input_tokens']
            : $this->cachedTokens;

        return new self(
            promptTokens: $prompt,
            completionTokens: $completion,
            totalTokens: $prompt + $completion,
            cachedTokens: $cached,
            reasoningTokens: $this->reasoningTokens,
            audioTokens: $this->audioTokens,
            audioCachedTokens: $this->audioCachedTokens,
            raw: array_replace($this->raw, $usage),
        );
    }

    public function isEmpty(): bool
    {
        return $this->promptTokens === 0
            && $this->completionTokens === 0
            && $this->totalTokens === 0
            && $this->cachedTokens === 0
            && $this->reasoningTokens === 0
            && $this->audioTokens === 0
            && $this->audioCachedTokens === 0;
    }

    public function toArray(): array
    {
        return [
            'prompt_tokens' => $this->promptTokens,
            'completion_tokens' => $this->completionTokens,
            'total_tokens' => $this->totalTokens,
            'cached_tokens' => $this->cachedTokens,
            'reasoning_tokens' => $this->reasoningTokens,
            'audio_tokens' => $this->audioTokens,
            'audio_cached_tokens' =>
                $this->audioCachedTokens,
        ];
    }
}
