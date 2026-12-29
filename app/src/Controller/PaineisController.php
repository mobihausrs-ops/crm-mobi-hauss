<?php
// Etapa 7: painéis de tráfego e atendimento, exportação CSV de cada tabela e metas do mês.
// Gestor e vendedor abrem os painéis; o vendedor vê só o próprio escopo (Acesso::escopoLeads) e nunca recebe
// investimento, custos ou ROAS (não são calculados para ele: nem no HTML, nem no JSON dos gráficos, nem no CSV).
declare(strict_types=1);

final class PaineisController
{
    // ------------------------------------------------------------------ telas

    public static function trafego(): void
    {
        $f = PainelFiltro::daRequisicao($_GET);
        [$d, $geradoEm] = self::dadosTrafego($f);
        View::render('paineis/trafego', self::comum($f, $geradoEm) + [
            'titulo' => 'Painel de tráfego', 'menuAtivo' => 'trafego', 'd' => $d,
        ]);
    }

    public static function atendimento(): void
    {
        $f = PainelFiltro::daRequisicao($_GET);
        [$d, $geradoEm] = self::dadosAtendimento($f);
        View::render('paineis/atendimento', self::comum($f, $geradoEm) + [
            'titulo' => 'Painel de atendimento', 'menuAtivo' => 'atendimento', 'd' => $d,
            'campanhas' => self::campanhasDoFiltro(),
        ]);
    }

    /** Etapa 9: painel de pós-venda (gestor e vendedor, no escopo; nenhum valor em reais). */
    public static function posvenda(): void
    {
        $f = PainelFiltro::daRequisicao($_GET);
        $f['campanha'] = null;
        [$d, $geradoEm] = PainelCache::obter('posvenda', self::chaveCache($f), static fn() => PainelPosVenda::dados($f));
        View::render('paineis/posvenda', self::comum($f, $geradoEm) + [
            'titulo' => 'Painel de pós-venda', 'menuAtivo' => 'posvenda', 'd' => $d,
        ]);
    }

    private static function comum(array $f, string $geradoEm): array
    {
        return [
            'f' => $f,
            'qs' => http_build_query(PainelFiltro::consulta($f)),
            'geradoEm' => $geradoEm,
            'funis' => Db::todas('SELECT id, nome FROM funis WHERE ativo = 1 ORDER BY ordem, nome'),
            'linhas' => ListaRepository::doTipo('linha', true),
            'origens' => ListaRepository::doTipo('origem', true),
            'scriptsExtras' => ['js/painel.js'],
            'usaChart' => true,
        ];
    }

    /** Campanhas para o filtro do atendimento (só nomes; o vendedor vê as que aparecem nos leads dele). */
    private static function campanhasDoFiltro(): array
    {
        [$esc, $p] = Acesso::escopoLeads('o');
        return Db::todas(
            "SELECT DISTINCT o.campanha_id AS id, COALESCE(c.nome, CONCAT('Campanha ', o.campanha_id)) AS nome
             FROM oportunidades o LEFT JOIN meta_campanhas c ON c.id = o.campanha_id
             WHERE o.campanha_id IS NOT NULL AND o.excluido_em IS NULL AND o.is_teste = 0 AND $esc ORDER BY nome LIMIT 300",
            $p
        );
    }

    private static function chaveCache(array $f): array
    {
        return PainelFiltro::consulta($f) + ['de' => $f['de'], 'ate' => $f['ate']];
    }

    private static function dadosTrafego(array $f): array
    {
        $f['campanha'] = null; // o painel de tráfego já abre por campanha
        return PainelCache::obter('trafego', self::chaveCache($f), static fn() => PainelTrafego::dados($f));
    }

    private static function dadosAtendimento(array $f): array
    {
        return PainelCache::obter('atendimento', self::chaveCache($f), static fn() => PainelAtendimento::dados($f));
    }

    // ------------------------------------------------------------------ CSV

