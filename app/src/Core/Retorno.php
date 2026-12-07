<?php
// Resposta única para formulários: JSON quando a tela envia por fetch, redirecionamento com aviso nos demais casos.
declare(strict_types=1);

final class Retorno
{
    public static function ajax(): bool
    {
        return Requisicao::querJson() || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'fetch';
    }

    public static function ok(string $msg, string $voltar, array $extra = []): never
    {
        if (self::ajax()) {
            Resposta::json(['ok' => true, 'msg' => $msg] + $extra);
        }
        if ($msg !== '') {
            Flash::sucesso($msg);
        }
        redirecionar($voltar);
    }

    public static function erro(string $msg, string $voltar, int $status = 422, array $extra = []): never
    {
        if (self::ajax()) {
            Resposta::json(['ok' => false, 'erro' => $msg] + $extra, $status);
        }
        Flash::erro($msg);
        redirecionar($voltar);
    }
}
