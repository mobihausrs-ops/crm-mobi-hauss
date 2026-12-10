<?php
// Configurações > WhatsApp (só gestor): IDs da Meta, verify token, status da conexão, teste de envio,
// templates, cota de mensagens de serviço, retenção de mídia e respostas rápidas.
// Token e app secret nunca aparecem aqui: a tela só diz se estão preenchidos no app/config.php.
declare(strict_types=1);

final class WhatsappConfigController
{
    /** Dados da aba (chamado por ConfiguracoesController::index). */
    public static function dadosAba(): array
    {
        $ultimoStatus = json_decode((string) ConfiguracaoRepository::get('whatsapp_status_ultimo', ''), true);
        $historico = json_decode((string) ConfiguracaoRepository::get('whatsapp_historico_progresso', ''), true);
        return [
            'wa' => [
                'phone_number_id' => WhatsappConfig::phoneNumberId(),
                'waba_id' => WhatsappConfig::wabaId(),
                'app_id' => WhatsappConfig::appId(),
                'es_config_id' => WhatsappConfig::esConfigId(),
                'versao' => WhatsappConfig::versao(),
                'verify_token' => WhatsappConfig::verifyToken(),
                'templates' => WhatsappConfig::templatesAtivos(),
                'cota' => WhatsappConfig::cotaServicoMensal(),
                'retencao' => WhatsappConfig::retencaoMidiaDias(),
                'alerta_mb' => WhatsappConfig::alertaEspacoMb(),
            ],
            'tokenOk' => WhatsappConfig::token() !== '',
            'secretOk' => WhatsappConfig::appSecret() !== '',
            'graphTeste' => WhatsappConfig::graphBase() !== 'https://graph.facebook.com',
            'erroGraphBase' => WhatsappConfig::erroGraphBase(),
            'webhookUrl' => url('/webhooks/whatsapp.php'),
            'ultimoStatus' => is_array($ultimoStatus) ? $ultimoStatus : null,
            'historico' => is_array($historico) ? $historico : null,
            'fila' => [
                'pendentes' => (int) Db::valor("SELECT COUNT(*) FROM webhook_log WHERE origem = 'whatsapp' AND processado = 0"),
                'erros' => (int) Db::valor("SELECT COUNT(*) FROM webhook_log WHERE origem = 'whatsapp' AND processado = 2"),
                'ultimo' => Db::valor("SELECT MAX(criado_em) FROM webhook_log WHERE origem = 'whatsapp'"),
                'ultimo_erro' => Db::linha("SELECT erro, processado_em FROM webhook_log WHERE origem = 'whatsapp' AND processado = 2 ORDER BY id DESC LIMIT 1"),
            ],
            'historicoIgnoradas' => (int) ConfiguracaoRepository::get('whatsapp_historico_ignoradas', '0'),
            'historicoSoContatos' => WhatsappConfig::historicoSoContatos(),
            'espacoMb' => round(WhatsappMidia::espacoUsadoBytes() / 1048576, 1),
            'usoCota' => WhatsappEnvio::usoCotaMes(),
            'coexistencia' => WhatsappCoexistencia::ultimo(),
            'respostas' => Db::todas('SELECT id, atalho, texto, ativo FROM respostas_rapidas ORDER BY atalho'),
        ];
    }

