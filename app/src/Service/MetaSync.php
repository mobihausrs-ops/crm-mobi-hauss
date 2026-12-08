<?php
// Sincronização com a Meta Marketing API (Etapa 5, só leitura).
// - Estrutura (campanhas, conjuntos, anúncios) a cada 6 h, com upsert.
// - Insights diários por anúncio (level=ad, time_increment=1), agregados em conjunto e campanha, com upsert por
//   (data, nível, objeto). A data é a date_start da Meta, já no fuso da conta (America/Sao_Paulo), gravada como DATE.
// - Às 6h locais: janela de min(último dia ok − 3, hoje − 3) até hoje (no máximo 30 dias), em lotes de 7 dias, para
//   recuperar dias perdidos depois de uma falha longa. Releitura de ontem e hoje às 8h, 11h, 14h, 17h e 20h.
// - Carga inicial em lotes de 7 dias. Resolve a atribuição das oportunidades que só têm anuncio_id.
// - Trava própria GET_LOCK('crm_meta_sync'), fora da trava do cron do WhatsApp (run.php): o cron, o botão e a carga
//   nunca gravam ao mesmo tempo, e o WhatsApp nunca espera a Meta. Toda gravação de insights confere a trava.
// - Prazo total por execução (cron 120 s, botão 240 s, lote da carga 150 s), conferido antes de cada chamada.
declare(strict_types=1);

final class MetaSync
{
    private const TRAVA = 'crm_meta_sync';
    public const LOTE_DIAS = 7;
    public const DIAS_REPROCESSO = 3;
    public const JANELA_MAX_DIAS = 30;          // recuperação automática: no máximo 30 dias para trás
    public const HORA_INSIGHTS = 6;            // 6h da manhã, horário local
    public const HORAS_RELEITURA = [8, 11, 14, 17, 20]; // releitura de ontem e hoje (horário local da loja)
    public const INTERVALO_ESTRUTURA = 21600;  // 6 h
    public const PRAZO_CRON = 120;             // segundos por execução do cron
    public const PRAZO_BOTAO = 240;            // "Sincronizar agora"
    public const PRAZO_LOTE = 150;             // um lote da carga pela tela (set_time_limit 180)
    public const PRAZO_TESTE = 30;             // "Testar token"
    public const PRAZO_ATRIBUICAO = 15;        // atribuição manual que busca o anúncio
    private const MINIMO_PARA_PARTE = 30;      // não começa uma parte (estrutura, lote) com menos que isso de prazo
    private const ESPERA_APOS_FALHA = 1800;    // 30 min entre tentativas que falharam
    private const PAUSA_LIMITE_MIN = 900;      // limite de uso: pausa mínima de 15 min
    /** GET /{id}: timeout curto e sem nova tentativa (atribuição e objetos ausentes). */
    public const OP_CURTA = ['timeout' => MetaGraph::TIMEOUT_CURTO, 'tentativas' => 1];
    private const OP_ESTRUTURA = ['timeout' => 30];

    /** effective_status do anúncio (lista oficial, pesquisa seção 2): inclui pausados, arquivados e excluídos. */
    private const STATUS_ANUNCIO = ['ACTIVE', 'PAUSED', 'DELETED', 'PENDING_REVIEW', 'DISAPPROVED', 'PREAPPROVED',
        'PENDING_BILLING_INFO', 'CAMPAIGN_PAUSED', 'ARCHIVED', 'ADSET_PAUSED', 'IN_PROCESS', 'WITH_ISSUES'];

    private const CAMPOS = [
        'campanha' => 'id,name,status,effective_status,objective,created_time,updated_time',
        'conjunto' => 'id,name,status,effective_status,campaign_id,created_time',
        'anuncio' => 'id,name,status,effective_status,campaign_id,adset_id,created_time',
    ];
    private const ARESTAS = ['campanha' => 'campaigns', 'conjunto' => 'adsets', 'anuncio' => 'ads'];

    /** Relógio (troca só em teste, para provar as janelas de horário sem mudar a hora do servidor). */
    public static $relogio = null;

    private static function agoraLocal(): DateTimeImmutable
    {
        if (is_callable(self::$relogio)) {
            return (self::$relogio)();
        }
        return Agendador::agora(); // America/Sao_Paulo, decidido pelo agendador (não depende do fuso do servidor)
    }

    // =========================================================== Entradas

    /** Cron (run.php a cada 5 min, fora da trava do WhatsApp): decide o que roda pelas janelas internas. */
    public static function cron(): array
    {
        if (!MetaAdsConfig::configurado()) {
            return [];
        }
        if (MetaAdsConfig::pausadoAte() !== null) {
            return ['meta_pausado' => 1];
        }
        $r = [];
        if (!self::travar()) {
            return ['meta_ocupado' => 1];
        }
        MetaGraph::definirPrazo(self::PRAZO_CRON);
        try {
            $alerta = MetaAdsConfig::alerta();
            // 1) Atribuição (consulta ao banco sempre; busca na Meta só sem aviso de token)
            $r['meta_atribuicoes'] = self::resolverAtribuicoes($alerta ? 0 : 10);
            if (MetaAdsConfig::pausadoAte() !== null) {
                return $r + ['meta_pausado' => 1];
            }

            // 2) Estrutura a cada 6 h
            if (self::venceu('meta_ads_estrutura_ok_em', self::INTERVALO_ESTRUTURA) && self::podeTentar('meta_ads_estrutura_tentativa_em')
                && MetaGraph::restante() >= self::MINIMO_PARA_PARTE) {
                $x = self::executar('estrutura', 'cron', null, null, static fn() => self::estrutura());
                $r['meta_estrutura'] = $x['ok'] ? 1 : 0;
                if (!$x['ok'] && self::paraTudo($x)) {
                    return $r;
                }
            }

            // 3) Insights a partir das 6h locais, uma vez por dia: recupera de min(último dia ok − 3, hoje − 3) até hoje
            $agoraLocal = self::agoraLocal();
            $hoje = $agoraLocal->format('Y-m-d');
            $hora = (int) $agoraLocal->format('G');
            if ($hora >= self::HORA_INSIGHTS && ConfiguracaoRepository::get('meta_ads_insights_dia') !== $hoje
                && self::podeTentar('meta_ads_insights_tentativa_em')) {
                $x = self::recuperarInsights('cron');
                $r['meta_insights'] = $x['ok'] ? 1 : 0;
                $r['meta_insights_lotes'] = $x['lotes'];
                if ($x['ok'] && $x['completo']) {
                    ConfiguracaoRepository::set('meta_ads_insights_dia', $hoje);
                    Agendador::marcar('meta_insights');
                    // a releitura do horário atual já está coberta por esta leitura
                    $slot = self::slotReleitura($hora);
                    if ($slot !== null) {
                        ConfiguracaoRepository::set('meta_ads_releitura', $hoje . ' ' . $slot);
                    }
                }
                if (!$x['ok'] && self::paraTudo($x)) {
                    return $r;
                }
            } elseif (ConfiguracaoRepository::get('meta_ads_insights_dia') === $hoje
                && ($slot = self::slotReleitura($hora)) !== null
                && ConfiguracaoRepository::get('meta_ads_releitura') !== $hoje . ' ' . $slot
                && self::podeTentar('meta_ads_insights_tentativa_em')
                && MetaGraph::restante() >= self::MINIMO_PARA_PARTE) {
                // 3b) Releitura de ontem e hoje a cada 3 h entre 8h e 20h (horário da loja)
                $ontem = (new DateTimeImmutable($hoje))->modify('-1 day')->format('Y-m-d');
                $x = self::executar('insights', 'cron', $ontem, $hoje, static fn() => self::insights($ontem, $hoje));
                $r['meta_releitura'] = $x['ok'] ? 1 : 0;
                if ($x['ok']) {
                    ConfiguracaoRepository::set('meta_ads_releitura', $hoje . ' ' . $slot);
                    self::marcarOkAte($hoje);
                } elseif (self::paraTudo($x)) {
                    return $r;
                }
            }

            // 4) Carga inicial: um lote por execução, se ainda houver prazo
            $carga = self::carga();
            if ($carga && $carga['status'] === 'andamento' && self::podeTentar('meta_ads_carga_tentativa_em', 300)
                && MetaGraph::restante() >= self::MINIMO_PARA_PARTE) {
                $x = self::loteCargaSemTrava('cron');
                $r['meta_carga_lote'] = $x['ok'] ? 1 : 0;
            }
        } finally {
            MetaGraph::semPrazo();
            self::destravar();
        }
        return $r;
    }

