<?php
// Processa o payload do webhook do WhatsApp (campos da pesquisa de 07/12/2026):
// messages (mensagens e status), smb_message_echoes (enviadas pelo celular), history (importação),
// smb_app_state_sync (nome do contato) e account_update (só registro).
// Idempotente: mensagem por wamid único, status por (wamid, status). Rodar o mesmo payload duas vezes não duplica nada.
declare(strict_types=1);

final class WhatsappProcessador
{
    public const TIPOS_MIDIA = ['image', 'video', 'audio', 'document', 'sticker'];
    private const STATUS = ['sent' => 'enviada', 'delivered' => 'entregue', 'read' => 'lida', 'played' => 'reproduzida', 'failed' => 'falhou'];
    private const RANK = ['enviando' => 0, 'falhou' => 1, 'enviada' => 1, 'entregue' => 2, 'lida' => 3, 'reproduzida' => 4];

    /** Mensagens com mídia a baixar e oportunidades criadas: tratadas depois das transações. */
    private static array $baixar = [];
    private static array $criadas = [];
    /** Itens do payload que falharam (cada item isolado: um erro não impede os outros). */
    private static array $falhas = [];
    private static int $ignorados = 0;
    /** Downloads de mídia feitos no próprio processamento (o resto fica para o cron). */
    public const DOWNLOADS_POR_PROCESSAMENTO = 1;