    public static function csvTrafego(): void
    {
        $f = PainelFiltro::daRequisicao($_GET);
        $f['campanha'] = null;
        [$d] = self::dadosTrafego($f);
        $fin = (bool) $d['financeiro'];
        $semCusto = !empty($d['sem_custo']);
        $obsSemCusto = ['Observação: custos e ROAS vazios porque o filtro de funil ou origem está ativo e o investimento (Meta) não tem esse filtro. O investimento é o total sem esse filtro.'];
        $tabela = is_string($_GET['tabela'] ?? null) ? $_GET['tabela'] : '';
        $linhas = [];
        switch ($tabela) {
            case 'indicadores':
                $linhas[] = ['Indicador', 'Período (' . PainelFiltro::rotulo($f['de'], $f['ate']) . ')', 'Período anterior (' . PainelFiltro::rotulo($f['ant_de'], $f['ant_ate']) . ')', 'Observação'];
                foreach ($d['cartoes'] as $c) {
                    $linhas[] = [$c['rotulo'], self::csvValor($c['valor'], $c['formato']), self::csvValor($c['anterior'], $c['formato']), $c['nota']];
                }
                break;
            case 'funil':
                $linhas[] = ['Etapa', 'Quantidade', 'Passagem da etapa anterior (%)', 'Observação'];
                foreach ($d['funil'] as $i => $e) {
                    $obs = $e['nota'] ?? '';
                    if ($i === 0) {
                        $obs = 'funil pela data do lead (leads criados no período e até onde chegaram)';
                    }
                    $linhas[] = [$e['rotulo'], $e['n'], PainelFormato::csv($e['taxa'], 1), $obs];
                }
                break;
            case 'campanhas':
                $cab = ['Nível', 'Campanha / conjunto / anúncio', 'ID'];
                if ($fin) {
                    $cab = array_merge($cab, ['Investimento', 'Conversas (Meta)']);
                }
                $cab = array_merge($cab, ['Leads', 'Qualificados', 'Orçamentos', 'Vendas', 'Faturamento']);
                if ($fin) {
                    $cab = array_merge($cab, ['Custo por lead qualificado', 'Custo por venda', 'ROAS', 'ROAS x meta']);
                }
                $linhas[] = $cab;
                $add = static function (array $x) use (&$linhas, $fin): void {
                    $l = [ucfirst($x['nivel']), $x['nome'], $x['id']];
                    if ($fin) {
                        $l = array_merge($l, [PainelFormato::csv($x['investimento']), $x['conversas']]);
                    }
                    $l = array_merge($l, [$x['leads'], $x['qualificados'], $x['orcamentos'], $x['vendas'], PainelFormato::csv($x['faturamento'])]);
                    if ($fin) {
                        $l = array_merge($l, [PainelFormato::csv($x['custo_qualificado']), PainelFormato::csv($x['custo_venda']), PainelFormato::csv($x['roas']),
                            $x['roas_meta'] === null ? '' : ($x['roas_meta'] === 'acima' ? 'acima da meta' : 'abaixo da meta')]);
                    }
                    $linhas[] = $l;
                };
                foreach ($d['campanhas']['linhas'] as $c) {
                    $add($c);
                    foreach ($c['filhos'] as $j) {
                        $add($j);
                        foreach ($j['filhos'] as $a) {
                            $add($a);
                        }
                    }
                }
                $add($d['campanhas']['total']);
                if ($semCusto) {
                    $linhas[] = $obsSemCusto;
                }
                break;
            case 'diario':
                $linhas[] = array_merge(['Dia'], $fin ? ['Investimento'] : [], ['Leads qualificados', 'Vendas']);
                foreach ($d['diario'] as $x) {
                    $linhas[] = array_merge([date('d/m/Y', strtotime($x['dia']))], $fin ? [PainelFormato::csv($x['investimento'])] : [], [$x['qualificados'], $x['vendas']]);
                }
                break;
            case 'linhas':
                $linhas[] = array_merge(['Linha'], $fin ? ['Investimento atribuído'] : [], ['Vendas', 'Faturamento (rateado)', 'Ticket médio'],
                    $fin ? ['Faturamento de anúncio', 'ROAS', 'Margem (%)', 'ROAS sobre margem'] : []);
                foreach ($d['linhas'] as $x) {
                    $linhas[] = array_merge([$x['nome']], $fin ? [PainelFormato::csv($x['investimento'])] : [],
                        [$x['vendas'], PainelFormato::csv($x['faturamento']), PainelFormato::csv($x['ticket'])],
                        $fin ? [PainelFormato::csv($x['faturamento_anuncio']), PainelFormato::csv($x['roas']), PainelFormato::csv($x['margem']), PainelFormato::csv($x['roas_margem'])] : []);
                }
                if ($semCusto) {
                    $linhas[] = $obsSemCusto;
                }
                break;
            default:
                http_response_code(404);
                View::erro(404, 'Tabela não encontrada', 'Escolha uma tabela do painel para exportar.');
                return;
        }
        self::enviarCsv('painel-trafego-' . $tabela . '-' . $f['de'] . '-a-' . $f['ate'], $linhas, $tabela);
    }

