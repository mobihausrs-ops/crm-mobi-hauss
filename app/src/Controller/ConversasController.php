<?php
// Caixa de entrada do WhatsApp: lista, conversa, envio (texto, anexo, modelo), mídia e polling leve.
// Escopo: Acesso::escopoConversas em toda consulta (vendedor só as dele). Todo POST passa pelo CSRF do Roteador.
declare(strict_types=1);

final class ConversasController
{
    private const MARGEM_CURSOR_S = 5;

    public static function index(): void
    {
        $aberta = ctype_digit((string) ($_GET['c'] ?? '')) ? (int) $_GET['c'] : 0;
        if ($aberta && !ConversaRepository::buscar($aberta)) {
            $aberta = 0;
        }
        $respostas = Db::todas('SELECT atalho, texto FROM respostas_rapidas WHERE ativo = 1 ORDER BY atalho LIMIT 200');
        View::render('conversas/index', [
            'titulo' => 'Conversas',
            'menuAtivo' => 'conversas',
            'aberta' => $aberta,
            // Cursor do polling fixado na hora da página: nada que chegue entre o carregamento e o 1º polling se perde
            'cursor' => gmdate('Y-m-d H:i:s', (int) strtotime((string) Db::valor('SELECT UTC_TIMESTAMP()') . ' UTC') - self::MARGEM_CURSOR_S),
            'respostas' => $respostas,
            'templatesAtivos' => WhatsappConfig::templatesAtivos(),
            'configurado' => WhatsappConfig::prontoParaEnviar(),
            'scriptsExtras' => ['js/conversas.js'],
            'pollingProprio' => true,
            'classeBody' => 'pagina-conversas',
            'motivos' => [
                'motivo_perda' => ListaRepository::doTipo('motivo_perda', true),
                'motivo_nao_qualificado' => ListaRepository::doTipo('motivo_nao_qualificado', true),
                'motivo_cancelamento' => ListaRepository::doTipo('motivo_cancelamento', true),
            ],
        ]);
    }

    /** GET JSON ?filtro=&q=&offset= */
    public static function lista(): void
    {
        $filtro = is_string($_GET['filtro'] ?? null) && isset(ConversaRepository::FILTROS[$_GET['filtro']]) ? $_GET['filtro'] : 'todas';
        $q = mb_substr(is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '', 0, 100);
        $offset = ctype_digit((string) ($_GET['offset'] ?? '')) ? (int) $_GET['offset'] : 0;
        [$itens, $mais] = ConversaRepository::listar($filtro, $q, $offset);
        Resposta::json(['ok' => true, 'itens' => $itens, 'mais' => $mais]);
    }

    /** GET JSON: cabeçalho, painel da oportunidade e as últimas mensagens. Marca como lida. */
    public static function ver(int $id): void
    {
        if (!Requisicao::querJson()) {
            redirecionar('/conversas?c=' . $id);
        }
        $cv = self::conversa($id);
        ConversaRepository::marcarLida($id);
        [$msgs, $mais] = ConversaRepository::mensagens($id);
        Resposta::json([
            'ok' => true,
            'conversa' => self::cabecalho($cv),
            'mensagens' => array_map([ConversaRepository::class, 'mensagemJson'], $msgs),
            'mais_antigas' => $mais,
        ]);
    }

    /** GET JSON ?antes=ID: mensagens mais antigas que a mensagem ID. */
    public static function antigas(int $id): void
    {
        self::conversa($id);
        $antesId = ctype_digit((string) ($_GET['antes'] ?? '')) ? (int) $_GET['antes'] : 0;
        $ref = Db::linha('SELECT id, COALESCE(enviada_em, criado_em) AS quando FROM mensagens WHERE id = ? AND conversa_id = ?', [$antesId, $id]);
        if (!$ref) {
            Resposta::json(['ok' => true, 'mensagens' => [], 'mais_antigas' => false]);
        }
        [$msgs, $mais] = ConversaRepository::mensagens($id, 50, [$ref['quando'], (int) $ref['id']]);
        Resposta::json(['ok' => true, 'mensagens' => array_map([ConversaRepository::class, 'mensagemJson'], $msgs), 'mais_antigas' => $mais]);
    }

    /** POST multipart: texto e/ou arquivo, confirmar=1 depois do aviso de custo. */
    public static function enviar(int $id): void
    {
        $cv = self::conversa($id);
        $confirmou = post_bool('confirmar') === 1;
        $texto = isset($_POST['texto']) && is_string($_POST['texto']) ? mb_substr($_POST['texto'], 0, 5000) : '';
        $arquivo = $_FILES['arquivo'] ?? null;
        $temArquivo = is_array($arquivo) && ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $limitePost = self::bytes((string) ini_get('post_max_size'));
        if ($limitePost > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $limitePost) {
            Resposta::json(['ok' => false, 'erro' => 'Arquivo maior que o limite do servidor (' . ini_get('post_max_size') . ').'], 422);
        }
        try {
            $r = $temArquivo
                ? WhatsappEnvio::enviarMidia($cv, $arquivo, $texto, (int) Auth::id(), $confirmou)
                : WhatsappEnvio::enviarTexto($cv, $texto, (int) Auth::id(), $confirmou);
        } catch (ErroValidacao $e) {
            Resposta::json(['ok' => false, 'erro' => $e->getMessage()], 422);
        }
        self::responderEnvio($id, $r);
    }

