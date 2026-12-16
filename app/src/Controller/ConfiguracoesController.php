<?php
// Configurações (só gestor): funis e etapas, listas, horário comercial e dados da empresa.
declare(strict_types=1);

final class ConfiguracoesController
{
    public const ABAS = ['funis' => 'Funis e etapas', 'listas' => 'Listas', 'horario' => 'Horário comercial', 'empresa' => 'Dados da empresa', 'automacoes' => 'Automações', 'vendas' => 'Padrões de venda', 'whatsapp' => 'WhatsApp', 'meta' => 'Anúncios Meta', 'conversoes' => 'Conversões', 'metas' => 'Metas e painéis', 'posvenda' => 'Pós-venda', 'saude' => 'Saúde do sistema'];
    public const DIAS = ['seg' => 'Segunda', 'ter' => 'Terça', 'qua' => 'Quarta', 'qui' => 'Quinta', 'sex' => 'Sexta', 'sab' => 'Sábado', 'dom' => 'Domingo'];
    public const FUSOS = [
        'America/Sao_Paulo' => 'Brasília (America/Sao_Paulo)',
        'America/Manaus' => 'Manaus (America/Manaus)',
        'America/Cuiaba' => 'Cuiabá (America/Cuiaba)',
        'America/Fortaleza' => 'Fortaleza (America/Fortaleza)',
        'America/Recife' => 'Recife (America/Recife)',
        'America/Belem' => 'Belém (America/Belem)',
        'America/Rio_Branco' => 'Rio Branco (America/Rio_Branco)',
        'America/Noronha' => 'Fernando de Noronha (America/Noronha)',
    ];
    /** Nome amigável do fuso para a tela: "Horário de Brasília", "Horário de Manaus"... (nunca o identificador técnico). */
    public static function rotuloFuso(string $id): string
    {
        $rotulo = self::FUSOS[$id] ?? '';
        $cidade = $rotulo !== '' ? trim((string) strstr($rotulo, ' (', true)) : '';
        return $cidade !== '' ? 'Horário de ' . $cidade : 'Horário da loja';
    }

    private const CAMPOS_EMPRESA = [
        'empresa_nome' => 120, 'empresa_cnpj' => 18, 'empresa_whatsapp' => 20, 'empresa_email' => 190,
        'empresa_endereco' => 255, 'empresa_cidade' => 100, 'empresa_uf' => 2,
    ];