    public static function salvar(): void
    {
        Acesso::exigirGestor();
        $volta = '/configuracoes?aba=whatsapp';
        $ids = [];
        foreach (['phone_number_id' => 'Phone number ID', 'waba_id' => 'WABA ID', 'app_id' => 'App ID', 'es_config_id' => 'ID da configuração do cadastro'] as $c => $rot) {
            $v = post_texto($c, 30);
            if ($v !== '' && !preg_match('/^\d{5,25}$/', $v)) {
                Retorno::erro("$rot: use só os números do ID (Meta).", $volta);
            }
            $ids[$c] = $v;
        }
        $versao = post_texto('versao', 10);
        if (!preg_match('/^v\d{1,3}\.\d{1,2}$/', $versao)) {
            Retorno::erro('Versão da Graph API no formato v27.0.', $volta);
        }
        $cota = post_int('cota');
        $ret = post_int('retencao');
        $alerta = post_int('alerta_mb');
        if ($cota === null || $cota < 0 || $cota > 1000000) {
            Retorno::erro('Cota mensal inválida.', $volta);
        }
        if ($ret === null || $ret < 0 || $ret > 3650) {
            Retorno::erro('Retenção de mídia: de 0 (não apagar) a 3650 dias.', $volta);
        }
        if ($alerta === null || $alerta < 0 || $alerta > 1000000) {
            Retorno::erro('Alerta de espaço inválido.', $volta);
        }
        foreach ($ids as $c => $v) {
            ConfiguracaoRepository::set('whatsapp_' . $c, $v);
        }
        ConfiguracaoRepository::set('whatsapp_graph_versao', $versao);
        ConfiguracaoRepository::set('whatsapp_templates_ativos', (string) post_bool('templates'));
        ConfiguracaoRepository::set('whatsapp_cota_servico_mensal', (string) $cota);
        ConfiguracaoRepository::set('whatsapp_retencao_midia_dias', (string) $ret);
        ConfiguracaoRepository::set('whatsapp_alerta_espaco_mb', (string) $alerta);
        ConfiguracaoRepository::set('whatsapp_templates_cache', null);
        Auditoria::registrar('whatsapp_config_salva', 'configuracoes', 'whatsapp', [
            'templates' => post_bool('templates'), 'cota' => $cota, 'retencao' => $ret, 'versao' => $versao,
        ]);
        Retorno::ok('Configurações do WhatsApp salvas.', $volta);
    }

    /**
     * Fim do cadastro da Coexistência (chamado pela tela, em JSON): recebe o código e os IDs devolvidos pela Meta
     * ao navegador e faz no servidor a troca do código e os pedidos de sincronização (WhatsappCoexistencia).
     */
    public static function coexistencia(): void
    {
        Acesso::exigirGestor();
        $j = Requisicao::json();
        $str = static fn(string $c, int $max): string => is_string($j[$c] ?? null) ? mb_substr(trim($j[$c]), 0, $max) : '';
        $r = WhatsappCoexistencia::concluir($str('code', 4096), $str('waba_id', 25), $str('phone_number_id', 25));
        Resposta::json($r, $r['ok'] || $r['passos'] !== [] ? 200 : 422);
    }

    /** Devolve à fila os avisos da Meta que esgotaram as tentativas (o que já entrou não duplica). */
    public static function reprocessarErros(): void
    {
        Acesso::exigirGestor();
        $n = WhatsappWebhook::reprocessarErros();
        Auditoria::registrar('whatsapp_reprocessar_erros', 'webhook_log', null, ['registros' => $n]);
        if ($n === 0) {
            Retorno::ok('Nenhum aviso com erro para reprocessar.', '/configuracoes?aba=whatsapp');
        }
        // Processa já o que der (até 30 s); o resto fica para o cron
        $r = WhatsappWebhook::processarPendentes(max($n, 100), 30);
        Retorno::ok("$n aviso(s) devolvido(s) à fila: {$r['webhook_ok']} processado(s) agora"
            . ($r['webhook_falhas'] ? ", {$r['webhook_falhas']} ainda com erro (o cron tenta de novo)." : '.'), '/configuracoes?aba=whatsapp');
    }

    /** Gera um novo verify token (copiar no painel da Meta, em Webhooks). */
    public static function gerarVerifyToken(): void
    {
        Acesso::exigirGestor();
        ConfiguracaoRepository::set('whatsapp_verify_token', bin2hex(random_bytes(24)));
        Auditoria::registrar('whatsapp_verify_token_gerado', 'configuracoes', 'whatsapp');
        Retorno::ok('Novo verify token gerado. Atualize no painel da Meta.', '/configuracoes?aba=whatsapp');
    }

