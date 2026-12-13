<?php
// Contatos (tabela contatos). Exclusão lógica por excluido_em; mesclados apontam para o contato principal.
declare(strict_types=1);

final class ContatoRepository
{
    public const CAMPOS_EDITAVEIS = ['nome', 'whatsapp', 'whatsapp_variante', 'email', 'cidade', 'uf', 'bairro', 'cep', 'endereco', 'aniversario', 'cliente_recorrente', 'consentimento_origem', 'observacoes'];

    public static function buscar(int $id, bool $incluirExcluidos = false): ?array
    {
        $sql = 'SELECT * FROM contatos WHERE id = ?' . ($incluirExcluidos ? '' : ' AND excluido_em IS NULL');
        return Db::linha($sql, [$id]);
    }

    /**
     * Procura pelo WhatsApp testando as duas variantes (com e sem o 9º dígito).
     * Se achar um contato mesclado, devolve o contato principal.
     */
    public static function buscarPorWhatsapp(string $e164): ?array
    {
        $numeros = array_values(array_filter([$e164, Telefone::variante($e164)]));
        $marc = implode(',', array_fill(0, count($numeros), '?'));
        $c = Db::linha(
            "SELECT * FROM contatos WHERE (whatsapp IN ($marc) OR whatsapp_variante IN ($marc)) ORDER BY excluido_em IS NULL DESC, id LIMIT 1",
            array_merge($numeros, $numeros)
        );
        // Segue a cadeia de mesclagem (no máximo 5 saltos, contra laço)
        for ($i = 0; $c && $c['contato_mesclado_em_id'] !== null && $i < 5; $i++) {
            $c = Db::linha('SELECT * FROM contatos WHERE id = ?', [(int) $c['contato_mesclado_em_id']]);
        }
        return $c && $c['excluido_em'] === null ? $c : null;
    }

    /** Lista com busca, filtros e paginação. Devolve [linhas, total]. */
    public static function listar(array $f, int $pagina, int $porPagina = 25): array
    {
        $where = ['c.excluido_em IS NULL'];
        $p = [];
        if (($f['q'] ?? '') !== '') {
            $q = '%' . self::escaparLike($f['q']) . '%';
            $digitos = preg_replace('/\D/', '', $f['q']);
            $cond = 'c.nome LIKE ? OR c.email LIKE ?';
            $p[] = $q;
            $p[] = $q;
            if (strlen($digitos) >= 4) {
                $cond .= ' OR c.whatsapp LIKE ? OR c.whatsapp_variante LIKE ?';
                $p[] = '%' . $digitos . '%';
                $p[] = '%' . $digitos . '%';
            }
            $where[] = "($cond)";
        }
        if (($f['cidade'] ?? '') !== '') {
            $where[] = 'c.cidade = ?';
            $p[] = $f['cidade'];
        }
        if (($f['recorrente'] ?? '') === '1') {
            $where[] = 'c.cliente_recorrente = 1';
        }
        // Perfil vendedor: só contatos com oportunidade dele
        [$esc, $pe] = Acesso::escopoLeads('o');
        if ($esc !== '1=1') {
            $where[] = "EXISTS (SELECT 1 FROM oportunidades o WHERE o.contato_id = c.id AND o.excluido_em IS NULL AND $esc)";
            $p = array_merge($p, $pe);
        }
        $w = implode(' AND ', $where);
        $total = (int) Db::valor("SELECT COUNT(*) FROM contatos c WHERE $w", $p);
        $offset = max(0, ($pagina - 1) * $porPagina);
        // A contagem também segue o escopo: o vendedor conta só as oportunidades dele
        [$escQtd, $pQtd] = Acesso::escopoLeads('o2');
        $linhas = Db::todas(
            "SELECT c.id, c.nome, c.whatsapp, c.email, c.cidade, c.uf, c.cliente_recorrente, c.criado_em,
                    (SELECT COUNT(*) FROM oportunidades o2 WHERE o2.contato_id = c.id AND o2.excluido_em IS NULL AND $escQtd) AS qtd_oportunidades
             FROM contatos c WHERE $w ORDER BY c.nome LIMIT $porPagina OFFSET $offset",
            array_merge($pQtd, $p)
        );
        return [$linhas, $total];
    }

    /** Cidades do filtro. Etapa 8 (segurança): o vendedor vê só as cidades dos contatos com oportunidade dele. */
    public static function cidades(): array
    {
        [$esc, $p] = Acesso::escopoLeads('o');
        $doVendedor = $esc === '1=1' ? '' : " AND EXISTS (SELECT 1 FROM oportunidades o WHERE o.contato_id = c.id AND o.excluido_em IS NULL AND $esc)";
        return Db::todas("SELECT DISTINCT c.cidade FROM contatos c WHERE c.excluido_em IS NULL AND c.cidade IS NOT NULL AND c.cidade <> ''$doVendedor ORDER BY c.cidade LIMIT 500", $p);
    }

    public static function criar(array $d): int
    {
        $campos = array_intersect_key($d, array_flip(self::CAMPOS_EDITAVEIS));
        $campos['criado_em'] = agora_utc();
        $campos['atualizado_em'] = agora_utc();
        $cols = implode(', ', array_keys($campos));
        $marc = implode(', ', array_fill(0, count($campos), '?'));
        Db::q("INSERT INTO contatos ($cols) VALUES ($marc)", array_values($campos));
        return Db::ultimoId();
    }

    public static function atualizar(int $id, array $d): void
    {
        $campos = array_intersect_key($d, array_flip(self::CAMPOS_EDITAVEIS));
        if (!$campos) {
            return;
        }
        $sets = implode(', ', array_map(static fn($c) => "$c = ?", array_keys($campos)));
        Db::q("UPDATE contatos SET $sets, atualizado_em = ? WHERE id = ?", array_merge(array_values($campos), [agora_utc(), $id]));
    }

    /** Busca rápida para mesclar/venda presencial (nome ou telefone). */
    public static function buscaRapida(string $termo, int $limite = 10): array
    {
        [$linhas] = self::listar(['q' => $termo], 1, $limite);
        return $linhas;
    }

    public static function escaparLike(string $s): string
    {
        return addcslashes($s, '%_\\');
    }
}
