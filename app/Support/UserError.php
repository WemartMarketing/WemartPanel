<?php

declare(strict_types=1);

namespace Wemart\Painel\Support;

use RuntimeException;

/** Erro cuja mensagem pode ser exibida ao usuário do painel. */
final class UserError extends RuntimeException
{
    /** @var array<string,string> mensagens por campo de formulário */
    public array $fields;
    public int $httpStatus;
    public string $errorCode;

    /** @param array<string,string> $fields */
    public function __construct(string $message, int $httpStatus = 422, string $errorCode = 'invalid', array $fields = [])
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
        $this->errorCode = $errorCode;
        $this->fields = $fields;
    }
}
