<?php
declare(strict_types=1);
namespace LayBot;
use LayBot\Exception\ValidationException;

final class Listening extends Base
{
    public function cloze(array $body): array
    {
        if (empty($body['audio_url'])) {
            throw new ValidationException('audio_url required');
        }
        $prep = $this->ready($body,'','/edu/listening/cloze');
        $res  = $this->cli->post($prep['rel'],$prep['body']);
        return json_decode((string)$res->getBody(),true,512,JSON_THROW_ON_ERROR);
    }
}
