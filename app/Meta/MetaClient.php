<?php

declare(strict_types=1);

namespace Wemart\Painel\Meta;

/** Cliente HTTP da Graph API: autenticação, novas tentativas, paginação e leitura dos limites de uso. */
final class MetaClient
{
    private const MAX_ATTEMPTS = 2;
    private const MAX_PAGES = 200;
    private const USAGE_LIMIT = 95;

    private HttpTransport $transport;
    private int $retryDelayMs;
    /** Segundos de pausa recomendados pela Meta quando o uso está perto do limite. */
    private int $suggestedPause = 0;

    public function __construct(HttpTransport $transport, int $retryDelayMs = 700)
    {
        $this->transport = $transport;
        $this->retryDelayMs = $retryDelayMs;
    }

    public function suggestedPause(): int
    {
        return $this->suggestedPause;
    }

    /**
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    public function get(string $path, array $params, string $token): array
    {
        $url = MetaApi::url($path);
        if ($params !== []) {
            $url .= '?' . http_build_query(array_map(
                static fn ($value) => is_array($value) ? json_encode($value, JSON_UNESCAPED_SLASHES) : $value,
                $params
            ), '', '&', PHP_QUERY_RFC3986);
        }
        // O token segue no cabeçalho, nunca na URL.
        $headers = ['Authorization: Bearer ' . $token, 'Accept: application/json'];

        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->parse($this->transport->get($url, $headers));
            } catch (MetaApiException $e) {
                // Timeout não é repetido: dobraria a espera em hospedagem compartilhada.
                if ($e->category !== 'unavailable' || $attempt >= self::MAX_ATTEMPTS) {
                    throw $e;
                }
                usleep($this->retryDelayMs * 1000 * $attempt);
            }
        }
    }

    /**
     * Percorre todas as páginas usando o cursor "after". A URL paging.next não é usada porque
     * pode trazer o token. Se a Meta pedir menos dados, o tamanho da página cai pela metade.
     *
     * @param array<string,mixed> $params
     * @return array<int,array<string,mixed>>
     */
    public function getAll(string $path, array $params, string $token, int $limit = 100): array
    {
        $items = [];
        $after = null;
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $query = $params + ['limit' => $limit];
            if ($after !== null) {
                $query['after'] = $after;
            }
            try {
                $response = $this->get($path, $query, $token);
            } catch (MetaApiException $e) {
                if ($e->category === 'too_much_data' && $limit > 5) {
                    $limit = max(5, intdiv($limit, 2));
                    continue;
                }
                throw $e;
            }
            foreach ((array) ($response['data'] ?? []) as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                }
            }
            $next = $response['paging']['cursors']['after'] ?? null;
            if (!isset($response['paging']['next']) || !is_string($next) || $next === '' || $next === $after) {
                return $items;
            }
            $after = $next;
        }
        // Melhor falhar do que exibir totais incompletos como se fossem completos.
        throw new MetaApiException('invalid', 'A conta tem mais dados do que o painel consegue ler de uma vez. Escolha um período menor.', 'max_pages');
    }

    /**
     * @param array{status:int,headers:array<string,string>,body:string} $response
     * @return array<string,mixed>
     */
    private function parse(array $response): array
    {
        [$usage, $regainSeconds] = self::readUsage($response['headers']);
        if ($usage >= self::USAGE_LIMIT || $regainSeconds > 0) {
            $this->suggestedPause = max($this->suggestedPause, $regainSeconds, 300);
        }

        $json = json_decode($response['body'], true, 512, JSON_BIGINT_AS_STRING);
        if (is_array($json) && isset($json['error']) && is_array($json['error'])) {
            throw MetaApiException::fromResponse($json['error'], $response['status'], $regainSeconds);
        }
        if (!is_array($json) || $response['status'] >= 400) {
            throw new MetaApiException('unavailable', 'A Meta retornou uma resposta inesperada. Tente novamente em instantes.', 'http_' . $response['status']);
        }
        return $json;
    }

    /**
     * @param array<string,string> $headers
     * @return array{0:float,1:int} maior percentual de uso e segundos até a liberação
     */
    private static function readUsage(array $headers): array
    {
        $usage = 0.0;
        $minutes = 0;
        foreach (['x-app-usage', 'x-fb-ads-insights-throttle', 'x-business-use-case-usage'] as $name) {
            $data = json_decode($headers[$name] ?? '', true);
            if (!is_array($data)) {
                continue;
            }
            array_walk_recursive($data, static function ($value, $key) use (&$usage, &$minutes): void {
                if (in_array($key, ['call_count', 'total_cputime', 'total_time', 'app_id_util_pct', 'acc_id_util_pct'], true)) {
                    $usage = max($usage, (float) $value);
                } elseif ($key === 'estimated_time_to_regain_access') {
                    $minutes = max($minutes, (int) $value);
                }
            });
        }
        return [$usage, $minutes * 60];
    }
}
