<?php
declare(strict_types=1);

namespace LayBot\Ai\Provider\OpenAICompatible;

final class OpenAIToolCallAccumulator
{
    /**
     * @var array<int,array<int,array{
     *     choice_index:int,
     *     index:int,
     *     id:?string,
     *     type:string,
     *     function:array{
     *         name:string,
     *         arguments:string
     *     }
     * }>>
     */
    private array $calls = [];

    /**
     * @param array<string,mixed> $delta
     */
    public function append(
        int $choiceIndex,
        array $delta
    ): void {
        $toolIndex = isset($delta['index'])
            ? (int)$delta['index']
            : 0;

        $current = $this->calls[$choiceIndex][$toolIndex]
            ?? [
                'choice_index' => $choiceIndex,
                'index' => $toolIndex,
                'id' => null,
                'type' => 'function',
                'function' => [
                    'name' => '',
                    'arguments' => '',
                ],
            ];

        if (
            is_string($delta['id'] ?? null)
            && $delta['id'] !== ''
        ) {
            $current['id'] = $delta['id'];
        }

        if (
            is_string($delta['type'] ?? null)
            && $delta['type'] !== ''
        ) {
            $current['type'] = $delta['type'];
        }

        $function = is_array($delta['function'] ?? null)
            ? $delta['function']
            : [];

        if (
            is_string($function['name'] ?? null)
            && $function['name'] !== ''
        ) {
            /*
             * name 一般仅在首个 Chunk 返回。
             * 如果服务端拆分 name，则进行拼接。
             */
            if ($current['function']['name'] === '') {
                $current['function']['name'] =
                    $function['name'];
            } elseif (
                $current['function']['name']
                !== $function['name']
                && !str_ends_with(
                    $current['function']['name'],
                    $function['name']
                )
            ) {
                $current['function']['name'] .=
                    $function['name'];
            }
        }

        if (is_string($function['arguments'] ?? null)) {
            $current['function']['arguments'] .=
                $function['arguments'];
        }

        $this->calls[$choiceIndex][$toolIndex] =
            $current;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function all(): array
    {
        $result = [];

        ksort($this->calls);

        foreach ($this->calls as $choiceCalls) {
            ksort($choiceCalls);

            foreach ($choiceCalls as $call) {
                $result[] = $call;
            }
        }

        return $result;
    }

    public function isEmpty(): bool
    {
        return $this->calls === [];
    }
}
