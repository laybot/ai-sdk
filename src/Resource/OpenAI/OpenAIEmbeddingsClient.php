<?php
declare(strict_types=1);

namespace LayBot\Ai\Resource\OpenAI;

use LayBot\Ai\DTO\ProviderResponse;
use LayBot\Ai\Resource\AbstractResourceClient;

final class OpenAIEmbeddingsClient extends
    AbstractResourceClient
{
    public function create(
        array $request,
        array $options = []
    ): ProviderResponse {
        if (
            !isset($request['model'])
            || !array_key_exists('input', $request)
        ) {
            throw new \InvalidArgumentException(
                'embedding model and input are required'
            );
        }

        return $this->call(
            'POST',
            $options['endpoint']
            ?? $this->endpoint(
            'embeddings',
            '/v1/embeddings'
        ),
            ['json' => $request],
            $options
        );
    }
}
