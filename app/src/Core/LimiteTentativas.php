<?php
// Limite de tentativas por IP (login, recuperação de senha). Guarda só o hash do IP.
declare(strict_types=1);

final class LimiteTentativas
{
    public static function registrar(string $acao): void
    {
        Db::q('INSERT INTO tentativas_acesso (acao, ip_hash, criado_em) VALUES (?, ?, ?)', [$acao, self::ipHash(), agora_utc()]);
        // Limpeza ocasional de registros antigos
        if (random_int(1, 50) === 1) {
            Db::q('DELETE FROM tentativas_acesso WHERE criado_em < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
        }
    }

    /** Login certo: zera a contagem deste IP (loja com vários vendedores no mesmo IP). */
    public static function limpar(string $acao): void
    {
        Db::q('DELETE FROM tentativas_acesso WHERE acao = ? AND ip_hash = ?', [$acao, self::ipHash()]);
    }

    public static function excedido(string $acao, int $maximo, int $minutos): bool
    {
        $n = (int) Db::valor(
            'SELECT COUNT(*) FROM tentativas_acesso WHERE acao = ? AND ip_hash = ? AND criado_em > ?',
            [$acao, self::ipHash(), gmdate('Y-m-d H:i:s', time() - $minutos * 60)]
        );
        return $n >= $maximo;
    }

    private static function ipHash(): string
    {
        return hash_hmac('sha256', ip_cliente(), (string) Config::get('app.chave', 'crm'));
    }
}
