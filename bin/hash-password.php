<?php
// Gera o hash de senha para "access.http_auth.password_hash".
PHP_SAPI === 'cli' || exit;
fwrite(STDERR, 'Senha (ficará visível ao digitar): ');
$password = rtrim((string) fgets(STDIN), "\r\n");
if (strlen($password) < 10) {
    fwrite(STDERR, "Use pelo menos 10 caracteres.\n");
    exit(1);
}
echo password_hash($password, PASSWORD_BCRYPT), PHP_EOL;
