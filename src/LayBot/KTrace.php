<?php
declare(strict_types=1);
namespace LayBot;
use LayBot\Exception\ValidationException;

final class KTrace extends Base
{
    public function analyse(array $body): array
    {
        if (empty($body['seq'])) {
            throw new ValidationException('seq required');
        }
        $prep = $this->ready($body,'','/edu/ktrace');
        $res  = $this->cli->post($prep['rel'],$prep['body']);
        return json_decode((string)$res->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