    public static function index(): void
    {
        Acesso::exigirGestor();
        $aba = is_string($_GET['aba'] ?? null) && isset(self::ABAS[$_GET['aba']]) ? $_GET['aba'] : 'funis';
        $dados = ['titulo' => 'Configurações', 'menuAtivo' => 'configuracoes', 'aba' => $aba, 'usaSortable' => in_array($aba, ['funis', 'listas'], true)];

        if ($aba === 'funis') {
            $funis = FunilRepository::todos();
            $funilId = (int) ($_GET['funil'] ?? 0);
            $ids = array_map(static fn($f) => (int) $f['id'], $funis);
            if (!in_array($funilId, $ids, true)) {
                $funilId = $ids[0] ?? 0;
            }
            $dados += [
                'funis' => $funis,
                'funilId' => $funilId,
                'etapas' => $funilId ? EtapaRepository::doFunil($funilId) : [],
                'tiposProduto' => ListaRepository::doTipo('tipo_produto'),
            ];
        } elseif ($aba === 'listas') {
            $tipo = is_string($_GET['tipo'] ?? null) && isset(ListaRepository::TIPOS[$_GET['tipo']]) ? $_GET['tipo'] : 'linha';
            $dados += ['tipo' => $tipo, 'itens' => ListaRepository::doTipo($tipo)];
        } elseif ($aba === 'horario') {
            $horario = json_decode((string) ConfiguracaoRepository::get('horario_comercial', '{}'), true);
            $dados += [
                'horario' => is_array($horario) ? $horario : [],
                'fuso' => (string) ConfiguracaoRepository::get('fuso_horario', 'America/Sao_Paulo'),
                'alertaMin' => (string) ConfiguracaoRepository::get('alerta_sem_atendimento_min', '10'),
            ];
        } elseif ($aba === 'automacoes') {
            // Depois de um erro, a tela volta com o que a pessoa digitou (não com o salvo)
            $cfgTela = Automacoes::config();
            $digitado = Flash::antigos()['automacoes'] ?? null;
            if (is_array($digitado)) {
                foreach ($cfgTela as $k => $v) {
                    if (isset($digitado[$k]) && is_array($digitado[$k])) {
                        $cfgTela[$k] = array_merge($v, array_intersect_key($digitado[$k], $v));
                    }
                }
            }
            $dados += ['cfg' => $cfgTela, 'alertaMin' => Automacoes::minutosAlerta(),
                       'ultimoCron' => ConfiguracaoRepository::get('cron_ultima_execucao')];
        } elseif ($aba === 'whatsapp') {
            $dados += WhatsappConfigController::dadosAba() + ['scriptsExtras' => ['js/coexistencia.js']];
            Resposta::permitirFacebookSdk(); // cadastro da Coexistência (SDK da Meta só nesta aba)
        } elseif ($aba === 'conversoes') {
            $dados += ConversoesController::dadosAba();
        } elseif ($aba === 'metas') {
            $dados += PaineisController::dadosAba();
        } elseif ($aba === 'vendas') {
            // Lote 1 (v1.1.0): padrões de negócio (vendedor padrão, checklist de qualificação)
            $dados += PadroesVendaController::dadosAba();
        } elseif ($aba === 'posvenda') {
            // Etapa 9: link de avaliação do Google usado nas tarefas da pós-montagem e na ficha do pedido
            $dados += ['linkGoogle' => (string) ConfiguracaoRepository::get('posvenda_link_google', '')];
        } elseif ($aba === 'saude') {
            // Etapa 8: rotinas, webhook, conversões com falha, tokens (nunca o valor) e espaço usado. Só leitura.
            $dados += SaudeSistema::dados();
        } elseif ($aba === 'meta') {
            $dados += MetaAdsConfigController::dadosAba() + ['scriptsExtras' => ['js/campanhas.js']];
        } else {
            $empresa = [];
            foreach (array_keys(self::CAMPOS_EMPRESA) as $c) {
                $empresa[$c] = (string) ConfiguracaoRepository::get($c, '');
            }
            $dados += ['empresa' => $empresa];
        }
        View::render('configuracoes/index', $dados);
    }

    // ---------------- Funis ----------------

    public static function salvarFunil(): void
    {
        Acesso::exigirGestor();
        $id = post_int('id');
        $nome = post_texto('nome', 80);
        $tipoProdutoId = self::idDaLista(post_int('tipo_produto_id'), 'tipo_produto');
        $ativo = post_bool('ativo');
        if ($nome === '') {
            self::voltar('funis', $id, 'Informe o nome do funil.');
        }
        if ($id) {
            $funil = FunilRepository::buscar($id) ?? self::voltar('funis', null, 'Funil não encontrado.');
            $erro = $ativo === 0 && (int) $funil['ativo'] === 1 ? FunilService::erroAoDesativarFunil($id) : null;
            if ($erro !== null) {
                self::voltar('funis', $id, $erro);
            }
            FunilRepository::atualizar($id, $nome, $tipoProdutoId, $ativo);
            Auditoria::registrar('funil_editado', 'funis', $id, ['antes' => $funil['nome'], 'depois' => $nome, 'ativo' => $ativo]);
            Flash::sucesso('Funil salvo.');
        } else {
            $id = FunilService::criarComEtapasPadrao($nome, $tipoProdutoId);
            Auditoria::registrar('funil_criado', 'funis', $id, ['nome' => $nome]);
            Flash::sucesso('Funil criado com as etapas básicas. Ajuste as etapas abaixo.');
        }
        PainelCache::limpar(); // muda os números ou nomes dos painéis
        redirecionar('/configuracoes?aba=funis&funil=' . $id);
    }

    // ---------------- Etapas ----------------