    /** Horário de releitura em vigor (8, 11, 14, 17 ou 20) ou null fora da faixa 8h–20h59. */
    public static function slotReleitura(int $hora): ?int
    {
        $slot = null;
        foreach (self::HORAS_RELEITURA as $h) {
            if ($hora >= $h) {
                $slot = $h;
            }
        }
        return ($slot !== null && $hora <= 20) ? $slot : null;
    }

    /** Botão "Sincronizar agora": estrutura + insights da janela de recuperação (lotes de 7 dias) + atribuição. */
    public static function sincronizarAgora(?int $usuarioId): array
    {
        if (!self::travar()) {
            return ['ok' => false, 'erro' => 'Já existe uma sincronização em andamento. Aguarde um minuto e tente de novo.'];
        }
        MetaGraph::definirPrazo(self::PRAZO_BOTAO);
        try {
            $e = self::executar('estrutura', 'botao', null, null, static fn() => self::estrutura(), $usuarioId);
            if (!$e['ok']) {
                return $e;
            }
            $i = self::recuperarInsights('botao', $usuarioId);
            if (!$i['ok']) {
                return $i;
            }
            $msg = 'Sincronizado: ' . $e['resumo'] . '; ' . implode('; ', $i['resumos']) . '.';
            if (!$i['completo']) {
                $msg .= ' Parte dos dias ficou para a próxima execução automática (tempo da sincronização esgotado).';
            }
            return ['ok' => true, 'msg' => $msg];
        } finally {
            MetaGraph::semPrazo();
            self::destravar();
        }
    }

    /**
     * Janela de insights: de min(último dia ok − 3, hoje − 3) até hoje, no máximo 30 dias para trás.
     * "Último dia ok" = meta_ads_insights_ok_ate (maior dia lido com sucesso de forma contínua pela rotina diária).
     */
    public static function janelaRecuperacao(): array
    {
        $hoje = new DateTimeImmutable(self::agoraLocal()->format('Y-m-d'));
        $ini = $hoje->modify('-' . self::DIAS_REPROCESSO . ' day')->format('Y-m-d');
        $ok = (string) (ConfiguracaoRepository::get('meta_ads_insights_ok_ate') ?: ConfiguracaoRepository::get('meta_ads_insights_dia') ?: '');
        if (Periodo::dataValida($ok)) {
            $ini = min($ini, (new DateTimeImmutable($ok))->modify('-' . self::DIAS_REPROCESSO . ' day')->format('Y-m-d'));
        }
        $teto = $hoje->modify('-' . self::JANELA_MAX_DIAS . ' day')->format('Y-m-d');
        return [max($ini, $teto), $hoje->format('Y-m-d')];
    }

    /** Divide [de, ate] em lotes de 7 dias (do mais antigo para o mais novo). */
    public static function lotes(string $de, string $ate): array
    {
        $r = [];
        for ($d = new DateTimeImmutable($de); $d->format('Y-m-d') <= $ate; $d = $d->modify('+' . self::LOTE_DIAS . ' day')) {
            $r[] = [$d->format('Y-m-d'), min($d->modify('+' . (self::LOTE_DIAS - 1) . ' day')->format('Y-m-d'), $ate)];
        }
        return $r;
    }

    /** Lê a janela de recuperação em lotes, dentro do prazo. Para no primeiro erro; sem prazo, deixa o resto para depois. */
    private static function recuperarInsights(string $origem, ?int $usuarioId = null): array
    {
        [$ini, $fim] = self::janelaRecuperacao();
        $resumos = [];
        $n = 0;
        foreach (self::lotes($ini, $fim) as [$de, $ate]) {
            if (MetaGraph::restante() < self::MINIMO_PARA_PARTE) {
                return ['ok' => true, 'completo' => false, 'lotes' => $n, 'resumos' => $resumos ?: ['insights ficaram para a próxima execução']];
            }
            $x = self::executar('insights', $origem, $de, $ate, static fn() => self::insights($de, $ate), $usuarioId);
            if (!$x['ok']) {
                return $x + ['completo' => false, 'lotes' => $n, 'resumos' => $resumos];
            }
            $n++;
            $resumos[] = $x['resumo'];
            self::marcarOkAte($ate);
        }
        return ['ok' => true, 'completo' => true, 'lotes' => $n, 'resumos' => $resumos];
    }

    private static function marcarOkAte(string $ate): void
    {
        $atual = (string) ConfiguracaoRepository::get('meta_ads_insights_ok_ate', '');
        if (!Periodo::dataValida($atual) || $ate > $atual) {
            ConfiguracaoRepository::set('meta_ads_insights_ok_ate', $ate);
        }
    }

