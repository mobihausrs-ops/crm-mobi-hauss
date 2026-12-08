<?php
// Etapa 6: tela de monitoramento da API de Conversões (só gestor) e aba Configurações > Conversões.
// Nada aqui chama a Meta: "Reenviar" só devolve o evento à fila e o cron envia em até 5 minutos.
// O token e o ID do dataset nunca aparecem: a tela só diz se estão preenchidos no app/config.php.
declare(strict_types=1);

final class ConversoesController
{
    private const MAX_DIAS_PERIODO = 400;
    private const POR_PAGINA = 50;

    public static function index(): void
    {
        Acesso::exigirGestor();
        [$de, $ate, $aviso] = self::periodo();
        $evento = is_string($_GET['evento'] ?? null) && isset(Conversoes::EVENTOS[$_GET['evento']]) ? $_GET['evento'] : '';
        $status = is_string($_GET['status'] ?? null) && isset(Conversoes::STATUS[$_GET['status']]) ? $_GET['status'] : '';
        $pagina = max(1, min(10000, (int) ($_GET['p'] ?? 1)));
        [$ini, $fim] = Periodo::intervaloUtc($de, $ate);

        $w = ['ev.chave IS NOT NULL', 'COALESCE(ev.event_time, ev.criado_em) >= ?', 'COALESCE(ev.event_time, ev.criado_em) < ?'];
        $p = [$ini, $fim];
        if ($evento !== '') {
            $w[] = 'ev.chave = ?';
            $p[] = $evento;
        }
        // Totais do período (com o filtro de evento, sem o de status)
        $totais = array_fill_keys(array_keys(Conversoes::STATUS), 0);
        foreach (Db::todas('SELECT ev.status, COUNT(*) AS n FROM eventos_conversao ev WHERE ' . implode(' AND ', $w) . ' GROUP BY ev.status', $p) as $t) {
            $totais[$t['status']] = (int) $t['n'];
        }
        if ($status !== '') {
            $w[] = 'ev.status = ?';
            $p[] = $status;
        }
        $where = implode(' AND ', $w);
        $total = (int) Db::valor("SELECT COUNT(*) FROM eventos_conversao ev WHERE $where", $p);
        $itens = Db::todas(
            "SELECT ev.id, ev.oportunidade_id, ev.chave, ev.evento, ev.valor, ev.event_time, ev.status, ev.motivo, ev.tentativas,
                    ev.proxima_tentativa_em, ev.resposta, ev.enviado_em, ev.test_event_code, ev.criado_em, o.valor_venda, o.valor_orcamento,
                    o.is_teste, c.nome AS contato_nome
             FROM eventos_conversao ev
             LEFT JOIN oportunidades o ON o.id = ev.oportunidade_id
             LEFT JOIN contatos c ON c.id = o.contato_id
             WHERE $where ORDER BY COALESCE(ev.event_time, ev.criado_em) DESC, ev.id DESC
             LIMIT " . self::POR_PAGINA . ' OFFSET ' . (($pagina - 1) * self::POR_PAGINA),
            $p
        );
        $qs = http_build_query(array_filter(['de' => $de, 'ate' => $ate, 'evento' => $evento, 'status' => $status], static fn($v) => $v !== ''));
        View::render('conversoes/index', [
            'titulo' => 'Conversões',
            'menuAtivo' => 'conversoes',
            'de' => $de, 'ate' => $ate, 'avisoPeriodo' => $aviso, 'evento' => $evento, 'status' => $status,
            'pagina' => $pagina, 'porPagina' => self::POR_PAGINA, 'total' => $total, 'itens' => $itens, 'totais' => $totais,
            'vendas' => self::vendas($de, $ate, $ini, $fim),
            'mapa' => Conversoes::mapa(),
            'codigoTeste' => Conversoes::codigoTeste(),
            'erroConfig' => Conversoes::erroConfig(),
            'alerta' => Conversoes::alerta(),
            'pausadoAte' => Conversoes::pausadoAte(),
            'emTeste' => Conversoes::emTeste(),
            'ultimoEnvio' => ConfiguracaoRepository::get('conversoes_ultimo_envio'),
            'cronUltimo' => ConfiguracaoRepository::get('cron_ultima_execucao'),
            'prazoDias' => Conversoes::prazoDias(),
            'qs' => $qs,
            'filtrado' => $evento !== '' || $status !== '' || isset($_GET['de']) || isset($_GET['ate']),
        ]);
    }

