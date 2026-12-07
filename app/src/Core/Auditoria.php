<?php
// Registro de quem fez o quê (tabela auditoria). Não grave senhas nem tokens.
declare(strict_types=1);

final class Auditoria
{
    public static function registrar(string $acao, ?string $entidade = null, int|string|null $entidadeId = null, array $dados = [], ?int $usuarioId = null): void
    {
        try {
            Db::q(
                'INSERT INTO auditoria (usuario_id, acao, entidade, entidade_id, dados_json, ip, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $usuarioId ?? Auth::id(),
                    mb_substr($acao, 0, 60),
                    $entidade,
                    $entidadeId === null ? null : (string) $entidadeId,
                    $dados ? json_encode($dados, JSON_UNESCAPED_UNICODE) : null,
                    ip_cliente(),
                    agora_utc(),
                ]
            );
        } catch (Throwable $e) {
            Log::erro('Falha ao gravar auditoria', ['acao' => $acao, 'msg' => $e->getMessage()]);
        }
    }
}
