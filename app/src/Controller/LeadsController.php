<?php
// Lista de leads com filtros e exportação CSV; lista de finalizados do mês.
declare(strict_types=1);

final class LeadsController
{
    public static function index(): void
    {
        $f = self::filtros();
        $pagina = min(10000, max(1, (int) ($_GET['p'] ?? 1)));
        [$leads, $total] = OportunidadeRepository::listar($f, $pagina, 50);
        if (!$leads && $pagina > 1 && $total > 0) {
            redirecionar('/leads?' . http_build_query(array_filter($f, static fn($v) => $v !== '') + ['p' => (int) ceil($total / 50)]));
        }
        View::render('leads/index', [
            'titulo' => 'Leads', 'menuAtivo' => 'leads', 'f' => $f, 'leads' => $leads, 'total' => $total,
            'pagina' => $pagina, 'porPagina' => 50,
            'funis' => FunilRepository::todos(),
            'etapas' => $f['funil'] !== '' ? EtapaRepository::doFunil((int) $f['funil']) : [],
            'linhas' => ListaRepository::doTipo('linha'), 'origens' => ListaRepository::doTipo('origem'),
            'campanhas' => Db::todas('SELECT id, nome FROM meta_campanhas ORDER BY nome LIMIT 500'),
        ]);
    }

    /** CSV para Excel: separador ";", UTF-8 com BOM, proteção contra fórmulas. */
    public static function csv(): void
    {
        $f = self::filtros();
        $qtd = (int) OportunidadeRepository::listar($f, 1, 1)[1];
        Auditoria::registrar('leads_exportados', 'oportunidades', null, ['qtd' => $qtd]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="leads-' . gmdate('Y-m-d') . '.csv"');
        header('Cache-Control: private, no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $linha = static function (array $campos) use ($out): void {
            fputcsv($out, array_map([self::class, 'celula'], $campos), ';', '"', '');
        };
        $linha(['ID', 'Criado em', 'Nome', 'WhatsApp', 'E-mail', 'Cidade', 'UF', 'Funil', 'Etapa', 'Linha', 'Origem', 'Campanha', 'Qualificado', 'Valor orçamento', 'Valor venda', 'Data venda', 'Teste']);
        // Em lotes de 1000 para não estourar a memória da hospedagem compartilhada
        for ($pagina = 1; ($pagina - 1) * 1000 < $qtd; $pagina++) {
            foreach (OportunidadeRepository::listar($f, $pagina, 1000)[0] as $l) {
                $linha([
                    // WhatsApp formatado (texto): número puro vira notação científica no Excel
                    $l['id'], data_br($l['criado_em']), $l['contato_nome'], ltrim(Telefone::formatar($l['whatsapp']), '+'), $l['email'],
                    $l['cidade'], $l['uf'], $l['funil'], $l['etapa'], $l['linha'], $l['origem'], $l['campanha'],
                    $l['qualificado'] === null ? '' : ((int) $l['qualificado'] ? 'Sim' : 'Não'),
                    self::numero($l['valor_orcamento']), self::numero($l['valor_venda']),
                    $l['data_venda'] ? date('d/m/Y', strtotime($l['data_venda'])) : '', (int) $l['is_teste'] ? 'Sim' : 'Não',
                ]);
            }
        }
        fclose($out);
    }

    public static function finalizados(): void
    {
        $mes = (string) ($_GET['mes'] ?? '');
        if (!Periodo::mesValido($mes)) {
            $mes = substr(Periodo::hojeLocal(), 0, 7);
        }
        [$ganhos, $perdidos] = OportunidadeRepository::finalizadosDoMes($mes);
        View::render('leads/finalizados', ['titulo' => 'Finalizados', 'menuAtivo' => 'leads', 'mes' => $mes, 'ganhos' => $ganhos, 'perdidos' => $perdidos]);
    }

    /** Evita que o Excel execute fórmulas vindas de dados digitados (=, +, -, @). */
    public static function celula(mixed $v): string
    {
        $s = (string) ($v ?? '');
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $s = "'" . $s;
        }
        return $s;
    }

    private static function numero(?string $v): string
    {
        return $v === null ? '' : number_format((float) $v, 2, ',', '');
    }

    private static function filtros(): array
    {
        $f = KanbanController::filtros();
        $f['funil'] = ctype_digit((string) ($_GET['funil'] ?? '')) ? (string) $_GET['funil'] : '';
        $f['etapa'] = ctype_digit((string) ($_GET['etapa'] ?? '')) ? (string) $_GET['etapa'] : '';
        $f['alerta'] = in_array($_GET['alerta'] ?? '', ['sem_atendimento', 'parada'], true) ? (string) $_GET['alerta'] : '';
        $q = (string) ($_GET['qualificado'] ?? '');
        $f['qualificado'] = in_array($q, ['0', '1', 'nao_avaliado'], true) ? $q : '';
        return $f;
    }
}
