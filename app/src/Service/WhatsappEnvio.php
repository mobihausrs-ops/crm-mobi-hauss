<?php
// Envio pelo CRM (só respostas ao cliente) e regra de custo.
// Regra de custo (pesquisa de 07/12/2026): a mensagem é considerada cobrada quando a janela de entrada gratuita
// do anúncio (7 dias) não está ativa E a cota mensal de mensagens de serviço grátis já foi usada.
// Modelos (templates) são sempre cobrados. Cobrada = o atendente precisa confirmar ("Enviar mesmo assim").
declare(strict_types=1);

final class WhatsappEnvio
{
    public const AVISO_CUSTO = 'Esta mensagem será cobrada pela Meta. Prefira responder pelo celular.';
    private const CACHE_TEMPLATES_S = 3600;

    private const CACHE_COTA_S = 60;
    /** Mensagem presa em "enviando" por mais que isso vira "falhou" (cron). */
    public const ENVIANDO_MAX_MIN = 10;

    /**
     * Mensagens de serviço usadas no mês (mês civil no fuso da loja): enviadas pelo CRM (texto e mídia, sem template)
     * ou que a Meta já marcou com pricing type "regular" (cobradas). Cada mensagem conta uma vez.
     * Não conta o que a Meta marcou como free_entry_point (janela gratuita do anúncio).
     * Duas contagens por índice (idx_msg_cota e idx_msg_pricing) e cache de 60 s em storage/cache.
     */
    public static function usoCotaMes(bool $forcar = false): int
    {
        $inicio = (new DateTimeImmutable('first day of this month 00:00', fuso_exibicao()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $arq = STORAGE_DIR . '/cache/whatsapp_cota.json';
        if (!$forcar && is_file($arq)) {
            $c = json_decode((string) @file_get_contents($arq), true);
            if (is_array($c) && ($c['inicio'] ?? '') === $inicio && time() - (int) ($c['em'] ?? 0) < self::CACHE_COTA_S) {
                return (int) $c['uso'];
            }
        }
        $crm = (int) Db::valor(
            "SELECT COUNT(*) FROM mensagens
             WHERE direcao = 'saida' AND origem = 'crm' AND criado_em >= ?
               AND tipo <> 'template' AND status <> 'falhou' AND (pricing_tipo IS NULL OR pricing_tipo <> 'free_entry_point')",
            [$inicio]
        );
        $cobradas = (int) Db::valor(
            "SELECT COUNT(*) FROM mensagens
             WHERE pricing_tipo = 'regular' AND criado_em >= ? AND direcao = 'saida' AND status <> 'falhou'
               AND NOT (origem = 'crm' AND tipo <> 'template')",
            [$inicio]
        );
        $uso = $crm + $cobradas;
        @file_put_contents($arq, (string) json_encode(['inicio' => $inicio, 'em' => time(), 'uso' => $uso]), LOCK_EX);
        return $uso;
    }

    /** Depois de um envio pelo CRM a contagem muda: descarta o cache. */
    public static function limparCacheCota(): void
    {
        @unlink(STORAGE_DIR . '/cache/whatsapp_cota.json');
    }

    /**
     * Resposta pelo CRM em até 24 h da mensagem vinda do anúncio (referral): é grátis e abre a janela de entrada
     * gratuita de 7 dias (pesquisa_meta_whatsapp.md). Só vale enquanto a janela gratuita ainda não foi aberta.
     */
    public static function respostaAbreEntradaGratuita(array $cv): bool
    {
        $ref = $cv['referral_em'] ?? null;
        return $ref !== null && time() <= (int) strtotime($ref . ' UTC') + 86400
            && (($cv['janela_entrada_expira_em'] ?? null) === null || $cv['janela_entrada_expira_em'] <= agora_utc());
    }

    /** Cron: mensagem que ficou em "enviando" (queda no meio do envio) vira "falhou" depois de 10 min. */
    public static function expirarEnviando(): int
    {
        return Db::q(
            "UPDATE mensagens SET status = 'falhou', erro = ?, atualizado_em = ?
             WHERE status = 'enviando' AND direcao = 'saida' AND criado_em < ?",
            ['Envio não confirmado pela Meta (tempo esgotado). Confira no celular antes de enviar de novo.', agora_utc(),
             gmdate('Y-m-d H:i:s', time() - self::ENVIANDO_MAX_MIN * 60)]
        )->rowCount();
    }

    public static function janelaAberta(array $cv): bool
    {
        return $cv['janela_expira_em'] !== null && $cv['janela_expira_em'] > agora_utc();
    }

    public static function entradaGratuitaAtiva(array $cv): bool
    {
        return ($cv['janela_entrada_expira_em'] ?? null) !== null && $cv['janela_entrada_expira_em'] > agora_utc();
    }

    /** ['cobrada' => bool, 'motivo' => string] */
    public static function avaliarCusto(array $cv, bool $template = false): array
    {
        if ($template) {
            return ['cobrada' => true, 'motivo' => 'Modelos (templates) são sempre cobrados pela Meta.'];
        }
        if (self::entradaGratuitaAtiva($cv)) {
            return ['cobrada' => false, 'motivo' => 'Janela gratuita do anúncio ativa até ' . data_br($cv['janela_entrada_expira_em']) . '.'];
        }
        if (self::respostaAbreEntradaGratuita($cv)) {
            return ['cobrada' => false, 'motivo' => 'Cliente veio de anúncio: responder agora é grátis e abre a janela gratuita de 7 dias.'];
        }
        $uso = self::usoCotaMes();
        $cota = WhatsappConfig::cotaServicoMensal();
        if ($uso >= $cota) {
            return ['cobrada' => true, 'motivo' => "A cota de $cota mensagens de serviço grátis do mês já foi usada ($uso)."];
        }
        return ['cobrada' => false, 'motivo' => "Mensagem de serviço dentro da cota grátis ($uso de $cota no mês)."];
    }

    /** Texto livre. Devolve ['id' => mensagem] ou ['confirmar' => aviso]. Lança ErroValidacao. */
    public static function enviarTexto(array $cv, string $texto, int $usuarioId, bool $confirmou): array
    {
        $texto = trim(str_replace("\r\n", "\n", $texto));
        if ($texto === '') {
            throw new ErroValidacao('Escreva a mensagem.');
        }
        if (mb_strlen($texto) > 4096) {
            throw new ErroValidacao('A mensagem passou de 4.096 caracteres (limite do WhatsApp).');
        }
        self::exigirJanela($cv);
        if ($c = self::confirmacao($cv, false, $confirmou)) {
            return $c;
        }
        return self::enviar($cv, ['type' => 'text', 'text' => ['body' => $texto, 'preview_url' => false]],
            ['tipo' => 'text', 'texto' => $texto, 'previa' => mb_substr($texto, 0, 160), 'midia' => null], 'crm', $usuarioId, null);
    }

    /** Anexo (imagem, PDF, áudio, vídeo). O arquivo fica guardado no CRM e sobe para a Meta. */
    public static function enviarMidia(array $cv, array $arquivo, string $legenda, int $usuarioId, bool $confirmou): array
    {
        self::exigirJanela($cv);
        if ($c = self::confirmacao($cv, false, $confirmou)) {
            return $c;
        }
        self::exigirConfigurado();
        [$rel, $abs, $mime, $cat, $tam, $nome] = WhatsappMidia::receberUpload($arquivo);
        $legenda = mb_substr(trim($legenda), 0, 1024);
        if ($cat === 'audio' && $legenda !== '') {
            WhatsappMidia::apagarArquivo($rel);
            throw new ErroValidacao('O WhatsApp não aceita legenda em áudio. Envie o áudio sem texto e escreva o texto em outra mensagem.');
        }
        $up = WhatsappMidia::subir($abs, $mime, $nome);
        if (!$up['ok'] || !is_string($up['dados']['id'] ?? null)) {
            WhatsappMidia::apagarArquivo($rel);
            throw new ErroValidacao('A Meta não aceitou o arquivo: ' . ($up['erro']['mensagem'] ?? 'sem ID'));
        }
        $obj = ['id' => $up['dados']['id']];
        if ($legenda !== '' && $cat !== 'audio') {
            $obj['caption'] = $legenda;
        }
        if ($cat === 'document') {
            $obj['filename'] = $nome;
        }
        $rotulos = ['image' => '📷 Imagem', 'video' => '🎥 Vídeo', 'audio' => '🎤 Áudio', 'document' => '📄 Documento'];
        $conteudo = [
            'tipo' => $cat, 'texto' => $legenda !== '' && $cat !== 'audio' ? $legenda : null,
            'previa' => mb_substr($rotulos[$cat] . ($legenda !== '' ? ': ' . $legenda : ''), 0, 160),
            'midia' => ['id' => $up['dados']['id'], 'mime' => $mime, 'nome' => $nome, 'status' => 'baixada'],
        ];
        return self::enviar($cv, ['type' => $cat, $cat => $obj], $conteudo, 'crm', $usuarioId, ['caminho' => $rel, 'tamanho' => $tam]);
    }

    /** Modelo aprovado com as variáveis do corpo preenchidas. Sempre exige confirmação de custo. */
    public static function enviarTemplate(array $cv, string $nome, string $idioma, array $valores, int $usuarioId, bool $confirmou): array
    {
        if (!WhatsappConfig::templatesAtivos()) {
            throw new ErroValidacao('Modelos (templates) estão desligados em Configurações > WhatsApp.');
        }
        $tpl = null;
        foreach (self::templates() as $t) {
            if ($t['nome'] === $nome && $t['idioma'] === $idioma) {
                $tpl = $t;
            }
        }
        if (!$tpl || !$tpl['suportado']) {
            throw new ErroValidacao('Modelo não encontrado, não aprovado ou não suportado pelo CRM.');
        }
        $params = [];
        for ($i = 1; $i <= $tpl['variaveis']; $i++) {
            $v = trim(preg_replace('/\s+/u', ' ', (string) ($valores[$i - 1] ?? '')) ?? '');
            if ($v === '') {
                throw new ErroValidacao("Preencha a variável {{{$i}}} do modelo.");
            }
            $params[] = mb_substr($v, 0, 500);
        }
        if ($c = self::confirmacao($cv, true, $confirmou)) {
            return $c;
        }
        $corpo = preg_replace_callback('/\{\{(\d+)\}\}/', static fn($m) => $params[(int) $m[1] - 1] ?? $m[0], $tpl['corpo']) ?? $tpl['corpo'];
        $comp = $params ? [['type' => 'body', 'parameters' => array_map(static fn($t) => ['type' => 'text', 'text' => $t], $params)]] : [];
        $tplMeta = ['name' => $tpl['nome'], 'language' => ['code' => $tpl['idioma']]];
        if ($comp) {
            $tplMeta['components'] = $comp;
        }
        return self::enviar($cv, ['type' => 'template', 'template' => $tplMeta],
            ['tipo' => 'template', 'texto' => $corpo, 'previa' => mb_substr('Modelo: ' . $corpo, 0, 160), 'midia' => null, 'template' => $tpl['nome']],
            'template', $usuarioId, null);
    }

    /**
     * Modelos aprovados (GET /{waba-id}/message_templates, com paginação), em cache por 1 h.
     * Suportado = só variáveis no corpo (cabeçalho de texto fixo, sem mídia, botões sem variável).
     */
    public static function templates(bool $forcar = false): array
    {
        $cache = json_decode((string) ConfiguracaoRepository::get('whatsapp_templates_cache', ''), true);
        if (!$forcar && is_array($cache) && isset($cache['em'], $cache['itens']) && time() - (int) $cache['em'] < self::CACHE_TEMPLATES_S) {
            return $cache['itens'];
        }
        $waba = WhatsappConfig::wabaId();
        if ($waba === '') {
            throw new ErroValidacao('Preencha o WABA ID em Configurações > WhatsApp.');
        }
        $itens = [];
        $r = GraphApi::chamar('GET', '/' . $waba . '/message_templates', ['fields' => 'name,language,status,category,components', 'limit' => 100]);
        for ($pag = 0; $pag < 10; $pag++) {
            if (!$r['ok']) {
                throw new ErroValidacao('Não foi possível listar os modelos: ' . $r['erro']['mensagem']);
            }
            foreach ((array) ($r['dados']['data'] ?? []) as $t) {
                if (!is_array($t) || ($t['status'] ?? '') !== 'APPROVED' || !is_string($t['name'] ?? null)) {
                    continue;
                }
                $corpo = '';
                $suportado = true;
                foreach ((array) ($t['components'] ?? []) as $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    $tipo = strtoupper((string) ($c['type'] ?? ''));
                    if ($tipo === 'BODY') {
                        $corpo = (string) ($c['text'] ?? '');
                    } elseif ($tipo === 'HEADER' && strtoupper((string) ($c['format'] ?? 'TEXT')) !== 'TEXT') {
                        $suportado = false;
                    } elseif (str_contains(json_encode($c, JSON_UNESCAPED_UNICODE) ?: '', '{{')) {
                        $suportado = false;
                    }
                }
                preg_match_all('/\{\{(\d+)\}\}/', $corpo, $m);
                $nums = array_map('intval', $m[1]);
                $qtd = $nums ? max($nums) : 0;
                $itens[] = [
                    'nome' => mb_substr($t['name'], 0, 120),
                    'idioma' => mb_substr((string) ($t['language'] ?? ''), 0, 15),
                    'categoria' => mb_substr((string) ($t['category'] ?? ''), 0, 30),
                    'corpo' => mb_substr($corpo, 0, 1024),
                    'variaveis' => $qtd,
                    'suportado' => $suportado && $corpo !== '' && $qtd <= 10,
                ];
            }
            $prox = $r['dados']['paging']['next'] ?? null;
            if (!is_string($prox) || $prox === '') {
                break;
            }
            $r = GraphApi::chamarUrl($prox);
        }
        ConfiguracaoRepository::set('whatsapp_templates_cache', json_encode(['em' => time(), 'itens' => $itens], JSON_UNESCAPED_UNICODE));
        return $itens;
    }

    // ------------------------------------------------------------------ apoio

    private static function exigirJanela(array $cv): void
    {
        if (!self::janelaAberta($cv)) {
            throw new ErroValidacao(WhatsappConfig::templatesAtivos()
                ? 'Janela fechada: responda pelo celular ou use um modelo (template).'
                : 'Janela fechada: responda pelo celular.');
        }
    }

    private static function exigirConfigurado(): void
    {
        if (!WhatsappConfig::prontoParaEnviar()) {
            throw new ErroValidacao('WhatsApp ainda não configurado (Phone number ID e token).');
        }
    }

    /** Se for cobrada e a pessoa ainda não confirmou, devolve o pedido de confirmação. */
    private static function confirmacao(array $cv, bool $template, bool $confirmou): ?array
    {
        $custo = self::avaliarCusto($cv, $template);
        if ($custo['cobrada'] && !$confirmou) {
            return ['confirmar' => true, 'aviso' => self::AVISO_CUSTO, 'motivo' => $custo['motivo']];
        }
        return null;
    }

    /**
     * Grava a mensagem (enviando), chama a Meta e, se aceitou, grava o wamid e conta como resposta.
     * Se recusou, a mensagem fica "falhou" com o motivo (aparece na conversa).
     */
    private static function enviar(array $cv, array $corpo, array $conteudo, string $origem, int $usuarioId, ?array $arquivo): array
    {
        self::exigirConfigurado();
        $destino = $cv['wa_id'] ? ['to' => (string) $cv['wa_id']] : ($cv['wa_user_id'] ? ['recipient' => (string) $cv['wa_user_id']] : null);
        if ($destino === null) {
            throw new ErroValidacao('Esta conversa não tem número de WhatsApp.');
        }
        $id = WhatsappProcessador::inserirMensagem((int) $cv['id'], null, 'saida', $origem, 'enviando', $conteudo, agora_utc(), $usuarioId, 0);
        if ($arquivo !== null) {
            Db::q('UPDATE mensagens SET midia_caminho = ?, midia_tamanho = ? WHERE id = ?', [$arquivo['caminho'], $arquivo['tamanho'], $id]);
        }
        $r = GraphApi::chamar('POST', '/' . WhatsappConfig::phoneNumberId() . '/messages', [],
            ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual'] + $destino + $corpo);
        $wamid = is_string($r['dados']['messages'][0]['id'] ?? null) ? mb_substr($r['dados']['messages'][0]['id'], 0, 191) : null;
        if (!$r['ok'] || $wamid === null) {
            $msg = $r['erro']['mensagem'] ?? 'A Meta não devolveu o ID da mensagem.';
            Db::q("UPDATE mensagens SET status = 'falhou', erro_codigo = ?, erro = ?, atualizado_em = ? WHERE id = ?",
                [($r['erro']['codigo'] ?? 0) ?: null, mb_substr($msg, 0, 255), agora_utc(), $id]);
            Auditoria::registrar('whatsapp_envio_falhou', 'conversas', (int) $cv['id'], ['mensagem' => $id, 'codigo' => $r['erro']['codigo'] ?? 0]);
            return ['id' => $id, 'falhou' => true, 'erro' => $msg];
        }
        $agora = agora_utc();
        Db::transacao(static function () use ($id, $wamid, $cv, $agora, $origem, $usuarioId, $conteudo): void {
            Db::q("UPDATE mensagens SET wamid = ?, status = 'enviada', enviada_em = ?, atualizado_em = ? WHERE id = ?", [$wamid, $agora, $agora, $id]);
            WhatsappProcessador::registrarSaida((int) $cv['id'], $cv['oportunidade_id'] !== null ? (int) $cv['oportunidade_id'] : null, $agora,
                'crm', $usuarioId, $conteudo['previa']);
        });
        WhatsappProcessador::sincronizarStatus($wamid);
        self::limparCacheCota();
        Auditoria::registrar('whatsapp_mensagem_enviada', 'conversas', (int) $cv['id'], ['mensagem' => $id, 'origem' => $origem]);
        return ['id' => $id];
    }
}
