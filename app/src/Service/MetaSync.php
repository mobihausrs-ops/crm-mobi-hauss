<?php
// Sincronização com a Meta Marketing API (Etapa 5, só leitura).
// - Estrutura (campanhas, conjuntos, anúncios) a cada 6 h, com upsert.
// - Insights diários por anúncio (level=ad, time_increment=1), agregados em conjunto e campanha, com upsert por
//   (data, nível, objeto). A data é a date_start da Meta, já no fuso da conta (America/Sao_Paulo), gravada como DATE.
// - Reprocessa sempre os últimos 3 dias (mais hoje) às 6h locais; carga inicial em lotes de 7 dias.
// - Resolve a atribuição das oportunidades que só têm anuncio_id.
// Tudo idempotente e sob trava (GET_LOCK): o cron e o botão nunca rodam juntos.
declare(strict_types=1);

final class MetaSync
{
    private const TRAVA = 'crm_meta_sync';
    public const LOTE_DIAS = 7;
    public const DIAS_REPROCESSO = 3;
    public const HORA_INSIGHTS = 6;            // 6h da manhã, horário local
    public const INTERVALO_ESTRUTURA = 21600;  // 6 h
    private const ESPERA_APOS_FALHA = 1800;    // 30 min entre tentativas que falharam
    private const PAUSA_LIMITE_MIN = 900;      // limite de uso: pausa mínima de 15 min

    /** effective_status do anúncio (lista oficial, pesquisa seção 2): inclui pausados, arquivados e excluídos. */
    private const STATUS_ANUNCIO = ['ACTIVE', 'PAUSED', 'DELETED', 'PENDING_REVIEW', 'DISAPPROVED', 'PREAPPROVED',
        'PENDING_BILLING_INFO', 'CAMPAIGN_PAUSED', 'ARCHIVED', 'ADSET_PAUSED', 'IN_PROCESS', 'WITH_ISSUES'];

    private const CAMPOS = [
        'campanha' => 'id,name,status,effective_status,objective,created_time,updated_time',
        'conjunto' => 'id,name,status,effective_status,campaign_id,created_time',
        'anuncio' => 'id,name,status,effective_status,campaign_id,adset_id,created_time',
    ];
    private const ARESTAS = ['campanha' => 'campaigns', 'conjunto' => 'adsets', 'anuncio' => 'ads'];

    // =========================================================== Entradas

    /** Cron (run.php a cada 5 min): decide o que roda pelas janelas internas. */
    public static function cron(): array
    {
        if (!MetaAdsConfig::configurado()) {
            return [];
        }
        if (MetaAdsConfig::pausadoAte() !== null) {
            return ['meta_pausado' => 1];
        }
        $r = [];
        $trava = self::travar();
        if (!$trava) {
            return ['meta_ocupado' => 1];
        }
        try {
            $alerta = MetaAdsConfig::alerta();
            // 1) Atribuição (consulta ao banco sempre; busca na Meta só sem aviso de token)
            $r['meta_atribuicoes'] = self::resolverAtribuicoes($alerta ? 0 : 10);

            // 2) Estrutura a cada 6 h
            if (self::venceu('meta_ads_estrutura_ok_em', self::INTERVALO_ESTRUTURA) && self::podeTentar('meta_ads_estrutura_tentativa_em')) {
                $x = self::executar('estrutura', 'cron', null, null, static fn() => self::estrutura());
                $r['meta_estrutura'] = $x['ok'] ? 1 : 0;
                if (!$x['ok'] && self::paraTudo($x)) {
                    return $r;
                }
            }

            // 3) Insights diários a partir das 6h locais (últimos 3 dias + hoje), uma vez por dia
            $agoraLocal = new DateTimeImmutable('now', fuso_exibicao());
            $hoje = $agoraLocal->format('Y-m-d');
            if ((int) $agoraLocal->format('G') >= self::HORA_INSIGHTS
                && ConfiguracaoRepository::get('meta_ads_insights_dia') !== $hoje
                && self::podeTentar('meta_ads_insights_tentativa_em')) {
                [$de, $ate] = self::janelaReprocesso();
                $x = self::executar('insights', 'cron', $de, $ate, static fn() => self::insights($de, $ate));
                if ($x['ok']) {
                    ConfiguracaoRepository::set('meta_ads_insights_dia', $hoje);
                }
                $r['meta_insights'] = $x['ok'] ? 1 : 0;
                if (!$x['ok'] && self::paraTudo($x)) {
                    return $r;
                }
            }

            // 4) Carga inicial: um lote por execução
            $carga = self::carga();
            if ($carga && $carga['status'] === 'andamento' && self::podeTentar('meta_ads_carga_tentativa_em', 300)) {
                $x = self::loteCargaSemTrava('cron');
                $r['meta_carga_lote'] = $x['ok'] ? 1 : 0;
            }
        } finally {
            self::destravar();
        }
        return $r;
    }