    /**
     * Dias sem insights lidos entre o início da carga (ou o primeiro dia lido) e hoje (ontem antes das 7h).
     * Usa meta_insights_dias (dia lido com sucesso, mesmo sem gasto), não a falta de linhas de gasto.
     * Devolve null quando não há o que avisar; senão ['inicio', 'total', 'dias' (até 10), 'antigos' (fora dos 30 dias)].
     */
    public static function diasSemInsights(): ?array
    {
        $c = self::carga();
        if ($c && $c['status'] === 'andamento') {
            return null; // a barra de progresso da carga já mostra o que falta
        }
        $ini = ($c && Periodo::dataValida((string) ($c['de'] ?? ''))) ? (string) $c['de'] : (string) (Db::valor('SELECT MIN(data) FROM meta_insights_dias') ?? '');
        if (!Periodo::dataValida($ini)) {
            return null;
        }
        $agora = self::agoraLocal();
        $fim = (int) $agora->format('G') >= self::HORA_INSIGHTS + 1 ? $agora->format('Y-m-d') : $agora->modify('-1 day')->format('Y-m-d');
        if ($ini > $fim) {
            return null;
        }
        $lidos = array_flip(array_map('strval', array_column(Db::todas('SELECT data FROM meta_insights_dias WHERE data BETWEEN ? AND ?', [$ini, $fim]), 'data')));
        $faltam = [];
        foreach (self::datas($ini, $fim) as $d) {
            if (!isset($lidos[$d])) {
                $faltam[] = $d;
            }
        }
        if (!$faltam) {
            return null;
        }
        $teto = $agora->modify('-' . self::JANELA_MAX_DIAS . ' day')->format('Y-m-d');
        return ['inicio' => $ini, 'total' => count($faltam), 'dias' => array_slice($faltam, 0, 10),
                'antigos' => count(array_filter($faltam, static fn($d) => $d < $teto))];
    }

    /** Testar token: lê a conta (nome, status, moeda e fuso). */
    public static function testarToken(?int $usuarioId): array
    {
        MetaGraph::definirPrazo(self::PRAZO_TESTE);
        $x = self::executar('teste', 'botao', null, null, static function (): array {
            $d = MetaGraph::get('/' . MetaAdsConfig::contaId(), ['fields' => 'name,account_status,currency,timezone_name'], ['timeout' => 20, 'tentativas' => 2]);
            $info = [
                'ok' => true, 'em' => agora_utc(),
                'nome' => mb_substr((string) ($d['name'] ?? ''), 0, 120),
                'status' => (int) ($d['account_status'] ?? 0),
                'moeda' => mb_substr((string) ($d['currency'] ?? ''), 0, 10),
                'fuso' => mb_substr((string) ($d['timezone_name'] ?? ''), 0, 60),
            ];
            ConfiguracaoRepository::set('meta_ads_status_token', json_encode($info, JSON_UNESCAPED_UNICODE));
            return ['resumo' => 'Conta ' . ($info['nome'] !== '' ? $info['nome'] : MetaAdsConfig::contaId()) . ' (' . ($info['fuso'] ?: 'fuso não informado') . ')'] + $info;
        }, $usuarioId);
        MetaGraph::semPrazo();
        if (!$x['ok']) {
            ConfiguracaoRepository::set('meta_ads_status_token', json_encode(['ok' => false, 'em' => agora_utc(), 'erro' => $x['erro']], JSON_UNESCAPED_UNICODE));
        }
        return $x;
    }

    // =========================================================== Carga inicial

    public static function carga(): ?array
    {
        $c = json_decode((string) ConfiguracaoRepository::get('meta_ads_carga', ''), true);
        return is_array($c) ? $c : null;
    }

    public static function iniciarCarga(int $dias, ?int $usuarioId): array
    {
        $dias = max(1, min(365, $dias));
        $hoje = new DateTimeImmutable(Periodo::hojeLocal());
        $de = $hoje->modify('-' . $dias . ' day')->format('Y-m-d');
        $ate = $hoje->format('Y-m-d');
        $c = ['status' => 'andamento', 'de' => $de, 'ate' => $ate, 'proximo' => $de, 'dias_total' => $dias + 1, 'dias_feitos' => 0,
              'iniciado_em' => agora_utc(), 'por' => $usuarioId, 'erro' => null, 'falhas' => 0];
        ConfiguracaoRepository::set('meta_ads_carga', json_encode($c));
        ConfiguracaoRepository::set('meta_ads_carga_tentativa_em', null);
        return $c;
    }

    public static function cancelarCarga(): void
    {
        $c = self::carga();
        if ($c && $c['status'] === 'andamento') {
            $c['status'] = 'cancelada';
            ConfiguracaoRepository::set('meta_ads_carga', json_encode($c));
        }
    }

    /** Um lote da carga (botão: chamado em sequência pela tela; cron: um por execução). */
    public static function loteCarga(?int $usuarioId): array
    {
        if (!self::travar()) {
            return ['ok' => false, 'ocupado' => true, 'erro' => 'Outra sincronização está em andamento; o próximo lote segue em instantes.', 'carga' => self::carga()];
        }
        MetaGraph::definirPrazo(self::PRAZO_LOTE);
        try {
            return self::loteCargaSemTrava('botao', $usuarioId);
        } finally {
            MetaGraph::semPrazo();
            self::destravar();
        }
    }

    private static function loteCargaSemTrava(string $origem, ?int $usuarioId = null): array
    {
        $c = self::carga();
        if (!$c || $c['status'] !== 'andamento') {
            return ['ok' => true, 'carga' => $c, 'fim' => true];
        }
        $de = (string) $c['proximo'];
        $ate = min((new DateTimeImmutable($de))->modify('+' . (self::LOTE_DIAS - 1) . ' day')->format('Y-m-d'), (string) $c['ate']);
        ConfiguracaoRepository::set('meta_ads_carga_tentativa_em', agora_utc());
        $x = self::executar('carga', $origem, $de, $ate, static fn() => self::insights($de, $ate), $usuarioId);
        $c = self::carga() ?? $c; // pode ter sido cancelada no meio
        if ($c['status'] !== 'andamento') {
            return ['ok' => $x['ok'], 'carga' => $c, 'fim' => true];
        }
        if ($x['ok']) {
            $c['proximo'] = (new DateTimeImmutable($ate))->modify('+1 day')->format('Y-m-d');
            $c['dias_feitos'] = min((int) $c['dias_total'], (int) $c['dias_feitos'] + self::diasEntre($de, $ate));
            $c['falhas'] = 0;
            $c['erro'] = null;
            if ($c['proximo'] > $c['ate']) {
                $c['status'] = 'concluida';
                $c['concluida_em'] = agora_utc();
            }
        } else {
            $c['falhas'] = (int) ($c['falhas'] ?? 0) + 1;
            $c['erro'] = $x['erro'];
            if ($c['falhas'] >= 5 || in_array($x['tipo'] ?? '', ['token', 'permissao', 'config'], true)) {
                $c['status'] = 'erro';
            }
        }
        ConfiguracaoRepository::set('meta_ads_carga', json_encode($c, JSON_UNESCAPED_UNICODE));
        return ['ok' => $x['ok'], 'erro' => $x['erro'] ?? null, 'carga' => $c, 'fim' => $c['status'] !== 'andamento'];
    }

    // =========================================================== Estrutura