    /** POST JSON {nome, idioma, valores: [], confirmar} */
    public static function enviarTemplate(int $id): void
    {
        $cv = self::conversa($id);
        $j = Requisicao::json();
        $valores = is_array($j['valores'] ?? null) ? array_values(array_map(static fn($v) => is_scalar($v) ? (string) $v : '', $j['valores'])) : [];
        try {
            $r = WhatsappEnvio::enviarTemplate($cv, is_string($j['nome'] ?? null) ? $j['nome'] : '', is_string($j['idioma'] ?? null) ? $j['idioma'] : '',
                array_slice($valores, 0, 10), (int) Auth::id(), !empty($j['confirmar']));
        } catch (ErroValidacao $e) {
            Resposta::json(['ok' => false, 'erro' => $e->getMessage()], 422);
        }
        self::responderEnvio($id, $r);
    }

    /** GET JSON: modelos aprovados (só com templates ligados). */
    public static function templates(): void
    {
        if (!WhatsappConfig::templatesAtivos()) {
            Resposta::json(['ok' => false, 'erro' => 'Modelos desligados em Configurações > WhatsApp.'], 403);
        }
        try {
            Resposta::json(['ok' => true, 'itens' => WhatsappEnvio::templates()]);
        } catch (ErroValidacao $e) {
            Resposta::json(['ok' => false, 'erro' => $e->getMessage()], 422);
        }
    }

    /**
     * Encerrar não é responder: se o cliente está esperando, o alerta "Lead sem atendimento" e o selo do Kanban
     * continuam até alguém responder (a tela pede confirmação antes).
     */
    public static function encerrar(int $id): void
    {
        $cv = self::conversa($id);
        Db::q("UPDATE conversas SET status = 'encerrada', nao_lidas = 0, atualizado_em = ? WHERE id = ?", [agora_utc(), $id]);
        Auditoria::registrar('conversa_encerrada', 'conversas', $id, ['aguardando' => $cv['aguardando_desde'] !== null]);
        $msg = $cv['aguardando_desde'] !== null
            ? 'Conversa encerrada. O alerta de lead sem resposta continua até alguém responder o cliente.'
            : 'Conversa encerrada. Ela volta sozinha se o cliente escrever.';
        Resposta::json(['ok' => true, 'msg' => $msg, 'conversa' => self::cabecalho(self::conversa($id))]);
    }

    /**
     * Regra B: "Não é lead" (gestor ou dono da conversa, que são os únicos que a enxergam pelo escopo).
     * Marcada, a conversa nunca cria oportunidade automática; a oportunidade aberta que já existir não muda.
     */
    public static function naoLead(int $id): void
    {
        $cv = self::conversa($id);
        if ($cv['nao_lead_em'] === null) {
            Db::q('UPDATE conversas SET nao_lead_em = ?, nao_lead_por = ?, atualizado_em = ? WHERE id = ?', [agora_utc(), Auth::id(), agora_utc(), $id]);
            Auditoria::registrar('conversa_nao_lead', 'conversas', $id, ['oportunidade' => $cv['oportunidade_id']]);
        }
        $msg = 'Marcado como "não é lead": novas mensagens desta conversa não criam oportunidade.'
            . ($cv['oportunidade_id'] ? ' A oportunidade que já existe continua; mova para "Não qualificado" se for o caso.' : '');
        Resposta::json(['ok' => true, 'msg' => $msg, 'conversa' => self::cabecalho(self::conversa($id))]);
    }

    /** Desfaz o "Não é lead". */
    public static function eLead(int $id): void
    {
        $cv = self::conversa($id);
        if ($cv['nao_lead_em'] !== null) {
            Db::q('UPDATE conversas SET nao_lead_em = NULL, nao_lead_por = NULL, atualizado_em = ? WHERE id = ?', [agora_utc(), $id]);
            Auditoria::registrar('conversa_nao_lead_desfeito', 'conversas', $id);
        }
        Resposta::json(['ok' => true, 'msg' => 'Marcação desfeita: a próxima mensagem do cliente volta a criar oportunidade.', 'conversa' => self::cabecalho(self::conversa($id))]);
    }

