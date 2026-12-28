<?php

declare(strict_types=1);

namespace Wemart\Painel\Meta;

use Wemart\Painel\Support\Config;
use Wemart\Painel\Support\Logger;

final class CurlTransport implements HttpTransport
{
    public function get(string $url, array $headers): array
    {
        $responseHeaders = [];
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => max(1, (int) Config::get('meta.connect_timeout', 10)),
            CURLOPT_TIMEOUT => max(5, (int) Config::get('meta.timeout', 45)),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'WemartSocietyPainel/1.0',
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        $body = curl_exec($curl);
        $errno = curl_errno($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        unset($curl);

        if ($errno !== 0 || !is_string($body)) {
            // Só o código: a URL nunca vai para o log.
            Logger::write('warning', 'Falha de rede ao consultar a Meta. cURL ' . $errno);
            throw $errno === CURLE_OPERATION_TIMEDOUT
                ? new MetaApiException('timeout', 'A Meta demorou demais para responder. Tente novamente em instantes.', 'curl_28')
                : new MetaApiException('unavailable', 'Não foi possível se comunicar com a Meta agora. Tente novamente em instantes.', 'curl_' . $errno);
        }
        return ['status' => $status, 'headers' => $responseHeaders, 'body' => $body];
    }
}