    public static function csvAtendimento(): void
    {
        $f = PainelFiltro::daRequisicao($_GET);
        [$d] = self::dadosAtendimento($f);
        $tabela = is_string($_GET['tabela'] ?? null) ? $_GET['tabela'] : '';
        $linhas = [];
        switch ($tabela) {
            case 'indicadores':
                $linhas[] = ['Indicador', 'Período (' . PainelFiltro::rotulo($f['de'], $f['ate']) . ')', 'Período anterior (' . PainelFiltro::rotulo($f['ant_de'], $f['ant_ate']) . ')', 'Observação'];
                foreach ($d['cartoes'] as $c) {
                    $linhas[] = [$c['rotulo'], self::csvValor($c['valor'], $c['formato']), self::csvValor($c['anterior'], $c['formato']), $c['nota']];
                }
                break;
            case 'faixas':
                $linhas[] = ['Tempo da 1ª resposta', 'Leads', 'Vendas', 'Taxa de fechamento (%)', 'Taxa no período anterior (%)'];
                foreach ($d['faixas'] as $x) {
                    $linhas[] = [$x['faixa'], $x['leads'], $x['vendas'], PainelFormato::csv($x['taxa'], 1), PainelFormato::csv($x['taxa_anterior'], 1)];
                }
                break;
            case 'calor':
                $linhas[] = array_merge(['Dia'], array_map(static fn($h) => sprintf('%02dh', $h), range(0, 23)), ['Total']);
                foreach ($d['calor']['linhas'] as $x) {
                    $linhas[] = array_merge([$x['dia']], $x['horas'], [array_sum($x['horas'])]);
                }
                break;
            case 'perda':
            case 'nao_qualificado':
                $linhas[] = ['Motivo', 'Leads', '% do total', 'Período anterior'];
                foreach ($d['motivos'][$tabela] as $x) {
                    $linhas[] = [$x['motivo'], $x['n'], PainelFormato::csv($x['pct'], 1), $x['anterior']];
                }
                break;
            case 'etapas':
                $linhas[] = ['Funil', 'Etapa', 'Leads que chegaram', 'Conversão da etapa anterior (%)', 'Tempo médio na etapa (dias)', 'Passagens medidas'];
                foreach ($d['etapas'] as $fu) {
                    foreach ($fu['etapas'] as $x) {
                        $linhas[] = [$fu['funil'], $x['etapa'], $x['chegaram'], PainelFormato::csv($x['taxa'], 1), PainelFormato::csv($x['dias'], 1), $x['passagens']];
                    }
                }
                break;
            case 'vendedores':
                if ($d['vendedores'] === null) {
                    http_response_code(404);
                    View::erro(404, 'Tabela não disponível', 'O bloco por vendedor aparece quando houver mais de um usuário.');
                    return;
                }
                $linhas[] = ['Vendedor', 'Leads', 'Tempo médio da 1ª resposta (min)', '% no prazo', 'Vendas', 'Faturamento', 'Conversão (%)'];
                foreach ($d['vendedores'] as $x) {
                    $linhas[] = [$x['nome'], $x['leads'], PainelFormato::csv($x['media'], 0), PainelFormato::csv($x['no_prazo'], 1), $x['vendas'], PainelFormato::csv($x['faturamento']), PainelFormato::csv($x['conversao'], 1)];
                }
                break;
            default:
                http_response_code(404);
                View::erro(404, 'Tabela não encontrada', 'Escolha uma tabela do painel para exportar.');
                return;
        }
        self::enviarCsv('painel-atendimento-' . $tabela . '-' . $f['de'] . '-a-' . $f['ate'], $linhas, $tabela);
    }

    private static function csvValor(mixed $v, string $fmt): string
    {
        return match ($fmt) {
            'moeda', 'roas' => PainelFormato::csv($v, 2),
            'pct', 'dias' => PainelFormato::csv($v, 1),
            default => PainelFormato::csv($v, 0),
        };
    }

