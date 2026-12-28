<?php
/**
 * Exemplo de configuração do Wemart Society Painel. NÃO coloque segredos neste arquivo.
 *
 * Copie para UM destes locais (o primeiro que existir é usado):
 *   1. Caminho definido na variável de ambiente WEMART_PANEL_CONFIG
 *   2. wemart-panel-config.php, na pasta ACIMA do repositório (recomendado: fora da raiz pública)
 *   3. config/config.php, dentro do repositório (ignorado pelo Git e bloqueado por .htaccess)
 */

return [
    // Banco de dados MySQL/MariaDB criado no cPanel.
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'usuariocpanel_painel',
        'user' => 'usuariocpanel_painel',
        'password' => '',
    ],

    // 64 caracteres hexadecimais (32 bytes). Gere com: php bin/generate-key.php
    // Guarde uma cópia segura: sem esta chave os tokens salvos não podem ser recuperados.
    'encryption_key' => '',

    // Senha temporária para usar install.php pelo navegador. Deixe vazio para desativar.
    'install_key' => '',

    // Proteção de acesso (recomendada, pois o painel não tem login).
    'access' => [
        // Usuário e hash da senha. Gere o hash com: php bin/hash-password.php
        'http_auth' => [
            'user' => '',
            'password_hash' => '',
        ],
        // Lista de IPs autorizados. Vazia = qualquer IP. Ex.: ['203.0.113.10']
        'allowed_ips' => [],
    ],

    'force_https' => true,

    'timezone' => 'America/Sao_Paulo',

    'cache' => [
        // Validade dos dados, em segundos.
        'current_ttl' => 600,       // períodos que incluem hoje e lista de campanhas
        'historical_ttl' => 21600,  // períodos já encerrados
        // Intervalo mínimo entre atualizações manuais da mesma conta.
        'min_refresh_interval' => 60,
    ],

    'meta' => [
        'connect_timeout' => 10,
        'timeout' => 45,
    ],

    // 'production' ou 'development'. Em produção, a URL da API da Meta não pode ser alterada.
    'environment' => 'production',
];
