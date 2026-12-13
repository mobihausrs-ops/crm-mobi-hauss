<?php
// Etapa 9: agenda (/agenda) — semana e mês, criar/editar compromisso (pela agenda, pela ficha e pelo Kanban),
// aviso de conflito do mesmo responsável e marcar realizado / não compareceu / cancelado.
declare(strict_types=1);

final class AgendaController
{
    public static function index(): void
    {
        $vista = ($_GET['vista'] ?? '') === 'mes' ? 'mes' : 'semana';
        $data = is_string($_GET['data'] ?? null) && Periodo::dataValida($_GET['data']) ? $_GET['data'] : Periodo::hojeLocal();
        $f = [
            'responsavel' => is_string($_GET['responsavel'] ?? null) && ctype_digit($_GET['responsavel']) ? (int) $_GET['responsavel'] : 0,
            'tipo' => is_string($_GET['tipo'] ?? null) && isset(CompromissoRepository::TIPOS[$_GET['tipo']]) ? $_GET['tipo'] : '',
            'cancelados' => ($_GET['cancelados'] ?? '') === '1', // ressalva 8 da Etapa 9: mostrar os cancelados para reagendar
        ];
        $d = new DateTimeImmutable($data);
        if ($vista === 'semana') {
            $ini = $d->modify('-' . ((int) $d->format('N') - 1) . ' days'); // segunda-feira
            $fim = $ini->modify('+6 days');
            $anterior = $ini->modify('-7 days')->format('Y-m-d');
            $proximo = $ini->modify('+7 days')->format('Y-m-d');
            $gradeIni = $ini;
            $gradeFim = $fim;
        } else {
            $ini = $d->modify('first day of this month');
            $fim = $d->modify('last day of this month');
            $anterior = $ini->modify('-1 month')->format('Y-m-d');
            $proximo = $ini->modify('+1 month')->format('Y-m-d');
            $gradeIni = $ini->modify('-' . ((int) $ini->format('N') - 1) . ' days');
            $gradeFim = $fim->modify('+' . (7 - (int) $fim->format('N')) . ' days');
        }
        [$deUtc, $ateUtc] = Periodo::intervaloUtc($gradeIni->format('Y-m-d'), $gradeFim->format('Y-m-d'));
        $itens = EquipesMontagem::filtrarAgenda(CompromissoRepository::noPeriodo((string) $deUtc, (string) $ateUtc, $f), $_GET['equipe'] ?? null); // Lote 4
        $porDia = [];
        foreach ($itens as $c) {
            $porDia[data_br($c['inicio'], 'Y-m-d')][] = $c;
        }
        View::render('agenda/index', [
            'titulo' => 'Agenda', 'menuAtivo' => 'agenda', 'vista' => $vista, 'data' => $data, 'f' => $f,
            'ini' => $ini, 'fim' => $fim, 'gradeIni' => $gradeIni, 'gradeFim' => $gradeFim, 'anterior' => $anterior, 'proximo' => $proximo,
            'porDia' => $porDia, 'total' => count($itens), 'responsaveis' => CompromissoRepository::responsaveis(),
            'hoje' => Periodo::hojeLocal(),
        ]);
    }