    public static function estrutura(): array
    {
        $conta = MetaAdsConfig::contaId();
        $visto = agora_utc();
        $lidos = [];
        foreach (self::ARESTAS as $nivel => $aresta) {
            $base = ['fields' => self::CAMPOS[$nivel], 'limit' => 200];
            $itens = [];
            // Sem filtro: só os vivos; arquivados só com effective_status=["ARCHIVED"] (pesquisa, seção 2)
            foreach ([$base, $base + ['effective_status' => ['ARCHIVED']]] as $q) {
                foreach (MetaGraph::todos('/' . $conta . '/' . $aresta, $q, 500, self::OP_ESTRUTURA) as $i) {
                    if (self::idValido($i['id'] ?? null)) {
                        $itens[(string) $i['id']] = $i;
                    }
                }
            }
            $lidos[$nivel] = $itens;
        }
        // Pais que não vieram (ex.: campanha excluída com anúncio ativo no histórico): lidos pelo ID
        $faltaCamp = [];
        foreach (array_merge($lidos['conjunto'], $lidos['anuncio']) as $i) {
            $cid = (string) ($i['campaign_id'] ?? '');
            if (self::idValido($cid) && !isset($lidos['campanha'][$cid])) {
                $faltaCamp[$cid] = true;
            }
        }
        $faltaConj = [];
        foreach ($lidos['anuncio'] as $i) {
            $jid = (string) ($i['adset_id'] ?? '');
            if (self::idValido($jid) && !isset($lidos['conjunto'][$jid])) {
                $faltaConj[$jid] = true;
            }
        }
        Db::transacao(static function () use ($lidos, $visto): void {
            foreach ($lidos['campanha'] as $c) {
                self::upsertCampanha($c, $visto);
            }
        });
        foreach (array_keys($faltaCamp) as $cid) {
            self::garantirOuMinimo('campanha', (string) $cid);
        }
        Db::transacao(static function () use ($lidos, $visto): void {
            foreach ($lidos['conjunto'] as $j) {
                self::upsertConjunto($j, $visto);
            }
        });
        foreach (array_keys($faltaConj) as $jid) {
            self::garantirOuMinimo('conjunto', (string) $jid);
        }
        Db::transacao(static function () use ($lidos, $visto): void {
            foreach ($lidos['anuncio'] as $a) {
                self::upsertAnuncio($a, $visto);
            }
        });
        ConfiguracaoRepository::set('meta_ads_estrutura_ok_em', $visto);
        Agendador::marcar('meta_estrutura');
        $resolvidas = self::resolverAtribuicoes(30);
        return [
            'resumo' => count($lidos['campanha']) . ' campanhas, ' . count($lidos['conjunto']) . ' conjuntos e ' . count($lidos['anuncio']) . ' anúncios'
                . ($resolvidas ? '; ' . $resolvidas . ' lead(s) com campanha resolvida' : ''),
            'campanhas' => count($lidos['campanha']), 'conjuntos' => count($lidos['conjunto']), 'anuncios' => count($lidos['anuncio']),
            'atribuicoes' => $resolvidas,
        ];
    }

    private static function upsertCampanha(array $c, ?string $visto): void
    {
        Db::q(
            'INSERT INTO meta_campanhas (id, nome, status, effective_status, objetivo, criado_meta_em, atualizado_meta_em, visto_em, criado_em, atualizado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE nome = VALUES(nome), status = VALUES(status), effective_status = VALUES(effective_status),
               objetivo = VALUES(objetivo), criado_meta_em = COALESCE(VALUES(criado_meta_em), criado_meta_em),
               atualizado_meta_em = COALESCE(VALUES(atualizado_meta_em), atualizado_meta_em), visto_em = COALESCE(VALUES(visto_em), visto_em)',
            [(string) $c['id'], self::nome($c, 'Campanha'), self::status($c['status'] ?? null), self::status($c['effective_status'] ?? null),
             self::status($c['objective'] ?? null, 60), self::dataMeta($c['created_time'] ?? null), self::dataMeta($c['updated_time'] ?? null), $visto, agora_utc(), agora_utc()]
        );
    }

    private static function upsertConjunto(array $j, ?string $visto): void
    {
        $camp = self::idValido($j['campaign_id'] ?? null) ? (string) $j['campaign_id'] : null;
        if ($camp !== null && !Db::valor('SELECT 1 FROM meta_campanhas WHERE id = ?', [$camp])) {
            self::placeholder('campanha', $camp);
        }
        Db::q(
            'INSERT INTO meta_conjuntos (id, campanha_id, nome, status, effective_status, criado_meta_em, visto_em, criado_em, atualizado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE campanha_id = COALESCE(VALUES(campanha_id), campanha_id), nome = VALUES(nome), status = VALUES(status),
               effective_status = VALUES(effective_status), criado_meta_em = COALESCE(VALUES(criado_meta_em), criado_meta_em),
               visto_em = COALESCE(VALUES(visto_em), visto_em)',
            [(string) $j['id'], $camp, self::nome($j, 'Conjunto'), self::status($j['status'] ?? null), self::status($j['effective_status'] ?? null),
             self::dataMeta($j['created_time'] ?? null), $visto, agora_utc(), agora_utc()]
        );
    }

    private static function upsertAnuncio(array $a, ?string $visto): void
    {
        $camp = self::idValido($a['campaign_id'] ?? null) ? (string) $a['campaign_id'] : null;
        $conj = self::idValido($a['adset_id'] ?? null) ? (string) $a['adset_id'] : null;
        if ($camp !== null && !Db::valor('SELECT 1 FROM meta_campanhas WHERE id = ?', [$camp])) {
            self::placeholder('campanha', $camp);
        }
        if ($conj !== null && !Db::valor('SELECT 1 FROM meta_conjuntos WHERE id = ?', [$conj])) {
            self::placeholder('conjunto', $conj, $camp);
        }
        Db::q(
            'INSERT INTO meta_anuncios (id, conjunto_id, campanha_id, nome, status, effective_status, criado_meta_em, visto_em, criado_em, atualizado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE conjunto_id = COALESCE(VALUES(conjunto_id), conjunto_id), campanha_id = COALESCE(VALUES(campanha_id), campanha_id),
               nome = VALUES(nome), status = VALUES(status), effective_status = VALUES(effective_status),
               criado_meta_em = COALESCE(VALUES(criado_meta_em), criado_meta_em), visto_em = COALESCE(VALUES(visto_em), visto_em)',
            [(string) $a['id'], $conj, $camp, self::nome($a, 'Anúncio'), self::status($a['status'] ?? null), self::status($a['effective_status'] ?? null),
             self::dataMeta($a['created_time'] ?? null), $visto, agora_utc(), agora_utc()]
        );
    }

