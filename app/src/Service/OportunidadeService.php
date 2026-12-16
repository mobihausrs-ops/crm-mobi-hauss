<?php
// Regras de negócio das oportunidades: criação sem duplicar contato, mudança de etapa e valores.
// Nenhuma regra usa o NOME da etapa: só o tipo e os marcadores (exige_valor_orcamento, exige_motivo, marca_qualificado).
declare(strict_types=1);

final class OportunidadeService
{
    /** Correção da venda fechada (decisão da usuária): texto exato do bloqueio, igual na tela e no servidor. */
    public const MSG_VENDA_FECHADA = 'Venda fechada só pode ser cancelada. Para corrigir um lançamento, use Reabrir venda.';
    /** Ressalva 27 (decisão da usuária, "só o gestor"): texto exato do bloqueio de cancelado para o funil, igual na tela e no servidor. */
    public const MSG_CANCELADA_SO_GESTOR = 'Venda cancelada só pode voltar para o funil pelo gestor. Peça ao gestor para mover a oportunidade.';
    /**
     * Cria oportunidade (modal rápido). Se o WhatsApp já existe com oportunidade aberta, não cria nada
     * e devolve ['existe' => id]. Se o contato existe sem oportunidade aberta, cria nova no mesmo contato.
     */
    public static function criar(array $d, int $usuarioId): array
    {
        $whats = Telefone::normalizar((string) ($d['whatsapp'] ?? ''));
        $erros = [];
        if (($d['nome'] ?? '') === '') {
            $erros[] = 'informe o nome';
        }
        if ($whats === null) {
            $erros[] = 'informe um WhatsApp válido com DDD';
        }
        $funil = FunilRepository::buscar((int) ($d['funil_id'] ?? 0));
        if (!$funil || (int) $funil['ativo'] !== 1) {
            $erros[] = 'escolha o funil';
        }
        $linhaId = self::idDaLista($d['linha_principal_id'] ?? null, 'linha', true);
        $origemId = self::idDaLista($d['origem_id'] ?? null, 'origem', true);
        if (!$linhaId) {
            $erros[] = 'escolha a linha principal';
        }
        if (!$origemId) {
            $erros[] = 'escolha a origem';
        }
        if ($erros) {
            throw new ErroValidacao('Confira: ' . implode(', ', $erros) . '.');
        }
        $prazo = (string) ($d['prazo_previsto'] ?? '');
        if ($prazo !== '' && !Periodo::dataValida($prazo)) {
            throw new ErroValidacao('Prazo previsto inválido.');
        }

        Telefone::travar($whats);
        try {
            $contato = ContatoRepository::buscarPorWhatsapp($whats);
            if ($contato) {
                $aberta = OportunidadeRepository::abertaDoContato((int) $contato['id']);
                if ($aberta) {
                    return ['existe' => (int) $aberta['id'], 'contato_id' => (int) $contato['id']];
                }
            }
            $primeira = Db::linha("SELECT id FROM etapas WHERE funil_id = ? AND ativa = 1 AND tipo = 'aberta' ORDER BY ordem, id LIMIT 1", [(int) $funil['id']]);
            if (!$primeira) {
                throw new ErroValidacao('O funil escolhido não tem etapa aberta ativa.');
            }

            $id = Db::transacao(static function () use ($d, $contato, $whats, $funil, $primeira, $linhaId, $origemId, $prazo, $usuarioId): int {
                if ($contato) {
                    $contatoId = (int) $contato['id'];
                    // Completa só o que está vazio no contato existente
                    $completar = [];
                    if (($d['cidade'] ?? '') !== '' && empty($contato['cidade'])) {
                        $completar['cidade'] = $d['cidade'];
                    }
                    ContatoRepository::atualizar($contatoId, $completar);
                } else {
                    $contatoId = ContatoRepository::criar([
                        'nome' => $d['nome'],
                        'whatsapp' => $whats,
                        'whatsapp_variante' => Telefone::variante($whats),
                        'cidade' => ($d['cidade'] ?? '') !== '' ? $d['cidade'] : null,
                    ]);
                }
                $id = OportunidadeRepository::criar([
                    'contato_id' => $contatoId,
                    'funil_id' => (int) $funil['id'],
                    'etapa_id' => (int) $primeira['id'],
                    // Lote 1 (1.1): o gestor cria para o vendedor padrão; o vendedor que cria fica com o lead
                    'vendedor_id' => VendedorPadrao::paraCriacaoManual($usuarioId),
                    'linha_principal_id' => $linhaId,
                    'origem_id' => $origemId,
                    'tipo_produto_id' => self::idDaLista($d['tipo_produto_id'] ?? null, 'tipo_produto') ?? ($funil['tipo_produto_id'] !== null ? (int) $funil['tipo_produto_id'] : null),
                    'situacao_imovel_id' => self::idDaLista($d['situacao_imovel_id'] ?? null, 'situacao_imovel'),
                    'faixa_orcamento_id' => self::idDaLista($d['faixa_orcamento_id'] ?? null, 'faixa_orcamento'),
                    'prazo_previsto' => $prazo !== '' ? $prazo : null,
                ]);
                AnotacaoRepository::registrarEtapa($id, null, (int) $primeira['id'], $usuarioId);
                if (($d['observacao'] ?? '') !== '') {
                    AnotacaoRepository::criar($id, $usuarioId, self::tipoAnotacaoNota(), (string) $d['observacao'], null, false);
                }
                return $id;
            });
            Auditoria::registrar('oportunidade_criada', 'oportunidades', $id, ['contato_existente' => (bool) $contato]);
            $op = OportunidadeRepository::buscar($id);
            Eventos::aoMudarEtapa($op, null, EtapaRepository::buscar((int) $primeira['id']));
            return ['id' => $id, 'contato_id' => (int) $op['contato_id']];
        } finally {
            Telefone::destravar($whats);
        }
    }

