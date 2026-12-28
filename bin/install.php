<?php
// Verifica os requisitos e cria as tabelas. Uso: php bin/install.php

declare(strict_types=1);

PHP_SAPI === 'cli' || exit;
require __DIR__ . '/../app/bootstrap.php';

use Wemart\Painel\Support\{Config, Crypto, Database, Requirements, SetupError};

foreach (Requirements::check() as $check) {
    echo $check['ok'] ? '[ok]    ' : '[falta] ', $check['label'], PHP_EOL;
}
if (!Requirements::met()) {
    exit(1);
}
try {
    new Crypto((string) Config::get('encryption_key', ''));
    Database::install(Database::connect());
} catch (SetupError $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
} catch (PDOException $e) {
    fwrite(STDERR, 'O banco recusou a criação das tabelas: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
echo 'Banco de dados pronto. O painel já pode ser acessado.', PHP_EOL;