    /** Registro mínimo para um objeto que a Meta não devolveu (não sobrescreve o que já existe). */
    private static function placeholder(string $nivel, string $id, ?string $campanhaId = null, ?string $conjuntoId = null): void
    {
        $agora = agora_utc();
        if ($nivel === 'campanha') {
            Db::q('INSERT INTO meta_campanhas (id, nome, criado_em, atualizado_em) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id', [$id, 'Campanha ' . $id, $agora, $agora]);
        } elseif ($nivel === 'conjunto') {
            if ($campanhaId !== null) {
                self::placeholder('campanha', $campanhaId);
            }
            Db::q('INSERT INTO meta_conjuntos (id, campanha_id, nome, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE campanha_id = COALESCE(campanha_id, VALUES(campanha_id))', [$id, $campanhaId, 'Conjunto ' . $id, $agora, $agora]);
        } else {
            if ($campanhaId !== null) {
                self::placeholder('campanha', $campanhaId);
            }
            if ($conjuntoId !== null) {
                self::placeholder('conjunto', $conjuntoId, $campanhaId);
            }
            Db::q('INSERT INTO meta_anuncios (id, conjunto_id, campanha_id, nome, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE conjunto_id = COALESCE(conjunto_id, VALUES(conjunto_id)), campanha_id = COALESCE(campanha_id, VALUES(campanha_id))',
                [$id, $conjuntoId, $campanhaId, 'Anúncio ' . $id, $agora, $agora]);
        }
    }

    /**
     * Lê um objeto pelo ID (GET /{id}) e grava; para anúncio também os pais. Objetos excluídos continuam legíveis pelo ID.
     * Devolve true se a Meta devolveu o objeto. Erros de acesso/limite sobem; "não existe" devolve false.
     */
    public static function garantir(string $nivel, string $id, array $op = self::OP_CURTA): bool
    {
        if (!self::idValido($id)) {
            return false;
        }
        try {
            $d = MetaGraph::get('/' . $id, ['fields' => self::CAMPOS[$nivel]], $op);
        } catch (MetaGraphErro $e) {
            if (in_array($e->tipo, ['parametro', 'outro'], true)) {
                return false;
            }
            throw $e;
        }
        if ((string) ($d['id'] ?? '') !== $id) {
            return false;
        }
        if ($nivel === 'anuncio') {
            foreach (['campanha' => 'campaign_id', 'conjunto' => 'adset_id'] as $nv => $campo) {
                $pai = (string) ($d[$campo] ?? '');
                $tabela = $nv === 'campanha' ? 'meta_campanhas' : 'meta_conjuntos';
                if (self::idValido($pai) && !Db::valor("SELECT 1 FROM $tabela WHERE id = ? AND nome NOT LIKE ?", [$pai, ($nv === 'campanha' ? 'Campanha ' : 'Conjunto ') . $pai])) {
                    self::garantir($nv, $pai, $op);
                }
            }
            self::upsertAnuncio($d, null);
        } elseif ($nivel === 'conjunto') {
            $pai = (string) ($d['campaign_id'] ?? '');
            if (self::idValido($pai) && !Db::valor('SELECT 1 FROM meta_campanhas WHERE id = ?', [$pai])) {
                self::garantir('campanha', $pai, $op);
            }
            self::upsertConjunto($d, null);
        } else {
            self::upsertCampanha($d, null);
        }
        return true;
    }

    /** Pai ausente na estrutura: lê pelo ID; sem prazo ou com instabilidade, fica o registro mínimo (acesso e limite sobem). */
    private static function garantirOuMinimo(string $nivel, string $id): void
    {
        try {
            if (self::garantir($nivel, $id)) {
                return;
            }
        } catch (MetaGraphErro $e) {
            if ($e->deAcesso() || $e->tipo === 'limite') {
                throw $e;
            }
        }
        self::placeholder($nivel, $id);
    }

    // =========================================================== Atribuição

    /**
     * Oportunidades com anuncio_id e sem campanha (ou conjunto) recebem conjunto_id e campanha_id do anúncio.
     * Coerência: só preenche quando a campanha está vazia ou é a mesma do anúncio (nunca mistura campanha de um
     * anúncio com conjunto de outro) e nunca mexe em atribuição manual (atribuicao_tipo = 'manual').
     * Anúncio fora do banco: busca GET /{ad_id} na hora (timeout curto, sem nova tentativa; até $limiteBuscas por
     * execução; "não existe" espera 24 h). Limite ou token: registra (pausa/aviso) e para de buscar.
     */
    public static function resolverAtribuicoes(int $limiteBuscas): int
    {
        $ops = Db::todas(
            "SELECT id, anuncio_id, conjunto_id, campanha_id, linha_principal_id FROM oportunidades
             WHERE anuncio_id IS NOT NULL AND anuncio_id <> '' AND (campanha_id IS NULL OR conjunto_id IS NULL)
               AND atribuicao_tipo <> 'manual' AND excluido_em IS NULL
             ORDER BY id DESC LIMIT 300"
        );
        if (!$ops) {
            return 0;
        }
        $naoAchados = json_decode((string) ConfiguracaoRepository::get('meta_ads_nao_encontrados', ''), true);
        $naoAchados = is_array($naoAchados) ? $naoAchados : [];
        $limite = gmdate('Y-m-d H:i:s', time() - 86400);
        $naoAchados = array_filter($naoAchados, static fn($em) => is_string($em) && $em > $limite);
        $buscas = 0;
        $n = 0;
        foreach ($ops as $op) {
            $ad = (string) $op['anuncio_id'];
            if (!self::idValido($ad)) {
                continue;
            }
            $a = self::anuncioComPais($ad);
            if ((!$a || $a['campanha_id'] === null) && $buscas < $limiteBuscas && !isset($naoAchados[$ad]) && MetaAdsConfig::configurado()) {
                $buscas++;
                try {
                    if (!self::garantir('anuncio', $ad, self::OP_CURTA)) {
                        $naoAchados[$ad] = agora_utc();
                    }
                } catch (MetaGraphErro $e) {
                    Log::aviso('Meta Ads: anúncio do lead não lido', ['tipo' => $e->tipo, 'codigo' => $e->codigoMeta]);
                    if ($e->deAcesso() || $e->tipo === 'limite') {
                        self::tratarErro($e);
                    }
                    if ($e->deAcesso() || in_array($e->tipo, ['limite', 'prazo', 'conexao'], true)) {
                        $limiteBuscas = 0; // não insiste nesta execução
                    }
                }
                $a = self::anuncioComPais($ad);
            }
            if (!$a || $a['campanha_id'] === null) {
                continue;
            }
            if ($op['campanha_id'] !== null && (string) $op['campanha_id'] !== $a['campanha_id']) {
                continue; // campanha já gravada é de outro anúncio: não mistura (fica para correção manual)
            }
            $st = Db::q(
                "UPDATE oportunidades SET conjunto_id = COALESCE(?, conjunto_id), campanha_id = ?, linha_principal_id = COALESCE(linha_principal_id, ?)
                 WHERE id = ? AND anuncio_id = ? AND (campanha_id IS NULL OR conjunto_id IS NULL)
                   AND (campanha_id IS NULL OR campanha_id = ?) AND atribuicao_tipo <> 'manual'",
                [$a['conjunto_id'], $a['campanha_id'], $a['linha_id'], (int) $op['id'], $ad, $a['campanha_id']]
            );
            if ($st->rowCount() > 0) {
                $n++;
                Auditoria::registrar('atribuicao_resolvida', 'oportunidades', (int) $op['id'], [
                    'anuncio' => $ad, 'conjunto' => $a['conjunto_id'], 'campanha' => $a['campanha_id'],
                ], null);
            }
        }
        ConfiguracaoRepository::set('meta_ads_nao_encontrados', $naoAchados ? json_encode(array_slice($naoAchados, -500, null, true)) : null);
        return $n;
    }

