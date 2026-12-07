<?php
// Configurações chave/valor (tabela configuracoes).
declare(strict_types=1);

final class ConfiguracaoRepository
{
    private static ?array $cache = null;

    public static function get(string $chave, ?string $padrao = null): ?string
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Db::todas('SELECT chave, valor FROM configuracoes') as $r) {
                self::$cache[$r['chave']] = $r['valor'];
            }
        }
        return array_key_exists($chave, self::$cache) ? self::$cache[$chave] : $padrao;
    }

    public static function set(string $chave, ?string $valor): void
    {
        Db::q(
            'INSERT INTO configuracoes (chave, valor, criado_em, atualizado_em) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor), atualizado_em = VALUES(atualizado_em)',
            [$chave, $valor, agora_utc(), agora_utc()]
        );
        if (self::$cache !== null) {
            self::$cache[$chave] = $valor;
        }
    }
}
