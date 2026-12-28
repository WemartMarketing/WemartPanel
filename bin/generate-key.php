<?php
// Gera uma chave de criptografia para a opção "encryption_key".
PHP_SAPI === 'cli' || exit;
echo bin2hex(random_bytes(32)), PHP_EOL;