    /**
     * Ressalva 22 da Etapa 9: confere só as regras de passagem (etapa do funil, venda fechada só para cancelada, cancelada
     * de volta ao funil só pelo gestor) com o estado atual do banco, sem gravar nada. A tela chama antes de abrir a janela
     * que pede dados, para a pessoa não preencher valores de um movimento que o servidor vai recusar.
     */
    public static function conferirTransicao(int $oportunidadeId, int $etapaId, int $usuarioId): void
    {
        $op = OportunidadeRepository::buscar($oportunidadeId);
        if (!$op) {
            throw new ErroValidacao('Oportunidade não encontrada.');
        }
        $de = EtapaRepository::buscar((int) $op['etapa_id']);
        $para = EtapaRepository::buscar($etapaId);
        if (!$para || (int) $para['funil_id'] !== (int) $op['funil_id'] || (int) $para['ativa'] !== 1) {
            throw new ErroValidacao('Etapa inválida para este funil.');
        }
        if ((int) $para['id'] === (int) $de['id']) {
            return;
        }
        if ($de['tipo'] === 'ganho' && $para['tipo'] !== 'cancelado') {
            throw new ErroValidacao(self::MSG_VENDA_FECHADA, ['venda_fechada']);
        }
        if (self::canceladoSoGestor((string) $de['tipo'], (string) $para['tipo'], $usuarioId)) {
            throw new ErroValidacao(self::MSG_CANCELADA_SO_GESTOR, ['cancelado_so_gestor']);
        }
    }