    /**
     * POST: cria ou edita. Campos: id, oportunidade_id, pedido_id, assistencia_id, tipo, inicio e fim (datetime-local no fuso
     * da loja), responsavel (vazio = vendedor do lead, ou quem está criando), endereco (vazio = endereço do contato),
     * observacao, status (só na edição) e confirmar=1 (agendar mesmo com conflito).
     */
    public static function salvar(): void
    {
        $id = post_int('id');
        $voltar = self::voltar('/agenda');
        $atual = null;
        if ($id) {
            $atual = CompromissoRepository::buscar($id);
            if (!$atual) {
                Retorno::erro('Compromisso não encontrado.', $voltar, 404);
            }
        }
        $tipo = post_texto('tipo', 20);
        $inicio = self::localParaUtc(post_texto('inicio', 16));
        $fimTxt = post_texto('fim', 16);
        $fim = $fimTxt !== '' ? self::localParaUtc($fimTxt) : null;
        $erros = [];
        $exige = [];
        if (!isset(CompromissoRepository::TIPOS[$tipo])) {
            $erros[] = 'escolha o tipo';
            $exige[] = 'tipo';
        }
        if ($inicio === null) {
            $erros[] = 'informe data e hora de início válidas';
            $exige[] = 'inicio';
        }
        if ($fimTxt !== '' && $fim === null) {
            $erros[] = 'informe a data e hora do fim válidas';
            $exige[] = 'fim';
        }
        if ($inicio !== null && $fim === null && $fimTxt === '') {
            $fim = gmdate('Y-m-d H:i:s', strtotime($inicio . ' UTC') + CompromissoRepository::DURACAO_PADRAO_MIN * 60);
        }
        if ($inicio !== null && $fim !== null && $fim <= $inicio) {
            $erros[] = 'o fim precisa ser depois do início';
            $exige[] = 'fim';
        }
        if ($inicio !== null && $fim !== null && strtotime($fim . ' UTC') - strtotime($inicio . ' UTC') > 7 * 86400) {
            $erros[] = 'um compromisso dura no máximo 7 dias';
            $exige[] = 'fim';
        }
        $status = $atual ? post_texto('status', 20) : 'agendado';
        if ($atual && $status === '') {
            $status = (string) $atual['status'];
        }
        if (!isset(CompromissoRepository::STATUS[$status])) {
            $erros[] = 'situação inválida';
        } elseif ($atual && $status !== $atual['status'] && in_array($status, ['realizado', 'nao_compareceu'], true)
            && $inicio !== null && $inicio > agora_utc()) {
            $erros[] = 'só dá para marcar realizado ou não compareceu depois do horário de início';
            $exige[] = 'status';
        }
        // Oportunidade (só a que o usuário enxerga) e vínculos com pedido/assistência da mesma oportunidade
        $opId = $atual ? ($atual['oportunidade_id'] !== null ? (int) $atual['oportunidade_id'] : null) : post_int('oportunidade_id');
        $op = null;
        if ($opId) {
            $op = OportunidadeRepository::buscar($opId);
            if (!$op) {
                Retorno::erro('Oportunidade não encontrada.', $voltar, 404);
            }
        }
        $pedidoId = null;
        $assistenciaId = null;
        if ($atual && $atual['assistencia_id'] !== null) {
            $tipo = 'assistencia'; // ressalva 11 da Etapa 9: compromisso de assistência não troca de tipo (a tela já trava)
        }
        if (!$atual) {
            if (($pid = post_int('pedido_id')) !== null) {
                $ped = PedidoRepository::buscar($pid);
                if (!$ped || (int) $ped['oportunidade_id'] !== (int) $opId) {
                    Retorno::erro('Pedido não encontrado.', $voltar, 404);
                }
                $pedidoId = $pid;
            }
            if (($aid = post_int('assistencia_id')) !== null) {
                $as = PedidoRepository::assistencia($aid);
                if (!$as || (int) $as['oportunidade_id'] !== (int) $opId || $as['status'] === 'resolvida') {
                    Retorno::erro('Assistência não encontrada ou já resolvida.', $voltar, 404);
                }
                $assistenciaId = $aid;
                $pedidoId = (int) $as['pedido_id'];
                $tipo = 'assistencia';
            }
        }
        $resp = post_int('responsavel');
        if ($resp === null) {
            $resp = $atual ? ($atual['responsavel'] !== null ? (int) $atual['responsavel'] : null) : null;
            if (!$atual) {
                $resp = $op && $op['vendedor_id'] !== null ? (int) $op['vendedor_id'] : (int) Auth::id();
            }
        } elseif (!Db::valor('SELECT 1 FROM usuarios WHERE id = ? AND ativo = 1', [$resp])) {
            $erros[] = 'escolha um responsável ativo';
            $exige[] = 'responsavel';
        }
        if ($erros) {
            Retorno::erro('Confira: ' . implode(', ', array_unique($erros)) . '.', $voltar, 422, ['exige' => array_values(array_unique($exige))]);
        }
        $endereco = post_texto('endereco', 255);
        if ($endereco === '' && $opId) {
            $endereco = (string) CompromissoRepository::enderecoDoContato($opId);
        }
        // Aviso de conflito: o mesmo responsável já tem compromisso agendado no horário (a pessoa pode confirmar)
        if ($status === 'agendado' && $resp !== null && post_texto('confirmar', 1) !== '1') {
            $conf = CompromissoRepository::conflitos($resp, (string) $inicio, (string) $fim, $id);
            if ($conf) {
                $nome = (string) Db::valor('SELECT nome FROM usuarios WHERE id = ?', [$resp]);
                // ressalva 9 da Etapa 9: tipo e cliente só de compromisso que o usuário enxerga; dos outros, só o horário
                $lista = array_map(static fn($c) => ($c['visivel'] ? (CompromissoRepository::TIPOS[$c['tipo']] ?? $c['tipo']) : 'outro compromisso')
                    . ' das ' . data_br($c['inicio'], 'H:i') . ' às ' . data_br($c['fim'], 'H:i') . ' de ' . data_br($c['inicio'], 'd/m')
                    . ($c['visivel'] && $c['contato_nome'] ? ' (' . $c['contato_nome'] . ')' : ''), $conf);
                Retorno::erro('Conflito de agenda: ' . $nome . ' já tem ' . implode('; ', $lista) . '.', $voltar, 409, ['confirmar' => true]);
            }
        }
        $d = [
            'tipo' => $tipo, 'inicio' => $inicio, 'fim' => $fim, 'responsavel' => $resp,
            'endereco' => $endereco !== '' ? $endereco : null, 'observacao' => post_texto('observacao', 2000) ?: null,
        ];
        if ($atual) {
            if ($status !== $atual['status']) {
                // status_motivo (012) é só do sistema (ex.: venda desfeita); mudança manual limpa
                $d += ['status' => $status, 'status_em' => $status === 'agendado' ? null : agora_utc(), 'status_por' => $status === 'agendado' ? null : (int) Auth::id(), 'status_motivo' => null];
            }
            EquipesMontagem::atualizarCompromisso($id, $d, $voltar); // Lote 4 (4.2): bloqueio de horário da equipe
            Auditoria::registrar('compromisso_editado', 'compromissos', $id, ['status' => $status, 'oportunidade' => $opId]);
            $novoId = $id;
        } else {
            $novoId = CompromissoRepository::criar($d + [
                'oportunidade_id' => $opId, 'pedido_id' => $pedidoId, 'assistencia_id' => $assistenciaId,
                'status' => 'agendado', 'criado_por' => (int) Auth::id(),
            ]);
            Auditoria::registrar('compromisso_criado', 'compromissos', $novoId, ['oportunidade' => $opId, 'tipo' => $tipo]);
        }
        self::depoisDeSalvar($novoId);
        $msg = ($atual ? 'Compromisso salvo' : 'Compromisso agendado') . ' para ' . data_br($inicio) . '.';
        Retorno::ok($msg, self::voltar('/agenda?data=' . data_br($inicio, 'Y-m-d')), ['compromisso_id' => $novoId]);
    }