    /**
     * Vendas de leads de anúncio (com ctwa_clid, sem leads de teste) com data da venda no período: quantas expiraram
     * na fila e quantas foram fechadas em até N dias da conversa (base da recomendação de objetivo da campanha).
     */
    private static function vendas(string $de, string $ate, string $ini, string $fim): array
    {
        $prazo = Conversoes::prazoDias();
        $linhas = Db::todas(
            "SELECT o.id, o.data_venda, o.criado_em FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id
             WHERE o.excluido_em IS NULL AND o.is_teste = 0 AND o.ctwa_clid IS NOT NULL AND o.ctwa_clid <> ''
               AND e.tipo IN ('ganho', 'cancelado') AND o.data_venda BETWEEN ? AND ?",
            [$de, $ate]
        );
        $noPrazo = 0;
        foreach ($linhas as $l) {
            $criado = (new DateTimeImmutable((string) $l['criado_em'], new DateTimeZone('UTC')))->setTimezone(fuso_exibicao())->format('Y-m-d');
            $dias = (int) (new DateTimeImmutable($criado))->diff(new DateTimeImmutable((string) $l['data_venda']))->days;
            if ($dias <= $prazo) {
                $noPrazo++;
            }
        }
        $expiradas = (int) Db::valor(
            "SELECT COUNT(*) FROM eventos_conversao WHERE chave = 'venda' AND status = 'expirado' AND COALESCE(event_time, criado_em) >= ? AND COALESCE(event_time, criado_em) < ?",
            [$ini, $fim]
        );
        $total = count($linhas);
        return [
            'total' => $total, 'no_prazo' => $noPrazo, 'expiradas' => $expiradas, 'prazo' => $prazo,
            'pct' => $total > 0 ? (int) round(100 * $noPrazo / $total) : null,
            'purchase_ok' => $total > 0 && $noPrazo * 2 > $total,
        ];
    }

    /** "Reenviar" (só eventos que falharam). */
    public static function reenviar(int $id): void
    {
        Acesso::exigirGestor();
        $volta = self::voltar();
        $ev = Db::linha('SELECT id, status, oportunidade_id, chave FROM eventos_conversao WHERE id = ?', [$id]);
        if (!$ev) {
            Retorno::erro('Evento não encontrado.', $volta, 404);
        }
        if ($ev['status'] !== 'falhou') {
            Retorno::erro('Só eventos que falharam podem ser reenviados.', $volta);
        }
        Conversoes::reenviar($id);
        Auditoria::registrar('conversao_reenviada', 'eventos_conversao', $id, ['oportunidade' => (int) $ev['oportunidade_id'], 'evento' => $ev['chave']]);
        $novo = (string) Db::valor('SELECT status FROM eventos_conversao WHERE id = ?', [$id]);
        if ($novo !== 'pendente') {
            Retorno::ok('Evento conferido de novo: ' . mb_strtolower(Conversoes::STATUS[$novo] ?? $novo) . '. Ele não será enviado.', $volta);
        }
        Retorno::ok('Evento devolvido à fila. O envio acontece na próxima execução do cron (até 5 minutos).', $volta);
    }

