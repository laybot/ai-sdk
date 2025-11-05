<?php
declare(strict_types=1);
namespace LayBot;

final class Path extends Base
{
    public function recommend(array $body): array
    {
        $prep = $this->ready($body,'','/edu/path/recommend');
        $res  = $this->cli->post($prep['rel'],$prep['body']);
        return json_decode((string)$res->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
