<?php

declare(strict_types=1);

/*
 * Testes sem dependências: php tests/run.php
 * Os testes de integração usam um banco SEPARADO, que é apagado e recriado, definido por variáveis:
 *   WSP_TEST_DB_HOST, WSP_TEST_DB_PORT, WSP_TEST_DB_NAME (deve terminar em _test), WSP_TEST_DB_USER, WSP_TEST_DB_PASSWORD
 */
PHP_SAPI === 'cli' || exit;
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/Support/FakeGraph.php';

$passed = 0;
$failed = [];

function test(string $name, callable $body): void
{
    global $passed, $failed;
    try {
        $body();
        $passed++;
    } catch (Throwable $e) {
        $failed[] = $name . "\n    " . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
    }
}

function same(mixed $expected, mixed $actual, string $context = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(trim($context . ' esperado ' . var_export($expected, true) . ', obtido ' . var_export($actual, true)));
    }
}

/** @return Throwable a exceção esperada */
function throws(string $class, callable $body): Throwable
{
    try {
        $body();
    } catch (Throwable $e) {
        same($class, get_class($e));
        return $e;
    }
    throw new RuntimeException('Era esperada a exceção ' . $class);
}

require __DIR__ . '/unit.php';
if (getenv('WSP_TEST_DB_NAME') !== false) {
    require __DIR__ . '/integration.php';
} else {
    echo "Integração ignorada: defina WSP_TEST_DB_NAME para executá-la.\n";
}

foreach ($failed as $failure) {
    echo "FALHOU {$failure}\n";
}
printf("%d aprovados, %d com falha\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