    /** CSV com ";", UTF-8 com BOM e proteção contra fórmula (=, +, -, @) em toda célula. */
    private static function enviarCsv(string $nome, array $linhas, string $tabela): void
    {
        Auditoria::registrar('painel_exportado', 'paineis', null, ['arquivo' => $nome]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9_.-]/', '', $nome) . '.csv"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($linhas as $l) {
            fputcsv($out, array_map([LeadsController::class, 'celula'], $l), ';', '"', '');
        }
        fclose($out);
    }

    // ------------------------------------------------------------------ metas (Configurações > Metas e painéis)

    public static function dadosAba(): array
    {
        $mesAtual = substr(Periodo::hojeLocal(), 0, 7);
        $editar = is_string($_GET['mes'] ?? null) && Periodo::mesValido($_GET['mes']) ? $_GET['mes'] : $mesAtual;
        return [
            'metas' => Db::todas('SELECT id, mes, meta_vendas_qtd, meta_vendas_valor FROM metas WHERE usuario_id IS NULL ORDER BY mes DESC LIMIT 36'),
            'metaEditar' => Db::linha('SELECT mes, meta_vendas_qtd, meta_vendas_valor FROM metas WHERE usuario_id IS NULL AND mes = ?', [$editar])
                ?? ['mes' => $editar, 'meta_vendas_qtd' => null, 'meta_vendas_valor' => null],
            'mesAtual' => $mesAtual,
            'metaRoas' => (string) ConfiguracaoRepository::get('painel_meta_roas', ''),
            'precoMsg' => (string) ConfiguracaoRepository::get('painel_whatsapp_preco_msg', ''),
            'linhasMargem' => ListaRepository::doTipo('linha'),
            'tiposMargem' => ListaRepository::doTipo('tipo_produto'), // margem por segmento (16/12/2026)
        ];
    }

    public static function salvarMeta(): void
    {
        Acesso::exigirGestor();
        $mes = post_texto('mes', 7);
        if (!Periodo::mesValido($mes)) {
            self::voltarMetas('Escolha um mês válido.');
        }
        $qtdTxt = post_texto('meta_vendas_qtd', 10);
        $valorTxt = post_texto('meta_vendas_valor', 20);
        $qtd = null;
        if ($qtdTxt !== '') {
            if (!preg_match('/^\d{1,6}$/', $qtdTxt)) {
                self::voltarMetas('A meta de quantidade deve ser um número inteiro (ex.: 12).', $mes);
            }
            $qtd = (int) $qtdTxt;
        }
        $valor = null;
        if ($valorTxt !== '') {
            $valor = OportunidadeService::valor($valorTxt);
            if ($valor === null) {
                self::voltarMetas('Informe o valor da meta como 150.000,00.', $mes);
            }
        }
        if ($qtd === null && $valor === null) {
            self::voltarMetas('Preencha a quantidade, o valor ou os dois.', $mes);
        }
        Db::q(
            'INSERT INTO metas (mes, usuario_id, meta_vendas_qtd, meta_vendas_valor, criado_em, atualizado_em) VALUES (?, NULL, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE meta_vendas_qtd = VALUES(meta_vendas_qtd), meta_vendas_valor = VALUES(meta_vendas_valor), atualizado_em = VALUES(atualizado_em)',
            [$mes, $qtd, $valor, agora_utc(), agora_utc()]
        );
        Auditoria::registrar('meta_salva', 'metas', $mes, ['qtd' => $qtd, 'valor' => $valor]);
        PainelCache::limpar();
        Flash::sucesso('Meta de ' . self::mesBr($mes) . ' salva.');
        redirecionar('/configuracoes?aba=metas&mes=' . $mes);
    }

    public static function apagarMeta(): void
    {
        Acesso::exigirGestor();
        $mes = post_texto('mes', 7);
        if (!Periodo::mesValido($mes)) {
            self::voltarMetas('Mês inválido.');
        }
        Db::q('DELETE FROM metas WHERE mes = ? AND usuario_id IS NULL', [$mes]);
        Auditoria::registrar('meta_apagada', 'metas', $mes);
        PainelCache::limpar();
        Flash::sucesso('Meta de ' . self::mesBr($mes) . ' apagada.');
        redirecionar('/configuracoes?aba=metas');
    }

    public static function salvarConfig(): void
    {
        Acesso::exigirGestor();
        $roas = str_replace(',', '.', post_texto('painel_meta_roas', 10));
        if ($roas !== '' && (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $roas) || (float) $roas <= 0)) {
            self::voltarMetas('A meta de ROAS deve ser um número maior que zero, como 4 ou 3,5 (ou fique vazia).');
        }
        $preco = post_texto('painel_whatsapp_preco_msg', 12);
        if ($preco !== '') {
            $p = str_replace(',', '.', $preco);
            if (!preg_match('/^\d{1,3}(\.\d{1,4})?$/', $p) || (float) $p <= 0) {
                self::voltarMetas('O preço por mensagem deve ser um valor como 0,35 (ou fique vazio).');
            }
            $preco = $p;
        }
        ConfiguracaoRepository::set('painel_meta_roas', $roas);
        ConfiguracaoRepository::set('painel_whatsapp_preco_msg', $preco);
        Auditoria::registrar('painel_config_salva', 'configuracoes', null, ['meta_roas' => $roas, 'preco_msg' => $preco]);
        PainelCache::limpar();
        Flash::sucesso('Configuração dos painéis salva.');
        redirecionar('/configuracoes?aba=metas');
    }

    public static function mesBr(string $mes): string
    {
        $nomes = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        return $nomes[(int) substr($mes, 5, 2)] . '/' . substr($mes, 0, 4);
    }

    private static function voltarMetas(string $erro, ?string $mes = null): never
    {
        Flash::erro($erro);
        redirecionar('/configuracoes?aba=metas' . ($mes ? '&mes=' . $mes : ''));
    }
}