    /**
     * Move a oportunidade para outra etapa do mesmo funil, aplicando as regras.
     * $x = dados extras do modal: valor_orcamento, data_venda, valor_venda, venda_presencial,
     *      motivo_id, motivo_obs, data_cancelamento.
     * Lança ErroValidacao (com 'exige') quando falta algo.
     * Etapa 9 (ajuste): desfazer a venda com o pedido Em produção ou Pronto exige $confirmado; sem ele, lança
     * ErroValidacao com exige ['confirmado'] e a mensagem do aviso (o controller responde 409) e nada é gravado.
     * Correção da venda fechada (decisão da usuária): da etapa do tipo ganho só se vai para a etapa do tipo cancelado.
     * Qualquer outro destino (aberta, perdido, não qualificado e também outra etapa do tipo ganho) lança ErroValidacao
     * com exige ['venda_fechada'] e MSG_VENDA_FECHADA (o controller responde 409) e nada é gravado, para todos os perfis.
     * A única saída de ganho para etapa aberta é reabrirVenda (só gestor), que chama este método com $reabertura.
     * Ressalva 27 (decisão da usuária, "só o gestor"): da etapa do tipo cancelado para etapa aberta, perdido ou não
     * qualificado só o gestor move (perdido e não qualificado também, senão perdido → aberta seria um terceiro passo que
     * contorna a regra). Para os outros perfis lança ErroValidacao com exige ['cancelado_so_gestor'] e
     * MSG_CANCELADA_SO_GESTOR (o controller responde 409) e nada é gravado, com ou sem $confirmado. Cancelado → ganho
     * (venda refeita) continua permitido a todos. O perfil vem do banco pelo $usuarioId (o controller passa o usuário
     * logado), nunca do navegador, e é conferido de novo dentro da transação, com a linha travada.
     * $reabertura (uso interno de reabrirVenda): ['motivo' => texto do cancelamento dos compromissos].
     */
    public static function moverEtapa(int $oportunidadeId, int $etapaId, array $x, int $usuarioId, bool $confirmado = false, ?array $reabertura = null): array
    {
        $op = OportunidadeRepository::buscar($oportunidadeId);
        if (!$op) {
            throw new ErroValidacao('Oportunidade não encontrada.');
        }
        $de = EtapaRepository::buscar((int) $op['etapa_id']);
        $para = EtapaRepository::buscar($etapaId);
        if (!$para || (int) $para['funil_id'] !== (int) $op['funil_id'] || (int) $para['ativa'] !== 1) {
            throw new ErroValidacao('Etapa inválida para este funil.');
        }
        if ((int) $para['id'] === (int) $de['id']) {
            return $op;
        }
        if ($reabertura !== null) {
            if ($de['tipo'] !== 'ganho' || $para['tipo'] !== 'aberta') {
                throw new ErroValidacao('Reabrir venda: escolha uma etapa aberta deste funil.', ['etapa_id']);
            }
        } elseif ($de['tipo'] === 'ganho' && $para['tipo'] !== 'cancelado') {
            throw new ErroValidacao(self::MSG_VENDA_FECHADA, ['venda_fechada']);
        } elseif (self::canceladoSoGestor((string) $de['tipo'], (string) $para['tipo'], $usuarioId)) {
            throw new ErroValidacao(self::MSG_CANCELADA_SO_GESTOR, ['cancelado_so_gestor']);
        }

        $mud = ['etapa_id' => (int) $para['id'], 'etapa_alterada_em' => agora_utc()];
        $tipo = $para['tipo'];
        $propostaNova = null;

        // Saindo de venda (ganho/cancelado) para etapa que não é venda: desfaz os dados da venda
        if (in_array($de['tipo'], ['ganho', 'cancelado'], true) && !in_array($tipo, ['ganho', 'cancelado'], true)) {
            $mud += ['valor_venda' => null, 'data_venda' => null, 'venda_presencial' => 0, 'cancelado_em' => null, 'motivo_cancelamento_id' => null, 'motivo_obs' => null];
        }
        // Saindo de perdido/não qualificado (inclusive de um para o outro): limpa os motivos anteriores
        if (in_array($de['tipo'], ['perdido', 'nao_qualificado'], true) && $tipo !== $de['tipo']) {
            $mud += ['motivo_perda_id' => null, 'motivo_nao_qualificado_id' => null, 'motivo_obs' => null];
            if ($de['tipo'] === 'nao_qualificado') {
                $mud['qualificado'] = null;
            }
        }

        // Etapa que exige valor do orçamento: cria a próxima versão de proposta como enviada
        if ((int) $para['exige_valor_orcamento'] === 1) {
            $valor = self::valor($x['valor_orcamento'] ?? $op['valor_orcamento']);
            if ($valor === null || (float) $valor <= 0) {
                throw new ErroValidacao('Informe o valor do orçamento.', ['valor_orcamento']);
            }
            $mud['valor_orcamento'] = $valor;
            if ($op['valor_orcamento'] === null || (float) $op['valor_orcamento'] !== (float) $valor) {
                $propostaNova = $valor;
                $mud['orcamento_enviado_em'] = agora_utc();
            }
        }

        switch ($tipo) {
            case 'ganho':
                $data = (string) ($x['data_venda'] ?? '');
                if (!Periodo::dataValida($data) || $data > Periodo::hojeLocal()) {
                    throw new ErroValidacao('Informe a data da venda (até hoje).', ['data_venda', 'valor_venda']);
                }
                $somaAmb = AmbienteRepository::soma($oportunidadeId);
                $valorVenda = $somaAmb ?? self::valor($x['valor_venda'] ?? null);
                if ($valorVenda === null || (float) $valorVenda <= 0) {
                    throw new ErroValidacao('Informe o valor da venda.', ['data_venda', 'valor_venda']);
                }
                $mud += ['data_venda' => $data, 'valor_venda' => $valorVenda, 'fechado_em' => agora_utc(), 'cancelado_em' => null, 'motivo_cancelamento_id' => null];
                $mud['venda_presencial'] = !empty($x['venda_presencial']) ? 1 : 0;
                break;
            case 'perdido':
                $mud['motivo_perda_id'] = self::motivoObrigatorio($x, 'motivo_perda');
                $mud['motivo_obs'] = self::obsSeOutro($x, (int) $mud['motivo_perda_id']);
                $mud['fechado_em'] = agora_utc();
                break;
            case 'nao_qualificado':
                $mud['motivo_nao_qualificado_id'] = self::motivoObrigatorio($x, 'motivo_nao_qualificado');
                $mud['motivo_obs'] = self::obsSeOutro($x, (int) $mud['motivo_nao_qualificado_id']);
                $mud['qualificado'] = 0;
                $mud['fechado_em'] = agora_utc();
                break;
            case 'cancelado':
                if ($de['tipo'] !== 'ganho') {
                    throw new ErroValidacao('Só uma venda fechada pode ir para cancelada.');
                }
                $data = (string) ($x['data_cancelamento'] ?? '');
                if (!Periodo::dataValida($data) || $data > Periodo::hojeLocal() || ($op['data_venda'] && $data < $op['data_venda'])) {
                    throw new ErroValidacao('Informe a data do cancelamento (entre a data da venda e hoje).', ['data_cancelamento', 'motivo_id']);
                }
                $mud['motivo_cancelamento_id'] = self::motivoObrigatorio($x, 'motivo_cancelamento', ['data_cancelamento', 'motivo_id']);
                $mud['motivo_obs'] = self::obsSeOutro($x, (int) $mud['motivo_cancelamento_id'], ['data_cancelamento', 'motivo_id']);
                // Guarda o dia local ao meio-dia em UTC, para não mudar de dia na conversão
                $mud['cancelado_em'] = (new DateTimeImmutable($data . ' 12:00:00', fuso_exibicao()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                break;
            default: // aberta
                $mud['fechado_em'] = null;
                if ((int) $para['exige_motivo'] === 1) {
                    $obs = trim((string) ($x['motivo_obs'] ?? ''));
                    if ($obs === '') {
                        throw new ErroValidacao('Esta etapa exige um motivo.', ['motivo_obs']);
                    }
                    $mud['motivo_obs'] = mb_substr($obs, 0, 255);
                }
        }

        // Lote 1 (1.4): passar para etapa que marca qualificado (aberta) exige o checklist de qualificação completo.
        // Venda fechada (ganho) não é barrada. Lead já qualificado também não. Nada é gravado (controller responde 409).
        if ($tipo === 'aberta' && self::etapaQualifica($para) && (string) $op['qualificado'] !== '1' && !Qualificacao::completo($op)) {
            throw new ErroValidacao(Qualificacao::mensagemBloqueio($op), ['qualificacao']);
        }

        // Qualificado: etapa com marcador ou qualquer etapa de ordem maior (aberta ou ganho), nos dois funis
        if (in_array($tipo, ['aberta', 'ganho'], true) && self::etapaQualifica($para)) {
            $mud['qualificado'] = 1;
        }

        $antes = array_intersect_key($op, $mud);
        $cancelados = Db::transacao(static function () use ($oportunidadeId, $mud, $de, $para, $usuarioId, $propostaNova, $tipo, $confirmado, $reabertura): ?array {
            // Trava a linha e confere se ninguém mudou a etapa enquanto as regras eram validadas
            $etapaAgora = Db::valor('SELECT etapa_id FROM oportunidades WHERE id = ? FOR UPDATE', [$oportunidadeId]);
            if ((int) $etapaAgora !== (int) $de['id']) {
                throw new ErroValidacao('Outra pessoa mudou esta oportunidade agora há pouco. Atualize a tela e tente de novo.');
            }
            // Ressalva 27: confere de novo com a linha travada (tipo da etapa atual e perfil lidos agora do banco)
            if ($reabertura === null) {
                $tipoAgora = (string) Db::valor('SELECT tipo FROM etapas WHERE id = ?', [(int) $etapaAgora]);
                if (self::canceladoSoGestor($tipoAgora, (string) $para['tipo'], $usuarioId)) {
                    throw new ErroValidacao(self::MSG_CANCELADA_SO_GESTOR, ['cancelado_so_gestor']);
                }
            }
            // Venda desfeita com o pedido já na fábrica (Em produção ou Pronto): só com confirmação (o pedido fica travado
            // até o fim, então o status conferido é o que vale)
            if ($tipo !== 'ganho' && !$confirmado) {
                $aviso = PosVenda::avisoAoDesfazer($oportunidadeId, true);
                if ($aviso !== null) {
                    throw new ErroValidacao($aviso, ['confirmado']);
                }
            }
            OportunidadeRepository::atualizar($oportunidadeId, $mud);
            $cancelados = null;
            $detalhe = null;
            if ($reabertura !== null) {
                // Mesma transação: o pedido, os compromissos futuros e a tarefa de aviso caem junto com a mudança de etapa
                $cancelados = PosVenda::cancelarNaReabertura($oportunidadeId, (string) $reabertura['motivo']);
                $detalhe = self::detalheReabertura($cancelados);
            }
            AnotacaoRepository::registrarEtapa($oportunidadeId, (int) $de['id'], (int) $para['id'], $usuarioId, $reabertura !== null ? 'venda_reaberta' : null, $detalhe);
            if ($propostaNova !== null) {
                $versao = PropostaRepository::proximaVersao($oportunidadeId);
                PropostaRepository::criar([
                    'oportunidade_id' => $oportunidadeId, 'versao' => $versao, 'valor' => $propostaNova, 'desconto' => '0.00',
                    'valor_final' => $propostaNova, 'enviada_em' => agora_utc(), 'status' => 'enviada',
                ]);
                PropostaRepository::substituirAnteriores($oportunidadeId, $versao);
            }
            return $cancelados;
        });
        Auditoria::registrar('etapa_alterada', 'oportunidades', $oportunidadeId, ['de' => (int) $de['id'], 'para' => (int) $para['id'], 'antes' => self::semDadosPessoais($antes)]);
        if ($reabertura !== null) {
            // Sem nome, telefone ou texto livre: só ids, status e contagens (quem fez fica em usuario_id da auditoria)
            Auditoria::registrar('venda_reaberta', 'oportunidades', $oportunidadeId, [
                'etapa_de' => (int) $de['id'], 'etapa_para' => (int) $para['id'],
                'pedido' => $cancelados['pedido'] ?? null, 'status_pedido' => $cancelados['status'] ?? null,
                'compromissos_cancelados' => $cancelados['compromissos'] ?? 0, 'tarefa_aviso' => $cancelados['tarefa'] ?? null,
                'antes' => self::semDadosPessoais($antes),
            ], $usuarioId);
        }
        $nova = OportunidadeRepository::buscar($oportunidadeId);
        Eventos::aoMudarEtapa($nova, $de, $para);
        if ($reabertura !== null) {
            $nova['reabertura'] = $cancelados;
        }
        return $nova;
    }

    /**
     * Reabrir venda (decisão da usuária, 08/12/2026; o controller exige gestor, CSRF e confirmação): tira a oportunidade
     * da etapa do tipo ganho e a leva para a etapa ABERTA escolhida do mesmo funil. Faz o que a venda desfeita já fazia
     * (limpa valor, data e "presencial" da venda e fechado_em; cancela o pedido e os compromissos futuros ligados a ele,
     * com o motivo "Venda reaberta por <gestor>", e cria a tarefa de aviso), tudo na transação da mudança de etapa.
     * Linha do tempo: mudança de etapa marcada "venda_reaberta" com o resumo; auditoria venda_reaberta.
     * O Purchase da API de Conversões não é reenviado nem duplicado: a linha da venda é única por oportunidade
     * (event_id crm-{id}-venda) e enviado/falhou/enviando nunca voltam para a fila (Conversoes::avaliar).
     */
    public static function reabrirVenda(int $oportunidadeId, int $etapaId, array $x, int $usuarioId): array
    {
        $op = OportunidadeRepository::buscar($oportunidadeId);
        if (!$op) {
            throw new ErroValidacao('Oportunidade não encontrada.');
        }
        if ($op['etapa_tipo'] !== 'ganho') {
            throw new ErroValidacao('Esta oportunidade não está em venda fechada.');
        }
        $nome = (string) Db::valor('SELECT nome FROM usuarios WHERE id = ?', [$usuarioId]);
        $para = EtapaRepository::buscar($etapaId);
        // Só etapa ABERTA ativa do mesmo funil (a mesma etapa ganho não é "reabrir": moverEtapa não faria nada)
        if (!$para || (int) $para['funil_id'] !== (int) $op['funil_id'] || (int) $para['ativa'] !== 1 || $para['tipo'] !== 'aberta') {
            throw new ErroValidacao('Reabrir venda: escolha uma etapa aberta deste funil.', ['etapa_id']);
        }
        $motivo = 'Venda reaberta por ' . ($nome !== '' ? $nome : 'gestor') . ': a oportunidade voltou para a etapa "' . $para['nome'] . '".';
        return self::moverEtapa($oportunidadeId, $etapaId, $x, $usuarioId, true, ['motivo' => $motivo]);
    }

    /**
     * Ressalva 27: true quando a mudança sai de cancelado para aberta, perdido ou não qualificado e quem move não é
     * gestor ativo. Perfil lido do banco pelo id do usuário logado (nada vindo do navegador).
     */
    private static function canceladoSoGestor(string $deTipo, string $paraTipo, int $usuarioId): bool
    {
        if ($deTipo !== 'cancelado' || in_array($paraTipo, ['ganho', 'cancelado'], true)) {
            return false;
        }
        return !Db::valor("SELECT 1 FROM usuarios WHERE id = ? AND perfil = 'gestor' AND ativo = 1", [$usuarioId]);
    }

    /** Resumo da reabertura para a linha do tempo (sem dado pessoal). */
    private static function detalheReabertura(?array $c): string
    {
        if ($c === null) {
            return 'Sem pedido ativo: nada foi cancelado.';
        }
        $txt = 'Pedido #' . $c['pedido'] . ' cancelado (estava "' . (PedidoRepository::STATUS[$c['status']] ?? $c['status']) . '"); '
            . PainelFormato::plural((int) $c['compromissos'], 'compromisso futuro cancelado', 'compromissos futuros cancelados');
        return $txt . ($c['tarefa'] !== null ? '; tarefa de aviso criada.' : '.');
    }

    /** Salva os campos editáveis da ficha (aba Dados). */
    public static function salvarDados(int $oportunidadeId, array $d): void
    {
        $op = OportunidadeRepository::buscar($oportunidadeId);
        if (!$op) {
            throw new ErroValidacao('Oportunidade não encontrada.');
        }
        $prazo = trim((string) ($d['prazo_previsto'] ?? ''));
        if ($prazo !== '' && !Periodo::dataValida($prazo)) {
            throw new ErroValidacao('Prazo previsto inválido.');
        }
        $linha = self::idDaLista($d['linha_principal_id'] ?? null, 'linha');
        $origem = self::idDaLista($d['origem_id'] ?? null, 'origem');
        if (!$linha || !$origem) {
            throw new ErroValidacao('Linha principal e origem são obrigatórias.');
        }
        $mud = [
            'titulo' => self::texto($d['titulo'] ?? '', 150),
            'linha_principal_id' => $linha,
            'origem_id' => $origem,
            'tipo_produto_id' => self::idDaLista($d['tipo_produto_id'] ?? null, 'tipo_produto'),
            'situacao_imovel_id' => self::idDaLista($d['situacao_imovel_id'] ?? null, 'situacao_imovel'),
            'faixa_orcamento_id' => self::idDaLista($d['faixa_orcamento_id'] ?? null, 'faixa_orcamento'),
            'prazo_previsto' => $prazo !== '' ? $prazo : null,
            'arquiteto_parceiro' => self::texto($d['arquiteto_parceiro'] ?? '', 150),
            'concorrentes' => self::texto($d['concorrentes'] ?? '', 255),
            'is_teste' => !empty($d['is_teste']) ? 1 : 0,
        ];
        // Qualificado manual (null = não avaliado). Não muda dentro de etapa "não qualificado".
        if (array_key_exists('qualificado', $d) && $op['etapa_tipo'] !== 'nao_qualificado') {
            $q = (string) $d['qualificado'];
            $mud['qualificado'] = $q === '1' ? 1 : ($q === '0' ? 0 : null);
            // Lote 1 (1.4): "Sim" na ficha exige o checklist completo (quem já era qualificado continua)
            if ($mud['qualificado'] === 1 && (string) $op['qualificado'] !== '1' && !Qualificacao::completo($op)) {
                throw new ErroValidacao(Qualificacao::mensagemBloqueio($op), ['qualificado']);
            }
        }
        OportunidadeRepository::atualizar($oportunidadeId, $mud);
        $dadosAud = ['campos' => array_keys($mud)];
        // Etapa 6: registra só a passagem real para qualificado (a ficha sempre envia o campo, mudado ou não)
        if (array_key_exists('qualificado', $mud) && $mud['qualificado'] === 1 && (string) $op['qualificado'] !== '1') {
            $dadosAud['qualificou'] = true;
        }
        Auditoria::registrar('oportunidade_editada', 'oportunidades', $oportunidadeId, $dadosAud);
        Eventos::aoAtualizarOportunidade($oportunidadeId);
    }

    /** Recalcula o valor da venda pela soma dos ambientes (quando a oportunidade está ganha). */
    public static function recalcularVenda(int $oportunidadeId): void
    {
        $op = OportunidadeRepository::buscar($oportunidadeId);
        if ($op && $op['etapa_tipo'] === 'ganho') {
            $soma = AmbienteRepository::soma($oportunidadeId);
            if ($soma !== null && (float) $soma > 0) {
                OportunidadeRepository::atualizar($oportunidadeId, ['valor_venda' => $soma]);
                // Etapa 6: um único Purchase com o total; pendente acompanha o novo valor (enviado não é reenviado)
                Eventos::aoAtualizarOportunidade($oportunidadeId);
            }
        }
    }

    /** Depois de criar/alterar proposta: valor_orcamento = valor final da última versão enviada. */
    public static function sincronizarOrcamento(int $oportunidadeId): void
    {
        $ultima = PropostaRepository::ultimaEnviada($oportunidadeId);
        if ($ultima) {
            OportunidadeRepository::atualizar($oportunidadeId, [
                'valor_orcamento' => $ultima['valor_final'],
                'orcamento_enviado_em' => $ultima['enviada_em'],
            ]);
        }
    }

    /** Sugestão de funil pela linha: Cama → funil do tipo de produto Série; demais → Planejado. */
    public static function funilSugeridoPorLinha(): array
    {
        $mapa = [];
        $funis = Db::todas(
            "SELECT f.id, l.valor AS tipo FROM funis f LEFT JOIN listas l ON l.id = f.tipo_produto_id WHERE f.ativo = 1 ORDER BY f.ordem"
        );
        $porTipo = [];
        foreach ($funis as $f) {
            $porTipo[(string) $f['tipo']] ??= (int) $f['id'];
        }
        foreach (ListaRepository::doTipo('linha', true) as $l) {
            $tipo = mb_strtolower($l['valor']) === 'cama' ? 'Série' : 'Planejado';
            $mapa[(int) $l['id']] = $porTipo[$tipo] ?? ($funis[0]['id'] ?? null);
        }
        return $mapa;
    }

    // ---------------- Apoio ----------------

    /** A etapa marca qualificado? (marcador, ou ordem igual/maior que a 1ª etapa com marcador no funil) */
    public static function etapaQualifica(array $etapa): bool
    {
        if ((int) $etapa['marca_qualificado'] === 1) {
            return true;
        }
        $ordemQual = Db::valor('SELECT MIN(ordem) FROM etapas WHERE funil_id = ? AND marca_qualificado = 1', [(int) $etapa['funil_id']]);
        return $ordemQual !== null && (int) $etapa['ordem'] > (int) $ordemQual;
    }

    public static function idDaLista(mixed $id, string $tipo, bool $soAtivos = false): ?int
    {
        if ($id === null || $id === '' || !is_scalar($id) || !ctype_digit((string) $id)) {
            return null;
        }
        $item = ListaRepository::buscar((int) $id);
        if (!$item || $item['tipo'] !== $tipo || ($soAtivos && (int) $item['ativo'] !== 1)) {
            return null;
        }
        return (int) $id;
    }

    /** Converte "1.234,56" ou "1234.56" em "1234.56" (ou null). */
    public static function valor(mixed $v): ?string
    {
        if ($v === null || $v === '' || !is_scalar($v)) {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            $s = number_format((float) $v, 2, '.', '');
        } else {
            $s = trim(preg_replace('/^R\$\s*/u', '', trim((string) $v)) ?? '');
            if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $s) || preg_match('/^\d+,\d{1,2}$/', $s)) {
                $s = str_replace(['.', ','], ['', '.'], $s); // formato brasileiro: 1.234,56
            } elseif (!preg_match('/^\d+(\.\d{1,2})?$/', $s)) {
                return null; // qualquer outro formato é recusado, sem adivinhar
            }
        }
        if ((float) $s < 0 || (float) $s > 9999999999.99) {
            return null;
        }
        return number_format((float) $s, 2, '.', '');
    }