    /** POST: realizado, não compareceu, cancelado ou de volta a agendado (botões da agenda e da ficha). */
    public static function status(int $id): void
    {
        $c = CompromissoRepository::buscar($id);
        if (!$c) {
            Retorno::erro('Compromisso não encontrado.', self::voltar('/agenda'), 404);
        }
        $status = post_texto('status', 20);
        if (!isset(CompromissoRepository::STATUS[$status])) {
            Retorno::erro('Situação inválida.', self::voltar('/agenda'));
        }
        if (in_array($status, ['realizado', 'nao_compareceu'], true) && $c['inicio'] > agora_utc()) {
            Retorno::erro('Só dá para marcar depois do horário de início.', self::voltar('/agenda'));
        }
        if ($status !== $c['status']) {
            EquipesMontagem::atualizarCompromisso($id, ['status' => $status, 'status_em' => $status === 'agendado' ? null : agora_utc(),
                'status_por' => $status === 'agendado' ? null : (int) Auth::id(), 'status_motivo' => null], self::voltar('/agenda'));
            Auditoria::registrar('compromisso_status', 'compromissos', $id, ['de' => $c['status'], 'para' => $status]);
            self::depoisDeSalvar($id);
        }
        Retorno::ok('Compromisso marcado como ' . mb_strtolower(CompromissoRepository::STATUS[$status]) . '.', self::voltar('/agenda?data=' . data_br($c['inicio'], 'Y-m-d')));
    }

    /** Volta para a tela de onde veio (só caminhos internos conhecidos: agenda, pedido ou oportunidade). */
    private static function voltar(string $padrao): string
    {
        $v = post_texto('voltar', 200);
        return preg_match('#^/(agenda(\?[a-z0-9_=&-]*)?|pedidos/\d{1,10}|oportunidades/\d{1,10})$#', $v) ? $v : $padrao;
    }

    /** Tarefa de confirmação e situação da assistência ligada. */
    private static function depoisDeSalvar(int $id): void
    {
        try {
            PosVenda::confirmacaoDoCompromisso($id);
        } catch (Throwable $e) {
            Log::erro('Falha na tarefa de confirmação', ['compromisso' => $id, 'msg' => $e->getMessage()]);
        }
        PosVenda::situacaoAssistencia($id); // assistência "agendada" enquanto houver compromisso agendado para ela
    }

    /** datetime-local (fuso da loja) → UTC, recusando datas impossíveis. */
    public static function localParaUtc(string $v): ?string
    {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $v, fuso_exibicao());
        if (!$dt || $dt->format('Y-m-d\TH:i') !== $v || (int) $dt->format('Y') < 2000 || (int) $dt->format('Y') > 2100) {
            return null;
        }
        return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
