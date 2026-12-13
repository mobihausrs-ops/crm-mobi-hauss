<?php
// Coexistência: liga ao CRM o número que já usa o app WhatsApp Business, pelo cadastro da Meta (Embedded Signup).
// Passos (documentação da Meta, "Onboard WhatsApp Business app users" e "Onboarding business customers as a Tech Provider"):
//   1. troca o código do cadastro (vale 5 min) pelo token do negócio;
//   2. confere com a Meta que o número pertence à conta e está na Cloud API (descobre os IDs se o navegador não os recebeu);
//   3. inscreve o app nos avisos da conta (POST /{waba}/subscribed_apps);
//   4. só então grava os IDs novos (os anteriores ficam guardados para voltar atrás);
//   5. pede a sincronização dos contatos e do histórico (POST /{phone}/smb_app_data), que só pode ser feita
//      uma vez e em até 24 h depois do cadastro.
// Se 1, 2 ou 3 falharem, nada muda no CRM e o número atual continua recebendo.
// O número da Coexistência não passa pelo registro (/register): ele já está registrado.
// O token do negócio fica só na memória desta requisição. Depois, o CRM usa o token do app/config.php
// (o usuário do sistema precisa ter acesso à conta nova: ver o passo a passo na tela).
declare(strict_types=1);

final class WhatsappCoexistencia
{
    /** Resultado da última conexão (sem token), para mostrar na tela. */
    public static function ultimo(): ?array
    {
        $d = json_decode((string) ConfiguracaoRepository::get('whatsapp_coexistencia', ''), true);
        return is_array($d) ? $d : null;
    }

    /**
     * @param string $codigo código devolvido pelo FB.login (response.authResponse.code)
     * @param string $wabaId waba_id do evento FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING
     * @param string $phoneId phone_number_id do mesmo evento
     * @return array{ok: bool, mensagem: string, passos: array<string, string>}
     */
    public static function concluir(string $codigo, string $wabaId, string $phoneId): array
    {
        if (!preg_match('/^[\x21-\x7E]{10,4096}$/', $codigo)) {
            return self::fim(false, 'Código do cadastro inválido. Comece de novo.', []);
        }
        // IDs vazios são aceitos: a Meta às vezes não manda o evento com os IDs; aí o servidor descobre (passo 2)
        if (($wabaId !== '' && !preg_match('/^\d{5,25}$/', $wabaId)) || ($phoneId !== '' && !preg_match('/^\d{5,25}$/', $phoneId))) {
            return self::fim(false, 'IDs da conta ou do número em formato inválido. Comece de novo.', []);
        }
        $passos = [];

        // 1. Token do negócio (só em memória)
        $t = GraphApi::trocarCodigo($codigo);
        if (!$t['ok']) {
            return self::fim(false, 'A Meta recusou o código: ' . $t['erro'] . ' O código vale 5 minutos; comece de novo.', ['token' => 'erro']);
        }
        $token = $t['token'];
        $passos['token'] = 'ok';

        // 2. Descobre e confere os IDs com a própria Meta ANTES de gravar qualquer coisa.
        //    Se algo não bater, nada muda no CRM e o número atual continua recebendo normalmente.
        $c = self::conferirIds($token, $wabaId, $phoneId);
        if (!$c['ok']) {
            $passos['conferencia'] = 'erro: ' . $c['erro'];
            unset($token, $t);
            return self::fim(false, 'O CRM não foi alterado: ' . $c['erro'], $passos);
        }
        [$wabaId, $phoneId] = [$c['waba_id'], $c['phone_number_id']];
        $passos['conferencia'] = ($c['no_app'] ? 'ok' : 'atenção') . ': ' . $c['numero'] . ', no app: ' . ($c['no_app'] ? 'sim' : 'não') . ', plataforma: ' . $c['plataforma'];

        // 3. Avisos da conta para o CRM; sem isso as mensagens não chegam, então para aqui sem gravar
        $r = GraphApi::chamarComToken($token, 'POST', '/' . $wabaId . '/subscribed_apps');
        if (!$r['ok']) {
            $passos['webhook'] = 'erro: ' . $r['erro']['mensagem'];
            unset($token, $t);
            return self::fim(false, 'O CRM não foi alterado: a Meta recusou ligar os avisos da conta ao CRM.', $passos, ['waba_id' => $wabaId, 'phone_number_id' => $phoneId]);
        }
        $passos['webhook'] = 'ok';

        // 4. Só agora grava os IDs (os anteriores ficam guardados para voltar atrás).
        //    Precisa vir antes do histórico: o webhook ignora avisos de outro número.
        $antes = ['phone_number_id' => WhatsappConfig::phoneNumberId(), 'waba_id' => WhatsappConfig::wabaId(), 'em' => agora_utc()];
        if ($antes['phone_number_id'] !== $phoneId) {
            ConfiguracaoRepository::set('whatsapp_ids_anteriores', json_encode($antes));
        }
        ConfiguracaoRepository::set('whatsapp_phone_number_id', $phoneId);
        ConfiguracaoRepository::set('whatsapp_waba_id', $wabaId);
        ConfiguracaoRepository::set('whatsapp_status_ultimo', null);
        $passos['ids'] = 'ok';

        // 5. Contatos e histórico (uma vez só; se falhar, é preciso desconectar no celular e refazer o cadastro)
        foreach (['contatos' => 'smb_app_state_sync', 'historico' => 'history'] as $rot => $tipo) {
            $r = GraphApi::chamarComToken($token, 'POST', '/' . $phoneId . '/smb_app_data', [], [
                'messaging_product' => 'whatsapp',
                'sync_type' => $tipo,
            ]);
            $req = is_scalar($r['dados']['request_id'] ?? null) ? mb_substr((string) $r['dados']['request_id'], 0, 80) : '';
            $passos[$rot] = $r['ok'] ? 'ok' . ($req !== '' ? ' (pedido ' . $req . ')' : '') : 'erro: ' . $r['erro']['mensagem'];
        }
        unset($token, $t);

        $falhas = array_filter($passos, static fn(string $v): bool => !str_starts_with($v, 'ok'));
        return self::fim(
            $falhas === [],
            $falhas === []
                ? 'Número conectado em Coexistência. O histórico chega aos poucos (pode levar alguns minutos); deixe o WhatsApp Business aberto no celular.'
                : 'Número conectado, mas algum passo falhou. Veja a lista abaixo.',
            $passos,
            ['waba_id' => $wabaId, 'phone_number_id' => $phoneId]
        );
    }