    public static function salvarEtapa(): void
    {
        Acesso::exigirGestor();
        $id = post_int('id');
        $funilId = (int) post_int('funil_id');
        if (!FunilRepository::buscar($funilId)) {
            self::voltar('funis', null, 'Funil não encontrado.');
        }
        $d = [
            'nome' => post_texto('nome', 80),
            'tipo' => post_texto('tipo', 20),
            'cor' => strtolower(post_texto('cor', 7)),
            'probabilidade' => post_int('probabilidade'),
            'exige_valor_orcamento' => post_bool('exige_valor_orcamento'),
            'exige_motivo' => post_bool('exige_motivo'),
            'marca_qualificado' => post_bool('marca_qualificado'),
            'dias_parada' => post_texto('dias_parada', 3) === '' ? null : post_int('dias_parada'),
            'ativa' => post_bool('ativa'),
        ];
        $erros = [];
        if ($d['dias_parada'] !== null && ($d['dias_parada'] < 1 || $d['dias_parada'] > 365)) {
            $erros[] = 'o alerta de parada deve ser de 1 a 365 dias (ou vazio)';
        }
        if ($d['nome'] === '') {
            $erros[] = 'informe o nome';
        }
        if (!isset(EtapaRepository::TIPOS[$d['tipo']])) {
            $erros[] = 'escolha um tipo válido';
        }
        if (!preg_match('/^#[0-9a-f]{6}$/', $d['cor'])) {
            $erros[] = 'escolha uma cor válida';
        }
        if ($d['probabilidade'] === null || $d['probabilidade'] < 0 || $d['probabilidade'] > 100) {
            $erros[] = 'a probabilidade deve ser de 0 a 100';
        }
        if ($erros) {
            self::voltar('funis', $funilId, 'Não foi possível salvar a etapa: ' . implode(', ', $erros) . '.');
        }

        if ($id) {
            $etapa = EtapaRepository::buscar($id);
            if (!$etapa || (int) $etapa['funil_id'] !== $funilId) {
                self::voltar('funis', $funilId, 'Etapa não encontrada.');
            }
            $erro = FunilService::erroAoAlterarEtapa($etapa, $d);
            if ($erro !== null) {
                self::voltar('funis', $funilId, $erro);
            }
            EtapaRepository::atualizar($id, $d);
            Auditoria::registrar('etapa_editada', 'etapas', $id, ['antes' => self::resumoEtapa($etapa), 'depois' => $d]);
            Flash::sucesso('Etapa "' . $d['nome'] . '" salva.');
        } else {
            $id = EtapaRepository::criar($funilId, $d);
            Auditoria::registrar('etapa_criada', 'etapas', $id, $d);
            Flash::sucesso('Etapa "' . $d['nome'] . '" criada no fim do funil. Arraste para a posição certa.');
        }
        PainelCache::limpar(); // muda os números ou nomes dos painéis
        redirecionar('/configuracoes?aba=funis&funil=' . $funilId);
    }

    /** POST JSON: { funil_id, ids: [..] } */
    public static function ordenarEtapas(): void
    {
        Acesso::exigirGestor();
        $j = Requisicao::json();
        $funilId = (int) ($j['funil_id'] ?? 0);
        $ids = self::listaIds($j['ids'] ?? null);
        if (!FunilRepository::buscar($funilId) || $ids === null) {
            Resposta::json(['ok' => false, 'erro' => 'Dados inválidos.'], 422);
        }
        $doFunil = array_map(static fn($e) => (int) $e['id'], EtapaRepository::doFunil($funilId));
        sort($doFunil);
        $enviados = $ids;
        sort($enviados);
        if ($doFunil !== $enviados) {
            Resposta::json(['ok' => false, 'erro' => 'A lista de etapas mudou. Recarregue a página.'], 409);
        }
        EtapaRepository::ordenar($funilId, $ids);
        Auditoria::registrar('etapas_ordenadas', 'funis', $funilId, ['ordem' => $ids]);
        PainelCache::limpar(); // muda os números ou nomes dos painéis
        Resposta::json(['ok' => true]);
    }

    // ---------------- Listas ----------------

