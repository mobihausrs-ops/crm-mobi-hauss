<?php
// Oportunidades: criação pelo modal rápido, ficha (painel lateral), mudança de etapa, ambientes, propostas e anotações.
declare(strict_types=1);

final class OportunidadesController
{
    /** POST (modal rápido). Responde JSON. */
    public static function criar(): void
    {
        $dados = [];
        foreach (['nome' => 150, 'whatsapp' => 30, 'funil_id' => 10, 'linha_principal_id' => 10, 'origem_id' => 10, 'tipo_produto_id' => 10,
                  'cidade' => 100, 'situacao_imovel_id' => 10, 'prazo_previsto' => 10, 'faixa_orcamento_id' => 10, 'observacao' => 5000] as $c => $max) {
            $dados[$c] = post_texto($c, $max);
        }
        try {
            $r = OportunidadeService::criar($dados, (int) Auth::id());
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), '/kanban');
        }
        if (isset($r['existe'])) {
            // O ID só volta quando quem pediu pode abrir a ficha (o vendedor não recebe o ID de oportunidade de outro vendedor)
            if (OportunidadeRepository::buscar((int) $r['existe']) === null) {
                Retorno::erro('Este WhatsApp já tem uma oportunidade em andamento com outro vendedor. Fale com o gestor.', '/kanban', 409);
            }
            Retorno::erro('Este WhatsApp já tem uma oportunidade em andamento. Abra a ficha existente em vez de criar outra.', '/kanban', 409, ['oportunidade_id' => $r['existe']]);
        }
        Retorno::ok('Oportunidade criada.', '/kanban?funil=' . (int) $dados['funil_id'], ['oportunidade_id' => $r['id']]);
    }

    /** Ficha: HTML parcial (painel lateral) ou página inteira. */
    public static function ficha(int $id): void
    {
        $op = self::oportunidade($id);
        $dados = self::dadosFicha($op);
        if (($_GET['parcial'] ?? '') === '1') {
            Resposta::cabecalhosSeguranca();
            header('Content-Type: text/html; charset=utf-8');
            echo View::capturar('oportunidades/ficha', $dados);
            return;
        }
        View::render('oportunidades/pagina', $dados + ['titulo' => 'Oportunidade · ' . $dados['contato']['nome'], 'menuAtivo' => 'kanban']);
    }

    public static function salvarDados(int $id): void
    {
        self::oportunidade($id);
        try {
            OportunidadeService::salvarDados($id, array_filter($_POST, 'is_scalar'));
            if (array_key_exists('cliente_recorrente', $_POST) || isset($_POST['_marcadores'])) {
                $op = OportunidadeRepository::buscar($id);
                ContatoRepository::atualizar((int) $op['contato_id'], ['cliente_recorrente' => post_bool('cliente_recorrente')]);
            }
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), "/oportunidades/$id");
        }
        Retorno::ok('Dados salvos.', "/oportunidades/$id");
    }

    /** Lote 1 (1.4): checklist de qualificação da ficha (itens[] marcados). */
    public static function salvarQualificacao(int $id): void
    {
        self::oportunidade($id);
        if (AtualizacaoBanco::pendente()) {
            Retorno::erro('O banco está sendo atualizado para a nova versão. Tente de novo em alguns minutos.', "/oportunidades/$id", 503);
        }
        $marcados = isset($_POST['itens']) && is_array($_POST['itens']) ? array_filter($_POST['itens'], 'is_string') : [];
        try {
            $qualificou = Qualificacao::salvar($id, array_slice($marcados, 0, Qualificacao::MAX_ITENS));
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), "/oportunidades/$id");
        }
        Retorno::ok($qualificou ? 'Checklist completo: lead marcado como qualificado.' : 'Checklist salvo.', "/oportunidades/$id");
    }

    /** POST JSON { etapa_id, extras... } (Kanban e ficha). */
    public static function mover(int $id): void
    {
        $j = Requisicao::json();
        self::oportunidade($id);
        try {
            $extras = is_array($j['extras'] ?? null) ? array_filter($j['extras'], 'is_scalar') : [];
            $etapaId = is_scalar($j['etapa_id'] ?? null) ? (int) $j['etapa_id'] : 0;
            // Etapa 9 (ajuste): desfazer a venda com o pedido Em produção ou Pronto exige confirmado = 1 (o servidor confere)
            $confirmado = in_array($j['confirmado'] ?? null, [1, '1', true], true);
            if (in_array($j['verificar'] ?? null, [1, '1', true], true)) {
                // Ressalva 22 da Etapa 9: só confere as regras de passagem antes da janela de dados; nada é gravado
                OportunidadeService::conferirTransicao($id, $etapaId, (int) Auth::id());
                Resposta::json(['ok' => true, 'verificado' => true]);
            }
            CicloLongo::validarMover($etapaId, $extras); // Lote 2 (2.3): "Adiou" exige a data de retorno
            OportunidadeService::moverEtapa($id, $etapaId, $extras, (int) Auth::id(), $confirmado);
            CicloLongo::aposMover($id, $etapaId, $extras, (int) Auth::id());
        } catch (ErroValidacao $e) {
            if ($e->exige === ['confirmado']) {
                Resposta::json(['ok' => false, 'erro' => $e->getMessage(), 'confirmar' => true], 409);
            }
            // Correção da venda fechada: de ganho só para cancelado (nada foi gravado)
            if ($e->exige === ['venda_fechada']) {
                Resposta::json(['ok' => false, 'erro' => $e->getMessage(), 'venda_fechada' => true], 409);
            }
            // Ressalva 27: de cancelado para o funil (aberta, perdido, não qualificado) só o gestor (nada foi gravado)
            if ($e->exige === ['cancelado_so_gestor']) {
                Resposta::json(['ok' => false, 'erro' => $e->getMessage(), 'cancelado_so_gestor' => true], 409);
            }
            // Lote 1 (1.4): etapa que marca qualificado exige o checklist de qualificação (nada foi gravado)
            if ($e->exige === ['qualificacao']) {
                Resposta::json(['ok' => false, 'erro' => $e->getMessage(), 'qualificacao' => true], 409);
            }
            Resposta::json(['ok' => false, 'erro' => $e->getMessage(), 'exige' => $e->exige], 422);
        }
        Resposta::json(['ok' => true, 'cartao' => KanbanController::cartaoJson(OportunidadeRepository::cartao($id))]);
    }

    /**
     * POST JSON { etapa_id, extras, confirmado: 1 } (só gestor; CSRF pelo Roteador): "Reabrir venda" da ficha.
     * Leva a oportunidade da etapa ganho para a etapa aberta escolhida, cancelando o pedido e os compromissos futuros
     * (OportunidadeService::reabrirVenda). Sem confirmado → 422 e nada muda; vendedor → 403.
     */
    public static function reabrirVenda(int $id): void
    {
        Acesso::exigirGestor();
        $j = Requisicao::json();
        self::oportunidade($id);
        try {
            if (!in_array($j['confirmado'] ?? null, [1, '1', true], true)) {
                throw new ErroValidacao('Confirme a reabertura da venda.', ['confirmado']);
            }
            $extras = is_array($j['extras'] ?? null) ? array_filter($j['extras'], 'is_scalar') : [];
            $etapaId = is_scalar($j['etapa_id'] ?? null) ? (int) $j['etapa_id'] : 0;
            $nova = OportunidadeService::reabrirVenda($id, $etapaId, $extras, (int) Auth::id());
        } catch (ErroValidacao $e) {
            Resposta::json(['ok' => false, 'erro' => $e->getMessage(), 'exige' => $e->exige], 422);
        }
        $c = $nova['reabertura'] ?? null;
        $msg = 'Venda reaberta: a oportunidade voltou para "' . $nova['etapa_nome'] . '".';
        $msg .= $c === null
            ? ' Não havia pedido ativo.'
            : ' Pedido cancelado e ' . PainelFormato::plural((int) $c['compromissos'], 'compromisso futuro cancelado', 'compromissos futuros cancelados') . '.';
        Resposta::json(['ok' => true, 'msg' => $msg, 'cartao' => KanbanController::cartaoJson(OportunidadeRepository::cartao($id))]);
    }

    public static function salvarAmbiente(int $id): void
    {
        self::oportunidade($id);
        $ambId = post_int('ambiente_id');
        $linha = OportunidadeService::idDaLista(post_texto('linha_id', 10), 'linha');
        $desc = post_texto('descricao', 255);
        $valorTxt = post_texto('valor', 20);
        $valor = OportunidadeService::valor($valorTxt);
        if ($valorTxt !== '' && $valor === null) {
            Retorno::erro('Valor do ambiente inválido.', "/oportunidades/$id");
        }
        if (!$linha && $desc === '') {
            Retorno::erro('Escolha a linha ou descreva o ambiente.', "/oportunidades/$id");
        }
        if ($ambId) {
            if (!AmbienteRepository::buscar($ambId, $id)) {
                Retorno::erro('Ambiente não encontrado.', "/oportunidades/$id", 404);
            }
            AmbienteRepository::atualizar($ambId, $linha, $desc !== '' ? $desc : null, $valor);
        } else {
            AmbienteRepository::criar($id, $linha, $desc !== '' ? $desc : null, $valor);
        }
        OportunidadeService::recalcularVenda($id);
        Auditoria::registrar('ambiente_salvo', 'oportunidades', $id);
        Retorno::ok('Ambiente salvo.', "/oportunidades/$id");
    }

    public static function apagarAmbiente(int $id): void
    {
        self::oportunidade($id);
        $ambId = (int) post_int('ambiente_id');
        if (!AmbienteRepository::buscar($ambId, $id)) {
            Retorno::erro('Ambiente não encontrado.', "/oportunidades/$id", 404);
        }
        AmbienteRepository::apagar($ambId);
        OportunidadeService::recalcularVenda($id);
        Auditoria::registrar('ambiente_apagado', 'oportunidades', $id);
        Retorno::ok('Ambiente removido.', "/oportunidades/$id");
    }

    public static function salvarProposta(int $id): void
    {
        self::oportunidade($id);
        // Envio maior que o limite do PHP chega sem nenhum campo: avisa do tamanho em vez de "informe o valor"
        if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            Retorno::erro('Arquivo grande demais. O limite deste servidor é ' . Propostas::limiteTexto() . '.', "/oportunidades/$id", 413);
        }
        $propId = post_int('proposta_id');
        $valor = OportunidadeService::valor(post_texto('valor', 20));
        $descontoTxt = post_texto('desconto', 20);
        $desconto = OportunidadeService::valor($descontoTxt) ?? '0.00';
        if ($descontoTxt !== '' && OportunidadeService::valor($descontoTxt) === null) {
            Retorno::erro('Desconto inválido.', "/oportunidades/$id");
        }
        $validade = post_texto('valida_ate', 10);
        $status = post_texto('status', 20);
        if ($valor === null || (float) $valor <= 0) {
            Retorno::erro('Informe o valor da proposta.', "/oportunidades/$id");
        }
        if ((float) $desconto > (float) $valor) {
            Retorno::erro('O desconto não pode ser maior que o valor.', "/oportunidades/$id");
        }
        if ($validade !== '' && !Periodo::dataValida($validade)) {
            Retorno::erro('Data de validade inválida.', "/oportunidades/$id");
        }
        if (!in_array($status, ['rascunho', 'enviada', 'aceita', 'recusada'], true)) {
            Retorno::erro('Situação da proposta inválida.', "/oportunidades/$id");
        }
        $atual = null;
        if ($propId) {
            $atual = PropostaRepository::buscar($propId, $id);
            if (!$atual) {
                Retorno::erro('Proposta não encontrada.', "/oportunidades/$id", 404);
            }
        }
        try {
            $arquivo = Propostas::salvarArquivo($_FILES['arquivo'] ?? null);
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), "/oportunidades/$id");
        }
        $d = [
            'valor' => $valor, 'desconto' => $desconto,
            'valor_final' => number_format((float) $valor - (float) $desconto, 2, '.', ''),
            'valida_ate' => $validade !== '' ? $validade : null, 'status' => $status,
            'observacao' => post_texto('observacao', 2000) ?: null,
        ];
        if ($arquivo) {
            $d['arquivo'] = $arquivo;
        }
        try {
            // Transação com a oportunidade travada: duas versões nunca ganham o mesmo número
            $versao = Db::transacao(static function () use ($id, $propId, $atual, $d, $status): int {
                Db::valor('SELECT id FROM oportunidades WHERE id = ? FOR UPDATE', [$id]);
                if ($propId) {
                    if ($status !== 'rascunho' && $atual['enviada_em'] === null) {
                        $d['enviada_em'] = agora_utc();
                    }
                    PropostaRepository::atualizar($propId, $d);
                    $versao = (int) $atual['versao'];
                } else {
                    $versao = PropostaRepository::proximaVersao($id);
                    $d += ['oportunidade_id' => $id, 'versao' => $versao, 'enviada_em' => $status !== 'rascunho' ? agora_utc() : null];
                    PropostaRepository::criar($d);
                }
                if ($status === 'enviada') {
                    PropostaRepository::substituirAnteriores($id, $versao);
                }
                OportunidadeService::sincronizarOrcamento($id);
                return $versao;
            });
        } catch (Throwable $e) {
            if ($arquivo) {
                Propostas::apagarArquivo($arquivo); // não deixa PDF órfão
            }
            throw $e;
        }
        Eventos::aoSalvarProposta($id);
        Auditoria::registrar('proposta_salva', 'oportunidades', $id, ['versao' => $versao, 'status' => $status]);
        Retorno::ok("Proposta v$versao salva.", "/oportunidades/$id");
    }

    /** Download autenticado do PDF da proposta. */
    public static function arquivoProposta(int $id, int $propId): void
    {
        self::oportunidade($id);
        $p = PropostaRepository::buscar($propId, $id);
        $caminho = $p && $p['arquivo'] ? Propostas::caminhoArquivo((string) $p['arquivo']) : null;
        if (!$caminho || !is_file($caminho)) {
            View::erro(404, 'Arquivo não encontrado', 'Esta proposta não tem PDF.');
            return;
        }
        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($caminho));
        header('Content-Disposition: inline; filename="proposta-' . $id . '-v' . (int) $p['versao'] . '.pdf"');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox; default-src 'none'");
        header('Cache-Control: private, no-store');
        readfile($caminho);
    }

    public static function anotar(int $id): void
    {
        self::oportunidade($id);
        $texto = post_texto('texto', 5000);
        $tipo = OportunidadeService::idDaLista(post_texto('tipo_id', 10), 'tipo_anotacao', true);
        $followup = post_texto('proximo_followup', 16);
        if ($texto === '') {
            Retorno::erro('Escreva a anotação.', "/oportunidades/$id");
        }
        $followupUtc = null;
        if ($followup !== '') {
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $followup, fuso_exibicao());
            if (!$dt || $dt->format('Y-m-d\TH:i') !== $followup) { // recusa 31/02, 25:61 etc.
                Retorno::erro('Data do próximo follow-up inválida.', "/oportunidades/$id");
            }
            $followupUtc = $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
        $anotacaoId = AnotacaoRepository::criar($id, Auth::id(), $tipo, $texto, $followupUtc);
        $msg = 'Anotação registrada.';
        if ($followupUtc !== null && Automacoes::tarefaDoFollowup($anotacaoId)) {
            $msg = 'Anotação registrada e follow-up agendado para ' . data_br($followupUtc) . '.';
        }
        Retorno::ok($msg, "/oportunidades/$id");
    }

    // ---------------- Apoio ----------------

    private static function oportunidade(int $id): array
    {
        $op = OportunidadeRepository::buscar($id);
        if (!$op) {
            if (Retorno::ajax()) {
                Resposta::json(['ok' => false, 'erro' => 'Oportunidade não encontrada.'], 404);
            }
            View::erro(404, 'Oportunidade não encontrada', 'Ela não existe, foi excluída ou não é sua.');
            exit;
        }
        return $op;
    }

    /**
     * POST (só gestor): corrige a atribuição de anúncio quando a captura automática errou ou não pegou.
     * Aceita o ID do anúncio (preenche conjunto e campanha pelo cadastro de anúncios, quando existe) ou só a campanha.
     * Campos vazios limpam a atribuição.
     */
    public static function corrigirAtribuicao(int $id): void
    {
        Acesso::exigirGestor();
        $op = self::oportunidade($id);
        // Etapa 5: a tela Campanhas (Leads sem origem) usa esta mesma ação e volta para ela
        $volta = post_texto('voltar', 300) !== '' ? CampanhasController::voltar("/oportunidades/$id") : "/oportunidades/$id";
        $anuncio = post_texto('anuncio_id', 32);
        $campanha = post_texto('campanha_id', 32);
        foreach ([$anuncio, $campanha] as $v) {
            if ($v !== '' && !preg_match('/^\d{1,32}$/', $v)) {
                Retorno::erro('Informe o ID do anúncio ou da campanha só com números.', $volta);
            }
        }
        if ($anuncio === '' && $campanha === '' && post_texto('voltar', 300) !== '') {
            Retorno::erro('Escolha a campanha ou informe o ID do anúncio.', $volta);
        }
        $conjunto = null;
        if ($anuncio !== '') {
            // Etapa 5: anúncio fora do cadastro → busca na Meta na hora (GET /{ad_id}, timeout de 10 s, sem nova tentativa);
            // sem token, com aviso ou pausado, segue como na Etapa 4. Limite ou token recusado: registra pausa/aviso.
            if (!Db::valor('SELECT 1 FROM meta_anuncios WHERE id = ?', [$anuncio]) && MetaAdsConfig::configurado() && MetaAdsConfig::pausadoAte() === null && MetaAdsConfig::alerta() === null) {
                MetaGraph::definirPrazo(MetaSync::PRAZO_ATRIBUICAO);
                try {
                    MetaSync::garantir('anuncio', $anuncio, MetaSync::OP_CURTA);
                } catch (MetaGraphErro $e) {
                    Log::aviso('Atribuição manual: anúncio não lido na Meta', ['tipo' => $e->tipo, 'codigo' => $e->codigoMeta]);
                    if ($e->deAcesso() || $e->tipo === 'limite') {
                        MetaSync::tratarErro($e);
                    }
                } finally {
                    MetaGraph::semPrazo();
                }
            }
            // Anúncio conhecido: campanha e conjunto vêm sempre dele (nunca campanha de um e conjunto de outro)
            $a = MetaSync::anuncioInfo($anuncio);
            if ($a && $a['campanha_id'] !== null) {
                if ($campanha !== '' && $campanha !== $a['campanha_id']) {
                    $nome = (string) (Db::valor('SELECT nome FROM meta_campanhas WHERE id = ?', [$a['campanha_id']]) ?? $a['campanha_id']);
                    Retorno::erro('O anúncio pertence à campanha "' . $nome . '". Escolha a campanha ou informe o anúncio, não os dois.', $volta, 422, ['campo' => 'campanha_id']);
                }
                $campanha = $a['campanha_id'];
                $conjunto = $a['conjunto_id'];
            } elseif ($a) {
                $conjunto = $a['conjunto_id'];
            }
        }
        $origemId = post_int('origem_id');
        if ($origemId !== null && !Db::valor("SELECT 1 FROM listas WHERE id = ? AND tipo = 'origem'", [$origemId])) {
            Retorno::erro('Origem inválida.', $volta);
        }
        $tipo = ($anuncio !== '' || $campanha !== '') ? 'manual' : 'nenhuma';
        Db::q('UPDATE oportunidades SET anuncio_id = ?, conjunto_id = ?, campanha_id = ?, atribuicao_tipo = ?, origem_id = COALESCE(?, origem_id) WHERE id = ?',
            [$anuncio !== '' ? $anuncio : null, $conjunto, $campanha !== '' ? $campanha : null, $tipo, $origemId, $id]);
        Auditoria::registrar('atribuicao_corrigida', 'oportunidades', $id, [
            'antes' => ['anuncio' => $op['anuncio_id'], 'campanha' => $op['campanha_id'], 'tipo' => $op['atribuicao_tipo'], 'origem' => $op['origem_id']],
            'depois' => ['anuncio' => $anuncio ?: null, 'campanha' => $campanha ?: null, 'tipo' => $tipo, 'origem' => $origemId ?? $op['origem_id']],
        ]);
        Retorno::ok('Atribuição corrigida.', $volta);
    }

    /**
     * POST (só gestor), Etapa 9: troca o responsável (vendedor) do lead. As tarefas pendentes do vendedor anterior passam para o novo
     * (as do gestor, de outros usuários e sem responsável ficam);
     * concluídas, anotações, histórico e conversas ficam como estão e o novo responsável passa a ver tudo.
     */
    public static function trocarVendedor(int $id): void
    {
        Acesso::exigirGestor();
        self::oportunidade($id);
        $novo = post_int('vendedor_id');
        try {
            if ($novo === null) {
                throw new ErroValidacao('Escolha o novo responsável.', ['vendedor_id']);
            }
            $r = OportunidadeService::trocarVendedor($id, $novo, (int) Auth::id());
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), "/oportunidades/$id", 422, ['exige' => $e->exige]);
        }
        $nome = (string) Db::valor('SELECT nome FROM usuarios WHERE id = ?', [$r['para']]);
        $msg = 'Responsável trocado para ' . $nome . '. ' . PainelFormato::plural($r['tarefas'], 'tarefa pendente do responsável anterior passou', 'tarefas pendentes do responsável anterior passaram') . ' para o novo';
        if ($r['compromissos']) {
            $msg .= ', e ' . PainelFormato::plural($r['compromissos'], 'compromisso agendado', 'compromissos agendados');
        }
        Retorno::ok($msg . '.', "/oportunidades/$id", $r);
    }

    public static function dadosFicha(array $op): array
    {
        $id = (int) $op['id'];
        $origemAnuncio = null;
        if ($op['anuncio_id'] || $op['campanha_id']) {
            $origemAnuncio = [
                'campanha' => $op['campanha_id'] ? Db::valor('SELECT nome FROM meta_campanhas WHERE id = ?', [$op['campanha_id']]) : null,
                'conjunto' => $op['conjunto_id'] ? Db::valor('SELECT nome FROM meta_conjuntos WHERE id = ?', [$op['conjunto_id']]) : null,
                'anuncio' => $op['anuncio_id'] ? Db::valor('SELECT nome FROM meta_anuncios WHERE id = ?', [$op['anuncio_id']]) : null,
            ];
        }
        // Conversa do WhatsApp desta oportunidade (Etapa 4): últimas mensagens para a aba "Conversa"
        $conversa = ConversaRepository::daOportunidade($id);
        // Oportunidade antiga (ex.: perdida) cuja conversa hoje está ligada a outra oportunidade do contato:
        // link "Ver conversa do contato", só se o usuário enxerga essa conversa (escopo)
        $conversaContato = null;
        if (!$conversa && ($cid = ConversaRepository::idDoContato((int) $op['contato_id'])) && ConversaRepository::buscar($cid)) {
            $conversaContato = $cid;
        }
        $ultimas = [];
        if ($conversa) {
            [$linhas] = ConversaRepository::mensagens((int) $conversa['id'], 8);
            $ultimas = array_map([ConversaRepository::class, 'mensagemJson'], $linhas);
        }
        $listas = [];
        foreach (['linha', 'origem', 'tipo_produto', 'situacao_imovel', 'faixa_orcamento', 'tipo_anotacao'] as $t) {
            $listas[$t] = ListaRepository::doTipo($t);
        }
        return [
            'op' => $op,
            'contato' => ContatoRepository::buscar((int) $op['contato_id']),
            'etapas' => array_values(array_filter(EtapaRepository::doFunil((int) $op['funil_id']), static fn($e) => (int) $e['ativa'] === 1 || (int) $e['id'] === (int) $op['etapa_id'])),
            'ambientes' => AmbienteRepository::daOportunidade($id),
            'propostas' => PropostaRepository::daOportunidade($id),
            'linhaDoTempo' => AnotacaoRepository::linhaDoTempo($id),
            'origemAnuncio' => $origemAnuncio,
            'listas' => $listas,
            'conversa' => $conversa,
            'conversaContato' => $conversaContato,
            'ultimasMsgs' => $ultimas,
            // Etapa 9: responsável, agenda e pedido
            'vendedorNome' => $op['vendedor_id'] !== null ? (string) Db::valor('SELECT nome FROM usuarios WHERE id = ?', [(int) $op['vendedor_id']]) : null,
            'usuariosAtivos' => Acesso::ehGestor() ? Db::todas("SELECT id, nome, perfil FROM usuarios WHERE ativo = 1 AND perfil IN ('gestor','vendedor','comercial') ORDER BY nome") : [],
            'compromissosOp' => CompromissoRepository::daOportunidade($id),
            'pedidoOp' => PedidoRepository::daOportunidade($id),
            // Correção da venda fechada: dados do modal "Reabrir venda" (só gestor, só em etapa ganho)
            'reabrir' => Acesso::ehGestor() && $op['etapa_tipo'] === 'ganho' ? PosVenda::resumoReabertura($id) + [
                'etapas' => array_values(array_map(
                    static fn($e) => ['id' => (int) $e['id'], 'nome' => $e['nome'], 'orc' => (int) $e['exige_valor_orcamento'], 'mot' => (int) $e['exige_motivo']],
                    array_filter(EtapaRepository::doFunil((int) $op['funil_id']), static fn($e) => (int) $e['ativa'] === 1 && $e['tipo'] === 'aberta')
                )),
            ] : null,
        ];
    }
}