    public static function reabrir(int $id): void
    {
        self::conversa($id);
        Db::q("UPDATE conversas SET status = 'aberta', atualizado_em = ? WHERE id = ?", [agora_utc(), $id]);
        Auditoria::registrar('conversa_reaberta', 'conversas', $id);
        Resposta::json(['ok' => true, 'msg' => 'Conversa reaberta.', 'conversa' => self::cabecalho(self::conversa($id))]);
    }

    /** GET: arquivo de mídia (só de conversa no escopo do usuário). */
    public static function midia(int $id): void
    {
        [$esc, $p] = Acesso::escopoConversas('cv');
        $m = Db::linha(
            "SELECT m.id, m.midia_caminho, m.midia_mime, m.midia_nome, m.midia_status FROM mensagens m
             JOIN conversas cv ON cv.id = m.conversa_id JOIN contatos c ON c.id = cv.contato_id
             WHERE m.id = ? AND m.midia_status = 'baixada' AND c.excluido_em IS NULL AND $esc",
            array_merge([$id], $p)
        );
        if (!$m) {
            View::erro(404, 'Arquivo não encontrado', 'O arquivo não existe, foi apagado ou não é seu.');
            return;
        }
        WhatsappMidia::servir($m, ($_GET['baixar'] ?? '') === '1');
    }