    /**
     * Confere com a Meta (token do negócio) que o número pertence à conta e está no app + Cloud API.
     * Sem IDs do navegador: descobre a conta pelas permissões do token (debug_token) e o número pela lista da conta.
     * @return array{ok: bool, erro?: string, waba_id?: string, phone_number_id?: string, numero?: string, no_app?: bool, plataforma?: string}
     */
    private static function conferirIds(string $token, string $wabaId, string $phoneId): array
    {
        if ($wabaId === '') {
            $wabas = GraphApi::contasDoToken($token);
            if (count($wabas) !== 1) {
                return ['ok' => false, 'erro' => $wabas === []
                    ? 'a Meta não informou a conta do WhatsApp autorizada no cadastro.'
                    : 'o cadastro autorizou mais de uma conta do WhatsApp; comece de novo escolhendo só a da loja.'];
            }
            $wabaId = $wabas[0];
        }
        $r = GraphApi::chamarComToken($token, 'GET', '/' . $wabaId . '/phone_numbers', ['fields' => 'id,display_phone_number', 'limit' => '25']);
        if (!$r['ok']) {
            return ['ok' => false, 'erro' => 'não foi possível ler os números da conta (' . $r['erro']['mensagem'] . ').'];
        }
        $ids = [];
        foreach (is_array($r['dados']['data'] ?? null) ? $r['dados']['data'] : [] as $n) {
            if (is_array($n) && is_scalar($n['id'] ?? null) && preg_match('/^\d{5,25}$/', (string) $n['id'])) {
                $ids[] = (string) $n['id'];
            }
        }
        if ($phoneId === '') {
            if (count($ids) !== 1) {
                return ['ok' => false, 'erro' => $ids === [] ? 'a conta do WhatsApp não tem número.' : 'a conta tem mais de um número e a Meta não disse qual foi conectado.'];
            }
            $phoneId = $ids[0];
        } elseif (!in_array($phoneId, $ids, true)) {
            return ['ok' => false, 'erro' => 'o número informado não pertence à conta do WhatsApp autorizada.'];
        }
        $r = GraphApi::chamarComToken($token, 'GET', '/' . $phoneId, ['fields' => 'is_on_biz_app,platform_type,display_phone_number']);
        if (!$r['ok']) {
            return ['ok' => false, 'erro' => 'não foi possível conferir o número (' . $r['erro']['mensagem'] . ').'];
        }
        $plataforma = is_string($r['dados']['platform_type'] ?? null) ? mb_substr($r['dados']['platform_type'], 0, 30) : '';
        if ($plataforma !== 'CLOUD_API') {
            return ['ok' => false, 'erro' => 'o número ainda não está ligado à Cloud API (plataforma: ' . ($plataforma ?: 'desconhecida') . ').'];
        }
        return [
            'ok' => true,
            'waba_id' => $wabaId,
            'phone_number_id' => $phoneId,
            'numero' => is_scalar($r['dados']['display_phone_number'] ?? null) ? mb_substr((string) $r['dados']['display_phone_number'], 0, 30) : '',
            'no_app' => ($r['dados']['is_on_biz_app'] ?? false) === true,
            'plataforma' => $plataforma,
        ];
    }

    private static function fim(bool $ok, string $mensagem, array $passos, array $ids = []): array
    {
        $registro = ['ok' => $ok, 'mensagem' => $mensagem, 'passos' => $passos, 'em' => agora_utc()] + $ids;
        ConfiguracaoRepository::set('whatsapp_coexistencia', json_encode($registro, JSON_UNESCAPED_UNICODE));
        Auditoria::registrar('whatsapp_coexistencia', 'configuracoes', 'whatsapp', ['ok' => $ok, 'passos' => $passos] + $ids);
        if (!$ok) {
            Log::aviso('WhatsApp: cadastro da Coexistência com falha', ['passos' => $passos]);
        }
        return ['ok' => $ok, 'mensagem' => $mensagem, 'passos' => $passos];
    }
}
