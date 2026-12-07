<?php
// Lista de leads com filtros e exportação CSV; lista de finalizados do mês.
declare(strict_types=1);

final class LeadsController
{
    public static function index(): void
    {
        $f = self::filtros();
        $pagina = max(1, (int) ($_GET['p'] ?? 1));
        [$leads, $total] = OportunidadeRepository::listar($f, $pagina, 50);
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
        [$leads] = OportunidadeRepository::listar($f, 1, 0);
        Auditoria::registrar('leads_exportados', 'oportunidades', null, ['qtd' => count($leads)]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="leads-' . gmdate('Y-m-d') . '.csv"');
        header('Cache-Control: private, no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $linha = static function (array $campos) use ($out): void {
            fputcsv($out, array_map([self::class, 'celula'], $campos), ';', '"', '');
        };
        $linha(['ID', 'Criado em', 'Nome', 'WhatsApp', 'E-mail', 'Cidade', 'UF', 'Funil', 'Etapa', 'Linha', 'Origem', 'Campanha', 'Qualificado', 'Valor orçamento', 'Valor venda', 'Data venda', 'Teste']);
        foreach ($leads as $l) {
            $linha([
                $l['id'], data_br($l['criado_em']), $l['contato_nome'], preg_replace('/\D/', '', (string) $l['whatsapp']), $l['email'],
                $l['cidade'], $l['uf'], $l['funil'], $l['etapa'], $l['linha'], $l['origem'], $l['campanha'],
                $l['qualificado'] === null ? '' : ((int) $l['qualificado'] ? 'Sim' : 'Não'),
                self::numero($l['valor_orcamento']), self::numero($l['valor_venda']),
                $l['data_venda'] ? date('d/m/Y', strtotime($l['data_venda'])) : '', (int) $l['is_teste'] ? 'Sim' : 'Não',
            ]);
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
        $q = (string) ($_GET['qualificado'] ?? '');
        $f['qualificado'] = in_array($q, ['0', '1', 'nao_avaliado'], true) ? $q : '';
        return $f;
    }
}
