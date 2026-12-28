<?php

declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

use Wemart\Painel\Support\{AccessGuard, Config, SetupError};

AccessGuard::sendHeaders();
if (!Config::exists()) {
    header('Location: install.php', true, 302);
    exit;
}
try {
    AccessGuard::enforce();
    $timezone = Config::timezone();
    $development = Config::isDevelopment();
} catch (SetupError $e) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit($e->getMessage());
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#ffffff">
  <title>Wemart Society Painel</title>
  <link rel="icon" href="assets/images/icone.svg" type="image/svg+xml">
  <link rel="preload" href="assets/fonts/geist-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="assets/css/painel.css">
  <script type="module" src="assets/js/main.js"></script>
</head>
<body data-timezone="<?= htmlspecialchars($timezone, ENT_QUOTES, 'UTF-8') ?>">
  <a class="skip-link" href="#conteudo">Ir para o conteúdo</a>
  <?php if ($development): ?>
    <p class="dev-banner">Ambiente de desenvolvimento: os dados podem ser simulados.</p>
  <?php endif ?>
  <header class="topbar">
    <div class="topbar-inner">
      <a class="brand" href="#painel">
        <img src="assets/images/icone.svg" alt="" width="30" height="30">
        <span>Wemart Society Painel</span>
      </a>
      <nav class="nav" aria-label="Seções">
        <a href="#painel">Painel</a>
        <a href="#contas">Contas de anúncios</a>
        <a href="#classificacao">Configurações de classificação</a>
      </nav>
    </div>
  </header>
  <main id="conteudo" class="content" tabindex="-1"></main>
  <div id="avisos" class="toasts" role="status" aria-live="polite"></div>
  <noscript><p class="noscript">Ative o JavaScript para usar o painel.</p></noscript>
</body>
</html>
