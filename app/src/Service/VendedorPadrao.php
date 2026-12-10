<?php
// Lote 1 (v1.1.0), item 1.1: vendedor padrão de todo lead novo (WhatsApp, cadastro rápido, formulários).
// Padrão de negócio da usuária: a atendente escolhida em Configurações > Padrões de venda; enquanto não houver
// (ou se ela for desativada), o gestor ativo mais antigo. Leads abertos sem vendedor recebem o padrão (cron, a cada
// 5 min e antes do alerta de 10 min, que roda depois na mesma execução). O lead do WhatsApp entra sem vendedor e o
// cron o passa para a atendente; o cadastro manual já entra com o responsável certo.
declare(strict_types=1);

final class VendedorPadrao
{
    public const CHAVE = 'vendedor_padrao_id';

    /** Usuário configurado (se ativo); senão o 1º gestor ativo; null só se não houver nenhum gestor ativo. */
    public static function id(): ?int
    {
        $cfg = (int) ConfiguracaoRepository::get(self::CHAVE, '0');
        if ($cfg > 0 && (int) Db::valor("SELECT ativo FROM usuarios WHERE id = ? AND perfil <> 'montador'", [$cfg]) === 1) { // Lote 4: montador não recebe lead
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
     * Leads ABERTOS sem vendedor recebem o padrão, um a um (OportunidadeRepository::atualizar ajusta a conversa).
     * Só roda depois que o gestor escolheu o vendedor padrão em Configurações: antes disso, os antigos continuam sem
     * responsável (o gestor vê todos) e não vão por engano para o gestor. Leads fechados, perdidos e cancelados não
     * mudam (o painel por vendedor do passado continua igual). Até 500 por execução; idempotente.
     */
    public static function aplicarSemVendedor(): int
    {
        if (self::configurado() <= 0) {
            return 0;
        }
        $id = self::id();
        if ($id === null) {
            return 0;
        }
        $n = 0;
        foreach (Db::todas(
            "SELECT o.id FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id
             WHERE o.vendedor_id IS NULL AND o.excluido_em IS NULL AND e.tipo = 'aberta' ORDER BY o.id LIMIT 500"
        ) as $l) {
            OportunidadeRepository::atualizar((int) $l['id'], ['vendedor_id' => $id]);
            $n++;
        }
        if ($n > 0) {
            Auditoria::registrar('vendedor_padrao_aplicado', 'oportunidades', null, ['quantidade' => $n, 'vendedor_id' => $id], null);
        }
        return $n;
    }
}