    /** Anúncio do cadastro com conjunto, campanha e linha (anúncio > conjunto > campanha). Null se não existe. */
    public static function anuncioInfo(string $ad): ?array
    {
        return self::idValido($ad) ? self::anuncioComPais($ad) : null;
    }

    private static function anuncioComPais(string $ad): ?array
    {
        $a = Db::linha(
            'SELECT a.conjunto_id, COALESCE(a.campanha_id, j.campanha_id) AS campanha_id, COALESCE(a.linha_id, j.linha_id, c.linha_id) AS linha_id
             FROM meta_anuncios a LEFT JOIN meta_conjuntos j ON j.id = a.conjunto_id
             LEFT JOIN meta_campanhas c ON c.id = COALESCE(a.campanha_id, j.campanha_id) WHERE a.id = ?',
            [$ad]
        );
        if (!$a) {
            return null;
        }
        return ['conjunto_id' => $a['conjunto_id'], 'campanha_id' => $a['campanha_id'], 'linha_id' => $a['linha_id'] !== null ? (int) $a['linha_id'] : null];
    }

    // =========================================================== Insights

    /**
     * Lê e grava os insights de [$de, $ate] (datas locais da conta, inclusivas).
     * Sempre sob a trava crm_meta_sync: se quem chamou não a tem, pega aqui (ou recusa se outra execução está gravando).
     * Assim duas execuções nunca apagam ou sobrescrevem o período uma da outra.
     */
    public static function insights(string $de, string $ate): array
    {
        if (!Periodo::dataValida($de) || !Periodo::dataValida($ate) || $de > $ate) {
            throw new MetaGraphErro('config', 'Período inválido.');
        }
        if (self::temTrava()) {
            return self::insightsSobTrava($de, $ate);
        }
        if (!self::travar()) {
            throw new MetaGraphErro('ocupado', 'Outra sincronização está gravando os insights; tente de novo em instantes.');
        }
        try {
            return self::insightsSobTrava($de, $ate);
        } finally {
            self::destravar();
        }
    }

    private static function insightsSobTrava(string $de, string $ate): array
    {
        $linhas = self::lerInsightsAnuncio($de, $ate);
        $acao = MetaAdsConfig::actionConversa();
        $porData = [];
        $somaCent = [];
        $registros = [];
        foreach ($linhas as $l) {
            $data = (string) ($l['date_start'] ?? '');
            $ad = (string) ($l['ad_id'] ?? '');
            if (!Periodo::dataValida($data) || $data < $de || $data > $ate || !self::idValido($ad)) {
                continue;
            }
            $conversas = 0;
            foreach ((array) ($l['actions'] ?? []) as $a) {
                if (is_array($a) && ($a['action_type'] ?? '') === $acao) {
                    $conversas += self::inteiro($a['value'] ?? 0);
                }
            }
            $inv = self::decimal($l['spend'] ?? '0');
            $chave = $data . '|' . $ad;
            $reg = [
                'data' => $data, 'ad' => $ad,
                'camp' => self::idValido($l['campaign_id'] ?? null) ? (string) $l['campaign_id'] : null,
                'conj' => self::idValido($l['adset_id'] ?? null) ? (string) $l['adset_id'] : null,
                'inv' => $inv, 'imp' => self::inteiro($l['impressions'] ?? 0), 'alc' => self::inteiro($l['reach'] ?? 0),
                'cli' => self::inteiro($l['inline_link_clicks'] ?? 0), 'conv' => $conversas,
            ];
            if (isset($registros[$chave])) {
                // A Meta não deveria repetir (level=ad deduplica); se repetir, a última linha vale
                $somaCent[$data] -= self::centavos($registros[$chave]['inv']);
            }
            $registros[$chave] = $reg;
            $porData[$data][$ad] = true;
            $somaCent[$data] = ($somaCent[$data] ?? 0) + self::centavos($inv);
        }

        if (!self::temTrava()) {
            throw new RuntimeException('Gravação de insights sem a trava crm_meta_sync.');
        }
        Db::transacao(static function () use ($registros, $porData, $de, $ate): void {
            foreach ($registros as $r) {
                self::upsertInsight($r['data'], 'anuncio', $r['ad'], $r['camp'], $r['conj'], $r);
            }
            foreach (self::datas($de, $ate) as $d) {
                self::apagarAusentes('anuncio', $d, array_keys($porData[$d] ?? []));
            }
            // Agregação em conjunto e campanha a partir do nível anúncio (soma em DECIMAL, sem arredondar duas vezes)
            foreach (['conjunto' => 'conjunto_id', 'campanha' => 'campanha_id'] as $nivel => $col) {
                $agg = Db::todas(
                    "SELECT data, $col AS objeto, MAX(campanha_id) AS camp, SUM(investimento) AS inv, SUM(impressoes) AS imp, SUM(alcance) AS alc,
                            SUM(cliques_link) AS cli, SUM(conversas_iniciadas) AS conv
                     FROM meta_insights_diarios WHERE nivel = 'anuncio' AND data BETWEEN ? AND ? AND $col IS NOT NULL GROUP BY data, $col",
                    [$de, $ate]
                );
                $vistos = [];
                foreach ($agg as $g) {
                    self::upsertInsight((string) $g['data'], $nivel, (string) $g['objeto'], $nivel === 'conjunto' ? $g['camp'] : (string) $g['objeto'], null, [
                        'inv' => (string) $g['inv'], 'imp' => (int) $g['imp'], 'alc' => (int) $g['alc'], 'cli' => (int) $g['cli'], 'conv' => (int) $g['conv'],
                    ]);
                    $vistos[(string) $g['data']][] = (string) $g['objeto'];
                }
                foreach (self::datas($de, $ate) as $d) {
                    self::apagarAusentes($nivel, $d, $vistos[$d] ?? []);
                }
            }
            // Cobertura: dias lidos com sucesso (aviso de dias sem insights e recuperação)
            $agora = agora_utc();
            foreach (self::datas($de, $ate) as $d) {
                Db::q('INSERT INTO meta_insights_dias (data, lido_em) VALUES (?, ?) ON DUPLICATE KEY UPDATE lido_em = VALUES(lido_em)', [$d, $agora]);
            }
        });

        // Objetos citados nos insights e ausentes no cadastro (ex.: anúncio excluído): lidos pelo ID ou registro mínimo
        $faltam = Db::todas(
            "SELECT DISTINCT i.objeto_id, i.campanha_id, i.conjunto_id FROM meta_insights_diarios i LEFT JOIN meta_anuncios a ON a.id = i.objeto_id
             WHERE i.nivel = 'anuncio' AND i.data BETWEEN ? AND ? AND a.id IS NULL LIMIT 200",
            [$de, $ate]
        );
        $buscas = 0;
        foreach ($faltam as $f) {
            $ok = false;
            if ($buscas < 20) {
                $buscas++;
                try {
                    $ok = self::garantir('anuncio', (string) $f['objeto_id']);
                } catch (MetaGraphErro $e) {
                    if ($e->deAcesso()) {
                        throw $e;
                    }
                    if ($e->tipo === 'limite') {
                        self::tratarErro($e); // pausa as próximas leituras; os insights deste período já estão gravados
                    }
                    $buscas = 20; // limite, prazo ou instabilidade: o resto fica como registro mínimo
                }
            }
            if (!$ok) {
                self::placeholder('anuncio', (string) $f['objeto_id'], $f['campanha_id'], $f['conjunto_id']);
            }
        }

        // Conferência: soma dos anúncios x total da conta, por dia
        $conf = self::conferirConta($de, $ate, $somaCent);
        $totalCent = array_sum($somaCent);
        return [
            'resumo' => 'insights de ' . self::dataBr($de) . ' a ' . self::dataBr($ate) . ' (' . count($registros) . ' linhas, '
                . moeda($totalCent / 100) . ')' . ($conf['diferenca_cent'] !== 0 && $conf['conta_cent'] !== null ? ' — diferença de ' . moeda($conf['diferenca_cent'] / 100) . ' com o total da conta' : ''),
            'linhas' => count($registros), 'total_cent' => $totalCent, 'conferencia' => $conf,
        ];
    }

