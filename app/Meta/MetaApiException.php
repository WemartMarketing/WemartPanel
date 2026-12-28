<?php

declare(strict_types=1);

namespace Wemart\Painel\Meta;

use RuntimeException;
use Wemart\Painel\Support\Logger;

/** Erro da Meta já traduzido: a mensagem é segura para exibição. */
final class MetaApiException extends RuntimeException
{
    /** auth | permission | rate_limit | too_much_data | invalid | timeout | unavailable */
    public string $category;
    public string $metaCode;
    public int $retryAfter;
    /** Mensagem original da Meta, sanitizada. Só para diagnóstico em log. */
    public string $detail;

    public function __construct(string $category, string $message, string $metaCode = '', int $retryAfter = 0, string $detail = '')
    {
        parent::__construct($message);
        $this->category = $category;
        $this->metaCode = $metaCode;
        $this->retryAfter = $retryAfter;
        $this->detail = Logger::sanitize($detail);
    }

    public function isTransient(): bool
    {
        return in_array($this->category, ['unavailable', 'timeout'], true);
    }

    /** Situação correspondente da conta no banco. */
    public function accountStatus(): string
    {
        $map = ['auth' => 'auth_error', 'permission' => 'permission_error', 'rate_limit' => 'rate_limited'];
        return $map[$this->category] ?? 'error';
    }

    /** @param array<string,mixed> $error objeto "error" da Graph API */
    public static function fromResponse(array $error, int $status, int $retryAfter): self
    {
        $code = (int) ($error['code'] ?? 0);
        $subcode = (int) ($error['error_subcode'] ?? 0);
        $detail = (string) ($error['message'] ?? '');
        $label = $code . ($subcode !== 0 ? '/' . $subcode : '');

        if ($code === 190 || $code === 102) {
            $messages = [
                458 => 'O aplicativo da Meta perdeu a autorização. Gere um novo token e substitua o atual.',
                459 => 'A Meta exige uma verificação no login do usuário dono do token. Entre no Facebook, conclua a verificação e tente de novo.',
                460 => 'A senha do usuário dono do token foi alterada. Gere um novo token.',
                463 => 'O token de acesso expirou. Gere um novo token e substitua o atual.',
                464 => 'O usuário dono do token não está confirmado na Meta. Regularize o usuário ou gere outro token.',
            ];
            return new self('auth', $messages[$subcode] ?? 'O token de acesso é inválido ou foi revogado. Gere um novo token e substitua o atual.', $label, 0, $detail);
        }
        if (in_array($code, [4, 17, 32, 613], true) || ($code >= 80000 && $code <= 80014)) {
            $wait = $retryAfter > 0 ? $retryAfter : 300;
            return new self('rate_limit', sprintf('A Meta limitou as consultas desta conta. Novas consultas serão possíveis em cerca de %d min.', (int) ceil($wait / 60)), $label, $wait, $detail);
        }
        if ($code === 368) {
            return new self('rate_limit', 'A Meta bloqueou temporariamente as consultas deste usuário. Verifique avisos no Facebook e aguarde.', $label, 3600, $detail);
        }
        if (stripos($detail, 'appsecret_proof') !== false) {
            return new self('permission', 'O aplicativo da Meta exige a prova do segredo do app. Desative "Exigir chave secreta do app" nas configurações avançadas do aplicativo.', $label, 0, $detail);
        }
        if ($code === 10 || $code === 3 || ($code >= 200 && $code <= 299)) {
            return new self('permission', 'O token não tem permissão para ler esta conta. Ele precisa da permissão ads_read e a conta deve estar atribuída ao usuário do token.', $label, 0, $detail);
        }
        if (stripos($detail, 'reduce the amount of data') !== false) {
            return new self('too_much_data', 'O volume de dados desta conta é grande demais para o período. Escolha um intervalo menor.', $label, 0, $detail);
        }
        if ($code === 100 && $subcode === 33) {
            return new self('permission', 'A conta de anúncios não foi encontrada ou o token não tem acesso a ela. Confira o ID e as permissões.', $label, 0, $detail);
        }
        if ($code === 3018) {
            return new self('invalid', 'A Meta só fornece dados dos últimos 37 meses. Escolha uma data inicial mais recente.', $label, 0, $detail);
        }
        if ($code === 1 || $code === 2 || $status >= 500) {
            return new self('unavailable', 'A API da Meta está temporariamente indisponível. Tente novamente em instantes.', $label, 0, $detail);
        }
        return new self('invalid', 'A Meta recusou a consulta (código ' . $label . '). Veja o histórico da conta para detalhes.', $label, 0, $detail);
    }
}
