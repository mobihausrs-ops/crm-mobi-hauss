<?php
// Tela Campanhas (Etapa 5, só gestor): árvore Campanha > Conjunto > Anúncio com investimento, conversas (Meta)
// e leads no CRM; linha e frase inicial editáveis; conferência "Conversas Meta x leads"; leads sem origem;
// "Sincronizar agora" e carga inicial em lotes.
declare(strict_types=1);

final class CampanhasController
{
    private const MAX_DIAS_PERIODO = 400;

    public static function index(): void
    {
        Acesso::exigirGestor();
        [$de, $ate, $aviso] = self::periodo();
        $filtro = is_string($_GET['status'] ?? null) && isset(MetaRepository::FILTROS_STATUS[$_GET['status']]) ? $_GET['status'] : 'todos';
        $pagina = max(1, min(10000, (int) ($_GET['p'] ?? 1)));
        $arvore = MetaRepository::arvore($de, $ate, $filtro);
        [$semOrigem, $totalSemOrigem] = MetaRepository::semOrigem($de, $ate, $pagina);
        $ultima = Db::linha("SELECT tipo, ok, resumo, erro, iniciado_em, terminado_em FROM meta_sync_execucoes WHERE tipo IN ('estrutura','insights','carga') ORDER BY id DESC LIMIT 1");
        $qs = http_build_query(['de' => $de, 'ate' => $ate, 'status' => $filtro]);
        View::render('campanhas/index', [
            'titulo' => 'Campanhas',
            'menuAtivo' => 'campanhas',
            'scriptsExtras' => ['js/campanhas.js'],
            'de' => $de, 'ate' => $ate, 'filtro' => $filtro, 'avisoPeriodo' => $aviso,
            'arvore' => $arvore,
            'semOrigem' => $semOrigem, 'totalSemOrigem' => $totalSemOrigem, 'pagina' => $pagina,
            'linhas' => ListaRepository::doTipo('linha', true),
            'campanhasSel' => MetaRepository::campanhasParaSelecao(),
            'alerta' => MetaAdsConfig::alerta(),
            'configurado' => MetaAdsConfig::configurado(),
            'pausadoAte' => MetaAdsConfig::pausadoAte(),
            'ultimaSync' => $ultima,
            'insightsAte' => Db::valor('SELECT MAX(data) FROM meta_insights_diarios'),
            'diasSemInsights' => MetaSync::diasSemInsights(),
            'voltar' => '/campanhas?' . $qs,
            'qs' => $qs,
        ]);
    }

    /** Salva linha (campanha, conjunto ou anúncio) e frase inicial (só campanha: atribuição plano B da Etapa 4). */
    public static function salvar(): void
    {
        Acesso::exigirGestor();
        $volta = self::voltar();
        $nivel = post_texto('nivel', 10);
        $id = post_texto('id', 32);
        $tabelas = ['campanha' => 'meta_campanhas', 'conjunto' => 'meta_conjuntos', 'anuncio' => 'meta_anuncios'];
        if (!isset($tabelas[$nivel]) || !preg_match('/^\d{1,32}$/', $id)) {
            Retorno::erro('Item inválido.', $volta);
        }
        $tabela = $tabelas[$nivel];
        $atual = Db::linha("SELECT id, nome, linha_id, frase_inicial FROM $tabela WHERE id = ?", [$id]);
        if (!$atual) {
            Retorno::erro('Item não encontrado. Sincronize de novo.', $volta, 404);
        }
        $linha = post_int('linha_id');
        if ($linha !== null && $linha > 0) {
            if (!Db::valor("SELECT 1 FROM listas WHERE id = ? AND tipo = 'linha'", [$linha])) {
                Retorno::erro('Linha inválida.', $volta);
            }
        } else {
            $linha = null;
        }
        $frase = $atual['frase_inicial'];
        if ($nivel === 'campanha') {
            $frase = trim((string) preg_replace('/\s+/u', ' ', post_texto('frase_inicial', 255)));
            $erro = self::validarFrase($frase, $id);
            if ($erro !== null) {
                Retorno::erro($erro, $volta, 422, ['campo' => 'frase_inicial']);
            }
            $frase = $frase !== '' ? $frase : null;
        }
        Db::q("UPDATE $tabela SET linha_id = ?, frase_inicial = ? WHERE id = ?", [$linha, $frase, $id]);
        Auditoria::registrar('meta_' . $nivel . '_editado', $tabela, $id, [
            'antes' => ['linha' => $atual['linha_id'], 'frase' => $atual['frase_inicial']],
            'depois' => ['linha' => $linha, 'frase' => $frase],
        ]);
        PainelCache::limpar(); // a linha da campanha/conjunto/anúncio muda o investimento por linha
        Retorno::ok('Alterações salvas em "' . $atual['nome'] . '".', $volta);
    }

    /**
     * Frase inicial (pendência da Etapa 4): vazia (remove) ou, no texto normalizado pelo mesmo normalizador da
     * atribuição da Etapa 4 (texto_normalizado: minúsculas, sem acento, só letras e números), com pelo menos
     * 3 palavras de 2 ou mais letras ou 15 letras/números; e diferente da frase de outra campanha, para a atribuição
     * não ficar ambígua. Ex.: "Olá!!!!!!!!!!!!" e "a b c" são recusadas.
     */
    public static function validarFrase(string $frase, string $campanhaId): ?string
    {
        if ($frase === '') {
            return null;
        }
        $norm = texto_normalizado($frase);
        if ($norm === '') {
            return 'A frase inicial precisa ter letras ou números.';
        }
        if (!frase_inicial_suficiente($norm)) {
            return 'A frase inicial precisa ter pelo menos 3 palavras ou 15 letras e números (sem contar pontuação e espaços; palavras de 2 ou mais letras). Use a mensagem pronta do anúncio, diferente por campanha; nunca uma saudação genérica.';
        }
        foreach (Db::todas("SELECT id, nome, frase_inicial FROM meta_campanhas WHERE frase_inicial IS NOT NULL AND frase_inicial <> '' AND id <> ?", [$campanhaId]) as $c) {
            if (texto_normalizado((string) $c['frase_inicial']) === $norm) {
                return 'Esta frase já está na campanha "' . $c['nome'] . '". Use uma frase diferente para cada campanha.';
            }
        }
        return null;
    }

