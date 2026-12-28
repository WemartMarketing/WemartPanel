<?php

declare(strict_types=1);

namespace Wemart\Painel\Meta;

interface HttpTransport
{
    /**
     * @param string[] $headers
     * @return array{status:int,headers:array<string,string>,body:string}
     * @throws MetaApiException em falhas de rede ou timeout
     */
    public function get(string $url, array $headers): array;
}
