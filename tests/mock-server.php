<?php

declare(strict_types=1);

/*
 * Servidor simulado da Graph API para desenvolvimento local:
 *   php -S 127.0.0.1:8099 tests/mock-server.php
 * Exige environment=development e meta.base_url=http://127.0.0.1:8099 na configuração.
 * WSP_MOCK_STATE aponta para um arquivo com "ID_DA_CONTA=falha" por linha (veja FakeGraph::$failure).
 */
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/Support/FakeGraph.php';

$graph = new Wemart\Painel\Tests\FakeGraph();
$graph->pageSize = 25;
foreach (@file((string) getenv('WSP_MOCK_STATE'), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
    [$account, $failure] = explode('=', $line . '=');
    if ($account !== '' && strpos($_SERVER['REQUEST_URI'], 'act_' . $account) !== false) {
        $graph->failure = $failure;
    }
}
$response = $graph->get('http://mock' . $_SERVER['REQUEST_URI'], ['Authorization: ' . ($_SERVER['HTTP_AUTHORIZATION'] ?? '')]);
http_response_code($response['status']);
foreach ($response['headers'] as $name => $value) {
    header($name . ': ' . $value);
}
header('Content-Type: application/json');
echo $response['body'];
