<?php
declare(strict_types=1);
namespace LayBot;
use LayBot\Exception\ValidationException;

final class Speech extends Base
{
    public function eval(array $body): array
    {
        if (empty($body['audio_url']) && empty($body['file_id'])) {
            throw new ValidationException('audio_url or file_id required');
        }
        $prep = $this->ready($body,'','/edu/speech/eval');
        $res  = $this->cli->post($prep['rel'],$prep['body']);
        return json_decode((string)$res->getBody(),true,512,JSON_THROW_ON_ERROR);
    }
}