    public static function salvarLista(): void
    {
        Acesso::exigirGestor();
        $id = post_int('id');
        $tipo = post_texto('tipo', 40);
        if (!isset(ListaRepository::TIPOS[$tipo])) {
            self::voltar('listas', null, 'Tipo de lista inválido.');
        }
        $valor = post_texto('valor', 120);
        $ativo = $id ? post_bool('ativo') : 1;
        $margem = null;
        if (in_array($tipo, ['linha', 'tipo_produto'], true)) { // margem da linha e, desde 16/12/2026, do tipo de produto (segmento)
            $m = str_replace(',', '.', post_texto('margem_percentual', 10));
            if ($m !== '') {
                if (!is_numeric($m) || (float) $m < 0 || (float) $m > 100) {
                    self::voltarLista($tipo, 'A margem deve ser um número de 0 a 100.');
                }
                $margem = number_format((float) $m, 2, '.', '');
            }
        }
        if ($valor === '') {
            self::voltarLista($tipo, 'Informe o nome do item.');
        }
        if (ListaRepository::existeValor($tipo, $valor, $id)) {
            self::voltarLista($tipo, 'Já existe um item "' . $valor . '" nesta lista.');
        }
        if ($id) {
            $item = ListaRepository::buscar($id);
            if (!$item || $item['tipo'] !== $tipo) {
                self::voltarLista($tipo, 'Item não encontrado.');
            }
            ListaRepository::atualizar($id, $valor, $ativo, $margem);
            Auditoria::registrar('lista_editada', 'listas', $id, ['antes' => $item['valor'], 'depois' => $valor, 'ativo' => $ativo, 'margem' => $margem]);
            Flash::sucesso('Item salvo.');
        } else {
            $id = ListaRepository::criar($tipo, $valor, $margem);
            Auditoria::registrar('lista_criada', 'listas', $id, ['tipo' => $tipo, 'valor' => $valor]);
            Flash::sucesso('Item "' . $valor . '" adicionado.');
        }
        PainelCache::limpar(); // margem, nome e ativo das linhas/origens/motivos mudam os painéis
        redirecionar('/configuracoes?aba=listas&tipo=' . $tipo);
    }

    /** POST JSON: { tipo, ids: [..] } */
    public static function ordenarLista(): void
    {
        Acesso::exigirGestor();
        $j = Requisicao::json();
        $tipo = is_string($j['tipo'] ?? null) ? $j['tipo'] : '';
        $ids = self::listaIds($j['ids'] ?? null);
        if (!isset(ListaRepository::TIPOS[$tipo]) || $ids === null) {
            Resposta::json(['ok' => false, 'erro' => 'Dados inválidos.'], 422);
        }
        $doTipo = array_map(static fn($e) => (int) $e['id'], ListaRepository::doTipo($tipo));
        sort($doTipo);
        $enviados = $ids;
        sort($enviados);
        if ($doTipo !== $enviados) {
            Resposta::json(['ok' => false, 'erro' => 'A lista mudou. Recarregue a página.'], 409);
        }
        ListaRepository::ordenar($tipo, $ids);
        Auditoria::registrar('lista_ordenada', 'listas', null, ['tipo' => $tipo]);
        PainelCache::limpar(); // muda os números ou nomes dos painéis
        Resposta::json(['ok' => true]);
    }

    // ---------------- Horário e empresa ----------------

    public static function salvarHorario(): void
    {
        Acesso::exigirGestor();
        $horario = [];
        foreach (array_keys(self::DIAS) as $dia) {
            if (post_bool("{$dia}_aberto") === 0) {
                $horario[$dia] = null;
                continue;
            }
            $abre = post_texto("{$dia}_abre", 5);
            $fecha = post_texto("{$dia}_fecha", 5);
            $re = '/^([01]\d|2[0-3]):[0-5]\d$/';
            if (!preg_match($re, $abre) || !preg_match($re, $fecha) || $abre >= $fecha) {
                self::voltar('horario', null, 'Confira o horário de ' . self::DIAS[$dia] . ': a abertura deve ser antes do fechamento.');
            }
            $horario[$dia] = [$abre, $fecha];
        }
        if (!array_filter($horario)) {
            // Sem nenhum dia aberto o alerta de lead sem atendimento nunca dispararia
            self::voltar('horario', null, 'Deixe pelo menos um dia aberto: o alerta de lead sem atendimento conta só o horário comercial.');
        }
        $fuso = post_texto('fuso_horario', 60);
        if (!isset(self::FUSOS[$fuso])) {
            self::voltar('horario', null, 'Escolha um fuso horário da lista.');
        }
        $alerta = post_int('alerta_sem_atendimento_min');
        if ($alerta === null || $alerta < 1 || $alerta > 240) {
            self::voltar('horario', null, 'O alerta de lead sem atendimento deve ser de 1 a 240 minutos.');
        }
        ConfiguracaoRepository::set('horario_comercial', json_encode($horario));
        ConfiguracaoRepository::set('fuso_horario', $fuso);
        ConfiguracaoRepository::set('alerta_sem_atendimento_min', (string) $alerta);
        Auditoria::registrar('horario_editado', 'configuracoes', null, ['horario' => $horario, 'fuso' => $fuso, 'alerta_min' => $alerta]);
        PainelCache::limpar(); // fuso (dia local) e prazo do alerta mudam os painéis
        Flash::sucesso('Horário comercial salvo.');
        redirecionar('/configuracoes?aba=horario');
    }

