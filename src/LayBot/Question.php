<?php
declare(strict_types=1);
namespace LayBot;
use LayBot\Exception\ValidationException;

final class Question extends Base
{
    public function generate(array $body): array
    {
        if (empty($body['knowledge']) && empty($body['text'])) {
            throw new ValidationException('knowledge or text required');
        }
        $prep = $this->ready($body,'','/edu/question/generate');
        $res  = $this->cli->post($prep['rel'],$prep['body']);
        return json_decode((string)$res->getBody(),true,512,JSON_THROW_ON_ERROR);
    }
}