    /**
     * GET /api/novidades?desde=&conversa=&alertas=1 (polling leve, cabeçalho X-Polling: 1 não renova a sessão).
     * Responde 204 quando não há nada novo. Com alertas=1 inclui os contadores do cabeçalho (um polling só por aba).
     */
    public static function novidades(): void
    {
        $agora = (string) Db::valor('SELECT UTC_TIMESTAMP()');
        // Margem de 5 s: gravação que começou antes e terminou depois da leitura não se perde (repetir é inofensivo)
        $cursor = gmdate('Y-m-d H:i:s', (int) strtotime($agora . ' UTC') - self::MARGEM_CURSOR_S);
        $desde = is_string($_GET['desde'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $_GET['desde']) ? $_GET['desde'] : null;
        $querAlertas = ($_GET['alertas'] ?? '') === '1';
        if ($desde === null) {
            Resposta::json(['ok' => true, 'cursor' => $cursor]);
        }
        $r = ['ok' => true, 'cursor' => $cursor];
        if (ConversaRepository::mudouDesde($desde)) {
            $r['lista'] = true;
        }
        $cid = ctype_digit((string) ($_GET['conversa'] ?? '')) ? (int) $_GET['conversa'] : 0;
        if ($cid) {
            $cv = ConversaRepository::buscar($cid);
            if (!$cv) {
                $r['conversa_removida'] = $cid;
            } else {
                $msgs = ConversaRepository::mensagensDesde($cid, $desde);
                if ($msgs) {
                    $r['mensagens'] = array_map([ConversaRepository::class, 'mensagemJson'], $msgs);
                    if (array_filter($msgs, static fn($m) => $m['direcao'] === 'entrada')) {
                        ConversaRepository::marcarLida($cid);
                    }
                }
                if ($msgs || $cv['atualizado_em'] >= $desde) {
                    $r['conversa'] = self::cabecalho($cv);
                }
            }
        }
        if ($querAlertas) {
            $r['alertas'] = TarefasController::dadosAlertas();
        }
        if (count($r) === 2) {
            http_response_code(204);
            header('Cache-Control: no-store');
            exit;
        }
        Resposta::json($r);
    }

    // ------------------------------------------------------------------ apoio

    private static function conversa(int $id): array
    {
        $cv = ConversaRepository::buscar($id);
        if (!$cv) {
            if (Requisicao::querJson() || Retorno::ajax() || Requisicao::metodo() === 'POST') {
                Resposta::json(['ok' => false, 'erro' => 'Conversa não encontrada.'], 404);
            }
            View::erro(404, 'Conversa não encontrada', 'Ela não existe ou não é sua.');
            exit;
        }
        return $cv;
    }

    private static function responderEnvio(int $id, array $r): never
    {
        if (!empty($r['confirmar'])) {
            Resposta::json(['ok' => false, 'confirmar' => true, 'aviso' => $r['aviso'], 'motivo' => $r['motivo']]);  // 200 de propósito: pedir confirmação não é erro (evita ruído no console)
        }
        $m = Db::linha('SELECT m.*, u.nome AS usuario_nome FROM mensagens m LEFT JOIN usuarios u ON u.id = m.usuario_id WHERE m.id = ?', [(int) $r['id']]);
        $cv = ConversaRepository::buscar($id);
        $dados = ['mensagem' => ConversaRepository::mensagemJson($m), 'conversa' => $cv ? self::cabecalho($cv) : null];
        if (!empty($r['falhou'])) {
            Resposta::json(['ok' => false, 'erro' => 'A Meta recusou: ' . $r['erro']] + $dados, 422);
        }
        Resposta::json(['ok' => true] + $dados);
    }

    /** Cabeçalho da conversa: contato, janela (contador regressivo), custo da próxima mensagem e painel da oportunidade. */
    private static function cabecalho(array $cv): array
    {
        $agora = time();
        $restante = $cv['janela_expira_em'] ? max(0, (int) strtotime($cv['janela_expira_em'] . ' UTC') - $agora) : 0;
        $custo = $restante > 0 ? WhatsappEnvio::avaliarCusto($cv) : null;
        return [
            'id' => (int) $cv['id'],
            'nome' => (string) $cv['nome'],
            'telefone' => $cv['whatsapp'] ? Telefone::formatar($cv['whatsapp']) : ($cv['wa_id'] ? '+' . $cv['wa_id'] : 'Sem número (usuário do WhatsApp)'),
            'encerrada' => $cv['status'] === 'encerrada',
            'janela_restante_s' => $restante,
            'janela_ate' => $cv['janela_expira_em'] ? data_br($cv['janela_expira_em']) : '',
            'gratuita_ate' => WhatsappEnvio::entradaGratuitaAtiva($cv) ? data_br($cv['janela_entrada_expira_em']) : '',
            'custo' => $custo,
            'templates' => WhatsappConfig::templatesAtivos(),
            'sem_resposta' => $cv['aguardando_desde'] !== null ? 'Sem resposta há ' . Tempo::decorrido($cv['aguardando_desde']) : '',
            'aguardando' => $cv['aguardando_desde'] !== null,
            'iniciada_pela_loja' => (int) ($cv['iniciada_pela_loja'] ?? 0) === 1,
            'nao_lead' => ($cv['nao_lead_em'] ?? null) !== null,
            'oportunidade' => $cv['oportunidade_id'] ? self::painel((int) $cv['oportunidade_id']) : null,
            'contato_link' => url('/contatos/' . (int) $cv['contato_id']),
        ];
    }

    /** Resumo da oportunidade (etapa, linha, valor, origem do anúncio) com as etapas para mover sem sair. */
    private static function painel(int $opId): ?array
    {
        $op = OportunidadeRepository::buscar($opId); // escopo do usuário
        if (!$op) {
            return null;
        }
        $extra = Db::linha(
            'SELECT ll.valor AS linha, lo.valor AS origem, ma.nome AS anuncio_nome FROM oportunidades o
             LEFT JOIN listas ll ON ll.id = o.linha_principal_id LEFT JOIN listas lo ON lo.id = o.origem_id
             LEFT JOIN meta_anuncios ma ON ma.id = o.anuncio_id WHERE o.id = ?',
            [$opId]
        );
        $etapas = array_values(array_filter(EtapaRepository::doFunil((int) $op['funil_id']), static fn($e) => (int) $e['ativa'] === 1 || (int) $e['id'] === (int) $op['etapa_id']));
        $venda = in_array($op['etapa_tipo'], ['ganho', 'cancelado'], true);
        $valor = $venda ? $op['valor_venda'] : $op['valor_orcamento'];
        $anuncio = '';
        if ($op['atribuicao_tipo'] === 'ctwa') {
            $anuncio = 'Anúncio ' . ($extra['anuncio_nome'] ?: ($op['anuncio_id'] ?: '(sem ID)'));
        } elseif ($op['atribuicao_tipo'] === 'frase') {
            $anuncio = 'Campanha pela frase inicial';
        } elseif ($op['atribuicao_tipo'] === 'manual') {
            $anuncio = 'Origem corrigida pelo gestor';
        }
        return [
            'id' => (int) $op['id'],
            'link' => url('/oportunidades/' . (int) $op['id']),
            'titulo' => (string) ($op['titulo'] ?? ''),
            'funil' => (string) $op['funil_nome'],
            'etapa_id' => (int) $op['etapa_id'],
            'etapa' => (string) $op['etapa_nome'],
            'linha' => (string) ($extra['linha'] ?? ''),
            'origem' => (string) ($extra['origem'] ?? ''),
            'anuncio' => $anuncio,
            'valor' => $valor !== null ? moeda($valor) : '',
            'valor_rotulo' => $venda ? 'Venda' : 'Orçamento',
            'orcamento' => (string) ($op['valor_orcamento'] ?? ''),
            'etapas' => array_map(static fn($e) => ['id' => (int) $e['id'], 'nome' => (string) $e['nome'], 'tipo' => $e['tipo'],
                'orc' => (int) $e['exige_valor_orcamento'], 'mot' => (int) $e['exige_motivo']], $etapas),
        ];
    }

    private static function bytes(string $v): int
    {
        $v = trim($v);
        $n = (int) $v;
        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1073741824,
            'm' => $n * 1048576,
            'k' => $n * 1024,
            default => $n,
        };
    }
}
