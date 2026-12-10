<?php
// Lote 1 (v1.1.0), item 1.1: vendedor padrão de todo lead novo (WhatsApp, cadastro rápido, formulários).
// Padrão de negócio da usuária: a atendente escolhida em Configurações > Padrões de venda; enquanto não houver
// (ou se ela for desativada), o gestor ativo mais antigo. Leads abertos sem vendedor recebem o padrão (cron).
declare(strict_types=1);

final class VendedorPadrao
{
    public const CHAVE = 'vendedor_padrao_id';

    /** Usuário configurado (se ativo); senão o 1º gestor ativo; null só se não houver nenhum gestor ativo. */
    public static function id(): ?int
    {
        $cfg = (int) ConfiguracaoRepository::get(self::CHAVE, '0');
        if ($cfg > 0 && (int) Db::valor('SELECT ativo FROM usuarios WHERE id = ?', [$cfg]) === 1) {
            return $cfg;
        }
        $g = Db::valor("SELECT id FROM usuarios WHERE perfil = 'gestor' AND ativo = 1 ORDER BY id LIMIT 1");
        return $g !== null ? (int) $g : null;
    }

    /** Usuário escolhido em Configurações (0 = nenhum, vale o gestor). */
    public static function configurado(): int
    {
        return (int) ConfiguracaoRepository::get(self::CHAVE, '0');
    }

    /**
     * Quem fica com o lead criado à mão: o gestor cria para o vendedor padrão; o vendedor que cria fica com o lead
     * (senão o lead que ele acabou de cadastrar sumiria da tela dele).
     */
    public static function paraCriacaoManual(int $usuarioId): int
    {
        $perfil = (string) Db::valor('SELECT perfil FROM usuarios WHERE id = ?', [$usuarioId]);
        if ($perfil !== 'gestor') {
            return $usuarioId;
        }
        return self::id() ?? $usuarioId;
    }

    /**
     * Oportunidades sem vendedor (não excluídas) recebem o padrão. Idempotente; roda no cron e ao salvar a configuração.
     * Registra na auditoria só a quantidade.
     */
    public static function aplicarSemVendedor(): int
    {
        $id = self::id();
        if ($id === null) {
            return 0;
        }
        $n = Db::q('UPDATE oportunidades SET vendedor_id = ?, atualizado_em = ? WHERE vendedor_id IS NULL AND excluido_em IS NULL', [$id, agora_utc()])->rowCount();
        if ($n > 0) {
            Auditoria::registrar('vendedor_padrao_aplicado', 'oportunidades', null, ['quantidade' => $n, 'vendedor_id' => $id], null);
        }
        return $n;
    }
}