    /** Status da conexão: GET /{phone-number-id}?fields=... */
    public static function status(): void
    {
        Acesso::exigirGestor();
        $volta = '/configuracoes?aba=whatsapp';
        $phone = WhatsappConfig::phoneNumberId();
        if ($phone === '') {
            Retorno::erro('Preencha o Phone number ID e salve antes de testar.', $volta);
        }
        $r = GraphApi::chamar('GET', '/' . $phone, ['fields' => 'display_phone_number,verified_name,quality_rating,code_verification_status']);
        $info = ['em' => agora_utc(), 'ok' => $r['ok']];
        if ($r['ok']) {
            foreach (['display_phone_number', 'verified_name', 'quality_rating', 'code_verification_status'] as $c) {
                $info[$c] = is_scalar($r['dados'][$c] ?? null) ? mb_substr((string) $r['dados'][$c], 0, 100) : '';
            }
        } else {
            $info['erro'] = $r['erro']['mensagem'];
        }
        ConfiguracaoRepository::set('whatsapp_status_ultimo', json_encode($info, JSON_UNESCAPED_UNICODE));
        if (!$r['ok']) {
            Retorno::erro('Sem conexão: ' . $r['erro']['mensagem'], $volta);
        }
        Retorno::ok('Conexão com a Meta funcionando.', $volta);
    }

    /** Envia um texto de teste para o número informado (só chega se o número escreveu nas últimas 24 h). */
    public static function testarEnvio(): void
    {
        Acesso::exigirGestor();
        $volta = '/configuracoes?aba=whatsapp';
        $num = Telefone::normalizar(post_texto('numero', 30));
        if ($num === null) {
            Retorno::erro('Informe um WhatsApp válido com DDD.', $volta);
        }
        if (!WhatsappConfig::prontoParaEnviar()) {
            Retorno::erro('Preencha o Phone number ID e o token (app/config.php) antes de testar.', $volta);
        }
        $r = GraphApi::chamar('POST', '/' . WhatsappConfig::phoneNumberId() . '/messages', [], [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => preg_replace('/\D/', '', $num),
            'type' => 'text',
            'text' => ['body' => 'Teste de envio do CRM Mobi Hauss.', 'preview_url' => false],
        ]);
        Auditoria::registrar('whatsapp_teste_envio', 'configuracoes', 'whatsapp', ['ok' => $r['ok']]);
        if (!$r['ok']) {
            Retorno::erro('A Meta recusou o teste: ' . $r['erro']['mensagem'], $volta);
        }
        Retorno::ok('Teste aceito pela Meta. A entrega aparece no celular do número (só chega se ele escreveu nas últimas 24 h).', $volta);
    }

    // ---------------- Respostas rápidas ----------------

    public static function salvarResposta(): void
    {
        Acesso::exigirGestor();
        $volta = '/configuracoes?aba=whatsapp#respostas';
        $id = post_int('id');
        $atalho = mb_strtolower(ltrim(post_texto('atalho', 40), '/'));
        $texto = post_texto('texto', 4096);
        if (!preg_match('/^[a-z0-9_-]{2,40}$/u', $atalho)) {
            Retorno::erro('Atalho: de 2 a 40 letras sem acento, números, - ou _ (ex.: horario).', $volta);
        }
        if ($texto === '') {
            Retorno::erro('Escreva o texto da resposta.', $volta);
        }
        $existe = Db::valor('SELECT id FROM respostas_rapidas WHERE atalho = ? AND id <> ?', [$atalho, (int) $id]);
        if ($existe) {
            Retorno::erro('Já existe uma resposta com o atalho /' . $atalho . '.', $volta);
        }
        if ($id) {
            Db::q('UPDATE respostas_rapidas SET atalho = ?, texto = ?, ativo = ?, atualizado_em = ? WHERE id = ?', [$atalho, $texto, post_bool('ativo'), agora_utc(), $id]);
        } else {
            Db::q('INSERT INTO respostas_rapidas (atalho, texto, ativo, criado_por, criado_em, atualizado_em) VALUES (?, ?, 1, ?, ?, ?)', [$atalho, $texto, Auth::id(), agora_utc(), agora_utc()]);
        }
        Auditoria::registrar('resposta_rapida_salva', 'respostas_rapidas', $id ?: Db::ultimoId());
        Retorno::ok('Resposta rápida salva.', $volta);
    }

    public static function apagarResposta(int $id): void
    {
        Acesso::exigirGestor();
        Db::q('DELETE FROM respostas_rapidas WHERE id = ?', [$id]);
        Auditoria::registrar('resposta_rapida_apagada', 'respostas_rapidas', $id);
        Retorno::ok('Resposta rápida apagada.', '/configuracoes?aba=whatsapp#respostas');
    }
}
