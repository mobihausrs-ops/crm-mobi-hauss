<?php
// API de Conversões para Business Messaging (Etapa 6): fila de eventos do WhatsApp (Click-to-WhatsApp) para a Meta.
// - A requisição do usuário só grava a fila (aoAtualizar → avaliar): nunca chama a Meta, e um erro aqui nunca derruba a ação.
// - O cron (cron(), fora da trava do WhatsApp, com trava própria e prazo) envia em lote: POST /{dataset}/events com
//   action_source = business_messaging, messaging_channel = whatsapp e user_data = ctwa_clid + whatsapp_business_account_id.
// - event_id determinístico (crm-{oportunidade}-{chave}), único no banco: um evento nunca é enviado duas vezes,
//   mesmo movendo a oportunidade para trás e para frente.
// - Só sai o necessário: ctwa_clid e o ID da WABA. Telefone, nome, e-mail e endereço nunca vão (nem com hash).
// Pesquisa com as fontes: crm-etapa6/pesquisa_capi.md (08/12/2026).
declare(strict_types=1);

final class Conversoes
{
    /** Eventos lógicos do CRM → nome padrão na Meta (lista aceita para business_messaging, guia de 27/10/2026). */
    public const EVENTOS = [
        'lead' => ['nome' => 'LeadSubmitted', 'rotulo' => 'Conversa iniciada por anúncio', 'gatilho' => 'Oportunidade criada (com o ctwa_clid do anúncio).', 'valor' => false],
        'qualificado' => ['nome' => 'QualifiedLead', 'rotulo' => 'Lead qualificado', 'gatilho' => 'Qualificado passa a "Sim" (etapa ou ficha).', 'valor' => false],
        'orcamento' => ['nome' => 'InitiateCheckout', 'rotulo' => 'Orçamento enviado', 'gatilho' => 'Valor do orçamento preenchido (proposta enviada), com o valor em BRL.', 'valor' => true],
        'venda' => ['nome' => 'Purchase', 'rotulo' => 'Venda fechada', 'gatilho' => 'Etapa do tipo ganho, com o valor total da venda (todos os ambientes) em BRL.', 'valor' => true],
        'cancelamento' => ['nome' => 'OrderCanceled', 'rotulo' => 'Venda cancelada', 'gatilho' => 'Venda já enviada à Meta e cancelada depois (a venda não é reenviada).', 'valor' => true],
    ];
    public const STATUS = [
        'pendente' => 'Pendente', 'enviando' => 'Enviando', 'enviado' => 'Enviado', 'falhou' => 'Falhou', 'sem_ctwa_clid' => 'Sem ctwa_clid',
        'expirado' => 'Expirado', 'teste' => 'Lead de teste', 'desfeito' => 'Desfeito antes do envio', 'desligado' => 'Evento desligado',
        'anterior' => 'Anterior à integração',
    ];
    /** Status que ainda podem mudar quando a oportunidade muda (os outros são finais: enviando, enviado e falhou). */
    private const REAVALIAVEIS = ['sem_ctwa_clid', 'teste', 'desfeito', 'desligado', 'expirado'];

    public const VERSAO_PADRAO = 'v27.0';
    public const PRAZO_PADRAO_DIAS = 7;       // event_time até 7 dias (Server Event Parameters / Using the API)
    public const MARGEM_SEG = 3600;           // 1 h de folga: um evento velho derruba o lote inteiro na Meta
    public const LOTE = 200;                  // a Meta aceita até 1.000 eventos por chamada
    public const MAX_TENTATIVAS = 5;
    public const ESPERA_BASE_MIN = 5;         // 5, 10, 20, 40 min
    public const PRAZO_CRON = 60;             // segundos por execução do cron
    public const TIMEOUT = 30;
    public const POR_EXECUCAO = 1000;
    public const VARREDURA_LOTE = 500;       // oportunidades por varredura
    private const PAUSA_MINIMA_SEG = 900;
    private const TRAVA = 'crm_conversoes';

    // ------------------------------------------------------------------ configuração

    public static function token(): string
    {
        return trim((string) Config::get('conversoes.token', ''));
    }

    public static function datasetId(): string
    {
        $d = trim((string) Config::get('conversoes.dataset_id', ''));
        return preg_match('/^\d{5,25}$/', $d) ? $d : '';
    }

    public static function datasetPreenchidoInvalido(): bool
    {
        return trim((string) Config::get('conversoes.dataset_id', '')) !== '' && self::datasetId() === '';
    }

    public static function graphBase(): string
    {
        $b = rtrim((string) Config::get('conversoes.graph_base', 'https://graph.facebook.com'), '/');
        return $b !== '' ? $b : 'https://graph.facebook.com';
    }

    public static function emTeste(): bool
    {
        return self::graphBase() !== 'https://graph.facebook.com';
    }

    public static function versao(): string
    {
        $v = (string) ConfiguracaoRepository::get('conversoes_graph_versao', self::VERSAO_PADRAO);
        return preg_match('/^v\d{1,3}\.\d{1,2}$/', $v) ? $v : self::VERSAO_PADRAO;
    }

    public static function prazoDias(): int
    {
        $d = (int) ConfiguracaoRepository::get('conversoes_prazo_dias', (string) self::PRAZO_PADRAO_DIAS);
        return max(1, min(self::PRAZO_PADRAO_DIAS, $d));
    }

    public static function wabaId(): string
    {
        $w = trim((string) ConfiguracaoRepository::get('whatsapp_waba_id', ''));
        return preg_match('/^\d{5,25}$/', $w) ? $w : '';
    }