    /** level=ad com time_increment=1; se a Meta disser "dados demais", divide o período. */
    private static function lerInsightsAnuncio(string $de, string $ate): array
    {
        try {
            return MetaGraph::todos('/' . MetaAdsConfig::contaId() . '/insights', [
                'level' => 'ad',
                'time_increment' => 1,
                'time_range' => ['since' => $de, 'until' => $ate],
                'fields' => 'date_start,date_stop,campaign_id,adset_id,ad_id,spend,impressions,reach,inline_link_clicks,actions',
                'filtering' => [['field' => 'ad.effective_status', 'operator' => 'IN', 'value' => self::STATUS_ANUNCIO]],
                'limit' => 500,
            ]);
        } catch (MetaGraphErro $e) {
            $dias = self::diasEntre($de, $ate);
            if ($e->tipo !== 'dados_demais' || $dias < 2) {
                throw $e;
            }
            $meio = (new DateTimeImmutable($de))->modify('+' . (intdiv($dias, 2) - 1) . ' day')->format('Y-m-d');
            $depois = (new DateTimeImmutable($meio))->modify('+1 day')->format('Y-m-d');
            return array_merge(self::lerInsightsAnuncio($de, $meio), self::lerInsightsAnuncio($depois, $ate));
        }
    }

    /** Total diário da conta (level=account) comparado com a soma dos anúncios. Falha aqui não derruba o lote. */
    private static function conferirConta(string $de, string $ate, array $somaCent): array
    {
        $r = ['de' => $de, 'ate' => $ate, 'anuncios_cent' => array_sum($somaCent), 'conta_cent' => null, 'diferenca_cent' => 0, 'dias_diferentes' => [], 'em' => agora_utc()];
        try {
            $conta = MetaGraph::todos('/' . MetaAdsConfig::contaId() . '/insights', [
                'level' => 'account', 'time_increment' => 1, 'time_range' => ['since' => $de, 'until' => $ate], 'fields' => 'spend,date_start', 'limit' => 500,
            ]);
            $tot = 0;
            foreach ($conta as $l) {
                $d = (string) ($l['date_start'] ?? '');
                $c = self::centavos(self::decimal($l['spend'] ?? '0'));
                $tot += $c;
                if ($c !== ($somaCent[$d] ?? 0)) {
                    $r['dias_diferentes'][] = $d;
                }
            }
            $r['conta_cent'] = $tot;
            $r['diferenca_cent'] = $tot - $r['anuncios_cent'];
        } catch (MetaGraphErro $e) {
            if ($e->deAcesso()) {
                throw $e;
            }
            $r['erro'] = $e->getMessage();
        }
        ConfiguracaoRepository::set('meta_ads_conferencia', json_encode($r, JSON_UNESCAPED_UNICODE));
        return $r;
    }

    private static function upsertInsight(string $data, string $nivel, string $objeto, ?string $camp, ?string $conj, array $v): void
    {
        Db::q(
            'INSERT INTO meta_insights_diarios (data, nivel, objeto_id, campanha_id, conjunto_id, investimento, impressoes, alcance, cliques_link, conversas_iniciadas, criado_em, atualizado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE campanha_id = VALUES(campanha_id), conjunto_id = VALUES(conjunto_id), investimento = VALUES(investimento),
               impressoes = VALUES(impressoes), alcance = VALUES(alcance), cliques_link = VALUES(cliques_link),
               conversas_iniciadas = VALUES(conversas_iniciadas), atualizado_em = VALUES(atualizado_em)',
            [$data, $nivel, $objeto, $camp, $conj, $v['inv'], $v['imp'], $v['alc'], $v['cli'], $v['conv'], agora_utc(), agora_utc()]
        );
    }

