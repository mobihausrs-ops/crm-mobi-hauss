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

    /** Tarefas: o vendedor vê só as dele. */
    public static function escopoTarefas(string $alias = 't'): array
    {
        self::validarAlias($alias);
        if (self::ehGestor()) {
            return ['1=1', []];
        }
        return ["$alias.usuario_id = ?", [(int) Auth::id()]];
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
