<?php
// Lote 3 (v1.3.0), item 3.4: Lead Ads da Meta (formulário instantâneo). PRONTO E DESLIGADO.
// Liga só com leadads.ativo = true no app/config.php (padrão: ausente = desligado). Desligado, o webhook responde 404
// e não grava nem registra nada. Segredos só no config.php, nunca no banco, na tela ou no log:
//   'leadads' => ['ativo' => false, 'verify_token' => '', 'app_secret' => '', 'token' => '', 'graph_base' => '', 'versao' => '']
//   app_secret vazio → usa whatsapp.app_secret (mesmo app da Meta); token vazio → usa meta_ads.token;
//   graph_base vazio → https://graph.facebook.com; versao vazia → a dos anúncios (Configurações > Anúncios Meta).
// Fluxo: a Meta avisa (POST assinado com X-Hub-Signature-256) → o corpo vai para webhook_log (origem leadads) →
// cada leadgen_id vira uma linha em leadads_leads (única) → com token, o CRM lê GET /{leadgen_id} (campos do
// formulário, campanha, conjunto e anúncio) e cria o lead (LeadEntrada, origem "Meta Ads (Formulário)", vendedor
// padrão). Sem token: guarda só o leadgen_id (status sem_token). Nunca envia mensagem. O cron tenta de novo até 5 vezes.
declare(strict_types=1);

final class LeadAds
{
    public const LIMITE_BYTES = 1048576;
    private const MAX_TENTATIVAS = 5;

    public static function ativo(): bool
    {
        return Config::get('leadads.ativo', false) === true;
    }

    public static function verifyToken(): string
    {
        return trim((string) Config::get('leadads.verify_token', ''));
    }

    private static function appSecret(): string
    {
        $s = trim((string) Config::get('leadads.app_secret', ''));
        return $s !== '' ? $s : WhatsappConfig::appSecret();
    }

    private static function token(): string
    {
        $t = trim((string) Config::get('leadads.token', ''));
        return $t !== '' ? $t : MetaAdsConfig::token();
    }

    /** GET de verificação da Meta (hub.mode, hub.verify_token, hub.challenge). */
    public static function verificar(array $get): array
    {
        $modo = is_string($get['hub_mode'] ?? null) ? $get['hub_mode'] : '';
        $token = is_string($get['hub_verify_token'] ?? null) ? $get['hub_verify_token'] : '';
        $desafio = is_string($get['hub_challenge'] ?? null) ? $get['hub_challenge'] : '';
        $esperado = self::verifyToken();
        if ($modo === 'subscribe' && $esperado !== '' && hash_equals($esperado, $token) && preg_match('/^[A-Za-z0-9_-]{1,200}$/', $desafio)) {
            return [200, $desafio];
        }
        return [403, 'Forbidden'];
    }

    public static function assinaturaValida(string $corpo, string $cabecalho): bool
    {
        $segredo = self::appSecret();
        if ($segredo === '' || !str_starts_with($cabecalho, 'sha256=')) {
            return false;
        }
        return hash_equals('sha256=' . hash_hmac('sha256', $corpo, $segredo), $cabecalho);
    }

    public static function gravar(string $corpo): int
    {
        Db::q("INSERT INTO webhook_log (origem, payload_json, processado, criado_em) VALUES ('leadads', ?, 0, ?)", [$corpo, agora_utc()]);
        return Db::ultimoId();
    }

    /** Lê um aviso da fila: cada leadgen_id vira uma linha em leadads_leads; depois tenta criar os leads. */
    public static function processarLog(int $id): int
    {
        $l = Db::linha("SELECT id, payload_json FROM webhook_log WHERE id = ? AND origem = 'leadads' AND processado = 0", [$id]);
        if (!$l) {
            return 0;
        }
        $n = 0;
        $dados = json_decode((string) $l['payload_json'], true, 32);
        foreach ((array) ($dados['entry'] ?? []) as $entrada) {
            foreach ((array) ($entrada['changes'] ?? []) as $ch) {
                $v = is_array($ch['value'] ?? null) ? $ch['value'] : [];
                $leadgen = self::idMeta($v['leadgen_id'] ?? null);
                if (($ch['field'] ?? '') !== 'leadgen' || $leadgen === null) {
                    continue;
                }
                $n += Db::q(
                    'INSERT INTO leadads_leads (leadgen_id, page_id, form_id, anuncio_id, conjunto_id, recebido_em) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id',
                    [$leadgen, self::idMeta($v['page_id'] ?? null), self::idMeta($v['form_id'] ?? null), self::idMeta($v['ad_id'] ?? null), self::idMeta($v['adgroup_id'] ?? null), agora_utc()]
                )->rowCount() === 1 ? 1 : 0;
            }
        }
        Db::q('UPDATE webhook_log SET processado = 1, processado_em = ? WHERE id = ?', [agora_utc(), $id]);
        self::processarPendentes(10);
        return $n;
    }

    /** IDs da Meta são só números (até 40 dígitos). */
    private static function idMeta(mixed $v): ?string
    {
        $s = is_int($v) ? (string) $v : (is_string($v) ? trim($v) : '');
        return preg_match('/^\d{1,40}$/', $s) ? $s : null;
    }

