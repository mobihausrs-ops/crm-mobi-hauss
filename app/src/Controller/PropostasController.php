<?php
// Lote 2 (v1.2.0): propostas com a marca da loja (2.1), link do cliente (2.2) e aprovação de desconto (2.4).
// Todas as rotas exigem login (index.php) e passam pelo escopo do lead (OportunidadeRepository::buscar: o vendedor
// só abre proposta de lead dele). Aprovar/recusar desconto: só gestor. POST com CSRF pelo Roteador.
declare(strict_types=1);

final class PropostasController
{
    /** POST da ficha: nova versão da proposta (substitui a rota antiga, que fica como reserva durante a publicação). */
    public static function salvar(int $id): void
    {
        if (AtualizacaoBanco::pendente()) {
            OportunidadesController::salvarProposta($id); // banco ainda sem a migration 015: comportamento da v1.1
            return;
        }
        self::oportunidade($id);
        $volta = "/oportunidades/$id";
        if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            Retorno::erro('Arquivo grande demais. O limite deste servidor é ' . Propostas::limiteTexto() . '.', $volta, 413);
        }
        $valor = OportunidadeService::valor(post_texto('valor', 20));
        $descontoTxt = post_texto('desconto', 20);
        $desconto = OportunidadeService::valor($descontoTxt) ?? '0.00';
        $validade = post_texto('valida_ate', 10);
        $status = post_texto('status', 20);
        if ($descontoTxt !== '' && OportunidadeService::valor($descontoTxt) === null) {
            Retorno::erro('Desconto inválido.', $volta);
        }
        if ($valor === null || (float) $valor <= 0) {
            Retorno::erro('Informe o valor da proposta.', $volta);
        }
        if ((float) $desconto < 0 || (float) $desconto > (float) $valor) {
            Retorno::erro('O desconto não pode ser maior que o valor.', $volta);
        }
        if ($validade !== '' && !Periodo::dataValida($validade)) {
            Retorno::erro('Data de validade inválida.', $volta);
        }
        if (!in_array($status, ['rascunho', 'enviada', 'aceita', 'recusada'], true)) {
            Retorno::erro('Situação da proposta inválida.', $volta);
        }
        // 2.4: o percentual é do servidor; vendedor acima do limite não envia: fica rascunho aguardando o gestor
        $pct = DescontoAprovacao::percentual($valor, $desconto);
        $gestor = Acesso::ehGestor();
        $aprov = [];
        $pendente = false;
        if (DescontoAprovacao::acimaDoLimite($pct) && in_array($status, ['enviada', 'aceita'], true)) {
            if ($gestor) {
                $aprov = ['aprovacao_status' => 'aprovada', 'aprovacao_por' => (int) Auth::id(), 'aprovacao_em' => agora_utc()];
            } else {
                $aprov = ['aprovacao_status' => 'pendente'];
                $status = 'rascunho';
                $pendente = true;
            }
        }
        try {
            $arquivo = Propostas::salvarArquivo($_FILES['arquivo'] ?? null);
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $volta);
        }
        $d = [
            'valor' => $valor, 'desconto' => $desconto, 'desconto_percentual' => number_format($pct, 2, '.', ''),
            'valor_final' => number_format((float) $valor - (float) $desconto, 2, '.', ''),
            'valida_ate' => $validade !== '' ? $validade : null, 'status' => $status,
            'observacao' => post_texto('observacao', 2000) ?: null,
            'condicoes_pagamento' => post_texto('condicoes_pagamento', 2000) ?: null,
            'ambientes_json' => PropostaDocumento::copiaAmbientes($id),
            'criado_por' => (int) Auth::id(),
        ] + $aprov;
        if ($arquivo) {
            $d['arquivo'] = $arquivo;
        }
        try {
            // Transação com a oportunidade travada: duas versões nunca ganham o mesmo número
            [$versao, $propId] = Db::transacao(static function () use ($id, $d, $status): array {
                Db::valor('SELECT id FROM oportunidades WHERE id = ? FOR UPDATE', [$id]);
                $versao = PropostaRepository::proximaVersao($id);
                $d += ['oportunidade_id' => $id, 'versao' => $versao, 'enviada_em' => $status !== 'rascunho' ? agora_utc() : null];
                $propId = PropostaRepository::criar($d);
                if ($status === 'enviada') {
                    PropostaRepository::substituirAnteriores($id, $versao);
                }
                OportunidadeService::sincronizarOrcamento($id);
                return [$versao, $propId];
            });
        } catch (Throwable $e) {
            if ($arquivo) {
                Propostas::apagarArquivo($arquivo);
            }
            throw $e;
        }
        try {
            $imgs = PropostaImagens::copiarDaAnterior($id, $propId, (int) Auth::id()); // renders seguem para a nova versão
        } catch (Throwable $e) {
            $imgs = 0;
            Log::erro('Falha ao copiar imagens para a nova versão', ['oportunidade' => $id, 'msg' => $e->getMessage()]);
        }
        Eventos::aoSalvarProposta($id);
        Auditoria::registrar('proposta_salva', 'oportunidades', $id, ['versao' => $versao, 'status' => $status, 'desconto_percentual' => $pct, 'aprovacao' => $aprov['aprovacao_status'] ?? null, 'imagens_copiadas' => $imgs]);
        if ($pendente) {
            DescontoAprovacao::avisarGestores($id, $propId, $versao, $pct);
            Retorno::ok('Proposta v' . $versao . ' salva. O desconto de ' . DescontoAprovacao::pct($pct) . ' passa do limite de ' . DescontoAprovacao::pct(DescontoAprovacao::limite()) . ': ela aguarda a aprovação do gestor e só pode ser enviada depois.', $volta);
        }
        Retorno::ok("Proposta v$versao salva.", $volta);
    }

    /** Página da proposta: documento, imagens, link do cliente, respostas e aprovação. */
    public static function ver(int $id, int $pid): void
    {
        [$op, $p] = self::contexto($id, $pid);
        $contato = ContatoRepository::buscar((int) $op['contato_id']);
        $token = PropostaLink::token($p);
        View::render('propostas/ver', [
            'titulo' => 'Proposta v' . (int) $p['versao'] . ' · ' . $contato['nome'], 'menuAtivo' => 'kanban',
            'op' => $op, 'p' => $p, 'contato' => $contato,
            'imagens' => PropostaImagens::daProposta($pid),
            'respostas' => PropostaAceite::respostas($pid),
            'link' => $token !== null && PropostaLink::impedimento($p) === null ? PropostaLink::url($token) : null,
            'impedimento' => PropostaLink::impedimento($p),
            'situacaoCliente' => PropostaLink::situacao($p),
            'limite' => DescontoAprovacao::limite(),
            'aprovador' => $p['aprovacao_por'] ? Db::valor('SELECT nome FROM usuarios WHERE id = ?', [(int) $p['aprovacao_por']]) : null,
        ]);
    }

    /** Documento para imprimir / "Salvar como PDF" (página sem menu). */
    public static function imprimir(int $id, int $pid): void
    {
        [$op, $p] = self::contexto($id, $pid);
        $contato = ContatoRepository::buscar((int) $op['contato_id']);
        $dados = PropostaDocumento::dados($p, (string) $contato['nome'], static fn($i) => url("/oportunidades/$id/propostas/$pid/imagens/" . (int) $i['id']));
        View::render('propostas/imprimir', $dados + ['titulo' => 'Proposta v' . (int) $p['versao'] . ' - ' . $contato['nome'], 'voltar' => url("/oportunidades/$id/propostas/$pid")], 'propostas/layout');
    }

    public static function imagem(int $id, int $pid, int $iid): void
    {
        self::contexto($id, $pid);
        $img = PropostaImagens::buscar($iid, $pid);
        if (!$img) {
            View::erro(404, 'Imagem não encontrada', 'A imagem não existe mais.');
            return;
        }
        PropostaImagens::enviar($img);
    }

    /** POST: envia imagens (renders/fotos) para a proposta. */
    public static function enviarImagens(int $id, int $pid): void
    {
        [, $p] = self::contexto($id, $pid);
        $volta = "/oportunidades/$id/propostas/$pid";
        if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            Retorno::erro('Arquivos grandes demais para este servidor. Envie menos imagens por vez.', $volta, 413);
        }
        if ($p['status'] === 'substituida') {
            Retorno::erro('Esta versão foi substituída: envie as imagens na versão atual.', $volta);
        }
        if (!empty($p['aceite_em'])) {
            Retorno::erro('O cliente já aceitou esta versão: as imagens ficam como ele viu. Para mudar, faça uma nova versão.', $volta, 409);
        }
        try {
            $n = PropostaImagens::receber($pid, $_FILES['imagens'] ?? [], post_texto('legenda', 150) ?: null, (int) Auth::id());
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $volta);
        }
        Auditoria::registrar('proposta_imagens', 'propostas', $pid, ['oportunidade_id' => $id, 'enviadas' => $n]);
        Retorno::ok($n === 1 ? 'Imagem enviada.' : "$n imagens enviadas.", $volta);
    }

    public static function apagarImagem(int $id, int $pid): void
    {
        [, $p] = self::contexto($id, $pid);
        $volta = "/oportunidades/$id/propostas/$pid";
        if (!empty($p['aceite_em'])) {
            Retorno::erro('O cliente já aceitou esta versão: as imagens ficam como ele viu. Para mudar, faça uma nova versão.', $volta, 409);
        }
        $img = PropostaImagens::buscar((int) post_int('imagem_id'), $pid);
        if (!$img) {
            Retorno::erro('Imagem não encontrada.', $volta, 404);
        }
        PropostaImagens::apagar($img);
        Auditoria::registrar('proposta_imagem_apagada', 'propostas', $pid, ['oportunidade_id' => $id, 'imagem_id' => (int) $img['id']]);
        Retorno::ok('Imagem removida.', $volta);
    }

    /** POST: gera (ou, com novo=1, troca) o link do cliente. Devolve o endereço para copiar. */
    public static function gerarLink(int $id, int $pid): void
    {
        [, $p] = self::contexto($id, $pid);
        $volta = self::voltar($id, $pid);
        $novo = post_bool('novo') === 1;
        try {
            $token = PropostaLink::gerar($p, $novo);
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $volta);
        }
        Auditoria::registrar($novo ? 'proposta_link_trocado' : 'proposta_link_gerado', 'propostas', $pid, ['oportunidade_id' => $id, 'versao' => (int) $p['versao']]);
        Retorno::ok($novo ? 'Link novo gerado: o link anterior deixou de funcionar.' : 'Link pronto: copie e envie ao cliente.', $volta, ['link' => PropostaLink::url($token)]);
    }

    /** POST: muda a situação (enviada, aceita, recusada). Desconto acima do limite sem aprovação vira pedido ao gestor. */
    public static function situacao(int $id, int $pid): void
    {
        [, $p] = self::contexto($id, $pid);
        $volta = self::voltar($id, $pid);
        $novo = post_texto('status', 20);
        if (!in_array($novo, ['enviada', 'aceita', 'recusada'], true) || $p['status'] === 'substituida' || $novo === $p['status']) {
            Retorno::erro('Situação inválida para esta proposta.', $volta);
        }
        if ($p['aprovacao_status'] === 'pendente' || ($p['aprovacao_status'] === 'recusada' && $novo !== 'recusada')) {
            Retorno::erro((string) PropostaLink::impedimento($p), $volta);
        }
        $pct = (float) ($p['desconto_percentual'] ?? DescontoAprovacao::percentual((string) $p['valor'], (string) $p['desconto']));
        if ($novo !== 'recusada' && $p['aprovacao_status'] !== 'aprovada' && DescontoAprovacao::acimaDoLimite($pct)) {
            if (!Acesso::ehGestor()) {
                PropostaRepository::atualizar($pid, ['aprovacao_status' => 'pendente']);
                DescontoAprovacao::avisarGestores($id, $pid, (int) $p['versao'], $pct);
                Auditoria::registrar('desconto_pedido', 'propostas', $pid, ['oportunidade_id' => $id, 'desconto_percentual' => $pct]);
                Retorno::ok('O desconto de ' . DescontoAprovacao::pct($pct) . ' passa do limite: a proposta foi para a aprovação do gestor.', $volta);
            }
            PropostaRepository::atualizar($pid, ['aprovacao_status' => 'aprovada', 'aprovacao_por' => (int) Auth::id(), 'aprovacao_em' => agora_utc()]);
        }
        Db::transacao(static function () use ($id, $pid, $p, $novo): void {
            Db::valor('SELECT id FROM oportunidades WHERE id = ? FOR UPDATE', [$id]);
            $d = ['status' => $novo];
            if ($p['enviada_em'] === null) {
                $d['enviada_em'] = agora_utc();
            }
            PropostaRepository::atualizar($pid, $d);
            if ($novo === 'enviada') {
                PropostaRepository::substituirAnteriores($id, (int) $p['versao']);
            }
            OportunidadeService::sincronizarOrcamento($id);
        });
        Eventos::aoSalvarProposta($id);
        Auditoria::registrar('proposta_situacao', 'propostas', $pid, ['oportunidade_id' => $id, 'de' => $p['status'], 'para' => $novo]);
        Retorno::ok('Proposta v' . (int) $p['versao'] . ' marcada como ' . $novo . '.', $volta);
    }

    /** POST (só gestor): aprova ou recusa o desconto. */
    public static function aprovar(int $id, int $pid): void
    {
        self::decidir($id, $pid, true);
    }

    public static function recusar(int $id, int $pid): void
    {
        self::decidir($id, $pid, false);
    }

    /** Tela do gestor: propostas aguardando aprovação de desconto. */
    public static function aprovacoes(): void
    {
        Acesso::exigirGestor();
        if (AtualizacaoBanco::pendente()) {
            View::erro(503, 'Atualização em andamento', 'O banco está sendo atualizado para a nova versão. Tente de novo em alguns minutos.');
            return;
        }
        View::render('propostas/aprovacoes', ['titulo' => 'Aprovação de descontos', 'menuAtivo' => 'aprovacoes', 'lista' => DescontoAprovacao::pendentes(), 'limite' => DescontoAprovacao::limite()]);
    }

    // ---------------- apoio

    private static function decidir(int $id, int $pid, bool $aprovar): void
    {
        Acesso::exigirGestor();
        self::contexto($id, $pid);
        $volta = ($_POST['voltar'] ?? '') === 'lista' ? '/propostas/aprovacoes' : "/oportunidades/$id";
        try {
            $v = DescontoAprovacao::decidir($id, $pid, $aprovar, (int) Auth::id());
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $volta, 409);
        }
        Retorno::ok($aprovar ? "Desconto da proposta v$v aprovado: ela está como enviada." : "Desconto da proposta v$v recusado. O vendedor foi avisado.", $volta);
    }

    private static function voltar(int $id, int $pid): string
    {
        return ($_POST['voltar'] ?? '') === 'proposta' ? "/oportunidades/$id/propostas/$pid" : "/oportunidades/$id";
    }

    /** [oportunidade, proposta] no escopo do usuário, ou 404. Com o banco desatualizado, 503. */
    private static function contexto(int $id, int $pid): array
    {
        if (AtualizacaoBanco::pendente()) {
            if (Retorno::ajax()) {
                Resposta::json(['ok' => false, 'erro' => 'O banco está sendo atualizado. Tente de novo em alguns minutos.'], 503);
            }
            View::erro(503, 'Atualização em andamento', 'O banco está sendo atualizado para a nova versão. Tente de novo em alguns minutos.');
            exit;
        }
        $op = self::oportunidade($id);
        $p = PropostaRepository::buscar($pid, $id);
        if (!$p) {
            if (Retorno::ajax()) {
                Resposta::json(['ok' => false, 'erro' => 'Proposta não encontrada.'], 404);
            }
            View::erro(404, 'Proposta não encontrada', 'Ela não existe ou não é sua.');
            exit;
        }
        return [$op, $p];
    }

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
}