    /** Código do Testar eventos (vazio = produção). */
    public static function salvarTeste(): void
    {
        Acesso::exigirGestor();
        $volta = self::voltar();
        $codigo = trim(post_texto('test_event_code', 80));
        if ($codigo !== '' && !Conversoes::codigoTesteValido($codigo)) {
            Retorno::erro('Código de teste inválido: use só letras, números, hífen e sublinhado (ex.: TEST12345).', $volta, 422, ['campo' => 'test_event_code']);
        }
        $antes = Conversoes::codigoTeste();
        ConfiguracaoRepository::set('conversoes_test_event_code', $codigo);
        Auditoria::registrar('conversoes_modo_teste', 'configuracoes', 'conversoes', ['antes' => $antes !== '', 'depois' => $codigo !== '']);
        // Os leads de teste podem passar a ser enviados (ou deixar de ser): a próxima varredura confere
        foreach (Db::todas("SELECT DISTINCT ev.oportunidade_id AS id FROM eventos_conversao ev JOIN oportunidades o ON o.id = ev.oportunidade_id
                            WHERE o.is_teste = 1 AND ev.status IN ('teste', 'pendente') LIMIT 500") as $l) {
            Conversoes::aoAtualizar((int) $l['id']);
        }
        Retorno::ok($codigo !== ''
            ? 'Modo teste ligado: todos os eventos vão com o código de teste (e os leads de teste também são enviados). Apague o código ao terminar.'
            : 'Modo teste desligado: eventos de produção, leads de teste não são enviados.', $volta);
    }

    // ---------------- Configurações > Conversões ----------------

    public static function dadosAba(): array
    {
        return [
            'mapa' => Conversoes::mapa(),
            'versao' => Conversoes::versao(),
            'prazoDias' => Conversoes::prazoDias(),
            'tokenOk' => Conversoes::token() !== '',
            'datasetOk' => Conversoes::datasetId() !== '',
            'datasetInvalido' => Conversoes::datasetPreenchidoInvalido(),
            'wabaOk' => Conversoes::wabaId() !== '',
            'erroConfig' => Conversoes::erroConfig(),
            'emTeste' => Conversoes::emTeste(),
            'alerta' => Conversoes::alerta(),
            'recusados' => Db::todas(
                "SELECT chave, evento, COUNT(*) AS n FROM eventos_conversao WHERE status IN ('falhou', 'pendente') AND tentativas > 0 AND resposta LIKE '%recusou o evento%'
                 GROUP BY chave, evento"
            ),
        ];
    }

    public static function salvarConfig(): void
    {
        Acesso::exigirGestor();
        $volta = '/configuracoes?aba=conversoes';
        $novo = [];
        foreach (Conversoes::EVENTOS as $k => $e) {
            $nome = trim(post_texto('nome_' . $k, 60));
            if (!Conversoes::nomeValido($nome)) {
                Retorno::erro('Nome do evento "' . $e['rotulo'] . '" inválido: use letras, números e sublinhado, começando por letra (ex.: ' . $e['nome'] . ').', $volta, 422, ['campo' => 'nome_' . $k]);
            }
            $novo[$k] = ['ativo' => post_bool('ativo_' . $k) ? 1 : 0, 'nome' => $nome];
        }
        $versao = post_texto('versao', 10);
        if (!preg_match('/^v\d{1,3}\.\d{1,2}$/', $versao)) {
            Retorno::erro('Versão da Graph API no formato v27.0.', $volta, 422, ['campo' => 'versao']);
        }
        $prazo = post_int('prazo_dias');
        if ($prazo === null || $prazo < 1 || $prazo > Conversoes::PRAZO_PADRAO_DIAS) {
            Retorno::erro('Prazo entre 1 e ' . Conversoes::PRAZO_PADRAO_DIAS . ' dias (a Meta recusa eventos com mais de 7 dias).', $volta, 422, ['campo' => 'prazo_dias']);
        }
        $antes = ['mapa' => Conversoes::mapa(), 'versao' => Conversoes::versao(), 'prazo' => Conversoes::prazoDias()];
        ConfiguracaoRepository::set('conversoes_eventos', (string) json_encode($novo, JSON_UNESCAPED_UNICODE));
        ConfiguracaoRepository::set('conversoes_graph_versao', $versao);
        ConfiguracaoRepository::set('conversoes_prazo_dias', (string) $prazo);
        Auditoria::registrar('conversoes_config_salva', 'configuracoes', 'conversoes', ['antes' => $antes, 'depois' => ['mapa' => $novo, 'versao' => $versao, 'prazo' => $prazo]]);
        // Evento religado: as linhas "desligado" dele ainda no prazo voltam a ser conferidas agora (como no modo teste);
        // o que passar de 500 a varredura do cron confere nas próximas execuções
        $religados = array_keys(array_filter($novo, static fn(array $n, string $k): bool => $n['ativo'] === 1 && !$antes['mapa'][$k]['ativo'], ARRAY_FILTER_USE_BOTH));
        $voltaram = 0;
        if ($religados) {
            foreach (Conversoes::comDesligado($religados, 500) as $l) {
                Conversoes::aoAtualizar((int) $l['id']);
                $voltaram++;
            }
        }
        Retorno::ok('Mapeamento das conversões salvo. Eventos pendentes saem com o nome novo; os que falharam por nome recusado podem ser reenviados na tela Conversões.'
            . ($voltaram > 0 ? ' Evento religado: ' . $voltaram . ' oportunidade(s) com o evento desligado (ainda no prazo) foram conferidas de novo; as que ainda valem voltam para a fila.' : ''), $volta);
    }

    // ---------------- apoio ----------------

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

    /** Volta só para a própria tela (com filtros simples). */
    private static function voltar(): string
    {
        $v = post_texto('voltar', 300);
        return preg_match('#^/conversoes(\?[A-Za-z0-9_=&%.\-]*)?$#', $v) ? $v : '/conversoes';
    }
}
