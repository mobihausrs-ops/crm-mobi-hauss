<?php
// Etapa 8: dados da aba Configurações > Saúde do sistema (só gestor). Só lê o que o sistema já grava:
// nenhuma chamada à Meta e nenhum token (nem parte dele) sai daqui. Datas em UTC; a tela converte com data_br().
// Estados: ok (em dia), alerta (atenção), erro (parado/falhou) e neutro (não configurado ou não verificado).
declare(strict_types=1);

final class SaudeSistema
{
    public const CRON_MAX_MIN = 15;     // run.php roda a cada 5 min: parado se passou de 15 min
    public const BACKUP_MAX_HORAS = 26; // backup diário às 3h: atrasado se o último bom tem mais de 26 h
    public const LIMPEZA_MAX_HORAS = 26; // limpeza diária às 4h: atrasada se a última tem mais de 26 h

    public static function dados(): array
    {
        $rotinas = self::rotinas();
        $webhook = self::webhook();
        $conversoes = self::conversoes();
        $tokens = self::tokens();
        $espaco = self::espaco();
        $problemas = [];
        foreach ([$rotinas, [$webhook], [$conversoes], $tokens] as $grupo) {
            foreach ($grupo as $item) {
                if (in_array($item['estado'], ['erro', 'alerta'], true)) {
                    $problemas[] = ['estado' => $item['estado'], 'nome' => $item['nome']];
                }
            }
        }
        return [
            'saude' => compact('rotinas', 'webhook', 'conversoes', 'tokens', 'espaco', 'problemas') + [
                'agenda' => Agendador::situacao(),
                'fusoRotulo' => ConfiguracoesController::rotuloFuso(fuso_exibicao()->getName()),
                'geradoEm' => agora_utc(),
            ],
        ];
    }

    private static function cfg(string $chave): ?string
    {
        $v = ConfiguracaoRepository::get($chave);
        return $v === null || $v === '' ? null : $v;
    }

    private static function json(string $chave): ?array
    {
        $v = json_decode((string) ConfiguracaoRepository::get($chave, ''), true);
        return is_array($v) ? $v : null;
    }

    /** Segundos desde uma data UTC (null se vazia ou inválida). */
    private static function idade(?string $utc): ?int
    {
        if ($utc === null || $utc === '') {
            return null;
        }
        $t = strtotime($utc . ' UTC');
        return $t === false ? null : max(0, time() - $t);
    }

    // ------------------------------------------------------------------ rotinas automáticas

