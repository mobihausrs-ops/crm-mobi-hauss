<?php
// Token CSRF por sessão, exigido em todo POST.
declare(strict_types=1);

final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function campo(): string
    {
        return '<input type="hidden" name="_csrf" value="' . h(self::token()) . '">';
    }

    /** Valida o token do formulário ou do cabeçalho X-CSRF-Token (requisições JSON). */
    public static function valido(): bool
    {
        $enviado = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $sessao = $_SESSION['_csrf'] ?? '';
        return is_string($enviado) && is_string($sessao) && $sessao !== '' && hash_equals($sessao, $enviado);
    }

    /** Interrompe a requisição se o token for inválido. */
    public static function exigir(): void
    {
        if (!self::valido()) {
            Log::aviso('CSRF recusado', ['rota' => $_SERVER['REQUEST_URI'] ?? '']);
            if (Requisicao::caminho() === '/proposta/responder') {
                PropostaPublicaController::sessaoExpirada(); // Lote 2: o cliente volta para a proposta (sem página de erro do CRM)
            }
            http_response_code(403);
            if (Requisicao::querJson()) {
                Resposta::json(['ok' => false, 'erro' => 'Sessão expirada. Recarregue a página.'], 403);
            }
            View::erro(403, 'Sessão expirada', 'O formulário expirou por segurança. Volte, recarregue a página e tente de novo.');
            exit;
        }
    }
}