    /** Busca os dados na Meta e cria os leads pendentes (até $limite). */
    public static function processarPendentes(int $limite = 20): int
    {
        $feitos = 0;
        foreach (Db::todas("SELECT * FROM leadads_leads WHERE status IN ('pendente', 'sem_token', 'erro') AND tentativas < ? ORDER BY id LIMIT " . max(1, min(100, $limite)), [self::MAX_TENTATIVAS]) as $x) {
            if (self::token() === '') {
                if ($x['status'] !== 'sem_token') {
                    Db::q("UPDATE leadads_leads SET status = 'sem_token', processado_em = ? WHERE id = ?", [agora_utc(), (int) $x['id']]);
                }
                continue;
            }
            Db::q('UPDATE leadads_leads SET tentativas = tentativas + 1 WHERE id = ?', [(int) $x['id']]);
            try {
                $r = self::criarLead($x);
                Db::q('UPDATE leadads_leads SET status = ?, oportunidade_id = ?, campanha_id = ?, conjunto_id = COALESCE(?, conjunto_id), anuncio_id = COALESCE(?, anuncio_id), erro = NULL, processado_em = ? WHERE id = ?',
                    [$r['novo'] ? 'criado' : 'existente', $r['id'], $r['campanha'], $r['conjunto'], $r['anuncio'], agora_utc(), (int) $x['id']]);
                $feitos++;
            } catch (Throwable $e) {
                $msg = $e instanceof MetaGraphErro || $e instanceof ErroValidacao ? $e->getMessage() : get_class($e);
                Db::q("UPDATE leadads_leads SET status = 'erro', erro = ?, processado_em = ? WHERE id = ?", [mb_substr($msg, 0, 255), agora_utc(), (int) $x['id']]);
                Log::aviso('Lead Ads: lead não criado', ['leadads' => (int) $x['id'], 'tipo' => get_class($e)]);
                if ((int) $x['tentativas'] + 1 >= self::MAX_TENTATIVAS) {
                    foreach (Automacoes::gestores() as $g) {
                        NotificacaoRepository::criar((int) $g['id'], 'sistema', 'Um lead do formulário da Meta (Lead Ads) não entrou no CRM. Confira no Gerenciador de Anúncios.', null, 'leadads_erro:' . (int) $x['id'] . ':' . (int) $g['id']);
                    }
                }
            }
        }
        return $feitos;
    }

    /** GET /{leadgen_id} e cria o lead. Devolve ['id','novo','campanha','conjunto','anuncio']. */
    private static function criarLead(array $x): array
    {
        $versao = trim((string) Config::get('leadads.versao', '')) ?: MetaAdsConfig::versao();
        $base = rtrim(trim((string) Config::get('leadads.graph_base', '')) ?: 'https://graph.facebook.com', '/');
        $r = MetaGraph::get('/' . $x['leadgen_id'], ['fields' => 'created_time,field_data,ad_id,adset_id,campaign_id,form_id,is_organic'], [
            'cred' => ['token' => self::token(), 'base' => $base, 'versao' => $versao, 'rotulo' => 'Lead Ads', 'chave_base' => 'leadads.graph_base'],
            'timeout' => MetaGraph::TIMEOUT_CURTO, 'tentativas' => 1, 'uso' => false,
        ]);
        $campos = [];
        foreach ((array) ($r['field_data'] ?? []) as $f) {
            $nome = strtolower((string) ($f['name'] ?? ''));
            $val = is_array($f['values'] ?? null) ? trim((string) ($f['values'][0] ?? '')) : '';
            if ($nome !== '' && $val !== '') {
                $campos[$nome] = mb_substr($val, 0, 300);
            }
        }
        $nome = $campos['full_name'] ?? trim(($campos['first_name'] ?? '') . ' ' . ($campos['last_name'] ?? ''));
        $tel = $campos['phone_number'] ?? ($campos['whatsapp_number'] ?? ($campos['telefone'] ?? ($campos['whatsapp'] ?? '')));
        $whats = Telefone::normalizar($tel);
        if ($whats === null) {
            throw new ErroValidacao('O formulário veio sem telefone brasileiro válido.');
        }
        $extras = array_diff_key($campos, array_flip(['full_name', 'first_name', 'last_name', 'phone_number', 'email', 'city']));
        $msg = $extras ? 'Respostas: ' . implode('; ', array_map(static fn($k, $v) => "$k: $v", array_keys($extras), $extras)) : '';
        $campanha = self::idMeta($r['campaign_id'] ?? null);
        $conjunto = self::idMeta($r['adset_id'] ?? null) ?? $x['conjunto_id'];
        $anuncio = self::idMeta($r['ad_id'] ?? null) ?? $x['anuncio_id'];
        $e = LeadEntrada::registrar([
            'nome' => $nome !== '' ? $nome : 'Lead do formulário da Meta', 'whatsapp' => $whats, 'email' => filter_var($campos['email'] ?? '', FILTER_VALIDATE_EMAIL) ? $campos['email'] : '',
            'cidade' => $campos['city'] ?? '', 'mensagem' => $msg, 'origem_id' => LeadEntrada::origemId('origem_leadads_id'),
            'campanha_id' => $campanha, 'conjunto_id' => $conjunto, 'anuncio_id' => $anuncio,
            'rotulo' => 'formulário da Meta (Lead Ads)', 'chave' => 'leadads:' . $x['leadgen_id'], 'consentimento' => null,
        ]);
        return $e + ['campanha' => $campanha, 'conjunto' => $conjunto, 'anuncio' => $anuncio];
    }

    /** Cron: avisos que ficaram na fila (o processamento logo após a resposta falhou) e novas tentativas. */
    public static function cron(): array
    {
        if (!self::ativo() || AtualizacaoBanco::pendente()) {
            return [];
        }
        $n = 0;
        foreach (Db::todas("SELECT id FROM webhook_log WHERE origem = 'leadads' AND processado = 0 ORDER BY id LIMIT 50") as $l) {
            $n += self::processarLog((int) $l['id']);
        }
        return ['leadads_recebidos' => $n, 'leadads_criados' => self::processarPendentes(20)];
    }
}