    private static function rotinas(): array
    {
        $r = [];
        $cron = self::cfg('cron_ultima_execucao');
        $idade = self::idade($cron);
        $r[] = [
            'nome' => 'Cron principal (run.php, a cada 5 min, único cron)',
            'em' => $cron,
            'estado' => $idade === null ? 'erro' : ($idade > self::CRON_MAX_MIN * 60 ? 'erro' : 'ok'),
            'rotulo' => $idade === null ? 'nunca rodou' : ($idade > self::CRON_MAX_MIN * 60 ? 'parado' : 'em dia'),
            'detalhe' => 'WhatsApp, mídia, automações e alertas, e o agendador das rotinas diárias (horário de Brasília). Parado se passar de ' . self::CRON_MAX_MIN . ' min sem rodar.',
            'acao' => $idade === null || $idade > self::CRON_MAX_MIN * 60
                ? 'Confira no hPanel > Avançado > Cron Jobs o comando */5 * * * * do run.php e o caminho do PHP.' : null,
        ];

        $man = self::cfg('manutencao_ultima_execucao');
        $idadeMan = self::idade($man);
        $res = self::json('manutencao_ultimo_resultado');
        $r[] = [
            'nome' => 'Limpeza diária (4h, pelo run.php)',
            'em' => $man,
            'estado' => $idadeMan === null ? 'neutro' : ($idadeMan > self::LIMPEZA_MAX_HORAS * 3600 ? 'alerta' : 'ok'),
            'rotulo' => $idadeMan === null ? 'ainda não rodou' : ($idadeMan > self::LIMPEZA_MAX_HORAS * 3600 ? 'atrasada' : 'em dia'),
            'detalhe' => 'Apaga avisos do webhook processados há mais de ' . Manutencao::DIAS_WEBHOOK . ' dias, notificações lidas há mais de '
                . Manutencao::DIAS_NOTIFICACOES . ' dias, situação das mensagens com mais de ' . Manutencao::DIAS_STATUS . ' dias e logs com mais de ' . Manutencao::DIAS_LOGS . ' dias.'
                . ($res ? ' Última que apagou algo: ' . (int) ($res['webhook_apagados'] ?? 0) . ' aviso(s) do webhook, '
                    . (int) ($res['notificacoes_apagadas'] ?? 0) . ' notificação(ões), ' . (int) ($res['logs_apagados'] ?? 0) . ' log(s).' : ''),
            'detalheEm' => $res['em'] ?? null,
            'acao' => null,
        ];

        $bk = self::json('backup_resultado');
        $bkEm = self::cfg('backup_ultima_execucao');
        $bkOk = self::cfg('backup_ultimo_ok_em');
        $idadeOk = self::idade($bkOk);
        $atrasado = $idadeOk === null || $idadeOk > self::BACKUP_MAX_HORAS * 3600;
        $falhou = $bk !== null && empty($bk['ok']);
        $detalhe = 'Banco e arquivos (mídia e propostas) às 3h, guardados por ' . Backup::DIAS_MANTER . ' dias em app/storage/backups.';
        if ($bk && !empty($bk['banco'])) {
            $detalhe .= ' Último banco: ' . self::bytes((int) $bk['banco']['bytes']) . ' (' . (int) $bk['banco']['tabelas'] . ' tabelas).';
        }
        if ($bk && !empty($bk['arquivos'])) {
            $detalhe .= ' Últimos arquivos: ' . self::bytes((int) $bk['arquivos']['bytes']) . ' (' . (int) $bk['arquivos']['quantidade'] . ' arquivos).';
        }
        $r[] = [
            'nome' => 'Backup diário (3h, pelo run.php)',
            'em' => $bkEm,
            'estado' => $bkEm === null ? 'erro' : ($falhou || $atrasado ? 'erro' : 'ok'),
            'rotulo' => $bkEm === null ? 'nunca rodou' : ($falhou ? 'falhou' : ($atrasado ? 'atrasado' : 'em dia')),
            'detalhe' => $detalhe . ($bkOk ? ' Último backup completo: ' . data_br($bkOk) . '.' : ''),
            'acao' => $bkEm === null || $falhou || $atrasado
                ? ($falhou ? (string) ($bk['erro'] ?? 'Veja o log do servidor.') . ' ' : '')
                    . 'O backup roda às 3h (horário de Brasília) dentro do cron do run.php: confira se o cron principal está em dia e o log do servidor. Para rodar na hora: /usr/bin/php .../app/cron/backup.php (alerta com mais de ' . self::BACKUP_MAX_HORAS . ' h sem backup completo).'
                : null,
        ];

        // Anúncios Meta (roda dentro do run.php, com trava própria)
        $metaCron = Db::linha("SELECT tipo, ok, iniciado_em FROM meta_sync_execucoes WHERE origem = 'cron' ORDER BY id DESC LIMIT 1");
        $estrutura = self::cfg('meta_ads_estrutura_ok_em');
        $insightsAte = self::cfg('meta_ads_insights_ok_ate');
        $pausaMeta = MetaAdsConfig::pausadoAte();
        $metaConfig = MetaAdsConfig::configurado();
        $estadoMeta = !$metaConfig ? 'neutro' : (MetaAdsConfig::alerta() ? 'erro' : (($metaCron && !(int) $metaCron['ok']) || $pausaMeta ? 'alerta' : 'ok'));
        $r[] = [
            'nome' => 'Anúncios Meta (sincronização)',
            'em' => $metaCron['iniciado_em'] ?? null,
            'emRotulo' => 'Última execução automática',
            'estado' => $estadoMeta,
            'rotulo' => !$metaConfig ? 'não configurado' : ($estadoMeta === 'erro' ? 'token com problema' : ($pausaMeta ? 'pausado pela Meta' : ($estadoMeta === 'alerta' ? 'última falhou' : 'em dia'))),
            'detalhe' => 'Estrutura a cada 6 h, insights às 6h.'
                . ($estrutura ? ' Última estrutura ok: ' . data_br($estrutura) . '.' : ' Estrutura ainda não lida.')
                . ($insightsAte ? ' Insights lidos até ' . self::dataDia($insightsAte) . '.' : ''),
            'acao' => !$metaConfig ? 'Token não preenchido em app/config.php (meta_ads.token).'
                : ($pausaMeta ? 'Pausado por limite de uso até ' . data_br($pausaMeta) . '.' : ($estadoMeta !== 'ok' ? 'Veja Configurações > Anúncios Meta.' : null)),
            'link' => '/configuracoes?aba=meta',
        ];

        // API de Conversões (roda dentro do run.php, com trava própria): grava o horário de cada execução e o do último envio aceito.
        $ultimoEnvio = self::cfg('conversoes_ultimo_envio');
        $ultimaExecCv = self::cfg('conversoes_ultima_execucao');
        $erroConfigCv = Conversoes::erroConfig();
        $pausaCv = Conversoes::pausadoAte();
        $alertaCv = Conversoes::alerta();
        $estadoCv = $erroConfigCv !== null ? 'neutro' : ($alertaCv ? 'erro' : ($pausaCv ? 'alerta' : 'ok'));
        $r[] = [
            'nome' => 'Conversões (envio de eventos à Meta)',
            'em' => $ultimoEnvio,
            'emRotulo' => 'Último envio aceito pela Meta',
            'estado' => $estadoCv,
            'rotulo' => $erroConfigCv !== null ? 'não configurado' : ($alertaCv ? 'com aviso' : ($pausaCv ? 'pausado pela Meta' : 'em dia')),
            'detalhe' => 'Roda junto com o cron principal; o horário mostrado é o do último lote aceito (só muda quando há evento para enviar).'
                . ($ultimaExecCv ? ' Última execução: ' . data_br($ultimaExecCv) . '.' : ' Ainda não rodou.'),
            'acao' => $erroConfigCv ?? ($alertaCv ? 'Veja Configurações > Conversões.' : ($pausaCv ? 'Pausado por limite de uso até ' . data_br($pausaCv) . '.' : null)),
            'link' => '/configuracoes?aba=conversoes',
        ];
        return $r;
    }