    /** Apaga as linhas do dia que a Meta não devolveu mais (ex.: gasto estornado), para o reprocessamento não deixar sobra. */
    private static function apagarAusentes(string $nivel, string $data, array $ids): void
    {
        if (!$ids) {
            Db::q('DELETE FROM meta_insights_diarios WHERE data = ? AND nivel = ?', [$data, $nivel]);
            return;
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        Db::q("DELETE FROM meta_insights_diarios WHERE data = ? AND nivel = ? AND objeto_id NOT IN ($marcas)", array_merge([$data, $nivel], array_values($ids)));
    }

    // =========================================================== Execução, erros e janelas

    /** Roda uma parte, grava em meta_sync_execucoes e trata o erro (aviso de token, pausa por limite). */
    private static function executar(string $tipo, string $origem, ?string $de, ?string $ate, callable $fn, ?int $usuarioId = null): array
    {
        $inicio = agora_utc();
        Db::q('INSERT INTO meta_sync_execucoes (tipo, origem, periodo_de, periodo_ate, ok, usuario_id, iniciado_em) VALUES (?, ?, ?, ?, 0, ?, ?)',
            [$tipo, $origem, $de, $ate, $usuarioId, $inicio]);
        $execId = Db::ultimoId();
        $chaveTentativa = ['estrutura' => 'meta_ads_estrutura_tentativa_em', 'insights' => 'meta_ads_insights_tentativa_em'][$tipo] ?? null;
        if ($chaveTentativa && $origem === 'cron') {
            ConfiguracaoRepository::set($chaveTentativa, $inicio);
        }
        MetaGraph::zerarUso();
        try {
            $res = $fn();
            Db::q('UPDATE meta_sync_execucoes SET ok = 1, resumo = ?, terminado_em = ? WHERE id = ?', [mb_substr((string) ($res['resumo'] ?? ''), 0, 255), agora_utc(), $execId]);
            ConfiguracaoRepository::set('meta_ads_alerta', null);
            if ($chaveTentativa) {
                ConfiguracaoRepository::set($chaveTentativa, null);
            }
            self::guardarUso();
            return ['ok' => true, 'resumo' => (string) ($res['resumo'] ?? '')] + $res;
        } catch (MetaGraphErro $e) {
            self::guardarUso();
            $msg = $e->getMessage();
            Db::q('UPDATE meta_sync_execucoes SET erro = ?, erro_codigo = ?, terminado_em = ? WHERE id = ?', [mb_substr($msg, 0, 500), $e->codigoMeta ?: null, agora_utc(), $execId]);
            self::tratarErro($e);
            return ['ok' => false, 'erro' => $msg, 'tipo' => $e->tipo];
        } catch (Throwable $e) {
            Log::erro('Meta Ads: falha na sincronização', ['tipo' => $tipo, 'classe' => get_class($e), 'msg' => $e->getMessage(), 'arquivo' => basename($e->getFile()) . ':' . $e->getLine()]);
            Db::q('UPDATE meta_sync_execucoes SET erro = ?, terminado_em = ? WHERE id = ?', ['Erro interno ao gravar os dados (veja o log do servidor).', agora_utc(), $execId]);
            ConfiguracaoRepository::set('meta_ads_ultimo_erro', json_encode(['em' => agora_utc(), 'msg' => 'Erro interno ao gravar os dados (veja o log do servidor).', 'tipo' => 'interno'], JSON_UNESCAPED_UNICODE));
            return ['ok' => false, 'erro' => 'Erro interno ao gravar os dados (veja o log do servidor).', 'tipo' => 'interno'];
        }
    }

    /** Registra o erro (último erro; aviso de token/permissão; pausa por limite). Usado também pela atribuição manual. */
    public static function tratarErro(MetaGraphErro $e): void
    {
        $info = ['em' => agora_utc(), 'msg' => $e->getMessage(), 'tipo' => $e->tipo, 'codigo' => $e->codigoMeta];
        ConfiguracaoRepository::set('meta_ads_ultimo_erro', json_encode($info, JSON_UNESCAPED_UNICODE));
        if ($e->deAcesso()) {
            ConfiguracaoRepository::set('meta_ads_alerta', json_encode($info, JSON_UNESCAPED_UNICODE));
        } elseif ($e->tipo === 'limite') {
            $seg = max(self::PAUSA_LIMITE_MIN, $e->esperarSeg);
            ConfiguracaoRepository::set('meta_ads_pausado_ate', gmdate('Y-m-d H:i:s', time() + $seg));
        }
    }

    private static function guardarUso(): void
    {
        $u = MetaGraph::uso();
        if ($u !== null) {
            ConfiguracaoRepository::set('meta_ads_uso', json_encode($u));
        }
    }

    /** Erro que deve interromper o resto do cron (acesso, limite ou prazo esgotado). */
    private static function paraTudo(array $x): bool
    {
        return in_array($x['tipo'] ?? '', ['token', 'permissao', 'config', 'limite', 'prazo'], true);
    }

    private static function venceu(string $chave, int $seg): bool
    {
        $u = (string) ConfiguracaoRepository::get($chave, '');
        return $u === '' || strtotime($u . ' UTC') <= time() - $seg;
    }

    private static function podeTentar(string $chave, int $seg = self::ESPERA_APOS_FALHA): bool
    {
        return self::venceu($chave, $seg);
    }

    private static function travar(): bool
    {
        return (int) Db::valor('SELECT GET_LOCK(?, 0)', [self::TRAVA]) === 1;
    }

    /** Esta conexão tem a trava crm_meta_sync? */
    private static function temTrava(): bool
    {
        return (int) Db::valor('SELECT IS_USED_LOCK(?) = CONNECTION_ID()', [self::TRAVA]) === 1;
    }

    private static function destravar(): void
    {
        Db::valor('SELECT RELEASE_LOCK(?)', [self::TRAVA]);
    }

    // =========================================================== Conversões

    private static function idValido(mixed $v): bool
    {
        return (is_string($v) || is_int($v)) && preg_match('/^\d{1,32}$/', (string) $v) === 1;
    }

    private static function nome(array $i, string $padrao): string
    {
        $n = is_string($i['name'] ?? null) ? trim((string) $i['name']) : '';
        return mb_substr($n !== '' ? $n : $padrao . ' ' . $i['id'], 0, 255);
    }

    private static function status(mixed $v, int $max = 30): ?string
    {
        return is_string($v) && preg_match('/^[A-Z0-9_]{1,60}$/', $v) ? mb_substr($v, 0, $max) : null;
    }

    /** "2026-11-20T10:00:00-0300" → UTC "Y-m-d H:i:s". */
    private static function dataMeta(mixed $v): ?string
    {
        if (!is_string($v) || $v === '') {
            return null;
        }
        try {
            return (new DateTimeImmutable($v))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return null;
        }
    }

    /** Valor monetário em texto com 2 casas (sem passar por float quando já vem certo). */
    public static function decimal(mixed $v): string
    {
        $s = is_string($v) || is_int($v) || is_float($v) ? trim((string) $v) : '0';
        if (preg_match('/^\d{1,10}$/', $s)) {
            return $s . '.00';
        }
        if (preg_match('/^(\d{1,10})\.(\d{1,2})$/', $s, $m)) {
            return $m[1] . '.' . str_pad($m[2], 2, '0');
        }
        if (is_numeric($s) && (float) $s >= 0 && (float) $s < 1e10) {
            return number_format(round((float) $s, 2), 2, '.', '');
        }
        return '0.00';
    }

    public static function centavos(string $decimal): int
    {
        [$i, $f] = array_pad(explode('.', $decimal, 2), 2, '0');
        return (int) $i * 100 + (int) str_pad(substr($f, 0, 2), 2, '0');
    }

    private static function inteiro(mixed $v): int
    {
        $s = is_scalar($v) ? (string) $v : '0';
        return preg_match('/^\d{1,10}$/', $s) ? min((int) $s, 4294967295) : 0;
    }

    private static function datas(string $de, string $ate): array
    {
        $r = [];
        for ($d = new DateTimeImmutable($de); $d->format('Y-m-d') <= $ate; $d = $d->modify('+1 day')) {
            $r[] = $d->format('Y-m-d');
        }
        return $r;
    }

    private static function diasEntre(string $de, string $ate): int
    {
        return (int) (new DateTimeImmutable($de))->diff(new DateTimeImmutable($ate))->days + 1;
    }

    private static function dataBr(string $d): string
    {
        return substr($d, 8, 2) . '/' . substr($d, 5, 2) . '/' . substr($d, 0, 4);
    }
}