    /** Automações: liga/desliga e prazos. */
    public static function salvarAutomacoes(): void
    {
        Acesso::exigirGestor();
        $cfg = Automacoes::PADRAO;
        foreach (array_keys($cfg) as $k) {
            $cfg[$k]['ativo'] = post_bool($k . '_ativo') === 1;
        }
        $digitado = $cfg;
        $digitado['orcamento']['dias'] = post_texto('orcamento_dias', 60);
        foreach ([['atendimento', 'escalonar_min'], ['proposta_vencendo', 'dias'], ['parada', 'dias'], ['prazo_imovel', 'dias'], ['recompra', 'dias']] as [$r, $c]) {
            $digitado[$r][$c] = post_texto($r . '_' . $c, 10);
        }
        $digitado['resumo_diario']['hora'] = post_texto('resumo_diario_hora', 5);
        Flash::guardarAntigos(['automacoes' => $digitado]);
        $dias = [];
        foreach (preg_split('/[\s,;]+/', post_texto('orcamento_dias', 60), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $d) {
            if (!ctype_digit($d) || (int) $d < 1 || (int) $d > 365) {
                self::voltar('automacoes', null, 'Dias do follow-up do orçamento: use números de 1 a 365 separados por vírgula (ex.: 1, 3, 7, 15).');
            }
            $dias[] = (int) $d;
        }
        $dias = array_values(array_unique($dias));
        sort($dias);
        if (!$dias || count($dias) > 10) {
            self::voltar('automacoes', null, 'Informe de 1 a 10 prazos para o follow-up do orçamento.');
        }
        $cfg['orcamento']['dias'] = $dias;
        $numeros = [
            ['atendimento', 'escalonar_min', 'O escalonamento por e-mail', 1, 1440],
            ['proposta_vencendo', 'dias', 'O aviso de proposta vencendo', 0, 60],
            ['parada', 'dias', 'O alerta de oportunidade parada', 1, 365],
            ['prazo_imovel', 'dias', 'O aviso do prazo do imóvel', 1, 365],
            ['recompra', 'dias', 'A tarefa de recompra', 1, 1095],
        ];
        foreach ($numeros as [$regra, $campo, $rotulo, $min, $max]) {
            $v = post_int($regra . '_' . $campo);
            if ($v === null || $v < $min || $v > $max) {
                self::voltar('automacoes', null, "$rotulo deve ficar entre $min e $max.");
            }
            $cfg[$regra][$campo] = $v;
        }
        $hora = post_texto('resumo_diario_hora', 5);
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) {
            self::voltar('automacoes', null, 'Informe o horário do resumo diário (ex.: 07:30).');
        }
        $cfg['resumo_diario']['hora'] = $hora;
        if ($cfg['atendimento']['escalonar_min'] <= Automacoes::minutosAlerta()) {
            self::voltar('automacoes', null, 'O escalonamento por e-mail deve ser maior que o alerta de ' . Automacoes::minutosAlerta() . ' min (Horário comercial).');
        }
        Flash::antigos(); // salvou: descarta o que foi guardado para o caso de erro
        ConfiguracaoRepository::set('automacoes', json_encode($cfg));
        Automacoes::limparCache();
        Auditoria::registrar('automacoes_editadas', 'configuracoes', null, $cfg);
        Flash::sucesso('Automações salvas.');
        redirecionar('/configuracoes?aba=automacoes');
    }