    private static function motivoObrigatorio(array $x, string $tipoLista, array $exige = ['motivo_id']): int
    {
        $id = self::idDaLista($x['motivo_id'] ?? null, $tipoLista, true);
        if (!$id) {
            throw new ErroValidacao('Escolha o motivo.', $exige);
        }
        return $id;
    }

    /** Motivo "Outro" exige texto. */
    private static function obsSeOutro(array $x, int $motivoId, array $exige = ['motivo_id', 'motivo_obs']): ?string
    {
        $obs = trim((string) ($x['motivo_obs'] ?? ''));
        $item = ListaRepository::buscar($motivoId);
        if ($item && mb_strtolower($item['valor']) === 'outro' && $obs === '') {
            throw new ErroValidacao('Descreva o motivo (opção "Outro").', array_values(array_unique(array_merge($exige, ['motivo_obs']))));
        }
        return $obs !== '' ? mb_substr($obs, 0, 255) : null;
    }

    private static function texto(mixed $v, int $max): ?string
    {
        $s = trim((string) $v);
        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    private static function tipoAnotacaoNota(): ?int
    {
        $id = Db::valor("SELECT id FROM listas WHERE tipo = 'tipo_anotacao' AND ativo = 1 ORDER BY ordem LIMIT 1");
        return $id === null ? null : (int) $id;
    }

    /**
     * Etapa 9 (decisão da usuária): troca o responsável (vendedor) do lead. Só o gestor chama (o controller confere).
     * - Passam para o novo vendedor SÓ as tarefas PENDENTES do lead que estavam atribuídas ao vendedor anterior (ajuste da
     *   usuária, 08/12/2026). Tarefas do gestor, de outros usuários e sem responsável continuam com quem estavam.
     * - Os compromissos ainda agendados e futuros do lead que eram do vendedor anterior passam para o novo (o anterior perde o acesso ao lead).
     * - Tarefas concluídas, anotações, histórico e conversas ficam como estão; o novo responsável enxerga tudo pelo
     *   escopo do lead (Acesso::escopoTarefas, escopoConversas, escopoCompromissos, escopoPedidos).
     * - A conversa do WhatsApp acompanha (OportunidadeRepository::aoTrocarVendedor, Etapa 4).
     * - Grava historico_responsavel (linha do tempo) e auditoria vendedor_trocado (de quem, para quem, quem fez).
     * Devolve ['tarefas' => n, 'compromissos' => n, 'de' => id|null, 'para' => id].
     */
    public static function trocarVendedor(int $oportunidadeId, int $novo, int $usuarioId): array
    {
        $u = Db::linha("SELECT id, nome FROM usuarios WHERE id = ? AND ativo = 1 AND perfil IN ('gestor','vendedor','comercial')", [$novo]);
        if (!$u) {
            throw new ErroValidacao('Escolha um usuário ativo.', ['vendedor_id']);
        }
        $r = Db::transacao(static function () use ($oportunidadeId, $novo, $usuarioId): array {
            $op = Db::linha('SELECT id, vendedor_id FROM oportunidades WHERE id = ? AND excluido_em IS NULL FOR UPDATE', [$oportunidadeId]);
            if (!$op) {
                throw new ErroValidacao('Oportunidade não encontrada.');
            }
            $antes = $op['vendedor_id'] !== null ? (int) $op['vendedor_id'] : null;
            if ($antes === $novo) {
                throw new ErroValidacao('Este usuário já é o responsável pelo lead.', ['vendedor_id']);
            }
            OportunidadeRepository::atualizar($oportunidadeId, ['vendedor_id' => $novo]);
            $tarefas = 0;
            $compromissos = 0;
            if ($antes !== null) {
                $tarefas = Db::q(
                    'UPDATE tarefas SET usuario_id = ?, atualizado_em = ? WHERE oportunidade_id = ? AND concluida_em IS NULL AND cancelada_em IS NULL AND usuario_id = ?',
                    [$novo, agora_utc(), $oportunidadeId, $antes]
                )->rowCount();
                $compromissos = Db::q(
                    "UPDATE compromissos SET responsavel = ?, atualizado_em = ? WHERE oportunidade_id = ? AND status = 'agendado' AND inicio >= ? AND responsavel = ?",
                    [$novo, agora_utc(), $oportunidadeId, agora_utc(), $antes]
                )->rowCount();
                // Novo dono comercial não vê o financeiro: as tarefas de parcela vão para um gestor.
                Financeiro::parcelasDoComercialParaGestor($novo);
            }
            // Avisos (sino) do vendedor anterior sobre este lead mostram nome do cliente: saem junto com o acesso.
            // Gestor continua vendo tudo, então os avisos dele ficam.
            if ($antes !== null && Db::valor("SELECT 1 FROM usuarios WHERE id = ? AND perfil IN ('vendedor','comercial')", [$antes])) {
                Db::q('DELETE FROM notificacoes WHERE usuario_id = ? AND oportunidade_id = ?', [$antes, $oportunidadeId]);
            }
            Db::q(
                'INSERT INTO historico_responsavel (oportunidade_id, vendedor_de, vendedor_para, usuario_id, tarefas_movidas, compromissos_movidos, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$oportunidadeId, $antes, $novo, $usuarioId, $tarefas, $compromissos, agora_utc()]
            );
            return ['tarefas' => $tarefas, 'compromissos' => $compromissos, 'de' => $antes, 'para' => $novo];
        });
        Auditoria::registrar('vendedor_trocado', 'oportunidades', $oportunidadeId, [
            'vendedor_antes' => $r['de'], 'vendedor_depois' => $r['para'], 'tarefas_movidas' => $r['tarefas'], 'compromissos_movidos' => $r['compromissos'],
        ], $usuarioId);
        PainelCache::limpar(); // os painéis do vendedor anterior e do novo mudam na hora
        return $r;
    }

    /** Auditoria guarda só valores, nunca nome/telefone. */
    private static function semDadosPessoais(array $a): array
    {
        unset($a['motivo_obs']);
        return $a;
    }
}
