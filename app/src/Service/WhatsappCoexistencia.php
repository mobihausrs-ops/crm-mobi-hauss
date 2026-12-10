<?php
// Coexistência: liga ao CRM o número que já usa o app WhatsApp Business, pelo cadastro da Meta (Embedded Signup).
// Passos (documentação da Meta, "Onboard WhatsApp Business app users" e "Onboarding business customers as a Tech Provider"):
//   1. troca o código do cadastro (vale 5 min) pelo token do negócio;
//   2. grava os IDs novos (os anteriores ficam guardados para voltar atrás);
//   3. inscreve o app nos avisos da conta (POST /{waba}/subscribed_apps);
//   4. pede a sincronização dos contatos e do histórico (POST /{phone}/smb_app_data), que só pode ser feita
//      uma vez e em até 24 h depois do cadastro;
//   5. confere se o número ficou no app e na Cloud API (is_on_biz_app, platform_type).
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
        if (!preg_match('/^\d{5,25}$/', $wabaId) || !preg_match('/^\d{5,25}$/', $phoneId)) {
            return self::fim(false, 'A Meta não devolveu os IDs da conta e do número. Comece de novo.', []);
        }
        $passos = [];

        // 1. Token do negócio (só em memória)
        $t = GraphApi::trocarCodigo($codigo);
        if (!$t['ok']) {
            return self::fim(false, 'A Meta recusou o código: ' . $t['erro'] . ' O código vale 5 minutos; comece de novo.', ['token' => 'erro']);
        }
        $token = $t['token'];
        $passos['token'] = 'ok';

        // 2. IDs: guarda os anteriores e grava os novos ANTES de pedir o histórico (o webhook ignora outro número)
        $antes = ['phone_number_id' => WhatsappConfig::phoneNumberId(), 'waba_id' => WhatsappConfig::wabaId(), 'em' => agora_utc()];
        if ($antes['phone_number_id'] !== $phoneId) {
            ConfiguracaoRepository::set('whatsapp_ids_anteriores', json_encode($antes));
        }
        ConfiguracaoRepository::set('whatsapp_phone_number_id', $phoneId);
        ConfiguracaoRepository::set('whatsapp_waba_id', $wabaId);
        ConfiguracaoRepository::set('whatsapp_status_ultimo', null);
        $passos['ids'] = 'ok';

        // 3. Avisos da conta para o CRM
        $r = GraphApi::chamarComToken($token, 'POST', '/' . $wabaId . '/subscribed_apps');
        $passos['webhook'] = $r['ok'] ? 'ok' : 'erro: ' . $r['erro']['mensagem'];

        // 4. Contatos e histórico (uma vez só; se falhar, é preciso desconectar no celular e refazer o cadastro)
        foreach (['contatos' => 'smb_app_state_sync', 'historico' => 'history'] as $rot => $tipo) {
            $r = GraphApi::chamarComToken($token, 'POST', '/' . $phoneId . '/smb_app_data', [], [
                'messaging_product' => 'whatsapp',
                'sync_type' => $tipo,
            ]);
            $req = is_scalar($r['dados']['request_id'] ?? null) ? mb_substr((string) $r['dados']['request_id'], 0, 80) : '';
            $passos[$rot] = $r['ok'] ? 'ok' . ($req !== '' ? ' (pedido ' . $req . ')' : '') : 'erro: ' . $r['erro']['mensagem'];
        }

        // 5. Conferência
        $r = GraphApi::chamarComToken($token, 'GET', '/' . $phoneId, ['fields' => 'is_on_biz_app,platform_type,display_phone_number,verified_name']);
        if ($r['ok']) {
            $noApp = ($r['dados']['is_on_biz_app'] ?? false) === true;
            $tipo = is_string($r['dados']['platform_type'] ?? null) ? mb_substr($r['dados']['platform_type'], 0, 30) : '';
            $num = is_scalar($r['dados']['display_phone_number'] ?? null) ? mb_substr((string) $r['dados']['display_phone_number'], 0, 30) : '';
            $passos['conferencia'] = ($noApp && $tipo === 'CLOUD_API' ? 'ok' : 'atenção') . ": $num, no app: " . ($noApp ? 'sim' : 'não') . ", plataforma: $tipo";
        } else {
            $passos['conferencia'] = 'erro: ' . $r['erro']['mensagem'];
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