    public static function sincronizar(): void
    {
        Acesso::exigirGestor();
        $volta = self::voltar();
        if (!MetaAdsConfig::configurado()) {
            Retorno::erro('Token da Meta não configurado: preencha meta_ads.token em app/config.php.', $volta);
        }
        @set_time_limit(300);
        $r = MetaSync::sincronizarAgora(Auth::id());
        Auditoria::registrar('meta_sincronizar_agora', 'meta_sync_execucoes', null, ['ok' => $r['ok']]);
        if (!$r['ok']) {
            Retorno::erro('Não foi possível sincronizar: ' . $r['erro'], $volta);
        }
        Retorno::ok($r['msg'], $volta);
    }

    public static function cargaIniciar(): void
    {
        Acesso::exigirGestor();
        $volta = self::voltar('/configuracoes?aba=meta');
        if (!MetaAdsConfig::configurado()) {
            Retorno::erro('Token da Meta não configurado: preencha meta_ads.token em app/config.php.', $volta);
        }
        $dias = post_int('dias');
        if ($dias === null || $dias < 1 || $dias > 365) {
            Retorno::erro('Informe de 1 a 365 dias.', $volta);
        }
        $atual = MetaSync::carga();
        if ($atual && $atual['status'] === 'andamento') {
            Retorno::erro('Já existe uma carga em andamento.', $volta, 409, ['carga' => $atual]);
        }
        $c = MetaSync::iniciarCarga($dias, Auth::id());
        Auditoria::registrar('meta_carga_iniciada', 'configuracoes', 'meta_ads_carga', ['dias' => $dias, 'de' => $c['de'], 'ate' => $c['ate']]);
        Retorno::ok('Carga de ' . $dias . ' dias iniciada. Ela segue em lotes de ' . MetaSync::LOTE_DIAS . ' dias; pode fechar a página que o cron continua.', $volta, ['carga' => $c]);
    }

    /** Um lote da carga (a tela chama em sequência). Sempre JSON. */
    public static function cargaLote(): void
    {
        Acesso::exigirGestor();
        @set_time_limit(180);
        $r = MetaSync::loteCarga(Auth::id());
        Resposta::json(['ok' => $r['ok'], 'erro' => $r['erro'] ?? null, 'ocupado' => $r['ocupado'] ?? false, 'fim' => $r['fim'] ?? false,
                        'carga' => self::cargaPublica($r['carga'] ?? null)]);
    }

    public static function cargaCancelar(): void
    {
        Acesso::exigirGestor();
        MetaSync::cancelarCarga();
        Auditoria::registrar('meta_carga_cancelada', 'configuracoes', 'meta_ads_carga');
        Retorno::ok('Carga cancelada. Os dias já importados ficam gravados.', self::voltar('/configuracoes?aba=meta'), ['carga' => self::cargaPublica(MetaSync::carga())]);
    }

    /** Só o que a tela precisa (sem ID de usuário). */
    public static function cargaPublica(?array $c): ?array
    {
        if (!$c) {
            return null;
        }
        return [
            'status' => (string) $c['status'], 'de' => (string) $c['de'], 'ate' => (string) $c['ate'], 'proximo' => (string) $c['proximo'],
            'dias_total' => (int) $c['dias_total'], 'dias_feitos' => (int) $c['dias_feitos'],
            'pct' => (int) floor(100 * (int) $c['dias_feitos'] / max(1, (int) $c['dias_total'])),
            'erro' => isset($c['erro']) ? (string) $c['erro'] : null,
        ];
    }

    /** Período do filtro: padrão últimos 30 dias (data local da loja = fuso da conta). */
    private static function periodo(): array
    {
        $hoje = Periodo::hojeLocal();
        $de = is_string($_GET['de'] ?? null) ? $_GET['de'] : '';
        $ate = is_string($_GET['ate'] ?? null) ? $_GET['ate'] : '';
        $aviso = null;
        if (!Periodo::dataValida($ate)) {
            $ate = $hoje;
        }
        if (!Periodo::dataValida($de)) {
            $de = (new DateTimeImmutable($ate))->modify('-29 day')->format('Y-m-d');
        }
        if ($de > $ate) {
            [$de, $ate] = [$ate, $de];
        }
        $dias = (int) (new DateTimeImmutable($de))->diff(new DateTimeImmutable($ate))->days + 1;
        if ($dias > self::MAX_DIAS_PERIODO) {
            $de = (new DateTimeImmutable($ate))->modify('-' . (self::MAX_DIAS_PERIODO - 1) . ' day')->format('Y-m-d');
            $aviso = 'Período limitado a ' . self::MAX_DIAS_PERIODO . ' dias.';
        }
        return [$de, $ate, $aviso];
    }

    /** Endereço de volta enviado pelo formulário: só caminhos internos conhecidos. */
    public static function voltar(string $padrao = '/campanhas'): string
    {
        $v = post_texto('voltar', 300);
        if (preg_match('#^/(campanhas|configuracoes)(\?[A-Za-z0-9_=&%.\-]*)?(\#[a-z0-9_-]{1,40})?$#', $v)) {
            return $v;
        }
        return $padrao;
    }
}