    // ------------------------------------------------------------------ webhook e conversões

    private static function webhook(): array
    {
        $l = Db::linha("SELECT MAX(criado_em) AS ultimo,
                               SUM(processado = 0) AS pendentes,
                               SUM(processado = 2) AS erros
                        FROM webhook_log WHERE origem = 'whatsapp'");
        $ultimo = $l['ultimo'] ?? null;
        $pend = (int) ($l['pendentes'] ?? 0);
        $erros = (int) ($l['erros'] ?? 0);
        $configurado = WhatsappConfig::token() !== '' && WhatsappConfig::phoneNumberId() !== '';
        $estado = !$configurado ? 'neutro' : ($erros > 0 ? 'alerta' : 'ok');
        return [
            'nome' => 'Webhook do WhatsApp',
            'ultimo' => $ultimo,
            'pendentes' => $pend,
            'erros' => $erros,
            'configurado' => $configurado,
            'estado' => $estado,
            'rotulo' => !$configurado ? 'não configurado' : ($erros > 0 ? $erros . ' aviso(s) com erro' : 'sem erros'),
        ];
    }

    private static function conversoes(): array
    {
        $falhou = (int) Db::valor("SELECT COUNT(*) FROM eventos_conversao WHERE status = 'falhou'");
        $pendentes = (int) Db::valor("SELECT COUNT(*) FROM eventos_conversao WHERE status IN ('pendente', 'enviando')");
        return [
            'nome' => 'Eventos de conversão',
            'falhou' => $falhou,
            'pendentes' => $pendentes,
            'estado' => $falhou > 0 ? 'alerta' : 'ok',
            'rotulo' => $falhou > 0 ? $falhou . ' com falha' : 'nenhuma falha',
        ];
    }

    // ------------------------------------------------------------------ tokens (nunca o valor)

    private static function tokens(): array
    {
        $t = [];
        // WhatsApp: o sistema sabe se o token está preenchido e o resultado do último "Testar conexão".
        $st = self::json('whatsapp_status_ultimo');
        $tem = WhatsappConfig::token() !== '';
        $t[] = [
            'nome' => 'Token do WhatsApp',
            'preenchido' => $tem,
            'estado' => !$tem ? 'alerta' : ($st === null ? 'neutro' : (!empty($st['ok']) ? 'ok' : 'erro')),
            'rotulo' => !$tem ? 'não preenchido' : ($st === null ? 'não verificado' : (!empty($st['ok']) ? 'último teste ok' : 'último teste com erro')),
            'testadoEm' => $st['em'] ?? null,
            'testar' => 'Configurações > WhatsApp > Testar conexão',
            'link' => '/configuracoes?aba=whatsapp',
        ];
        // Anúncios Meta: "Testar token" grava o resultado; o aviso de token/permissão vem da última chamada recusada.
        $st = self::json('meta_ads_status_token');
        $alerta = MetaAdsConfig::alerta();
        $tem = MetaAdsConfig::configurado();
        $estado = !$tem ? 'neutro' : ($alerta ? 'erro' : ($st === null ? 'neutro' : (!empty($st['ok']) ? 'ok' : 'erro')));
        $t[] = [
            'nome' => 'Token dos Anúncios Meta',
            'preenchido' => $tem,
            'estado' => $estado,
            'rotulo' => !$tem ? 'não preenchido' : ($alerta ? (($alerta['tipo'] ?? '') === 'permissao' ? 'sem permissão' : 'recusado pela Meta')
                : ($st === null ? 'não verificado' : (!empty($st['ok']) ? 'último teste ok' : 'último teste com erro'))),
            'testadoEm' => $alerta['em'] ?? ($st['em'] ?? null),
            'testar' => 'Configurações > Anúncios Meta > Testar token',
            'link' => '/configuracoes?aba=meta',
        ];
        // Conversões: não há botão de teste; o sistema sabe do último envio aceito e do aviso de token/permissão.
        $alerta = Conversoes::alerta();
        $tem = Conversoes::token() !== '';
        $ultimo = self::cfg('conversoes_ultimo_envio');
        $tokenRuim = $alerta && in_array($alerta['tipo'] ?? '', ['token', 'permissao'], true);
        $t[] = [
            'nome' => 'Token das Conversões',
            'preenchido' => $tem,
            'estado' => !$tem ? 'neutro' : ($tokenRuim ? 'erro' : ($ultimo ? 'ok' : 'neutro')),
            'rotulo' => !$tem ? 'não preenchido' : ($tokenRuim ? (($alerta['tipo'] ?? '') === 'permissao' ? 'sem permissão' : 'recusado pela Meta')
                : ($ultimo ? 'último envio aceito' : 'não verificado')),
            'testadoEm' => $tokenRuim ? ($alerta['em'] ?? null) : $ultimo,
            'testar' => 'não há botão de teste: o primeiro evento enviado pelo cron confirma (Conversões > lista de eventos)',
            'link' => '/conversoes',
        ];
        return $t;
    }

    // ------------------------------------------------------------------ espaço

    private static function espaco(): array
    {
        $banco = Db::linha('SELECT COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) AS bytes, COUNT(*) AS tabelas
                            FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
        $maiores = Db::todas('SELECT TABLE_NAME AS tabela, DATA_LENGTH + INDEX_LENGTH AS bytes FROM information_schema.TABLES
                              WHERE TABLE_SCHEMA = DATABASE() ORDER BY bytes DESC LIMIT 5');
        $pastas = [];
        foreach ([
            'midia' => 'Mídia do WhatsApp (app/storage/midia)',
            'propostas' => 'PDFs das propostas (app/storage/propostas)',
            'backups' => 'Backups (app/storage/backups)',
            'logs' => 'Logs (app/storage/logs)',
        ] as $pasta => $rotulo) {
            $pastas[] = ['rotulo' => $rotulo] + Backup::tamanhoPasta(STORAGE_DIR . '/' . $pasta);
        }
        return [
            'banco' => (int) ($banco['bytes'] ?? 0),
            'tabelas' => (int) ($banco['tabelas'] ?? 0),
            'maiores' => $maiores,
            'pastas' => $pastas,
            'backups' => Backup::lista(),
        ];
    }

    /** 1536 -> "1,5 KB" (base 1024, formato brasileiro). */
    public static function bytes(int|float $b): string
    {
        $u = ['bytes', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($b >= 1024 && $i < count($u) - 1) {
            $b /= 1024;
            $i++;
        }
        return $i === 0 ? (int) $b . ' bytes' : number_format($b, $b < 10 ? 1 : 0, ',', '.') . ' ' . $u[$i];
    }

    /** "2026-12-08" -> "08/12/2026" (datas sem hora, como o último dia de insights). */
    public static function dataDia(string $d): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) ? "$m[3]/$m[2]/$m[1]" : $d;
    }
}