    /** Código do Testar eventos (vazio = produção). */
    public static function codigoTeste(): string
    {
        $c = trim((string) ConfiguracaoRepository::get('conversoes_test_event_code', ''));
        return self::codigoTesteValido($c) ? $c : '';
    }

    public static function codigoTesteValido(string $c): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_-]{1,60}$/', $c);
    }

    public static function nomeValido(string $n): bool
    {
        return (bool) preg_match('/^[A-Za-z][A-Za-z0-9_]{1,49}$/', $n);
    }

    /** Mapeamento atual: chave => ['ativo' => bool, 'nome' => string]. */
    public static function mapa(): array
    {
        $salvo = json_decode((string) ConfiguracaoRepository::get('conversoes_eventos', ''), true);
        $m = [];
        foreach (self::EVENTOS as $k => $e) {
            $s = is_array($salvo[$k] ?? null) ? $salvo[$k] : [];
            $nome = is_string($s['nome'] ?? null) && self::nomeValido($s['nome']) ? $s['nome'] : $e['nome'];
            $m[$k] = ['ativo' => !array_key_exists('ativo', $s) || (int) $s['ativo'] === 1, 'nome' => $nome];
        }
        return $m;
    }

    /** O que falta para enviar (sem nenhuma chamada). null = pronto. */
    public static function erroConfig(): ?string
    {
        if (self::token() === '') {
            return 'Token não preenchido em app/config.php (conversoes.token).';
        }
        if (self::datasetId() === '') {
            return self::datasetPreenchidoInvalido()
                ? 'ID do dataset inválido em app/config.php (conversoes.dataset_id: só números).'
                : 'ID do dataset não preenchido em app/config.php (conversoes.dataset_id).';
        }
        $b = MetaAdsConfig::erroBase(self::graphBase(), 'conversoes.graph_base');
        if ($b !== null) {
            return $b;
        }
        if (self::wabaId() === '') {
            return 'ID da conta do WhatsApp Business (WABA) não preenchido em Configurações > WhatsApp.';
        }
        return null;
    }

    /**
     * Aviso gravado pelo cron. O de token/permissão guarda a impressão digital da credencial (hash, nunca o token):
     * o cron (limparAlertaVencido) apaga o aviso quando o token ou o dataset mudou em app/config.php, mesmo sem
     * nenhum evento na fila. Também é apagado na próxima chamada aceita pela Meta.
     */
    public static function alerta(): ?array
    {
        $a = json_decode((string) ConfiguracaoRepository::get('conversoes_alerta', ''), true);
        return is_array($a) ? $a : null;
    }

    /**
     * Só no cron (linha de comando): a requisição web pode ler um app/config.php antigo do cache do PHP (opcache)
     * por alguns segundos depois da troca, e não pode apagar um aviso que ainda vale.
     */
    private static function limparAlertaVencido(): void
    {
        $a = self::alerta();
        if ($a && in_array($a['tipo'] ?? '', ['token', 'permissao'], true) && ($a['credencial'] ?? '') !== self::impressaoCredencial()) {
            ConfiguracaoRepository::set('conversoes_alerta', null);
        }
    }

    /** Impressão digital do token + dataset (16 caracteres de um SHA-256; não permite recuperar o token). */
    private static function impressaoCredencial(): string
    {
        return substr(hash('sha256', 'crm-conversoes|' . self::token() . '|' . self::datasetId()), 0, 16);
    }

    public static function pausadoAte(): ?string
    {
        $p = (string) ConfiguracaoRepository::get('conversoes_pausado_ate', '');
        return ($p !== '' && $p > agora_utc()) ? $p : null;
    }

    public static function eventId(int $oportunidadeId, string $chave): string
    {
        return 'crm-' . $oportunidadeId . '-' . $chave;
    }

    // ------------------------------------------------------------------ fila (chamada nas ações do usuário)

    /**
     * Gancho seguro para as ações do usuário (mover etapa, salvar proposta, dados, ambientes): grava a fila
     * e nunca lança erro. Rápido: só consultas locais.
     */
    public static function aoAtualizar(int $oportunidadeId): void
    {
        try {
            if (Db::pdo()->inTransaction()) {
                // Dentro da transação de outra rotina: não mistura; a varredura do cron avalia em até 5 min
                return;
            }
            self::avaliar($oportunidadeId);
        } catch (Throwable $e) {
            // A ação do usuário já foi gravada; a varredura do cron refaz a avaliação
            Log::erro('Conversões: falha ao avaliar a oportunidade', ['oportunidade' => $oportunidadeId, 'tipo' => get_class($e), 'msg' => mb_substr($e->getMessage(), 0, 200)]);
        }
    }

    /**
     * Confere a oportunidade e grava/atualiza as linhas de eventos_conversao (idempotente).
     * Linha nova: pendente, sem_ctwa_clid, teste ou expirado. Linha "pendente" cuja condição deixou de valer: desfeito.
     * Linhas enviadas ou que falharam nunca mudam aqui.
     */
    public static function avaliar(int $oportunidadeId): void
    {
        $mapa = self::mapa();
        $codigo = self::codigoTeste();
        $agora = agora_utc();
        $limite = self::limiteExpiracao();
        $inicio = (string) ConfiguracaoRepository::get('conversoes_inicio', '');
        Db::transacao(static function () use ($mapa, $codigo, $agora, $limite, $inicio, $oportunidadeId): void {
            // Trava a oportunidade: duas avaliações simultâneas (mover rápido, cron) não se cruzam
            if (Db::valor('SELECT id FROM oportunidades WHERE id = ? FOR UPDATE', [$oportunidadeId]) === null) {
                return;
            }
            // Lida depois da trava (a 1ª leitura comum da transação): vê o último estado gravado por quem tinha a trava
            $op = Db::linha(
                "SELECT o.id, o.funil_id, o.ctwa_clid, o.is_teste, o.qualificado, o.valor_orcamento, o.orcamento_enviado_em, o.valor_venda, o.data_venda,
                        o.fechado_em, o.cancelado_em, o.criado_em, o.excluido_em, e.tipo AS etapa_tipo
                 FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id WHERE o.id = ?",
                [$oportunidadeId]
            );
            if (!$op) {
                return;
            }
            $linhas = [];
            foreach (Db::todas('SELECT * FROM eventos_conversao WHERE oportunidade_id = ? AND chave IS NOT NULL FOR UPDATE', [$oportunidadeId]) as $l) {
                $linhas[$l['chave']] = $l;
            }
            foreach (self::EVENTOS as $chave => $def) {
                $cond = $op['excluido_em'] === null ? self::condicao($chave, $op, $linhas) : null;
                $atual = $linhas[$chave] ?? null;
                $ativo = $mapa[$chave]['ativo'];
                if ($cond === null) {
                    if ($atual && in_array($atual['status'], ['pendente', 'teste', 'sem_ctwa_clid', 'desligado'], true)) {
                        self::mudar((int) $atual['id'], 'desfeito', self::motivoDesfeito($chave, $op));
                    }
                    continue;
                }
                if ($atual === null) {
                    if (!$ativo) {
                        continue; // evento desligado: não cria nada
                    }
                    // 1ª avaliação: o que já valia antes do início da integração não sai com a hora de agora
                    $anterior = self::anteriorAoInicio($chave, $op, $inicio);
                    [$status, $motivo] = $anterior !== null
                        ? ['anterior', $anterior]
                        : self::destino($op, $cond['time'], $ativo, $codigo, $limite);
                    Db::q(
                        'INSERT INTO eventos_conversao (oportunidade_id, chave, evento, event_id, valor, event_time, status, motivo, criado_em, atualizado_em)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id',
                        [$oportunidadeId, $chave, $mapa[$chave]['nome'], self::eventId($oportunidadeId, $chave), $cond['valor'], $cond['time'], $status, $motivo, $agora, $agora]
                    );
                    continue;
                }
                [$status, $motivo] = self::destino($op, $cond['time'], $ativo, $codigo, $limite);
                if ($atual['status'] === 'pendente' || in_array($atual['status'], self::REAVALIAVEIS, true)) {
                    // Pendente acompanha a oportunidade (valor e momento); os não enviados podem voltar a pendente.
                    // Expirado só volta se o momento do evento mudou para dentro do prazo (ex.: orçamento novo).
                    if ($atual['status'] === 'expirado' && $status === 'pendente' && (string) $atual['event_time'] >= $cond['time']) {
                        continue;
                    }
                    // Volta para a fila (de desligado, teste, desfeito...): começa do zero. Decidido aqui com o status lido,
                    // porque no SET do MySQL a coluna status já teria o valor novo nas expressões seguintes.
                    $volta = $status === 'pendente' && $atual['status'] !== 'pendente';
                    Db::q(
                        'UPDATE eventos_conversao SET status = ?, motivo = ?, valor = ?, event_time = ?, evento = ?' .
                        ($volta ? ', tentativas = 0, proxima_tentativa_em = NULL' : '') . ' WHERE id = ?',
                        [$status, $motivo, $cond['valor'], $cond['time'], $mapa[$chave]['nome'], (int) $atual['id']]
                    );
                }
            }
        });
    }

    /**
     * Na 1ª avaliação de um evento sem data própria: ele já valia antes de conversoes_inicio? Devolve o motivo
     * (linha "anterior", nunca enviada) ou null. Eventos com data própria (lead, orçamento com data, venda com data)
     * seguem o prazo normal (expiram se forem velhos).
     * - Qualificado: 1ª entrada numa etapa que marca qualificado (histórico de etapas). Sem histórico (qualificado pela
     *   ficha): oportunidade criada antes do início e sem passagem real para qualificado na auditoria depois dele
     *   (chave "qualificou", gravada só quando o campo muda para 1) = já era qualificada.
     * - Orçamento sem data de envio e venda sem data: oportunidade criada antes do início.
     */
    private static function anteriorAoInicio(string $chave, array $op, string $inicio): ?string
    {
        if ($inicio === '' || !in_array($chave, ['qualificado', 'orcamento', 'venda'], true)) {
            return null;
        }
        $antiga = (string) $op['criado_em'] < $inicio;
        $quando = data_br($inicio);
        if ($chave === 'qualificado') {
            $entrada = Db::valor(
                'SELECT MIN(h.criado_em) FROM historico_etapas h JOIN etapas e ON e.id = h.etapa_para
                 WHERE h.oportunidade_id = ? AND (e.marca_qualificado = 1
                       OR e.ordem >= (SELECT MIN(q.ordem) FROM etapas q WHERE q.funil_id = e.funil_id AND q.marca_qualificado = 1))
                   AND e.tipo IN (\'aberta\', \'ganho\')',
                [(int) $op['id']]
            );
            if ($entrada !== null) {
                return (string) $entrada < $inicio
                    ? 'Já estava qualificado antes do início das conversões (' . $quando . '): não é enviado com a data de hoje.'
                    : null;
            }
            if (!$antiga) {
                return null;
            }
            $editadaDepois = Db::valor(
                "SELECT 1 FROM auditoria WHERE entidade = 'oportunidades' AND entidade_id = ? AND acao = 'oportunidade_editada'
                   AND criado_em >= ? AND JSON_UNQUOTE(JSON_EXTRACT(dados_json, '$.qualificou')) = 'true' LIMIT 1",
                [(string) $op['id'], $inicio]
            );
            return $editadaDepois ? null : 'Já estava qualificado antes do início das conversões (' . $quando . '): não é enviado com a data de hoje.';
        }
        if ($chave === 'orcamento') {
            return $antiga && !$op['orcamento_enviado_em']
                ? 'Orçamento sem data de envio, de oportunidade anterior ao início das conversões (' . $quando . '): não é enviado com a data de hoje.'
                : null;
        }
        return $antiga && !$op['data_venda'] && !$op['fechado_em']
            ? 'Venda sem data, de oportunidade anterior ao início das conversões (' . $quando . '): não é enviada com a data de hoje.'
            : null;
    }

    /**
     * Condição de cada evento no estado atual da oportunidade. Devolve ['time' => UTC, 'valor' => ?string] ou null.
     * $linhas: linhas já gravadas (o cancelamento só vale se a venda foi enviada).
     */
    private static function condicao(string $chave, array $op, array $linhas): ?array
    {
        $agora = agora_utc();
        switch ($chave) {
            case 'lead':
                return ['time' => (string) $op['criado_em'], 'valor' => null];
            case 'qualificado':
                if ((string) $op['qualificado'] !== '1') {
                    return null;
                }
                // Momento: a 1ª vez que o CRM viu o lead qualificado (a linha guarda; nova = agora)
                $t = $linhas['qualificado']['event_time'] ?? null;
                return ['time' => $t && ($linhas['qualificado']['status'] ?? '') !== 'desfeito' ? (string) $t : $agora, 'valor' => null];
            case 'orcamento':
                if ($op['valor_orcamento'] === null || (float) $op['valor_orcamento'] <= 0) {
                    return null;
                }
                return ['time' => min($agora, (string) ($op['orcamento_enviado_em'] ?: $agora)), 'valor' => (string) $op['valor_orcamento']];
            case 'venda':
                if ($op['etapa_tipo'] !== 'ganho' || $op['valor_venda'] === null || (float) $op['valor_venda'] <= 0) {
                    return null;
                }
                return ['time' => self::momentoVenda($op), 'valor' => (string) $op['valor_venda']];
            case 'cancelamento':
                if ($op['etapa_tipo'] !== 'cancelado' || ($linhas['venda']['status'] ?? '') !== 'enviado') {
                    return null;
                }
                $t = $op['cancelado_em'] ? min($agora, (string) $op['cancelado_em']) : $agora;
                // Valor: o da venda enviada (a oportunidade cancelada mantém valor_venda)
                $v = $op['valor_venda'] !== null ? (string) $op['valor_venda'] : ($linhas['venda']['valor'] ?? null);
                return ['time' => $t, 'valor' => $v];
        }
        return null;
    }

    /**
     * Momento da venda: o fim do dia da venda (fuso da loja), sem passar do registro no CRM nem de agora.
     * Venda registrada no mesmo dia → o momento do registro.
     */
    private static function momentoVenda(array $op): string
    {
        $agora = agora_utc();
        $registro = (string) ($op['fechado_em'] ?: $agora);
        if (!$op['data_venda']) {
            return min($agora, $registro);
        }
        $fimDia = (new DateTimeImmutable((string) $op['data_venda'] . ' 23:59:59', fuso_exibicao()))
            ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        return min($agora, $registro, $fimDia);
    }

    /** Status de uma linha cuja condição vale. */
    private static function destino(array $op, string $time, bool $ativo, string $codigo, string $limite): array
    {
        if (!$ativo) {
            return ['desligado', 'Evento desligado em Configurações > Conversões.'];
        }
        if (trim((string) $op['ctwa_clid']) === '') {
            return ['sem_ctwa_clid', 'sem ctwa_clid (lead orgânico, indicação, anúncio no Status ou sem o identificador do clique)'];
        }
        if ((int) $op['is_teste'] === 1 && $codigo === '') {
            return ['teste', 'Lead de teste: só é enviado no modo teste (com o código do Testar eventos).'];
        }
        if ($time < $limite) {
            return ['expirado', self::motivoExpirado()];
        }
        return ['pendente', null];
    }

    private static function motivoExpirado(): string
    {
        return 'Mais antigo que o prazo aceito pela Meta (' . self::prazoDias() . ' dias desde o evento); não é enviado.';
    }

    private static function motivoDesfeito(string $chave, array $op): string
    {
        if ($chave === 'venda' && $op['etapa_tipo'] === 'cancelado') {
            return 'Venda cancelada antes do envio: a venda não foi enviada.';
        }
        if ($op['excluido_em'] !== null) {
            return 'Oportunidade excluída antes do envio.';
        }
        return 'A oportunidade saiu da condição antes do envio (ex.: voltou de etapa). Volta para a fila se a condição voltar.';
    }

    private static function mudar(int $id, string $status, ?string $motivo): void
    {
        Db::q('UPDATE eventos_conversao SET status = ?, motivo = ? WHERE id = ?', [$status, $motivo !== null ? mb_substr($motivo, 0, 255) : null, $id]);
    }

    /** event_time mais antigo que isto não é enviado (prazo menos a margem). */
    private static function limiteExpiracao(): string
    {
        return gmdate('Y-m-d H:i:s', time() - self::prazoDias() * 86400 + self::MARGEM_SEG);
    }

    // ------------------------------------------------------------------ envio (cron)

    /**
     * Cron (a cada 5 min, fora da trava do WhatsApp): varre as oportunidades alteradas, marca os expirados e envia
     * os pendentes em lote, com prazo total. Devolve contadores para o resumo do cron.
     */
    public static function cron(int $prazo = self::PRAZO_CRON): array
    {
        if ((int) Db::valor('SELECT GET_LOCK(?, 0)', [self::TRAVA]) !== 1) {
            return ['conversoes_ocupado' => 1];
        }
        $r = ['conversoes_enviados' => 0, 'conversoes_falhas' => 0, 'conversoes_expirados' => 0];
        try {
            // Horário de cada execução (mesmo sem evento para enviar), mostrado em Saúde do sistema
            ConfiguracaoRepository::set('conversoes_ultima_execucao', agora_utc());
            self::limparAlertaVencido();
            $r['conversoes_presos'] = self::recuperarPresos();
            $r['conversoes_avaliadas'] = self::varrer();
            $r['conversoes_expirados'] = self::expirar();
            if (self::pausadoAte() !== null) {
                return $r + ['conversoes_pausado' => 1];
            }
            $pendentes = (int) Db::valor(
                "SELECT COUNT(*) FROM eventos_conversao WHERE status = 'pendente' AND (proxima_tentativa_em IS NULL OR proxima_tentativa_em <= ?)",
                [agora_utc()]
            );
            if ($pendentes === 0) {
                return $r;
            }
            $erro = self::erroConfig();
            if ($erro !== null) {
                // Sem nenhuma chamada: os pendentes esperam (não gastam tentativas) e a tela avisa
                self::gravarAlerta('config', $erro);
                return $r + ['conversoes_sem_config' => 1];
            }
            MetaGraph::definirPrazo($prazo);
            $e = self::enviarPendentes();
            $r['conversoes_enviados'] = $e['enviados'];
            $r['conversoes_falhas'] = $e['falhas'];
        } finally {
            MetaGraph::semPrazo();
            Db::valor('SELECT RELEASE_LOCK(?)', [self::TRAVA]);
        }
        return $r;
    }

    /**
     * Rede de segurança: reavalia as oportunidades alteradas desde a última varredura (o gancho pode ter falhado,
     * e o ctwa_clid pode chegar depois por um novo clique no anúncio). Nunca olha antes do início da Etapa 6.
     * Marca: conversoes_varredura_em (+ conversoes_varredura_id quando o lote veio cheio).
     * - Lote incompleto: a próxima começa 10 min antes da hora desta (sobreposição para gravações atrasadas).
     * - Lote cheio (VARREDURA_LOTE): cursor composto (atualizado_em, id) da última vista, sem sobreposição; assim
     *   centenas de oportunidades com o mesmo atualizado_em (atualização em massa) não prendem a varredura.
     */
    private static function varrer(): int
    {
        $inicio = (string) ConfiguracaoRepository::get('conversoes_inicio', '');
        if ($inicio === '') {
            $inicio = agora_utc();
            ConfiguracaoRepository::set('conversoes_inicio', $inicio);
        }
        $ultima = (string) ConfiguracaoRepository::get('conversoes_varredura_em', '');
        $ultimoId = (string) ConfiguracaoRepository::get('conversoes_varredura_id', '');
        $agora = agora_utc();
        $lote = self::VARREDURA_LOTE;
        if ($ultima !== '' && ctype_digit($ultimoId) && $ultima >= $inicio) {
            // Continuação de um lote cheio: depois de (atualizado_em, id) da última vista
            $ids = Db::todas(
                "SELECT id, atualizado_em FROM oportunidades WHERE atualizado_em >= ? AND (atualizado_em > ? OR id > ?)
                 ORDER BY atualizado_em, id LIMIT $lote",
                [$ultima, $ultima, (int) $ultimoId]
            );
        } else {
            $desde = max($inicio, $ultima !== '' ? gmdate('Y-m-d H:i:s', strtotime($ultima . ' UTC') - 600) : $inicio);
            $ids = Db::todas("SELECT id, atualizado_em FROM oportunidades WHERE atualizado_em >= ? ORDER BY atualizado_em, id LIMIT $lote", [$desde]);
        }
        // Pendentes também são reavaliados (a condição pode ter mudado sem passar pelo gancho), e os "desligado" de
        // eventos ligados ainda no prazo (evento religado em Configurações > Conversões)
        $pend = Db::todas("SELECT DISTINCT oportunidade_id AS id FROM eventos_conversao WHERE status = 'pendente' AND oportunidade_id IS NOT NULL LIMIT 1000");
        $ligados = array_keys(array_filter(self::mapa(), static fn(array $m): bool => $m['ativo']));
        $religar = $ligados ? self::comDesligado($ligados, 1000) : [];
        $vistos = [];
        foreach (array_merge($ids, $pend, $religar) as $l) {
            $id = (int) $l['id'];
            if (isset($vistos[$id])) {
                continue;
            }
            $vistos[$id] = true;
            self::aoAtualizar($id);
        }
        if (count($ids) >= $lote) {
            $u = end($ids);
            ConfiguracaoRepository::set('conversoes_varredura_em', (string) $u['atualizado_em']);
            ConfiguracaoRepository::set('conversoes_varredura_id', (string) (int) $u['id']);
        } else {
            ConfiguracaoRepository::set('conversoes_varredura_em', $agora);
            ConfiguracaoRepository::set('conversoes_varredura_id', '');
        }
        return count($vistos);
    }

    /** Oportunidades com linha "desligado" destas chaves e evento ainda dentro do prazo. */
    public static function comDesligado(array $chaves, int $limite): array
    {
        $chaves = array_values(array_intersect($chaves, array_keys(self::EVENTOS)));
        if (!$chaves) {
            return [];
        }
        return Db::todas(
            "SELECT DISTINCT oportunidade_id AS id FROM eventos_conversao
             WHERE status = 'desligado' AND oportunidade_id IS NOT NULL AND event_time >= ? AND chave IN (" . implode(',', array_fill(0, count($chaves), '?')) . ')
             LIMIT ' . max(1, $limite),
            array_merge([self::limiteExpiracao()], $chaves)
        );
    }

    /**
     * "enviando" há mais de 10 min (o processo caiu no meio do envio): volta para a fila contando a tentativa.
     * Risco conhecido: se a Meta recebeu antes da queda, a nova tentativa duplica (a Meta não deduplica Business Messaging).
     */
    private static function recuperarPresos(): int
    {
        return Db::q(
            "UPDATE eventos_conversao SET status = IF(tentativas + 1 >= ?, 'falhou', 'pendente'), tentativas = tentativas + 1,
                    proxima_tentativa_em = ?, motivo = 'Envio interrompido sem confirmação da Meta (confira no Gerenciador de Eventos).'
             WHERE status = 'enviando' AND ultima_tentativa_em < ?",
            [self::MAX_TENTATIVAS, gmdate('Y-m-d H:i:s', time() + self::ESPERA_BASE_MIN * 60), gmdate('Y-m-d H:i:s', time() - 600)]
        )->rowCount();
    }

    /** Pendentes velhos demais viram "expirado" (nunca entram num lote: derrubariam o lote inteiro). */
    private static function expirar(): int
    {
        return Db::q(
            "UPDATE eventos_conversao SET status = 'expirado', motivo = ? WHERE status = 'pendente' AND event_time < ?",
            [self::motivoExpirado(), self::limiteExpiracao()]
        )->rowCount();
    }

    private static function enviarPendentes(): array
    {
        $res = ['enviados' => 0, 'falhas' => 0];
        $linhas = Db::todas(
            "SELECT ev.id, ev.oportunidade_id, ev.chave, ev.event_id, ev.event_time, ev.tentativas,
                    o.ctwa_clid, o.valor_orcamento, o.valor_venda, o.is_teste
             FROM eventos_conversao ev JOIN oportunidades o ON o.id = ev.oportunidade_id
             WHERE ev.status = 'pendente' AND ev.chave IS NOT NULL AND (ev.proxima_tentativa_em IS NULL OR ev.proxima_tentativa_em <= ?)
             ORDER BY ev.event_time, ev.id LIMIT " . self::POR_EXECUCAO,
            [agora_utc()]
        );
        $mapa = self::mapa();
        $codigo = self::codigoTeste();
        $waba = self::wabaId();
        $itens = [];
        foreach ($linhas as $l) {
            if (!isset($mapa[$l['chave']]) || !$mapa[$l['chave']]['ativo']) {
                self::mudar((int) $l['id'], 'desligado', 'Evento desligado em Configurações > Conversões.');
                continue;
            }
            $evento = self::montarEvento($l, $mapa[$l['chave']]['nome'], $waba);
            if ($evento === null) {
                continue;
            }
            $itens[] = ['linha' => $l, 'evento' => $evento];
        }
        foreach (array_chunk($itens, self::LOTE) as $lote) {
            $r = self::enviarLote($lote, $codigo, true);
            $res['enviados'] += $r['enviados'];
            $res['falhas'] += $r['falhas'];
            if ($r['parar']) {
                break;
            }
        }
        if ($res['enviados'] > 0) {
            ConfiguracaoRepository::set('conversoes_ultimo_envio', agora_utc());
        }
        return $res;
    }

    /** Evento no formato do guia de Business Messaging (só ctwa_clid + WABA em user_data). */
    private static function montarEvento(array $l, string $nome, string $waba): ?array
    {
        $clid = trim((string) $l['ctwa_clid']);
        if ($clid === '') {
            self::mudar((int) $l['id'], 'sem_ctwa_clid', 'sem ctwa_clid (lead orgânico, indicação, anúncio no Status ou sem o identificador do clique)');
            return null;
        }
        $ev = [
            'event_name' => $nome,
            'event_time' => (int) strtotime((string) $l['event_time'] . ' UTC'),
            'event_id' => (string) $l['event_id'],
            'action_source' => 'business_messaging',
            'messaging_channel' => 'whatsapp',
            'user_data' => ['whatsapp_business_account_id' => $waba, 'ctwa_clid' => $clid],
        ];
        if (self::EVENTOS[$l['chave']]['valor']) {
            $valor = $l['chave'] === 'orcamento' ? $l['valor_orcamento'] : $l['valor_venda'];
            if ($valor === null || (float) $valor <= 0) {
                self::mudar((int) $l['id'], 'desfeito', 'Sem valor no momento do envio.');
                return null;
            }
            // Valor em reais com 2 casas (DECIMAL do banco, sem conta em float)
            $ev['custom_data'] = ['currency' => 'BRL', 'value' => (float) number_format((float) $valor, 2, '.', '')];
        }
        return $ev;
    }

    /**
     * Envia um lote. Recusa por parâmetro num lote com mais de um evento: reenvia um a um (o evento ruim não
     * segura os outros). Devolve ['enviados', 'falhas', 'parar'].
     */
    private static function enviarLote(array $lote, string $codigo, bool $dividir): array
    {
        // Prazo: não começa um POST sem o tempo inteiro do timeout (um POST cortado no meio pode ter chegado à Meta
        // e gastaria uma tentativa). O lote fica na fila, sem gastar tentativa, para a próxima execução.
        if (MetaGraph::restante() < self::TIMEOUT) {
            if (!$dividir) {
                self::devolver($lote); // um a um: este item já estava reservado
            }
            return ['enviados' => 0, 'falhas' => 0, 'parar' => true];
        }
        // Reserva: só sai o que ainda está pendente agora; "enviando" não é mexido pela avaliação (uma volta de etapa
        // no meio do envio não pode apagar a marca de um evento que a Meta já recebeu)
        if ($dividir) {
            $agoraR = agora_utc();
            $lote = array_values(array_filter($lote, static fn(array $i): bool => Db::q(
                "UPDATE eventos_conversao SET status = 'enviando', ultima_tentativa_em = ? WHERE id = ? AND status = 'pendente'",
                [$agoraR, (int) $i['linha']['id']]
            )->rowCount() === 1));
            if (!$lote) {
                return ['enviados' => 0, 'falhas' => 0, 'parar' => false];
            }
        }
        $corpo = ['data' => array_column($lote, 'evento')];
        if ($codigo !== '') {
            $corpo['test_event_code'] = $codigo;
        }
        $agora = agora_utc();
        try {
            $resp = MetaGraph::post('/' . self::datasetId() . '/events', $corpo, [
                'cred' => ['token' => self::token(), 'base' => self::graphBase(), 'versao' => self::versao(), 'rotulo' => 'Conversões', 'chave_base' => 'conversoes.graph_base'],
                'uso' => false,
                'timeout' => self::TIMEOUT,
                'timeout_inteiro' => true,
                'token_no_corpo' => true,
            ]);
        } catch (MetaGraphErro $e) {
            if (in_array($e->tipo, ['prazo', 'limite', 'config'], true)) {
                // Não chegou a ser aceito: volta para a fila sem gastar tentativa
                self::devolver($lote);
            }
            if ($e->tipo === 'prazo') {
                return ['enviados' => 0, 'falhas' => 0, 'parar' => true]; // fica para a próxima execução
            }
            if ($e->tipo === 'limite') {
                // Limite de uso: não repete; pausa pelo tempo informado (mínimo 15 min), sem gastar tentativa
                $seg = max(self::PAUSA_MINIMA_SEG, $e->esperarSeg);
                ConfiguracaoRepository::set('conversoes_pausado_ate', gmdate('Y-m-d H:i:s', time() + $seg));
                self::gravarAlerta('limite', 'Limite de uso da Meta: envios pausados por ' . (int) ceil($seg / 60) . ' min.');
                return ['enviados' => 0, 'falhas' => 0, 'parar' => true];
            }
            if ($e->tipo === 'config') {
                self::gravarAlerta('config', $e->getMessage());
                return ['enviados' => 0, 'falhas' => 0, 'parar' => true];
            }
            if ($dividir && count($lote) > 1 && $e->tipo === 'parametro') {
                $soma = ['enviados' => 0, 'falhas' => 0, 'parar' => false];
                foreach ($lote as $n => $item) {
                    $r = self::enviarLote([$item], $codigo, false);
                    $soma['enviados'] += $r['enviados'];
                    $soma['falhas'] += $r['falhas'];
                    if ($r['parar']) {
                        $soma['parar'] = true;
                        self::devolver(array_slice($lote, $n + 1)); // os que não foram tentados voltam para a fila
                        break;
                    }
                }
                return $soma;
            }
            $texto = self::textoErro($e);
            if ($e->tipo === 'token' || $e->tipo === 'permissao') {
                self::gravarAlerta($e->tipo, $texto);
            }
            foreach ($lote as $item) {
                self::registrarFalha($item['linha'], $texto, $item['evento'], $codigo);
            }
            // Token/permissão: nada mais vai funcionar nesta execução
            return ['enviados' => 0, 'falhas' => count($lote), 'parar' => $e->deAcesso() || $e->tipo === 'conexao'];
        }
        $recebidos = (int) ($resp['events_received'] ?? -1);
        $resumo = self::textoResposta($resp, count($lote));
        foreach ($lote as $item) {
            Db::q(
                "UPDATE eventos_conversao SET status = 'enviado', motivo = NULL, enviado_em = ?, ultima_tentativa_em = ?, tentativas = tentativas + 1,
                        proxima_tentativa_em = NULL, resposta = ?, payload_json = ?, test_event_code = ?, evento = ?
                 WHERE id = ? AND status = 'enviando'",
                [$agora, $agora, $resumo, self::json($item['evento']), $codigo !== '' ? $codigo : null, $item['evento']['event_name'], (int) $item['linha']['id']]
            );
        }
        if ($recebidos >= 0 && $recebidos < count($lote)) {
            Log::aviso('Conversões: a Meta recebeu menos eventos do que os enviados', ['enviados' => count($lote), 'recebidos' => $recebidos]);
        }
        ConfiguracaoRepository::set('conversoes_alerta', null);
        return ['enviados' => count($lote), 'falhas' => 0, 'parar' => false];
    }

    private static function registrarFalha(array $l, string $texto, array $evento, string $codigo): void
    {
        $t = (int) $l['tentativas'] + 1;
        $agora = agora_utc();
        if ($t >= self::MAX_TENTATIVAS) {
            Db::q(
                "UPDATE eventos_conversao SET status = 'falhou', tentativas = ?, ultima_tentativa_em = ?, proxima_tentativa_em = NULL, resposta = ?,
                        motivo = ?, payload_json = ?, test_event_code = ?, evento = ? WHERE id = ? AND status = 'enviando'",
                [$t, $agora, $texto, 'Falhou ' . $t . ' vezes. Confira a resposta e use "Reenviar".', self::json($evento), $codigo !== '' ? $codigo : null,
                 $evento['event_name'], (int) $l['id']]
            );
            return;
        }
        $espera = self::ESPERA_BASE_MIN * (2 ** ($t - 1));
        Db::q(
            "UPDATE eventos_conversao SET status = 'pendente', tentativas = ?, ultima_tentativa_em = ?, proxima_tentativa_em = ?, resposta = ?, motivo = ?,
                    payload_json = ?, test_event_code = ?, evento = ? WHERE id = ? AND status = 'enviando'",
            [$t, $agora, gmdate('Y-m-d H:i:s', time() + $espera * 60), $texto, 'Nova tentativa em ' . $espera . ' min.', self::json($evento),
             $codigo !== '' ? $codigo : null, $evento['event_name'], (int) $l['id']]
        );
    }

    private static function devolver(array $lote): void
    {
        foreach ($lote as $item) {
            Db::q("UPDATE eventos_conversao SET status = 'pendente' WHERE id = ? AND status = 'enviando'", [(int) $item['linha']['id']]);
        }
    }

    /** Texto do erro gravado na fila (sem token; com a mensagem original da Meta e o código). */
    private static function textoErro(MetaGraphErro $e): string
    {
        $base = match ($e->tipo) {
            'token' => 'Token recusado pela Meta (expirado ou inválido). Gere um novo e atualize conversoes.token em app/config.php',
            'permissao' => 'O token não tem permissão para enviar eventos deste dataset (whatsapp_business_manage_events)',
            'parametro' => 'A Meta recusou o evento (confira o nome do evento em Configurações > Conversões)',
            'temporario' => 'A Meta está instável no momento',
            'conexao' => $e->getMessage(),
            default => 'A Meta recusou o envio',
        };
        $partes = [$base];
        if ($e->metaMensagem !== '') {
            $partes[] = 'Meta: ' . $e->metaMensagem;
        }
        $partes[] = $e->codigoMeta ? 'código ' . $e->codigoMeta . ($e->subcodigo ? '/' . $e->subcodigo : '') : ($e->status ? 'HTTP ' . $e->status : '');
        if ($e->fbtrace !== '') {
            $partes[] = 'fbtrace_id ' . $e->fbtrace;
        }
        return mb_substr(self::semSegredo(implode(' · ', array_filter($partes))), 0, 2000);
    }

    private static function textoResposta(array $resp, int $enviados): string
    {
        $r = ['events_received' => $resp['events_received'] ?? null, 'enviados' => $enviados];
        if (!empty($resp['messages'])) {
            $r['messages'] = array_slice((array) $resp['messages'], 0, 5);
        }
        if (!empty($resp['fbtrace_id'])) {
            $r['fbtrace_id'] = (string) $resp['fbtrace_id'];
        }
        return mb_substr(self::semSegredo(self::json($r)), 0, 2000);
    }

    /** Nenhum token nem ID do dataset em texto gravado ou mostrado. */
    private static function semSegredo(string $s): string
    {
        foreach ([self::token(), self::datasetId()] as $seg) {
            if ($seg !== '') {
                $s = str_replace($seg, '***', $s);
            }
        }
        return (string) preg_replace('/access_token=[^&\s"]+/i', 'access_token=***', $s);
    }

    private static function gravarAlerta(string $tipo, string $msg): void
    {
        $atual = self::alerta();
        if ($atual && $atual['tipo'] === $tipo && $atual['msg'] === mb_substr(self::semSegredo($msg), 0, 500)) {
            return;
        }
        ConfiguracaoRepository::set('conversoes_alerta', self::json([
            'tipo' => $tipo, 'msg' => mb_substr(self::semSegredo($msg), 0, 500), 'em' => agora_utc(), 'credencial' => self::impressaoCredencial(),
        ]));
    }

    private static function json(array $a): string
    {
        return (string) json_encode($a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    // ------------------------------------------------------------------ tela

    /** "Reenviar" (só falhou): volta para a fila; o cron envia em até 5 min. Nunca chama a Meta na requisição. */
    public static function reenviar(int $id): bool
    {
        $n = Db::q(
            "UPDATE eventos_conversao SET status = 'pendente', tentativas = 0, proxima_tentativa_em = NULL, motivo = 'Reenvio pedido pelo gestor.'
             WHERE id = ? AND status = 'falhou'",
            [$id]
        )->rowCount();
        if ($n > 0) {
            $op = Db::valor('SELECT oportunidade_id FROM eventos_conversao WHERE id = ?', [$id]);
            if ($op) {
                // Confere de novo (expirado, desfeito ou o nome atual do evento)
                self::aoAtualizar((int) $op);
            }
        }
        return $n > 0;
    }
}