    /** Etapa 9 (só gestor): link de avaliação do Google. Vazio = sem link; só https. */
    public static function salvarPosVenda(): void
    {
        Acesso::exigirGestor();
        $link = post_texto('posvenda_link_google', 500);
        if ($link !== '') {
            $partes = parse_url($link);
            if (!filter_var($link, FILTER_VALIDATE_URL) || ($partes['scheme'] ?? '') !== 'https' || empty($partes['host'])
                || isset($partes['user']) || isset($partes['pass']) || preg_match('/\s/', $link)) {
                self::voltar('posvenda', null, 'Informe o link completo, começando com https://.');
            }
        }
        ConfiguracaoRepository::set('posvenda_link_google', $link);
        Auditoria::registrar('posvenda_config', 'configuracoes', null, ['link_preenchido' => $link !== '']);
        Flash::sucesso($link !== '' ? 'Link de avaliação salvo.' : 'Link de avaliação removido.');
        redirecionar('/configuracoes?aba=posvenda');
    }

    public static function salvarEmpresa(): void
    {
        Acesso::exigirGestor();
        $v = [];
        foreach (self::CAMPOS_EMPRESA as $campo => $max) {
            $v[$campo] = post_texto($campo, $max);
        }
        $v['empresa_uf'] = strtoupper($v['empresa_uf']);
        if ($v['empresa_nome'] === '') {
            self::voltar('empresa', null, 'Informe o nome da empresa.');
        }
        if ($v['empresa_email'] !== '' && !filter_var($v['empresa_email'], FILTER_VALIDATE_EMAIL)) {
            self::voltar('empresa', null, 'O e-mail da empresa não é válido.');
        }
        if ($v['empresa_uf'] !== '' && !preg_match('/^[A-Z]{2}$/', $v['empresa_uf'])) {
            self::voltar('empresa', null, 'A UF deve ter 2 letras (ex.: SP).');
        }
        $digitosZap = preg_replace('/\D/', '', $v['empresa_whatsapp']);
        if ($v['empresa_whatsapp'] !== '' && (strlen($digitosZap) < 12 || strlen($digitosZap) > 13)) {
            self::voltar('empresa', null, 'Informe o WhatsApp com 55 + DDD + número (ex.: 55 11 99999-8888).');
        }
        $digitosCnpj = preg_replace('/\D/', '', $v['empresa_cnpj']);
        if ($v['empresa_cnpj'] !== '' && strlen($digitosCnpj) !== 14) {
            self::voltar('empresa', null, 'O CNPJ deve ter 14 números.');
        }
        foreach ($v as $k => $valor) {
            ConfiguracaoRepository::set($k, $valor);
        }
        Auditoria::registrar('empresa_editada', 'configuracoes');
        Flash::sucesso('Dados da empresa salvos.');
        redirecionar('/configuracoes?aba=empresa');
    }

    // ---------------- Apoio ----------------

    private static function voltar(string $aba, ?int $funilId, string $erro): never
    {
        Flash::erro($erro);
        redirecionar('/configuracoes?aba=' . $aba . ($funilId ? '&funil=' . $funilId : ''));
    }

    private static function voltarLista(string $tipo, string $erro): never
    {
        Flash::erro($erro);
        redirecionar('/configuracoes?aba=listas&tipo=' . $tipo);
    }

    /** Confere se o ID pertence à lista do tipo indicado. */
    private static function idDaLista(?int $id, string $tipo): ?int
    {
        if (!$id) {
            return null;
        }
        $item = ListaRepository::buscar($id);
        return $item && $item['tipo'] === $tipo ? $id : null;
    }

    /** Lista de IDs inteiros positivos e sem repetição, ou null. */
    private static function listaIds(mixed $ids): ?array
    {
        if (!is_array($ids) || count($ids) === 0 || count($ids) > 200) {
            return null;
        }
        $saida = [];
        foreach ($ids as $id) {
            if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
                return null;
            }
            $saida[] = (int) $id;
        }
        return count(array_unique($saida)) === count($saida) ? $saida : null;
    }

    private static function resumoEtapa(array $e): array
    {
        return array_intersect_key($e, array_flip(['nome', 'tipo', 'cor', 'probabilidade', 'exige_valor_orcamento', 'exige_motivo', 'marca_qualificado', 'ativa']));
    }
}