    /**
     * Processa o payload item por item (mensagem, status, eco, thread do histórico, contato do state sync).
     * Um item com erro é registrado em 'falhas' e não impede os demais; os que entraram ficam gravados e,
     * numa nova tentativa, são pulados pela idempotência (wamid único, status único por wamid).
     */
    public static function processar(array $payload): array
    {
        self::$baixar = [];
        self::$criadas = [];
        self::$falhas = [];
        self::$ignorados = 0;
        $r = ['mensagens' => 0, 'status' => 0, 'ecos' => 0, 'historico' => 0, 'contatos' => 0, 'ignorados' => 0, 'falhas' => []];
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            $r['ignorados']++;
            return $r;
        }
        try {
            self::percorrer($payload, $r);
        } finally {
            // Automações das oportunidades criadas e mídia: sempre, mesmo que algum item tenha falhado
            self::depois();
        }
        $r['ignorados'] += self::$ignorados;
        $r['falhas'] = self::$falhas;
        self::$falhas = [];
        return $r;
    }

    /** Executa um item isolado; em caso de erro registra só ele (sem dado pessoal) e segue. */
    private static function item(string $rotulo, callable $fn): mixed
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            $msg = preg_replace('/\d{8,}/', '***', get_class($e) . ': ' . $e->getMessage()) ?? 'erro';
            $rotulo = preg_replace('/\d{8,}/', '***', $rotulo) ?? '';
            self::$falhas[] = mb_substr($rotulo, 0, 120) . ' → ' . mb_substr($msg, 0, 200);
            Log::erro('WhatsApp: item do webhook com erro', ['item' => mb_substr($rotulo, 0, 120), 'msg' => mb_substr($msg, 0, 200)]);
            return null;
        }
    }

    private static function percorrer(array $payload, array &$r): void
    {
        $phoneCfg = WhatsappConfig::phoneNumberId();
        foreach (self::lista($payload['entry'] ?? null) as $entry) {
            foreach (self::lista($entry['changes'] ?? null) as $ch) {
                $campo = is_string($ch['field'] ?? null) ? $ch['field'] : '';
                $v = is_array($ch['value'] ?? null) ? $ch['value'] : [];
                $phone = is_scalar($v['metadata']['phone_number_id'] ?? null) ? (string) $v['metadata']['phone_number_id'] : '';
                if ($phoneCfg !== '' && $phone !== '' && $phone !== $phoneCfg) {
                    Log::aviso('Webhook de outro número ignorado', ['campo' => $campo]);
                    $r['ignorados']++;
                    continue;
                }
                switch ($campo) {
                    case 'messages':
                        [$m, $s] = self::campoMessages($v);
                        $r['mensagens'] += $m;
                        $r['status'] += $s;
                        break;
                    case 'smb_message_echoes':
                        $r['ecos'] += self::campoEcos($v);
                        break;
                    case 'history':
                        $r['historico'] += self::campoHistorico($v);
                        break;
                    case 'smb_app_state_sync':
                        $r['contatos'] += self::campoStateSync($v);
                        break;
                    case 'account_update':
                        Log::info('WhatsApp: account_update recebido', ['evento' => self::str($v['event'] ?? '', 60)]);
                        break;
                    default:
                        Log::aviso('WhatsApp: campo de webhook não tratado', ['campo' => mb_substr($campo, 0, 40)]);
                        $r['ignorados']++;
                }
            }
        }
    }

    // ------------------------------------------------------------------ messages

    private static function campoMessages(array $v): array
    {
        $perfis = [];
        foreach (self::lista($v['contacts'] ?? null) as $c) {
            $info = [
                'nome' => self::str($c['profile']['name'] ?? '', 150),
                'user_id' => self::bsuid($c['user_id'] ?? ''),
                'wa_id' => self::waId($c['wa_id'] ?? ''),
            ];
            if ($info['wa_id'] !== '') {
                $perfis['w:' . $info['wa_id']] = $info;
            }
            if ($info['user_id'] !== '') {
                $perfis['u:' . $info['user_id']] = $info;
            }
        }
        $msgs = 0;
        // Rótulo do item pela posição e tipo (o wamid não vai para o log: ele codifica o número do cliente)
        foreach (self::lista($v['messages'] ?? null) as $i => $m) {
            $msgs += self::item('mensagem #' . ($i + 1) . ' (' . self::str($m['type'] ?? '', 20) . ')', static fn() => self::mensagemCliente($m, $perfis)) ? 1 : 0;
        }
        $st = 0;
        foreach (self::lista($v['statuses'] ?? null) as $i => $s) {
            $st += self::item('status #' . ($i + 1) . ' (' . self::str($s['status'] ?? '', 20) . ')', static fn() => self::status($s)) ? 1 : 0;
        }
        foreach (self::lista($v['errors'] ?? null) as $e) {
            Log::aviso('WhatsApp: erro informado pela Meta', ['codigo' => (int) ($e['code'] ?? 0), 'titulo' => self::str($e['title'] ?? '', 120)]);
        }
        return [$msgs, $st];
    }

    private static function mensagemCliente(array $m, array $perfis): bool
    {
        $wamid = self::str($m['id'] ?? '', 191);
        if ($wamid === '' || self::existe($wamid)) {
            return false;
        }
        $wa = self::waId($m['from'] ?? '');
        $uid = self::bsuid($m['from_user_id'] ?? '');
        $perfil = ($wa !== '' ? ($perfis['w:' . $wa] ?? null) : null) ?? ($uid !== '' ? ($perfis['u:' . $uid] ?? null) : null) ?? [];
        if ($uid === '') {
            $uid = (string) ($perfil['user_id'] ?? '');
        }
        if ($wa === '' && $uid === '') {
            Log::aviso('WhatsApp: mensagem sem remetente válido ignorada');
            self::$ignorados++;
            return false;
        }
        $ts = self::ts($m['timestamp'] ?? null);
        $c = self::conteudo($m);
        $referral = is_array($m['referral'] ?? null) ? $m['referral'] : null;
        // Referral sem source_id e sem ctwa_clid não identifica anúncio nenhum: tratado como ausente
        if ($referral !== null && self::str($referral['source_id'] ?? '', 64) === '' && self::str($referral['ctwa_clid'] ?? '', 255) === '') {
            $referral = null;
        }
        $nome = (string) ($perfil['nome'] ?? '');

        $res = self::comTrava($wa, $uid, static function () use ($wamid, $wa, $uid, $nome, $ts, $c, $referral): ?int {
            return Db::transacao(static function () use ($wamid, $wa, $uid, $nome, $ts, $c, $referral): ?int {
                if (self::existe($wamid)) {
                    return null;
                }
                $ctx = self::localizar($wa, $uid, $nome, true, $c['texto'], $referral, $ts);
                $msgId = self::inserirMensagem($ctx['conversa']['id'], $wamid, 'entrada', 'cliente', 'recebida', $c, $ts, null, 0);
                if ($referral !== null) {
                    self::gravarReferral($referral, $msgId, $ctx);
                }
                self::registrarEntrada((int) $ctx['conversa']['id'], $ctx['oportunidade_id'], $ts, $c, $referral !== null);
                return $msgId;
            });
        });
        if ($res === null) {
            return false;
        }
        if ($c['midia'] !== null) {
            self::$baixar[] = $res;
        }
        return true;
    }

    /** Status de mensagem enviada (sent, delivered, read, played, failed). */
    private static function status(array $s): bool
    {
        $wamid = self::str($s['id'] ?? '', 191);
        $st = self::STATUS[(string) ($s['status'] ?? '')] ?? null;
        if ($wamid === '' || $st === null) {
            return false;
        }
        $cod = null;
        $erro = null;
        foreach (self::lista($s['errors'] ?? null) as $e) {
            $cod = (int) ($e['code'] ?? 0) ?: null;
            $orig = self::str($e['error_data']['details'] ?? ($e['message'] ?? ($e['title'] ?? '')), 200);
            $erro = mb_substr(GraphApi::traduzir((int) $cod, $orig), 0, 255);
            break;
        }
        $pricing = is_array($s['pricing'] ?? null) ? $s['pricing'] : [];
        $ins = Db::q(
            'INSERT INTO mensagem_status (wamid, status, ocorrido_em, erro_codigo, erro, pricing_tipo, pricing_categoria, criado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id',
            [$wamid, $st, self::ts($s['timestamp'] ?? null), $cod, $erro,
             self::str($pricing['type'] ?? '', 40) ?: null, self::str($pricing['category'] ?? '', 40) ?: null, agora_utc()]
        );
        if ($ins->rowCount() !== 1) {
            return false; // status repetido
        }
        self::sincronizarStatus($wamid);
        // Janela de entrada gratuita: "conversation" só vem nela (pesquisa); usa a validade informada pela Meta
        $exp = $s['conversation']['expiration_timestamp'] ?? null;
        if (is_scalar($exp) && ctype_digit((string) $exp) && (int) $exp > time() - 86400 && (int) $exp < time() + 40 * 86400) {
            Db::q(
                "UPDATE conversas c JOIN mensagens m ON m.conversa_id = c.id
                 SET c.janela_entrada_expira_em = GREATEST(COALESCE(c.janela_entrada_expira_em, ?), ?), c.janela_tipo = 'anuncio'
                 WHERE m.wamid = ?",
                [gmdate('Y-m-d H:i:s', (int) $exp), gmdate('Y-m-d H:i:s', (int) $exp), $wamid]
            );
        }
        return true;
    }

    /**
     * Aplica na mensagem o melhor status recebido, sem nunca rebaixar (lida não volta para entregue).
     * "falhou" só vale enquanto a mensagem não foi entregue. Também grava o preço informado pela Meta.
     */
    public static function sincronizarStatus(string $wamid): void
    {
        $m = Db::linha('SELECT id, status, direcao, erro_codigo, erro, pricing_tipo, categoria_cobranca FROM mensagens WHERE wamid = ?', [$wamid]);
        if (!$m || $m['direcao'] !== 'saida') {
            return;
        }
        $novo = $m['status'];
        $falha = null;
        $pt = $m['pricing_tipo'];
        $pc = $m['categoria_cobranca'];
        foreach (Db::todas('SELECT status, erro_codigo, erro, pricing_tipo, pricing_categoria FROM mensagem_status WHERE wamid = ? ORDER BY id', [$wamid]) as $r) {
            if ($r['status'] === 'falhou') {
                $falha = $r;
            } elseif ((self::RANK[$r['status']] ?? -1) > (self::RANK[$novo] ?? -1)) {
                $novo = $r['status'];
            }
            if ($r['pricing_tipo'] !== null) {
                $pt = $r['pricing_tipo'];
            }
            if ($r['pricing_categoria'] !== null) {
                $pc = $r['pricing_categoria'];
            }
        }
        $cod = $m['erro_codigo'];
        $erro = $m['erro'];
        if ($falha !== null && (self::RANK[$novo] ?? 9) <= 1) {
            $novo = 'falhou';
            $cod = $falha['erro_codigo'] ?? $cod;
            $erro = $falha['erro'] ?? $erro;
        }
        if ($novo === $m['status'] && $pt === $m['pricing_tipo'] && $pc === $m['categoria_cobranca'] && $erro === $m['erro']) {
            return;
        }
        Db::q(
            'UPDATE mensagens SET status = ?, erro_codigo = ?, erro = ?, pricing_tipo = ?, categoria_cobranca = ?, cobravel = ?, atualizado_em = ? WHERE id = ?',
            [$novo, $cod, $erro, $pt, $pc, $pt === null ? null : ($pt === 'regular' ? 1 : 0), agora_utc(), (int) $m['id']]
        );
    }

    // ------------------------------------------------------------------ ecos do celular (Coexistência)

    private static function campoEcos(array $v): int
    {
        $n = 0;
        foreach (self::lista($v['message_echoes'] ?? null) as $i => $m) {
            $n += self::item('eco #' . ($i + 1) . ' (' . self::str($m['type'] ?? '', 20) . ')', static fn() => self::eco($m)) ? 1 : 0;
        }
        return $n;
    }

    private static function eco(array $m): bool
    {
        $tipo = (string) ($m['type'] ?? '');
        $ts = self::ts($m['timestamp'] ?? null);
        if ($tipo === 'revoke') {
            self::revogar(self::str($m['revoke']['original_message_id'] ?? '', 191), $ts);
            return false;
        }
        if ($tipo === 'edit') {
            $msg = is_array($m['edit']['message'] ?? null) ? $m['edit']['message'] : [];
            self::editar(self::str($m['edit']['original_message_id'] ?? '', 191), $msg, $ts);
            return false;
        }
        $wamid = self::str($m['id'] ?? '', 191);
        if ($wamid === '' || self::existe($wamid)) {
            return false;
        }
        $wa = self::waId($m['to'] ?? '');
        $uid = self::bsuid($m['to_user_id'] ?? '');
        if ($wa === '' && $uid === '') {
            Log::aviso('WhatsApp: eco sem destinatário válido ignorado');
            self::$ignorados++;
            return false;
        }
        $c = self::conteudo($m);
        $id = self::comTrava($wa, $uid, static function () use ($wamid, $wa, $uid, $ts, $c): ?int {
            return Db::transacao(static function () use ($wamid, $wa, $uid, $ts, $c): ?int {
                if (self::existe($wamid)) {
                    return null;
                }
                // Eco para número novo (a loja puxou conversa pelo celular): cria contato e conversa marcada
                // "iniciada pela loja", sem oportunidade (regra B)
                $ctx = self::localizar($wa, $uid, '', false, null, null, $ts, 'loja');
                $id = self::inserirMensagem($ctx['conversa']['id'], $wamid, 'saida', 'celular', 'enviada', $c, $ts, null, 0);
                self::registrarSaida((int) $ctx['conversa']['id'], $ctx['oportunidade_id'], $ts, 'celular', null, $c['previa']);
                return $id;
            });
        });
        if ($id === null) {
            return false;
        }
        self::sincronizarStatus($wamid);
        if ($c['midia'] !== null) {
            self::$baixar[] = $id;
        }
        return true;
    }

    /** Mensagem apagada pelo celular: some o texto e o arquivo; fica o aviso na conversa. */
    private static function revogar(string $original, string $ts): void
    {
        if ($original === '') {
            return;
        }
        $m = Db::linha('SELECT id, midia_caminho FROM mensagens WHERE wamid = ? AND apagada_em IS NULL', [$original]);
        if (!$m) {
            return;
        }
        WhatsappMidia::apagarArquivo($m['midia_caminho']);
        Db::q(
            "UPDATE mensagens SET apagada_em = ?, texto = NULL, midia_caminho = NULL,
                    midia_status = CASE WHEN midia_status IS NULL THEN NULL ELSE 'apagada' END, atualizado_em = ? WHERE id = ?",
            [$ts, agora_utc(), (int) $m['id']]
        );
    }

    private static function editar(string $original, array $msg, string $ts): void
    {
        if ($original === '') {
            return;
        }
        $texto = self::conteudo($msg)['texto'];
        if ($texto === null || $texto === '' || $texto === '[mensagem não suportada]') {
            Log::aviso('WhatsApp: edição sem texto reconhecido (formato não confirmado)');
            return;
        }
        Db::q('UPDATE mensagens SET texto = ?, editada_em = ?, atualizado_em = ? WHERE wamid = ? AND apagada_em IS NULL', [$texto, $ts, agora_utc(), $original]);
    }

    // ------------------------------------------------------------------ histórico (até 180 dias)

    private static function campoHistorico(array $v): int
    {
        $n = 0;
        foreach (self::lista($v['history'] ?? null) as $h) {
            $meta = is_array($h['metadata'] ?? null) ? $h['metadata'] : [];
            $prog = [
                'fase' => self::str($meta['phase'] ?? '', 20),
                'parte' => self::str($meta['chunk_order'] ?? '', 20),
                'progresso' => self::str($meta['progress'] ?? '', 20),
                'em' => agora_utc(),
            ];
            foreach (self::lista($h['errors'] ?? null) as $e) {
                $prog['erro'] = (int) ($e['code'] ?? 0);
                Log::aviso('WhatsApp: histórico com erro', ['codigo' => $prog['erro']]); // 2593109 = empresa recusou o compartilhamento
            }
            ConfiguracaoRepository::set('whatsapp_historico_progresso', json_encode($prog, JSON_UNESCAPED_UNICODE));
            $ignoradas = 0;
            foreach (self::lista($h['threads'] ?? null) as $t) {
                $ctx = is_array($t['context'] ?? null) ? $t['context'] : [];
                $wa = self::waId($ctx['wa_id'] ?? '');
                $uid = self::bsuid($ctx['user_id'] ?? '');
                if ($wa === '' && $uid === '') {
                    $wa = self::waId($t['id'] ?? '');
                }
                if ($wa === '' && $uid === '') {
                    self::$ignorados++;
                    continue;
                }
                // Regra A: só importa o histórico de quem já é contato do CRM (os outros são contados e ignorados)
                if (WhatsappConfig::historicoSoContatos() && !self::acharContato(self::e164($wa), $uid)) {
                    $ignoradas++;
                    continue;
                }
                $msgs = self::lista($t['messages'] ?? null);
                $n += (int) self::item('thread do histórico', static fn() => self::comTrava($wa, $uid, static function () use ($wa, $uid, $msgs): int {
                    $k = 0;
                    foreach ($msgs as $m) {
                        $k += self::mensagemHistorico($wa, $uid, $m) ? 1 : 0;
                    }
                    return $k;
                }));
            }
            if ($ignoradas > 0) {
                $total = (int) ConfiguracaoRepository::get('whatsapp_historico_ignoradas', '0') + $ignoradas;
                ConfiguracaoRepository::set('whatsapp_historico_ignoradas', (string) $total);
                Log::info('WhatsApp: histórico de números que não são contatos ignorado', ['threads' => $ignoradas, 'total' => $total]);
            }
        }
        return $n;
    }

    /** Uma mensagem do histórico: sem automações, alertas, notificações, toques, janela ou métricas. */
    private static function mensagemHistorico(string $wa, string $uid, array $m): bool
    {
        $wamid = self::str($m['id'] ?? '', 191);
        if ($wamid === '' || self::existe($wamid)) {
            return false;
        }
        $saida = array_key_exists('to', $m); // "to" só vem nos ecos (mensagens da empresa)
        $ts = self::ts($m['timestamp'] ?? null);
        $c = self::conteudo($m);
        $stHist = strtolower(self::str($m['history_context']['status'] ?? '', 20));
        $status = $saida ? (self::STATUS[$stHist] ?? (in_array($stHist, ['error'], true) ? 'falhou' : 'enviada')) : 'recebida';
        return (bool) Db::transacao(static function () use ($wa, $uid, $wamid, $saida, $ts, $c, $status): bool {
            if (self::existe($wamid)) {
                return false;
            }
            $ctx = self::localizar($wa, $uid, '', false, null, null, $ts);
            $cid = (int) $ctx['conversa']['id'];
            self::inserirMensagem($cid, $wamid, $saida ? 'saida' : 'entrada', $saida ? 'celular' : 'cliente', $status, $c, $ts, null, 1);
            // Só a ordem da lista muda (última mensagem); nada de alerta, janela ou métrica
            Db::q(
                "UPDATE conversas SET
                    ultima_msg_de = CASE WHEN ultima_msg_em IS NULL OR ultima_msg_em <= ? THEN ? ELSE ultima_msg_de END,
                    previa = CASE WHEN ultima_msg_em IS NULL OR ultima_msg_em <= ? THEN ? ELSE previa END,
                    ultima_msg_em = GREATEST(COALESCE(ultima_msg_em, ?), ?), atualizado_em = ?
                 WHERE id = ?",
                [$ts, $saida ? 'empresa' : 'cliente', $ts, $c['previa'], $ts, $ts, agora_utc(), $cid]
            );
            return true;
        });
    }

    // ------------------------------------------------------------------ nomes dos contatos do celular

    private static function campoStateSync(array $v): int
    {
        $n = 0;
        foreach (self::lista($v['state_sync'] ?? null) as $s) {
            if (($s['type'] ?? '') !== 'contact' || ($s['action'] ?? '') === 'remove') {
                continue;
            }
            $c = is_array($s['contact'] ?? null) ? $s['contact'] : [];
            $nome = self::str($c['full_name'] ?? '', 150);
            if ($nome === '') {
                continue;
            }
            $n += self::item('state sync', static function () use ($c, $nome): bool {
                $contato = self::acharContato(self::e164(self::waId($c['phone_number'] ?? '')), self::bsuid($c['user_id'] ?? ''));
                if ($contato && self::nomeProvisorio($contato)) {
                    ContatoRepository::atualizar((int) $contato['id'], ['nome' => $nome]);
                    return true;
                }
                return false;
            }) ? 1 : 0;
        }
        return $n;
    }

    // ------------------------------------------------------------------ contato, conversa e oportunidade

    /**
     * Acha (ou cria) contato e conversa; com $criarOportunidade, garante uma oportunidade aberta.
     * Roda dentro da trava do número e de uma transação.
     */
    private static function localizar(string $wa, string $uid, string $nome, bool $criarOportunidade, ?string $texto, ?array $referral, string $ts, string $iniciadaPor = 'cliente'): array
    {
        $e164 = self::e164($wa);
        $contato = self::acharContato($e164, $uid);
        if ($contato) {
            self::completarContato($contato, $e164, $uid, $nome);
        } else {
            $contato = self::criarContato($e164, $uid, $nome);
        }
        $conversa = self::conversaDoContato((int) $contato['id'], $wa, $uid, $iniciadaPor);
        $aberta = OportunidadeRepository::abertaDoContato((int) $contato['id']);
        $opId = $aberta ? (int) $aberta['id'] : null;
        $nova = false;
        // Regra B: conversa marcada "Não é lead" nunca cria oportunidade automática
        if ($criarOportunidade && ($conversa['nao_lead_em'] ?? null) !== null) {
            $criarOportunidade = false;
        }
        if ($opId === null && $criarOportunidade) {
            $opId = self::criarOportunidade($contato, $ts, (string) $texto, $referral);
            $nova = true;
        }
        if ($opId !== null && (int) ($conversa['oportunidade_id'] ?? 0) !== $opId) {
            Db::q('UPDATE conversas SET oportunidade_id = ?, atualizado_em = ? WHERE id = ?', [$opId, agora_utc(), (int) $conversa['id']]);
            $conversa['oportunidade_id'] = $opId;
        }
        return ['contato' => $contato, 'conversa' => $conversa, 'oportunidade_id' => $opId, 'op_nova' => $nova];
    }

    public static function acharContato(?string $e164, string $uid): ?array
    {
        if ($e164 !== null) {
            $c = ContatoRepository::buscarPorWhatsapp($e164);
            if ($c) {
                return $c;
            }
        }
        if ($uid !== '') {
            $c = Db::linha('SELECT * FROM contatos WHERE wa_user_id = ? ORDER BY excluido_em IS NULL DESC, id LIMIT 1', [$uid]);
            for ($i = 0; $c && $c['contato_mesclado_em_id'] !== null && $i < 5; $i++) {
                $c = Db::linha('SELECT * FROM contatos WHERE id = ?', [(int) $c['contato_mesclado_em_id']]);
            }
            if ($c && $c['excluido_em'] === null) {
                return $c;
            }
        }
        return null;
    }

    private static function criarContato(?string $e164, string $uid, string $nome): array
    {
        if ($e164 !== null) {
            // Número guardado num cadastro excluído (sem principal): reaproveita em vez de duplicar
            $antigo = Db::linha('SELECT id FROM contatos WHERE whatsapp = ? OR whatsapp_variante = ? ORDER BY id LIMIT 1', [$e164, $e164]);
            if ($antigo) {
                Db::q('UPDATE contatos SET excluido_em = NULL, contato_mesclado_em_id = NULL, atualizado_em = ? WHERE id = ?', [agora_utc(), (int) $antigo['id']]);
                Log::aviso('WhatsApp: contato excluído reativado por mensagem nova', ['contato' => (int) $antigo['id']]);
                $c = ContatoRepository::buscar((int) $antigo['id']);
                self::completarContato($c, $e164, $uid, $nome);
                return ContatoRepository::buscar((int) $antigo['id']);
            }
        }
        $id = ContatoRepository::criar([
            'nome' => mb_substr($nome !== '' ? $nome : ($e164 !== null ? Telefone::formatar($e164) : 'Contato do WhatsApp'), 0, 150),
            'whatsapp' => $e164,
            'whatsapp_variante' => $e164 !== null ? Telefone::variante($e164) : null,
            'consentimento_origem' => 'WhatsApp',
        ]);
        if ($uid !== '') {
            Db::q('UPDATE contatos SET wa_user_id = ? WHERE id = ?', [$uid, $id]);
        }
        Auditoria::registrar('contato_criado_whatsapp', 'contatos', $id, [], null);
        return ContatoRepository::buscar($id);
    }

    private static function completarContato(array $c, ?string $e164, string $uid, string $nome): void
    {
        if ($uid !== '' && ($c['wa_user_id'] ?? null) === null) {
            Db::q('UPDATE contatos SET wa_user_id = ? WHERE id = ?', [$uid, (int) $c['id']]);
        }
        if ($e164 !== null && ($c['whatsapp'] ?? null) === null) {
            $dono = Db::valor('SELECT id FROM contatos WHERE whatsapp = ? OR whatsapp_variante = ? LIMIT 1', [$e164, $e164]);
            if (!$dono) {
                ContatoRepository::atualizar((int) $c['id'], ['whatsapp' => $e164, 'whatsapp_variante' => Telefone::variante($e164)]);
            }
        }
        if ($nome !== '' && self::nomeProvisorio($c)) {
            ContatoRepository::atualizar((int) $c['id'], ['nome' => $nome]);
        }
    }

    /** Nome ainda é o número ou o texto padrão (não foi digitado pela equipe)? */
    private static function nomeProvisorio(array $c): bool
    {
        $n = trim((string) $c['nome']);
        return $n === '' || $n === 'Contato do WhatsApp' || ($c['whatsapp'] && $n === Telefone::formatar($c['whatsapp']))
            || preg_replace('/\D/', '', $n) === preg_replace('/\D/', '', (string) $c['whatsapp']);
    }

    /** Conversa do número (um contato mesclado pode ter dois números e duas conversas). */
    private static function conversaDoContato(int $contatoId, string $wa, string $uid, string $iniciadaPor = 'cliente'): array
    {
        $c = null;
        if ($wa !== '') {
            $nums = [$wa];
            $e = self::e164($wa);
            $var = $e !== null ? Telefone::variante($e) : null;
            if ($var !== null) {
                $nums[] = ltrim($var, '+');
            }
            $marc = implode(',', array_fill(0, count($nums), '?'));
            $c = Db::linha("SELECT * FROM conversas WHERE contato_id = ? AND wa_id IN ($marc) ORDER BY id DESC LIMIT 1", array_merge([$contatoId], $nums));
        }
        if (!$c && $uid !== '') {
            $c = Db::linha('SELECT * FROM conversas WHERE contato_id = ? AND wa_user_id = ? ORDER BY id DESC LIMIT 1', [$contatoId, $uid]);
        }
        if (!$c) {
            $c = Db::linha('SELECT * FROM conversas WHERE contato_id = ? AND wa_id IS NULL ORDER BY id DESC LIMIT 1', [$contatoId]);
        }
        if (!$c) {
            Db::q(
                "INSERT INTO conversas (contato_id, wa_id, wa_user_id, status, iniciada_pela_loja, criado_em, atualizado_em) VALUES (?, ?, ?, 'aberta', ?, ?, ?)",
                [$contatoId, $wa !== '' ? $wa : null, $uid !== '' ? $uid : null, $iniciadaPor === 'loja' ? 1 : 0, agora_utc(), agora_utc()]
            );
            return Db::linha('SELECT * FROM conversas WHERE id = ?', [Db::ultimoId()]);
        }
        // Guarda o wa_id mais recente (é o endereço de envio da Meta) e o BSUID
        if (($wa !== '' && $c['wa_id'] !== $wa) || ($uid !== '' && $c['wa_user_id'] === null)) {
            Db::q('UPDATE conversas SET wa_id = COALESCE(?, wa_id), wa_user_id = COALESCE(wa_user_id, ?) WHERE id = ?', [$wa !== '' ? $wa : null, $uid !== '' ? $uid : null, (int) $c['id']]);
            $c = Db::linha('SELECT * FROM conversas WHERE id = ?', [(int) $c['id']]);
        }
        return $c;
    }

    /** Oportunidade nova pelo WhatsApp: funil sugerido, 1ª etapa aberta, origem Meta Ads (com anúncio) ou Outro. */
    private static function criarOportunidade(array $contato, string $ts, string $texto, ?array $referral): int
    {
        $attr = self::atribuicao($referral, $texto);
        $funis = OportunidadeService::funilSugeridoPorLinha();
        $funilId = $attr['linha_id'] !== null && isset($funis[$attr['linha_id']]) ? (int) $funis[$attr['linha_id']] : 0;
        if (!$funilId) {
            $funilId = (int) Db::valor('SELECT id FROM funis WHERE ativo = 1 ORDER BY ordem, id LIMIT 1');
        }
        $etapa = $funilId ? Db::linha("SELECT id FROM etapas WHERE funil_id = ? AND ativa = 1 AND tipo = 'aberta' ORDER BY ordem, id LIMIT 1", [$funilId]) : null;
        if (!$etapa) {
            throw new RuntimeException('Nenhum funil ativo com etapa aberta para o lead do WhatsApp.');
        }
        $id = OportunidadeRepository::criar([
            'contato_id' => (int) $contato['id'],
            'funil_id' => $funilId,
            'etapa_id' => (int) $etapa['id'],
            'vendedor_id' => null,
            'linha_principal_id' => $attr['linha_id'],
            'origem_id' => self::origemId($attr['tipo'] !== 'nenhuma'),
            'tipo_produto_id' => Db::valor('SELECT tipo_produto_id FROM funis WHERE id = ?', [$funilId]),
            'primeira_mensagem_em' => $ts,
            'ultimo_contato_em' => $ts,
            'anuncio_id' => $attr['anuncio_id'],
            'ctwa_clid' => $attr['ctwa_clid'],
            'campanha_id' => $attr['campanha_id'],
            'atribuicao_tipo' => $attr['tipo'],
        ]);
        AnotacaoRepository::registrarEtapa($id, null, (int) $etapa['id'], null);
        Auditoria::registrar('oportunidade_criada_whatsapp', 'oportunidades', $id, ['atribuicao' => $attr['tipo']], null);
        self::$criadas[] = [$id, (int) $etapa['id']];
        return $id;
    }

    /**
     * Atribuição: referral (Click-to-WhatsApp) → ctwa com anuncio_id = source_id e ctwa_clid;
     * sem referral, plano B pela frase inicial da campanha (texto normalizado, sem acento) → frase.
     * campanha_id e conjunto_id ficam nulos no ctwa (a Etapa 5 liga anúncio → campanha pela Marketing API).
     */
    private static function atribuicao(?array $referral, string $texto): array
    {
        $r = ['tipo' => 'nenhuma', 'anuncio_id' => null, 'ctwa_clid' => null, 'campanha_id' => null, 'linha_id' => null];
        if ($referral !== null) {
            $src = self::str($referral['source_id'] ?? '', 32);
            $r['tipo'] = 'ctwa';
            $r['anuncio_id'] = $src !== '' ? $src : null;
            $clid = self::str($referral['ctwa_clid'] ?? '', 255);
            $r['ctwa_clid'] = $clid !== '' ? $clid : null;
            if ($src !== '') {
                $linha = Db::valor(
                    'SELECT COALESCE(a.linha_id, j.linha_id, c.linha_id) FROM meta_anuncios a
                     LEFT JOIN meta_conjuntos j ON j.id = a.conjunto_id LEFT JOIN meta_campanhas c ON c.id = a.campanha_id WHERE a.id = ?',
                    [$src]
                );
                $r['linha_id'] = $linha !== null ? (int) $linha : null;
            }
            return $r;
        }
        $t = ' ' . texto_normalizado($texto) . ' ';
        if (trim($t) === '') {
            return $r;
        }
        $melhor = null;
        foreach (Db::todas("SELECT id, linha_id, frase_inicial FROM meta_campanhas WHERE frase_inicial IS NOT NULL AND frase_inicial <> ''") as $c) {
            $f = texto_normalizado((string) $c['frase_inicial']);
            // Frase curta gravada antes da regra da Etapa 5 (ex.: "Olá!!!") é ignorada: atribuiria conversas erradas
            if ($f !== '' && frase_inicial_suficiente($f) && str_contains($t, ' ' . $f . ' ') && ($melhor === null || mb_strlen($f) > $melhor[0])) {
                $melhor = [mb_strlen($f), $c];
            }
        }
        if ($melhor !== null) {
            $r['tipo'] = 'frase';
            $r['campanha_id'] = (string) $melhor[1]['id'];
            $r['linha_id'] = $melhor[1]['linha_id'] !== null ? (int) $melhor[1]['linha_id'] : null;
        }
        return $r;
    }

    /** Origem da lista: "Meta Ads (WhatsApp)" com anúncio; "Outro" sem. Se o item não existir, usa o que houver e registra. */
    private static function origemId(bool $anuncio): ?int
    {
        $itens = ListaRepository::doTipo('origem', true);
        $norm = array_map(static fn($i) => texto_normalizado((string) $i['valor']), $itens);
        $procurar = $anuncio ? ['meta ads whatsapp', 'meta ads'] : ['outro'];
        foreach ($procurar as $alvo) {
            foreach ($itens as $k => $i) {
                if ($norm[$k] === $alvo || ($alvo === 'meta ads' && str_starts_with($norm[$k], 'meta ads'))) {
                    return (int) $i['id'];
                }
            }
        }
        foreach ($itens as $k => $i) {
            if ($norm[$k] === 'outro') {
                Log::aviso('WhatsApp: origem "Meta Ads" não existe na lista; usando "Outro"');
                return (int) $i['id'];
            }
        }
        Log::aviso('WhatsApp: origens padrão não existem na lista; usando a primeira ativa');
        return isset($itens[0]) ? (int) $itens[0]['id'] : null;
    }

    private static function gravarReferral(array $ref, int $msgId, array $ctx): void
    {
        $s = static fn(string $k, int $max) => ($v = self::str($ref[$k] ?? '', $max)) === '' ? null : $v;
        Db::q(
            'INSERT INTO referrals (mensagem_id, conversa_id, source_id, source_type, source_url, headline, body, media_type, image_url, video_url,
                                    thumbnail_url, welcome_message, ctwa_clid, payload_json, criado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$msgId, (int) $ctx['conversa']['id'], $s('source_id', 64), $s('source_type', 30), $s('source_url', 500), $s('headline', 255),
             $s('body', 5000), $s('media_type', 30), $s('image_url', 1000), $s('video_url', 1000), $s('thumbnail_url', 1000),
             self::str($ref['welcome_message']['text'] ?? '', 5000) ?: null, $s('ctwa_clid', 255),
             json_encode($ref, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), agora_utc()]
        );
        $refId = Db::ultimoId();
        if (!$ctx['op_nova'] && $ctx['oportunidade_id'] !== null) {
            // Novo toque de anúncio numa oportunidade aberta: registra sem trocar a origem
            Db::q('INSERT INTO toques_anuncio (contato_id, oportunidade_id, referral_id, criado_em) VALUES (?, ?, ?, ?)',
                [(int) $ctx['contato']['id'], $ctx['oportunidade_id'], $refId, agora_utc()]);
            // Completa o ctwa_clid que faltava no mesmo anúncio (nunca troca um gravado, nunca grava vazio)
            $clid = $s('ctwa_clid', 255);
            if ($clid !== null) {
                Db::q(
                    "UPDATE oportunidades SET ctwa_clid = ? WHERE id = ? AND atribuicao_tipo = 'ctwa' AND anuncio_id <=> ? AND (ctwa_clid IS NULL OR ctwa_clid = '')",
                    [$clid, $ctx['oportunidade_id'], $s('source_id', 32)]
                );
            }
        }
    }

    // ------------------------------------------------------------------ janela, alertas e métricas

    /** Mensagem do cliente: abre 24 h de janela, marca "aguardando resposta" e conta para as métricas. */
    private static function registrarEntrada(int $conversaId, ?int $opId, string $ts, array $c, bool $temReferral): void
    {
        if ($c['tipo'] === 'reaction') {
            // Reação não abre janela nem pede resposta (não confirmado na Meta: tratado do jeito conservador)
            Db::q('UPDATE conversas SET atualizado_em = ? WHERE id = ?', [agora_utc(), $conversaId]);
            return;
        }
        $expira = gmdate('Y-m-d H:i:s', strtotime($ts . ' UTC') + 86400);
        Db::q(
            "UPDATE conversas SET
                janela_expira_em = GREATEST(COALESCE(janela_expira_em, ?), ?),
                aguardando_desde = CASE
                    WHEN aguardando_desde IS NULL AND (ultima_saida_em IS NULL OR ultima_saida_em <= ?) THEN ?
                    WHEN aguardando_desde IS NOT NULL AND aguardando_desde > ? THEN ?
                    ELSE aguardando_desde END,
                followups_sem_resposta = 0,
                referral_em = CASE WHEN ? = 1 AND (janela_entrada_expira_em IS NULL OR janela_entrada_expira_em < ?) THEN ? ELSE referral_em END,
                status = 'aberta',
                nao_lidas = nao_lidas + 1,
                ultima_msg_de = CASE WHEN ultima_msg_em IS NULL OR ultima_msg_em <= ? THEN 'cliente' ELSE ultima_msg_de END,
                previa = CASE WHEN ultima_msg_em IS NULL OR ultima_msg_em <= ? THEN ? ELSE previa END,
                ultima_msg_em = GREATEST(COALESCE(ultima_msg_em, ?), ?),
                janela_tipo = CASE WHEN janela_entrada_expira_em IS NOT NULL AND janela_entrada_expira_em > ? THEN 'anuncio' ELSE 'servico' END,
                atualizado_em = ?
             WHERE id = ?",
            [$expira, $expira, $ts, $ts, $ts, $ts, $temReferral ? 1 : 0, $ts, $ts, $ts, $ts, $c['previa'], $ts, $ts, agora_utc(), agora_utc(), $conversaId]
        );
        if ($opId !== null) {
            Db::q(
                'UPDATE oportunidades SET primeira_mensagem_em = COALESCE(primeira_mensagem_em, ?),
                        ultimo_contato_em = GREATEST(COALESCE(ultimo_contato_em, ?), ?),
                        msgs_fora_horario = msgs_fora_horario + ?, followups_sem_resposta = 0, atualizado_em = ?
                 WHERE id = ?',
                [$ts, $ts, $ts, Expediente::aberto($ts) ? 0 : 1, agora_utc(), $opId]
            );
        }
    }

    /**
     * Mensagem da empresa (CRM ou celular): responde o que estava aguardando, conta follow-up sem resposta,
     * grava a primeira resposta (com tempo em minutos de expediente) e, pelo CRM, abre a janela de entrada
     * gratuita de 7 dias quando a resposta sai em até 24 h da mensagem vinda do anúncio.
     * Mensagem do celular não abre nem renova a janela de 24 h.
     */
    public static function registrarSaida(int $conversaId, ?int $opId, string $ts, string $origem, ?int $usuarioId, ?string $previa): void
    {
        $cv = Db::linha('SELECT * FROM conversas WHERE id = ? FOR UPDATE', [$conversaId]);
        if (!$cv) {
            return;
        }
        $t = strtotime($ts . ' UTC');
        // Follow-up sem resposta: nova mensagem da empresa, 1 h ou mais depois da anterior, sem o cliente ter respondido
        $follow = ($cv['aguardando_desde'] === null && $cv['ultima_msg_de'] === 'empresa' && $cv['ultima_saida_em'] !== null
            && $t - strtotime($cv['ultima_saida_em'] . ' UTC') >= 3600) ? 1 : 0;
        $fep = null;
        if ($origem === 'crm' && $cv['referral_em'] !== null && $t <= strtotime($cv['referral_em'] . ' UTC') + 86400
            && ($cv['janela_entrada_expira_em'] === null || $cv['janela_entrada_expira_em'] < $ts)) {
            $fep = gmdate('Y-m-d H:i:s', $t + 7 * 86400);
        }
        $respondeu = $cv['aguardando_desde'] !== null && $cv['aguardando_desde'] <= $ts;
        $novoFollow = $respondeu ? 0 : (int) $cv['followups_sem_resposta'] + $follow;
        Db::q(
            "UPDATE conversas SET
                aguardando_desde = CASE WHEN aguardando_desde IS NOT NULL AND aguardando_desde <= ? THEN NULL ELSE aguardando_desde END,
                nao_lidas = 0,
                followups_sem_resposta = ?,
                janela_entrada_expira_em = COALESCE(?, janela_entrada_expira_em),
                janela_tipo = CASE WHEN COALESCE(?, janela_entrada_expira_em) > ? THEN 'anuncio' ELSE janela_tipo END,
                ultima_msg_de = CASE WHEN ultima_msg_em IS NULL OR ultima_msg_em <= ? THEN 'empresa' ELSE ultima_msg_de END,
                previa = CASE WHEN ultima_msg_em IS NULL OR ultima_msg_em <= ? THEN ? ELSE previa END,
                ultima_msg_em = GREATEST(COALESCE(ultima_msg_em, ?), ?),
                ultima_saida_em = GREATEST(COALESCE(ultima_saida_em, ?), ?),
                atribuida_a = CASE WHEN oportunidade_id IS NULL THEN COALESCE(atribuida_a, ?) ELSE atribuida_a END,
                atualizado_em = ?
             WHERE id = ?",
            [$ts, $novoFollow, $fep, $fep, agora_utc(), $ts, $ts, $previa, $ts, $ts, $ts, $ts, $usuarioId, agora_utc(), $conversaId]
        );
        if ($opId === null) {
            return;
        }
        $op = Db::linha('SELECT primeira_mensagem_em, primeira_resposta_em FROM oportunidades WHERE id = ?', [$opId]);
        if (!$op) {
            return;
        }
        $sets = ['ultimo_contato_em = GREATEST(COALESCE(ultimo_contato_em, ?), ?)', 'followups_sem_resposta = ?', 'atualizado_em = ?'];
        $p = [$ts, $ts, $novoFollow, agora_utc()];
        if ($op['primeira_resposta_em'] === null && $op['primeira_mensagem_em'] !== null && $op['primeira_mensagem_em'] <= $ts) {
            $sets[] = 'primeira_resposta_em = ?';
            $sets[] = 'primeira_resposta_origem = ?';
            $sets[] = 'primeira_resposta_usuario_id = ?';
            $sets[] = 'primeira_resposta_min = ?';
            array_push($p, $ts, $origem, $usuarioId, Expediente::minutosEntre($op['primeira_mensagem_em'], $ts));
        }
        $p[] = $opId;
        Db::q('UPDATE oportunidades SET ' . implode(', ', $sets) . ' WHERE id = ?', $p);
    }

    // ------------------------------------------------------------------ conteúdo das mensagens

    /**
     * Converte o objeto da mensagem (qualquer tipo da pesquisa) em tipo, texto, prévia e mídia.
     * Tipo desconhecido ou "unsupported" vira "[mensagem não suportada]".
     */
    public static function conteudo(array $m): array
    {
        $tipo = is_string($m['type'] ?? null) && preg_match('/^[a-z_]{1,30}$/', $m['type']) ? $m['type'] : 'unsupported';
        $texto = null;
        $midia = null;
        $erroCod = null;
        $o = is_array($m[$tipo] ?? null) ? $m[$tipo] : [];
        switch ($tipo) {
            case 'text':
                $texto = self::str($o['body'] ?? '', 65000);
                break;
            case 'image':
            case 'video':
            case 'audio':
            case 'document':
            case 'sticker':
                $texto = self::str($o['caption'] ?? '', 4096) ?: null;
                $mid = self::str($o['id'] ?? '', 191);
                $midia = [
                    'id' => $mid !== '' ? $mid : null,
                    'mime' => self::str($o['mime_type'] ?? '', 100) ?: null,
                    'sha256' => self::str($o['sha256'] ?? '', 100) ?: null,
                    'nome' => self::str($o['filename'] ?? '', 200) ?: null,
                ];
                break;
            case 'location':
                $partes = array_filter([self::str($o['name'] ?? '', 200), self::str($o['address'] ?? '', 300)]);
                $coord = (is_numeric($o['latitude'] ?? null) && is_numeric($o['longitude'] ?? null)) ? ' (' . $o['latitude'] . ', ' . $o['longitude'] . ')' : '';
                $texto = 'Localização: ' . ($partes ? implode(' · ', $partes) : '') . $coord;
                break;
            case 'contacts':
                $nomes = [];
                foreach (self::lista($m['contacts'] ?? null) as $ct) {
                    $tels = array_map(static fn($t) => self::str($t['phone'] ?? '', 40), self::lista($ct['phones'] ?? null));
                    $nomes[] = trim(self::str($ct['name']['formatted_name'] ?? '', 150) . ' ' . implode(', ', array_filter($tels)));
                }
                $texto = 'Contato compartilhado: ' . (implode('; ', array_filter($nomes)) ?: '(sem nome)');
                break;
            case 'button':
                $texto = self::str($o['text'] ?? '', 1000) ?: self::str($o['payload'] ?? '', 1000);
                break;
            case 'interactive':
                $sub = is_array($o['button_reply'] ?? null) ? $o['button_reply'] : (is_array($o['list_reply'] ?? null) ? $o['list_reply'] : []);
                $texto = trim(self::str($sub['title'] ?? '', 500) . (($d = self::str($sub['description'] ?? '', 500)) !== '' ? ' — ' . $d : ''));
                if ($texto === '') {
                    $texto = '[mensagem não suportada]';
                }
                break;
            case 'reaction':
                $texto = self::str($o['emoji'] ?? '', 20); // vazio = reação removida
                break;
            case 'media_placeholder':
                $texto = '[mídia do histórico]';
                break;
            default:
                $tipo = 'unsupported';
                $texto = '[mensagem não suportada]';
        }
        foreach (self::lista($m['errors'] ?? null) as $e) {
            $erroCod = (int) ($e['code'] ?? 0) ?: null;
            break;
        }
        $contexto = self::str($m['context']['id'] ?? '', 191);
        if ($tipo === 'reaction') {
            $contexto = self::str($o['message_id'] ?? '', 191);
        }
        $rotulos = ['image' => '📷 Imagem', 'video' => '🎥 Vídeo', 'audio' => '🎤 Áudio', 'document' => '📄 Documento', 'sticker' => 'Figurinha'];
        $previa = $texto !== null && $texto !== '' ? $texto : ($rotulos[$tipo] ?? '');
        if ($tipo === 'reaction') {
            $previa = $texto !== '' ? 'Reagiu ' . $texto : 'Reação removida';
        } elseif (isset($rotulos[$tipo]) && $texto) {
            $previa = $rotulos[$tipo] . ': ' . $texto;
        }
        return [
            'tipo' => $tipo,
            'texto' => $texto,
            'previa' => mb_substr(preg_replace('/\s+/u', ' ', (string) $previa) ?? '', 0, 160),
            'midia' => $midia,
            'contexto' => $contexto !== '' ? $contexto : null,
            'erro_codigo' => $erroCod,
        ];
    }

    public static function inserirMensagem(int $conversaId, ?string $wamid, string $direcao, string $origem, string $status, array $c, string $ts, ?int $usuarioId, int $historico): int
    {
        $midia = $c['midia'];
        Db::q(
            'INSERT INTO mensagens (conversa_id, wamid, contexto_wamid, direcao, origem, tipo, texto, midia_id, midia_mime, midia_status, midia_nome, midia_sha256,
                                    template_nome, status, erro_codigo, erro, usuario_id, historico, enviada_em, criado_em, atualizado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $conversaId, $wamid, $c['contexto'] ?? null, $direcao, $origem, $c['tipo'], $c['texto'],
                $midia['id'] ?? null, $midia['mime'] ?? null, $midia !== null ? ($midia['status'] ?? (($midia['id'] ?? null) ? 'pendente' : 'falhou')) : null,
                $midia['nome'] ?? null, $midia['sha256'] ?? null,
                $c['template'] ?? null, $status, $c['erro_codigo'] ?? null,
                ($c['erro_codigo'] ?? null) ? mb_substr(GraphApi::traduzir((int) $c['erro_codigo']), 0, 255) : null,
                $usuarioId, $historico, $ts, agora_utc(), agora_utc(),
            ]
        );
        return Db::ultimoId();
    }

    // ------------------------------------------------------------------ apoio

    /** Depois das transações: automações das oportunidades criadas e download das mídias. */
    private static function depois(): void
    {
        foreach (self::$criadas as [$opId, $etapaId]) {
            try {
                $op = Db::linha('SELECT * FROM oportunidades WHERE id = ?', [$opId]);
                $etapa = EtapaRepository::buscar($etapaId);
                if ($op && $etapa) {
                    Eventos::aoMudarEtapa($op, null, $etapa);
                }
            } catch (Throwable $e) {
                // A oportunidade já está gravada; o cron completa as automações (são idempotentes)
                Log::erro('WhatsApp: automações da oportunidade nova falharam', ['oportunidade' => (int) $opId, 'msg' => mb_substr($e->getMessage(), 0, 200)]);
            }
        }
        // No máximo 1 download por processamento (o webhook não fica preso baixando arquivos);
        // os demais ficam "pendente" e o cron baixa (WhatsappMidia::cron)
        foreach (array_slice(self::$baixar, 0, self::DOWNLOADS_POR_PROCESSAMENTO) as $id) {
            try {
                WhatsappMidia::baixarMensagem((int) $id);
            } catch (Throwable $e) {
                Log::aviso('WhatsApp: download de mídia adiado para o cron', ['mensagem' => (int) $id, 'msg' => $e->getMessage()]);
            }
        }
        self::$criadas = [];
        self::$baixar = [];
    }

    /**
     * Executa com as travas do contato. Ordem fixa em todos os caminhos (evita contato duplicado e impasse):
     * 1º a trava do BSUID (quando há user_id), 2º a trava do número (a mesma do cadastro manual).
     */
    private static function comTrava(string $wa, string $uid, callable $fn): mixed
    {
        $bsuid = $uid !== '' ? 'crm_bsuid_' . md5($uid) : null;
        if ($bsuid !== null && (int) Db::valor('SELECT GET_LOCK(?, 10)', [$bsuid]) !== 1) {
            throw new RuntimeException('Trava do contato ocupada.');
        }
        try {
            $e164 = self::e164($wa);
            if ($e164 === null) {
                return $fn();
            }
            Telefone::travar($e164);
            try {
                return $fn();
            } finally {
                Telefone::destravar($e164);
            }
        } finally {
            if ($bsuid !== null) {
                Db::valor('SELECT RELEASE_LOCK(?)', [$bsuid]);
            }
        }
    }

    private static function existe(string $wamid): bool
    {
        return (bool) Db::valor('SELECT 1 FROM mensagens WHERE wamid = ?', [$wamid]);
    }

    /** wa_id (só dígitos, com DDI) → E.164. Brasil passa pela normalização (variante do 9º dígito). */
    public static function e164(string $digitos): ?string
    {
        if ($digitos === '' || strlen($digitos) < 8 || strlen($digitos) > 15) {
            return null;
        }
        if (str_starts_with($digitos, '55') && in_array(strlen($digitos), [12, 13], true)) {
            $n = Telefone::normalizar($digitos);
            if ($n !== null) {
                return $n;
            }
        }
        return '+' . $digitos;
    }

    private static function digitos(mixed $v): string
    {
        return is_scalar($v) ? (preg_replace('/\D/', '', (string) $v) ?? '') : '';
    }

    /** wa_id válido: só dígitos, de 8 a 15 (E.164). Fora disso, vazio (o item é ignorado se também não tiver BSUID). */
    private static function waId(mixed $v): string
    {
        $d = self::digitos($v);
        if ($d !== '' && (strlen($d) < 8 || strlen($d) > 15)) {
            Log::aviso('WhatsApp: wa_id fora do formato ignorado', ['digitos' => strlen($d)]);
            return '';
        }
        return $d;
    }

    /** BSUID (ex.: "BR.xxxx"): letras, números, ponto, hífen e sublinhado, até 100 caracteres. */
    private static function bsuid(mixed $v): string
    {
        $u = self::str($v, 101);
        return preg_match('/^[A-Za-z0-9._-]{1,100}$/', $u) ? $u : '';
    }

    private static function str(mixed $v, int $max): string
    {
        return is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : '';
    }

    /** Lista de objetos (ignora o que não for array). */
    private static function lista(mixed $v): array
    {
        return is_array($v) ? array_values(array_filter($v, 'is_array')) : [];
    }

    /** Timestamp unix da Meta → UTC do banco (sem data no futuro). */
    private static function ts(mixed $v): string
    {
        if (is_scalar($v) && ctype_digit((string) $v) && (int) $v > 1000000000) {
            return gmdate('Y-m-d H:i:s', min((int) $v, time()));
        }
        return agora_utc();
    }
}
