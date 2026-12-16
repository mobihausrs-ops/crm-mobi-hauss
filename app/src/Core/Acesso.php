<?php
// Filtro central de acesso por perfil.
// Toda consulta de leads, conversas e tarefas passa por aqui, para que o perfil
// "vendedor" (criado depois da v1) veja só os próprios registros e nunca veja
// investimento, custo por venda ou ROAS.
declare(strict_types=1);

final class Acesso
{
    public static function ehGestor(): bool
    {
        return Auth::perfil() === 'gestor';
    }

    /**
     * Perfil "comercial" (16/12/2026, decisão da usuária): mesmo escopo do vendedor (só os próprios leads,
     * conversas, tarefas, agenda, pedidos e instalação), sem Financeiro, Painel financeiro e Comissões.
     */
    public static function ehComercial(): bool
    {
        return Auth::perfil() === 'comercial';
    }

    /** Pode ver o financeiro dos pedidos (parcelas, recebimentos, painel financeiro) e as comissões? */
    public static function podeVerFinanceiroPedidos(): bool
    {
        return in_array(Auth::perfil(), ['gestor', 'vendedor'], true);
    }

    /** Bloqueia Financeiro, Painel financeiro e Comissões para quem não pode vê-los (perfil comercial). */
    public static function exigirFinanceiroPedidos(): void
    {
        if (!self::podeVerFinanceiroPedidos()) {
            if (Requisicao::querJson()) {
                Resposta::json(['ok' => false, 'erro' => 'Acesso negado.'], 403);
            }
            http_response_code(403);
            View::erro(403, 'Acesso negado', 'O seu perfil não tem acesso ao financeiro nem às comissões.');
            exit;
        }
    }

    /** Pode ver investimento, custo por venda e ROAS? */
    public static function podeVerFinanceiro(): bool
    {
        return self::ehGestor();
    }

    /**
     * Trecho SQL + parâmetros para limitar oportunidades ao usuário.
     * Uso: [$sql, $p] = Acesso::escopoLeads('o'); "... WHERE $sql" com $p.
     */
    public static function escopoLeads(string $alias = 'o'): array
    {
        self::validarAlias($alias);
        if (self::ehGestor()) {
            return ['1=1', []];
        }
        return ["$alias.vendedor_id = ?", [(int) Auth::id()]];
    }

    /**
     * Conversas: com oportunidade, vale só o vendedor da oportunidade (se o lead mudar de vendedor, o anterior
     * perde o acesso na hora); atribuida_a só vale para conversa sem oportunidade (ex.: iniciada pelo celular).
     */
    public static function escopoConversas(string $alias = 'c'): array
    {
        self::validarAlias($alias);
        if (self::ehGestor()) {
            return ['1=1', []];
        }
        $id = (int) Auth::id();
        return [
            "(($alias.oportunidade_id IS NULL AND $alias.atribuida_a = ?) OR $alias.oportunidade_id IN (SELECT id FROM oportunidades WHERE vendedor_id = ?))",
            [$id, $id],
        ];
    }

    /**
     * Tarefas (Etapa 9, troca de vendedor): tarefa de lead segue o lead. O vendedor vê todas as tarefas dos leads
     * que são dele hoje (pendentes e concluídas, inclusive as que o vendedor anterior concluiu) e as próprias sem lead.
     * Lead que passou para outro vendedor some para o anterior (mesma regra das conversas), exceto as tarefas
     * atribuídas a ele: o usuário sempre vê as tarefas que são dele, mesmo em lead de outro vendedor (item 16 das
     * ressalvas da Etapa 9, decisão da usuária). Nesses casos a tela mostra só nome e etapa do lead
     * (TarefaRepository::restringir); a ficha, a conversa e o telefone do lead continuam fechados para ele.
     */
    public static function escopoTarefas(string $alias = 't'): array
    {
        self::validarAlias($alias);
        if (self::ehGestor()) {
            return ['1=1', []];
        }
        $id = (int) Auth::id();
        // Perfil comercial: as tarefas de parcela (Financeiro) dos leads dele ficam com o gestor e não aparecem para ele.
        $semFinanceiro = self::ehComercial() ? " AND ($alias.automacao IS NULL OR $alias.automacao <> 'fin_parcela')" : '';
        return [
            "(($alias.usuario_id = ? OR $alias.oportunidade_id IN (SELECT id FROM oportunidades WHERE vendedor_id = ?))$semFinanceiro)",
            [$id, $id],
        ];
    }

    /**
     * Agenda (Etapa 9): compromisso com lead segue o vendedor do lead; sem lead, vale o responsável.
     * O gestor vê tudo.
     */
    public static function escopoCompromissos(string $alias = 'cp'): array
    {
        self::validarAlias($alias);
        if (self::ehGestor()) {
            return ['1=1', []];
        }
        $id = (int) Auth::id();
        return [
            "(($alias.oportunidade_id IS NULL AND $alias.responsavel = ?) OR $alias.oportunidade_id IN (SELECT id FROM oportunidades WHERE vendedor_id = ?))",
            [$id, $id],
        ];
    }

    /** Pedidos e assistências (Etapa 9): só dos leads do vendedor. */
    public static function escopoPedidos(string $alias = 'p'): array
    {
        self::validarAlias($alias);
        if (self::ehGestor()) {
            return ['1=1', []];
        }
        return ["$alias.oportunidade_id IN (SELECT id FROM oportunidades WHERE vendedor_id = ?)", [(int) Auth::id()]];
    }

    /** Bloqueia a rota para quem não é gestor. */
    public static function exigirGestor(): void
    {
        if (!self::ehGestor()) {
            if (Requisicao::querJson()) {
                Resposta::json(['ok' => false, 'erro' => 'Acesso negado.'], 403);
            }
            http_response_code(403);
            View::erro(403, 'Acesso negado', 'Esta área é só para o perfil gestor.');
            exit;
        }
    }

    private static function validarAlias(string $alias): void
    {
        if (!preg_match('/^[a-z_][a-z0-9_]{0,20}$/', $alias)) {
            throw new InvalidArgumentException('Alias inválido');
        }
    }
}
