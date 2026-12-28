<?php

declare(strict_types=1);

/*
 * Instalação pelo navegador. Só cria tabelas com a "install_key" definida na configuração.
 * Depois de instalar, deixe install_key vazia: a página volta a responder 404.
 */
require __DIR__ . '/../app/bootstrap.php';

use Wemart\Painel\Support\{AccessGuard, Config, Crypto, Database, Logger, Requirements, SetupError};

AccessGuard::sendHeaders();
$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$configured = Config::exists();
$message = '';
$success = false;

try {
    if ($configured) {
        AccessGuard::enforce();
        $installKey = (string) Config::get('install_key', '');
        if (strlen($installKey) < 12) {
            http_response_code(404);
            exit('Página não encontrada.');
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (!is_string($_POST['install_key'] ?? null) || !hash_equals($installKey, $_POST['install_key'])) {
                sleep(1);
                $message = 'Chave de instalação incorreta.';
            } elseif (!Requirements::met()) {
                $message = 'Resolva os requisitos pendentes antes de instalar.';
            } else {
                new Crypto((string) Config::get('encryption_key', ''));
                Database::install(Database::connect());
                $success = true;
                $message = 'Tabelas criadas. Agora deixe install_key vazia na configuração para desativar esta página.';
            }
        }
    }
} catch (SetupError $e) {
    $message = $e->getMessage();
} catch (Throwable $e) {
    Logger::exception($e);
    $message = 'O banco recusou a criação das tabelas. Confira as permissões do usuário do banco ou importe database/schema.sql pelo phpMyAdmin.';
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Instalação | Wemart Society Painel</title>
  <link rel="icon" href="assets/images/icone.svg" type="image/svg+xml">
  <link rel="stylesheet" href="assets/css/painel.css">
</head>
<body>
  <main class="install">
    <h1>Instalação do Wemart Society Painel</h1>
    <?php if ($message !== ''): ?>
      <p class="notice <?= $success ? 'notice-success' : 'notice-error' ?>" role="status"><?= $escape($message) ?></p>
    <?php endif ?>
    <?php if ($success): ?>
      <p><a class="button button-primary" href="./">Abrir o painel</a></p>
    <?php elseif (!$configured): ?>
      <p>O arquivo de configuração ainda não existe. Copie <code>config/config.example.php</code> para <code>wemart-panel-config.php</code>, na pasta acima do repositório, e preencha os dados do banco.</p>
      <p>Você pode usar esta chave em <code>encryption_key</code>. Ela foi gerada agora e não fica salva em nenhum lugar:</p>
      <p><code class="install-key"><?= bin2hex(random_bytes(32)) ?></code></p>
    <?php else: ?>
      <h2>Requisitos do servidor</h2>
      <ul class="install-checks">
        <?php foreach (Requirements::check() as $check): ?>
          <li class="<?= $check['ok'] ? 'is-ok' : 'is-missing' ?>"><?= $escape($check['label']) ?><span><?= $check['ok'] ? 'Atendido' : 'Pendente' ?></span></li>
        <?php endforeach ?>
      </ul>
      <form method="post" class="form">
        <div class="field">
          <label for="install_key">Chave de instalação</label>
          <input id="install_key" name="install_key" type="password" autocomplete="off" required>
        </div>
        <button class="button button-primary" type="submit">Criar tabelas</button>
      </form>
    <?php endif ?>
  </main>
</body>
</html>