    /** Botão "Sincronizar agora": estrutura + insights dos últimos 3 dias e hoje + atribuição. */
    public static function sincronizarAgora(?int $usuarioId): array
    {
        if (!self::travar()) {
            return ['ok' => false, 'erro' => 'Já existe uma sincronização em andamento. Aguarde um minuto e tente de novo.'];
        }
        try {
            $e = self::executar('estrutura', 'botao', null, null, static fn() => self::estrutura(), $usuarioId);
            if (!$e['ok']) {
                return $e;
            }
            [$de, $ate] = self::janelaReprocesso();
            $i = self::executar('insights', 'botao', $de, $ate, static fn() => self::insights($de, $ate), $usuarioId);
            if (!$i['ok']) {
                return $i;
            }
            return ['ok' => true, 'msg' => 'Sincronizado: ' . $e['resumo'] . '; ' . $i['resumo'] . '.'];
        } finally {
            self::destravar();
        }
    }

    /** Testar token: lê a conta (nome, status, moeda e fuso). */
    public static function testarToken(?int $usuarioId): array
    {
        $x = self::executar('teste', 'botao', null, null, static function (): array {
            $d = MetaGraph::get('/' . MetaAdsConfig::contaId(), ['fields' => 'name,account_status,currency,timezone_name']);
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
        try {
            return self::loteCargaSemTrava('botao', $usuarioId);
        } finally {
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
                foreach (MetaGraph::todos('/' . $conta . '/' . $aresta, $q) as $i) {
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
            self::garantir('campanha', (string) $cid);
        }
        Db::transacao(static function () use ($lidos, $visto): void {
            foreach ($lidos['conjunto'] as $j) {
                self::upsertConjunto($j, $visto);
            }
        });
        foreach (array_keys($faltaConj) as $jid) {
            self::garantir('conjunto', (string) $jid);
        }
        Db::transacao(static function () use ($lidos, $visto): void {
            foreach ($lidos['anuncio'] as $a) {
                self::upsertAnuncio($a, $visto);
            }
        });
        ConfiguracaoRepository::set('meta_ads_estrutura_ok_em', $visto);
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
    public static function garantir(string $nivel, string $id): bool
    {
        if (!self::idValido($id)) {
            return false;
        }
        try {
            $d = MetaGraph::get('/' . $id, ['fields' => self::CAMPOS[$nivel]]);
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
                    self::garantir($nv, $pai);
                }
            }
            self::upsertAnuncio($d, null);
        } elseif ($nivel === 'conjunto') {
            $pai = (string) ($d['campaign_id'] ?? '');
            if (self::idValido($pai) && !Db::valor('SELECT 1 FROM meta_campanhas WHERE id = ?', [$pai])) {
                self::garantir('campanha', $pai);
            }
            self::upsertConjunto($d, null);
        } else {
            self::upsertCampanha($d, null);
        }
        return true;
    }

    // =========================================================== Atribuição

    /**
     * Oportunidades com anuncio_id e sem campanha (ou conjunto) recebem conjunto_id e campanha_id do cadastro.
     * Anúncio fora do banco: busca GET /{ad_id} na hora (até $limiteBuscas por execução; "não existe" espera 24 h).
     */
    public static function resolverAtribuicoes(int $limiteBuscas): int
    {
        $ops = Db::todas(
            "SELECT id, anuncio_id, conjunto_id, campanha_id, linha_principal_id FROM oportunidades
             WHERE anuncio_id IS NOT NULL AND anuncio_id <> '' AND (campanha_id IS NULL OR conjunto_id IS NULL) AND excluido_em IS NULL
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
                    if (!self::garantir('anuncio', $ad)) {
                        $naoAchados[$ad] = agora_utc();
                    }
                } catch (MetaGraphErro $e) {
                    Log::aviso('Meta Ads: anúncio do lead não lido', ['tipo' => $e->tipo, 'codigo' => $e->codigoMeta]);
                    if ($e->deAcesso() || $e->tipo === 'limite') {
                        self::tratarErro($e);
                        $limiteBuscas = 0; // não insiste nesta execução
                    }
                }
                $a = self::anuncioComPais($ad);
            }
            if (!$a || ($a['campanha_id'] === null && $a['conjunto_id'] === null)) {
                continue;
            }
            $st = Db::q(
                'UPDATE oportunidades SET conjunto_id = COALESCE(conjunto_id, ?), campanha_id = COALESCE(campanha_id, ?),
                   linha_principal_id = COALESCE(linha_principal_id, ?)
                 WHERE id = ? AND anuncio_id = ? AND (campanha_id IS NULL OR conjunto_id IS NULL)',
                [$a['conjunto_id'], $a['campanha_id'], $a['linha_id'], (int) $op['id'], $ad]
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

    /** Últimos 3 dias completos e hoje, no fuso da conta. */
    public static function janelaReprocesso(): array
    {
        $hoje = new DateTimeImmutable(Periodo::hojeLocal());
        return [$hoje->modify('-' . self::DIAS_REPROCESSO . ' day')->format('Y-m-d'), $hoje->format('Y-m-d')];
    }

    /** Lê e grava os insights de [$de, $ate] (datas locais da conta, inclusivas). */
    public static function insights(string $de, string $ate): array
    {
        if (!Periodo::dataValida($de) || !Periodo::dataValida($ate) || $de > $ate) {
            throw new MetaGraphErro('config', 'Período inválido.');
        }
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
                    $buscas = 20; // limite ou instabilidade: o resto fica como registro mínimo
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

    private static function tratarErro(MetaGraphErro $e): void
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

    /** Erro que deve interromper o resto do cron (acesso ou limite). */
    private static function paraTudo(array $x): bool
    {
        return in_array($x['tipo'] ?? '', ['token', 'permissao', 'config', 'limite'], true);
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
