<?php

declare(strict_types=1);

namespace Wemart\Painel\Support;

use RuntimeException;

/** Problema de instalação ou configuração do servidor. A mensagem não contém segredos. */
final class SetupError extends RuntimeException
{
}
