<?php
// Ficha da oportunidade (painel lateral do Kanban e página inteira).
$id = (int) $op['id'];
$base = url('/oportunidades/' . $id);
$etapaAtual = null;
foreach ($etapas as $e) {
    if ((int) $e['id'] === (int) $op['etapa_id']) {
        $etapaAtual = $e;
    }
}
$somaAmb = AmbienteRepository::soma($id);
$tarefasOp = TarefaRepository::daOportunidade($id);
$pendentesOp = count(array_filter($tarefasOp, static fn($t) => $t['concluida_em'] === null));
$suf = 'f' . $id; // sufixo para IDs únicos na página
// Etapa 9: compromissos agendados que ainda vão acontecer (selo da aba)
$proximosOp = count(array_filter($compromissosOp ?? [], static fn($c) => $c['status'] === 'agendado' && $c['inicio'] >= agora_utc()));
?>
<div class="ficha" data-ficha="<?= $id ?>" data-titulo="<?= h($contato['nome']) ?>">
  <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
    <div class="flex-grow-1">
      <div class="h5 mb-0"><?= h($contato['nome']) ?></div>
      <div class="small text-body-secondary"><?= h(Telefone::formatar($contato['whatsapp'])) ?> · <?= h($op['funil_nome']) ?> · criado em <?= h(data_br($op['criado_em'], 'd/m/Y')) ?></div>
    </div>
    <?php if (!empty($conversa)): ?>
    <a class="btn btn-success" href="<?= h(url('/conversas?c=' . (int) $conversa['id'])) ?>"><i class="bi bi-chat-dots" aria-hidden="true"></i> Abrir conversa</a>
    <?php elseif (!empty($conversaContato)): ?>
    <a class="btn btn-outline-success" href="<?= h(url('/conversas?c=' . (int) $conversaContato)) ?>"><i class="bi bi-chat-dots" aria-hidden="true"></i> Ver conversa do contato</a>
    <?php else: ?>
    <a class="btn btn-success" href="<?= h(Telefone::linkWhatsapp($contato['whatsapp'])) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp" aria-hidden="true"></i> Abrir no WhatsApp</a>
    <?php endif; ?>
  </div>

  <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
    <div class="flex-grow-1">
      <label class="form-label small mb-1" for="etapa<?= $suf ?>">Etapa</label>
      <select class="form-select" id="etapa<?= $suf ?>" data-ficha-mover="<?= $id ?>" data-etapa-atual="<?= (int) $op['etapa_id'] ?>" data-orcamento="<?= h((string) $op['valor_orcamento']) ?>">
        <?php foreach ($etapas as $e): ?>
        <option value="<?= (int) $e['id'] ?>"<?= (int) $e['id'] === (int) $op['etapa_id'] ? ' selected' : '' ?>
          data-etapa='<?= h(json_encode(['id' => (int) $e['id'], 'nome' => $e['nome'], 'tipo' => $e['tipo'], 'orc' => (int) $e['exige_valor_orcamento'], 'mot' => (int) $e['exige_motivo']], JSON_UNESCAPED_UNICODE)) ?>'><?= h($e['nome']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="small text-body-secondary pb-2">
      <?= $op['etapa_alterada_em'] ? 'na etapa ' . h(Tempo::ha($op['etapa_alterada_em'])) : '' ?>
    </div>
  </div>
  <?php if ($op['etapa_tipo'] === 'ganho' || $op['etapa_tipo'] === 'cancelado'): ?>
  <div class="alert <?= $op['etapa_tipo'] === 'ganho' ? 'alert-success' : 'alert-secondary' ?> py-2">
    Venda de <?= h(moeda($op['valor_venda'])) ?> em <?= h($op['data_venda'] ? date('d/m/Y', strtotime($op['data_venda'])) : '') ?><?= (int) $op['venda_presencial'] ? ' (presencial)' : '' ?>.
    <?php if ($op['etapa_tipo'] === 'cancelado'): ?> Cancelada em <?= h(data_br($op['cancelado_em'], 'd/m/Y')) ?>.<?php endif; ?>
    <?php if ($op['etapa_tipo'] === 'cancelado' && !Acesso::ehGestor()): /* Ressalva 27: só o gestor tira de cancelada (o servidor também exige) */ ?>
    <?php $etapaGanho = array_values(array_filter($etapas, static fn($e) => $e['tipo'] === 'ganho' && (int) $e['ativa'] === 1))[0]['nome'] ?? null; /* nome real (o gestor pode renomear) */ ?>
    <div class="small mt-1"><?= h(OportunidadeService::MSG_CANCELADA_SO_GESTOR) ?><?= $etapaGanho !== null ? ' Se o cliente refez a compra, mova para "' . h($etapaGanho) . '".' : '' ?></div>
    <?php endif; ?>
    <?php if ($op['etapa_tipo'] === 'ganho'): ?>
    <?php $etapaCancelada = array_values(array_filter($etapas, static fn($e) => $e['tipo'] === 'cancelado' && (int) $e['ativa'] === 1))[0]['nome'] ?? null; /* nome real (o gestor pode renomear) */ ?>
    <div class="small mt-1">Venda fechada só pode ser cancelada<?= $etapaCancelada !== null ? ' (etapa "' . h($etapaCancelada) . '")' : '' ?>. Para corrigir um lançamento, <?= !empty($reabrir) ? 'use Reabrir venda.' : 'peça ao gestor para reabrir a venda.' ?></div>
    <?php endif; ?>
    <?php if (!empty($reabrir)): /* Correção da venda fechada: só gestor (o servidor também exige) */ ?>
    <button type="button" class="btn btn-danger mt-2" data-reabrir-venda="<?= $id ?>"
      data-reabrir='<?= h(json_encode([
          'etapas' => $reabrir['etapas'],
          'pedido' => $reabrir['pedido'] ? ['rotulo' => $reabrir['pedido']['numero'] ? 'Pedido nº ' . $reabrir['pedido']['numero'] : 'Pedido #' . (int) $reabrir['pedido']['id'], 'status' => PedidoRepository::STATUS[$reabrir['pedido']['status']] ?? $reabrir['pedido']['status']] : null,
          'compromissos' => (int) $reabrir['compromissos'],
          'orcamento' => (string) $op['valor_orcamento'],
          'nome' => $contato['nome'],
      ], JSON_UNESCAPED_UNICODE)) ?>'><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Reabrir venda</button>
    <?php endif; ?>
  </div>
  <?php elseif (in_array($op['etapa_tipo'], ['perdido', 'nao_qualificado'], true)): ?>
  <div class="alert alert-secondary py-2">
    Motivo: <?= h((string) Db::valor('SELECT valor FROM listas WHERE id = ?', [(int) ($op['motivo_perda_id'] ?? $op['motivo_nao_qualificado_id'] ?? 0)])) ?><?= $op['motivo_obs'] ? ' · ' . h($op['motivo_obs']) : '' ?>
  </div>
  <?php endif; ?>

  <ul class="nav nav-tabs abas-rolaveis" role="tablist">
    <li class="nav-item" role="presentation"><button class="nav-link active" id="tDados<?= $suf ?>" data-bs-toggle="tab" data-bs-target="#pDados<?= $suf ?>" type="button" role="tab" aria-controls="pDados<?= $suf ?>" aria-selected="true">Dados</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="tTempo<?= $suf ?>" data-bs-toggle="tab" data-bs-target="#pTempo<?= $suf ?>" type="button" role="tab" aria-controls="pTempo<?= $suf ?>" aria-selected="false">Linha do tempo</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="tTarefas<?= $suf ?>" data-bs-toggle="tab" data-bs-target="#pTarefas<?= $suf ?>" type="button" role="tab" aria-controls="pTarefas<?= $suf ?>" aria-selected="false">Tarefas<?= $pendentesOp ? ' <span class="badge rounded-pill text-bg-primary">' . $pendentesOp . '</span>' : '' ?></button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="tAgenda<?= $suf ?>" data-bs-toggle="tab" data-bs-target="#pAgenda<?= $suf ?>" type="button" role="tab" aria-controls="pAgenda<?= $suf ?>" aria-selected="false">Agenda e pedido<?= $proximosOp ? ' <span class="badge rounded-pill text-bg-primary">' . $proximosOp . '</span>' : '' ?></button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="tConversa<?= $suf ?>" data-bs-toggle="tab" data-bs-target="#pConversa<?= $suf ?>" type="button" role="tab" aria-controls="pConversa<?= $suf ?>" aria-selected="false">Conversa</button></li>
  </ul>

  <div class="tab-content pt-3">
    <!-- DADOS -->
    <div class="tab-pane fade show active" id="pDados<?= $suf ?>" role="tabpanel" aria-labelledby="tDados<?= $suf ?>" tabindex="0">
      <!-- Etapa 9: responsável (vendedor) do lead; só o gestor troca -->
      <section class="mb-3 bloco-responsavel" aria-labelledby="resp<?= $suf ?>">
        <h3 class="h6 mb-1" id="resp<?= $suf ?>">Responsável</h3>
        <p class="mb-2"><i class="bi bi-person-badge" aria-hidden="true"></i> <?= $vendedorNome !== null ? h($vendedorNome) : '<span class="text-body-secondary">Sem responsável</span>' ?></p>
        <?php if (Acesso::ehGestor()): ?>
        <details>
          <summary class="link-alvo">Trocar responsável</summary>
          <form method="post" action="<?= h($base . '/vendedor') ?>" data-ajax data-confirmar="Trocar o responsável deste lead? As tarefas pendentes do responsável atual passam para o novo e o anterior deixa de ver o lead." class="row g-2 align-items-end mt-1">
            <?= Csrf::campo() ?>
            <div class="col-12 col-sm-8">
              <label class="form-label" for="novoResp<?= $suf ?>">Novo responsável</label>
              <select class="form-select" id="novoResp<?= $suf ?>" name="vendedor_id" required>
                <option value="">Escolha</option>
                <?php foreach ($usuariosAtivos as $u): if ($op['vendedor_id'] !== null && (int) $u['id'] === (int) $op['vendedor_id']) { continue; } ?>
                <option value="<?= (int) $u['id'] ?>"><?= h($u['nome']) ?> (<?= h($u['perfil'] === 'gestor' ? 'gestor' : 'vendedor') ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12 col-sm-4"><button class="btn btn-outline-primary w-100" type="submit">Trocar</button></div>
            <p class="col-12 small text-body-secondary mb-0">As tarefas pendentes e os compromissos agendados futuros do responsável atual passam para o novo. Tarefas de outras pessoas (como o gestor) ou sem responsável continuam com quem estavam. Tarefas concluídas, anotações, histórico e conversas continuam como estão e ficam visíveis para o novo responsável. A troca fica na linha do tempo e na auditoria.</p>
          </form>
        </details>
        <?php endif; ?>
      </section>
      <?= View::capturar('oportunidades/_qualificacao', compact('op', 'base', 'suf')) /* Lote 1 (1.4) */ ?>
      <form method="post" action="<?= h($base . '/dados') ?>" data-ajax class="mb-4">
        <?= Csrf::campo() ?>
        <input type="hidden" name="_marcadores" value="1">
        <div class="row g-2">
          <div class="col-12">
            <label class="form-label" for="titulo<?= $suf ?>">Título (opcional)</label>
            <input class="form-control" id="titulo<?= $suf ?>" name="titulo" maxlength="150" value="<?= h($op['titulo']) ?>">
          </div>
          <?php foreach ([
              ['linha_principal_id', 'Linha principal', 'linha', null],
              ['origem_id', 'Origem', 'origem', null],
              ['tipo_produto_id', 'Tipo de produto', 'tipo_produto', 'Não informado'],
              ['situacao_imovel_id', 'Situação do imóvel', 'situacao_imovel', 'Não informado'],
              ['faixa_orcamento_id', 'Faixa de orçamento', 'faixa_orcamento', 'Não informado'],
          ] as [$campo, $rotulo, $lista, $vazio]): ?>
          <div class="col-12 col-sm-6">
            <label class="form-label" for="<?= $campo . $suf ?>"><?= h($rotulo) ?></label>
            <select class="form-select" id="<?= $campo . $suf ?>" name="<?= $campo ?>"><?php View::partial('opcoes', ['itens' => $listas[$lista], 'sel' => (string) $op[$campo], 'vazio' => $vazio]); ?></select>
          </div>
          <?php endforeach; ?>
          <div class="col-12 col-sm-6">
            <label class="form-label" for="prazo<?= $suf ?>">Prazo previsto</label>
            <input type="date" class="form-control" id="prazo<?= $suf ?>" name="prazo_previsto" value="<?= h($op['prazo_previsto']) ?>">
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label" for="qual<?= $suf ?>">Qualificado</label>
            <select class="form-select" id="qual<?= $suf ?>" name="qualificado"<?= $op['etapa_tipo'] === 'nao_qualificado' ? ' disabled' : '' ?>>
              <option value=""<?= $op['qualificado'] === null ? ' selected' : '' ?>>Não avaliado</option>
              <option value="1"<?= $op['qualificado'] !== null && (int) $op['qualificado'] === 1 ? ' selected' : '' ?>>Sim</option>
              <option value="0"<?= $op['qualificado'] !== null && (int) $op['qualificado'] === 0 ? ' selected' : '' ?>>Não</option>
            </select>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label" for="arq<?= $suf ?>">Arquiteto parceiro</label>
            <input class="form-control" id="arq<?= $suf ?>" name="arquiteto_parceiro" maxlength="150" value="<?= h($op['arquiteto_parceiro']) ?>">
          </div>
          <div class="col-12">
            <label class="form-label" for="conc<?= $suf ?>">Concorrentes</label>
            <input class="form-control" id="conc<?= $suf ?>" name="concorrentes" maxlength="255" value="<?= h($op['concorrentes']) ?>">
          </div>
          <div class="col-12 col-sm-6">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" role="switch" id="teste<?= $suf ?>" name="is_teste" value="1"<?= (int) $op['is_teste'] ? ' checked' : '' ?>>
              <label class="form-check-label" for="teste<?= $suf ?>">Lead teste</label>
            </div>
          </div>
          <div class="col-12 col-sm-6">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" role="switch" id="rec<?= $suf ?>" name="cliente_recorrente" value="1"<?= (int) $contato['cliente_recorrente'] ? ' checked' : '' ?>>
              <label class="form-check-label" for="rec<?= $suf ?>">Cliente recorrente</label>
            </div>
          </div>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-2">
          <button class="btn btn-primary" type="submit">Salvar dados</button>
          <a class="btn btn-outline-secondary" href="<?= h(url('/contatos/' . (int) $contato['id'])) ?>">Contato e endereço</a>
        </div>
      </form>

      <!-- Ambientes -->
      <section class="mb-4" aria-labelledby="amb<?= $suf ?>">
        <h3 class="h6" id="amb<?= $suf ?>">Ambientes <?= $somaAmb !== null ? '<span class="text-body-secondary fw-normal">· soma ' . h(moeda($somaAmb)) . '</span>' : '' ?></h3>
        <?php foreach ($ambientes as $a): ?>
        <form method="post" action="<?= h($base . '/ambientes/salvar') ?>" data-ajax class="row g-2 align-items-end mb-2 linha-ambiente">
          <?= Csrf::campo() ?>
          <input type="hidden" name="ambiente_id" value="<?= (int) $a['id'] ?>">
          <div class="col-12 col-sm-4">
            <label class="form-label small mb-1" for="aLinha<?= (int) $a['id'] ?>">Linha</label>
            <select class="form-select" id="aLinha<?= (int) $a['id'] ?>" name="linha_id"><?php View::partial('opcoes', ['itens' => $listas['linha'], 'sel' => (string) $a['linha_id'], 'vazio' => '—']); ?></select>
          </div>
          <div class="col-7 col-sm-4">
            <label class="form-label small mb-1" for="aDesc<?= (int) $a['id'] ?>">Descrição</label>
            <input class="form-control" id="aDesc<?= (int) $a['id'] ?>" name="descricao" maxlength="255" value="<?= h($a['descricao']) ?>">
          </div>
          <div class="col-5 col-sm-2">
            <label class="form-label small mb-1" for="aValor<?= (int) $a['id'] ?>">Valor</label>
            <input class="form-control" id="aValor<?= (int) $a['id'] ?>" name="valor" inputmode="decimal" maxlength="20" value="<?= $a['valor'] !== null ? h(number_format((float) $a['valor'], 2, ',', '.')) : '' ?>">
          </div>
          <div class="col-12 col-sm-2 d-flex gap-1">
            <button class="btn btn-outline-primary flex-grow-1" type="submit" aria-label="Salvar ambiente"><i class="bi bi-check-lg" aria-hidden="true"></i></button>
            <button class="btn btn-outline-danger" type="submit" formaction="<?= h($base . '/ambientes/apagar') ?>" data-confirmar="Remover este ambiente?" aria-label="Remover ambiente"><i class="bi bi-trash" aria-hidden="true"></i></button>
          </div>
        </form>
        <?php endforeach; ?>
        <form method="post" action="<?= h($base . '/ambientes/salvar') ?>" data-ajax class="row g-2 align-items-end">
          <?= Csrf::campo() ?>
          <div class="col-12 col-sm-4">
            <label class="form-label small mb-1" for="aLinhaNova<?= $suf ?>">Linha</label>
            <select class="form-select" id="aLinhaNova<?= $suf ?>" name="linha_id"><?php View::partial('opcoes', ['itens' => $listas['linha'], 'sel' => '', 'vazio' => 'Escolha']); ?></select>
          </div>
          <div class="col-7 col-sm-4">
            <label class="form-label small mb-1" for="aDescNova<?= $suf ?>">Descrição</label>
            <input class="form-control" id="aDescNova<?= $suf ?>" name="descricao" maxlength="255">
          </div>
          <div class="col-5 col-sm-2">
            <label class="form-label small mb-1" for="aValorNovo<?= $suf ?>">Valor</label>
            <input class="form-control" id="aValorNovo<?= $suf ?>" name="valor" inputmode="decimal" maxlength="20" placeholder="0,00">
          </div>
          <div class="col-12 col-sm-2">
            <button class="btn btn-outline-primary w-100" type="submit">Adicionar</button>
          </div>
        </form>
      </section>

      <!-- Propostas -->
      <section class="mb-4" aria-labelledby="prop<?= $suf ?>">
        <h3 class="h6" id="prop<?= $suf ?>">Propostas <span class="text-body-secondary fw-normal">· orçamento atual <?= h(moeda($op['valor_orcamento'])) ?></span></h3>
        <?php if ($propostas): ?>
        <ul class="list-group mb-2">
          <?php foreach ($propostas as $p): ?>
          <li class="list-group-item small d-flex flex-wrap gap-2 align-items-center">
            <span class="fw-semibold">v<?= (int) $p['versao'] ?></span>
            <span class="badge text-bg-light border"><?= h(ucfirst($p['status'])) ?></span>
            <span><?= h(moeda($p['valor_final'])) ?><?= (float) $p['desconto'] > 0 ? ' (desconto ' . h(moeda($p['desconto'])) . ')' : '' ?></span>
            <span class="text-body-secondary"><?= $p['enviada_em'] ? 'enviada ' . h(data_br($p['enviada_em'], 'd/m/Y')) : 'não enviada' ?><?= $p['valida_ate'] ? ' · válida até ' . h(date('d/m/Y', strtotime($p['valida_ate']))) : '' ?></span>
            <?php if ($p['arquivo']): ?><a class="ms-auto link-alvo" href="<?= h($base . '/propostas/' . (int) $p['id'] . '/arquivo') ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> PDF</a><?php endif; ?>
          </li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <details>
          <summary class="link-alvo">Nova versão da proposta</summary>
          <form method="post" action="<?= h($base . '/propostas/salvar') ?>" data-ajax enctype="multipart/form-data" class="row g-2 mt-1">
            <?= Csrf::campo() ?>
            <div class="col-6 col-sm-3">
              <label class="form-label small mb-1" for="pValor<?= $suf ?>">Valor</label>
              <input class="form-control" id="pValor<?= $suf ?>" name="valor" inputmode="decimal" maxlength="20" required placeholder="0,00">
            </div>
            <div class="col-6 col-sm-3">
              <label class="form-label small mb-1" for="pDesc<?= $suf ?>">Desconto</label>
              <input class="form-control" id="pDesc<?= $suf ?>" name="desconto" inputmode="decimal" maxlength="20" placeholder="0,00">
            </div>
            <div class="col-6 col-sm-3">
              <label class="form-label small mb-1" for="pVal<?= $suf ?>">Válida até</label>
              <input type="date" class="form-control" id="pVal<?= $suf ?>" name="valida_ate">
            </div>
            <div class="col-6 col-sm-3">
              <label class="form-label small mb-1" for="pStatus<?= $suf ?>">Situação</label>
              <select class="form-select" id="pStatus<?= $suf ?>" name="status">
                <option value="enviada">Enviada</option>
                <option value="rascunho">Rascunho</option>
                <option value="aceita">Aceita</option>
                <option value="recusada">Recusada</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label small mb-1" for="pArq<?= $suf ?>">Arquivo PDF (até 10 MB)</label>
              <input type="file" class="form-control" id="pArq<?= $suf ?>" name="arquivo" accept="application/pdf,.pdf">
            </div>
            <div class="col-12">
              <label class="form-label small mb-1" for="pObs<?= $suf ?>">Observação</label>
              <input class="form-control" id="pObs<?= $suf ?>" name="observacao" maxlength="2000">
            </div>
            <div class="col-12"><button class="btn btn-outline-primary" type="submit">Salvar proposta</button></div>
          </form>
        </details>
      </section>

      <!-- Origem do anúncio -->
      <section aria-labelledby="orig<?= $suf ?>">
        <h3 class="h6" id="orig<?= $suf ?>">Origem do anúncio</h3>
        <?php if ($origemAnuncio || $op['ctwa_clid']): ?>
        <dl class="row small mb-2">
          <dt class="col-5">Campanha</dt><dd class="col-7"><?= h($origemAnuncio['campanha'] ?? '') ?: h($op['campanha_id'] ?? '—') ?></dd>
          <dt class="col-5">Conjunto</dt><dd class="col-7"><?= h($origemAnuncio['conjunto'] ?? '') ?: h($op['conjunto_id'] ?? '—') ?></dd>
          <dt class="col-5">Anúncio</dt><dd class="col-7"><?= h($origemAnuncio['anuncio'] ?? '') ?: h($op['anuncio_id'] ?? '—') ?></dd>
          <dt class="col-5">Atribuição</dt><dd class="col-7"><?= h(['ctwa' => 'Automática (clique no anúncio)', 'frase' => 'Pela frase inicial do anúncio', 'manual' => 'Corrigida manualmente', 'nenhuma' => 'Nenhuma'][$op['atribuicao_tipo']] ?? $op['atribuicao_tipo']) ?></dd>
          <?php if ($op['ctwa_clid']): ?><dt class="col-5">Clique (ctwa_clid)</dt><dd class="col-7 text-break"><?= h(mb_strimwidth((string) $op['ctwa_clid'], 0, 40, '…')) ?></dd><?php endif; ?>
        </dl>
        <?php else: ?>
        <p class="small text-body-secondary mb-2">Sem anúncio vinculado. Quando a pessoa chega pelo anúncio de clique para o WhatsApp, o CRM preenche sozinho.</p>
        <?php endif; ?>
        <?php if (Acesso::ehGestor()): ?>
        <details>
          <summary class="small py-2">Corrigir atribuição</summary>
          <form method="post" action="<?= h($base . '/atribuicao') ?>" data-ajax data-excludente class="row g-2 mt-1">
            <?= Csrf::campo() ?>
            <div class="col-12 col-sm-6">
              <label class="form-label small mb-1" for="atAnuncio<?= $suf ?>">ID do anúncio</label>
              <input class="form-control" id="atAnuncio<?= $suf ?>" name="anuncio_id" inputmode="numeric" pattern="\d{1,32}" maxlength="32" value="<?= h((string) $op['anuncio_id']) ?>" data-excl>
            </div>
            <div class="col-12 col-sm-6">
              <label class="form-label small mb-1" for="atCampanha<?= $suf ?>">ID da campanha</label>
              <input class="form-control" id="atCampanha<?= $suf ?>" name="campanha_id" inputmode="numeric" pattern="\d{1,32}" maxlength="32" value="<?= h((string) $op['campanha_id']) ?>" data-excl>
            </div>
            <div class="col-12">
              <label class="form-label small mb-1" for="atOrigem<?= $suf ?>">Origem</label>
              <select class="form-select" id="atOrigem<?= $suf ?>" name="origem_id"><?php View::partial('opcoes', ['itens' => $listas['origem'], 'sel' => $op['origem_id'], 'vazio' => null]); ?></select>
            </div>
            <div class="col-12 small text-body-secondary">Informe o anúncio (a campanha e o conjunto vêm dele) <strong>ou</strong> a campanha, não os dois. Deixe os dois vazios para remover a atribuição. A alteração fica registrada na auditoria.</div>
            <p class="col-12 small mb-0 text-body-secondary" data-excl-aviso role="status"></p>
            <div class="col-12"><button class="btn btn-outline-primary" type="submit">Salvar atribuição</button></div>
          </form>
        </details>
        <?php endif; ?>
      </section>
    </div>

    <!-- LINHA DO TEMPO -->
    <div class="tab-pane fade" id="pTempo<?= $suf ?>" role="tabpanel" aria-labelledby="tTempo<?= $suf ?>" tabindex="0">
      <?php if (!$linhaDoTempo): ?>
      <p class="text-body-secondary">Nada registrado ainda.</p>
      <?php else: ?>
      <ol class="list-unstyled linha-tempo">
        <?php foreach ($linhaDoTempo as $t): ?>
        <li class="mb-3">
          <?php if ($t['item'] === 'responsavel'): ?>
          <div class="small"><i class="bi bi-person-gear text-primary" aria-hidden="true"></i>
            Responsável trocado de <strong><?= h($t['etapa_de'] ?? 'ninguém') ?></strong> para <strong><?= h($t['etapa_para'] ?? '—') ?></strong>
            <?php [$qT, $qC] = array_map('intval', explode(':', (string) $t['texto']) + [0, 0]); ?>
            <span class="text-body-secondary">(<?= h(PainelFormato::plural($qT, 'tarefa pendente passou', 'tarefas pendentes passaram') . ' e ' . PainelFormato::plural($qC, 'compromisso agendado', 'compromissos agendados')) ?>)</span>
          </div>
          <?php elseif ($t['item'] === 'etapa' && ($t['tipo'] ?? '') === 'venda_reaberta'): ?>
          <div class="small"><i class="bi bi-arrow-counterclockwise text-danger" aria-hidden="true"></i>
            <strong>Venda reaberta</strong>: de <strong><?= h($t['etapa_de'] ?? '—') ?></strong> para <strong><?= h($t['etapa_para']) ?></strong>
          </div>
          <?php if ($t['texto']): ?><div class="small text-body-secondary"><?= h($t['texto']) ?></div><?php endif; ?>
          <?php elseif ($t['item'] === 'etapa'): ?>
          <div class="small"><i class="bi bi-arrow-right-circle text-primary" aria-hidden="true"></i>
            <?= $t['etapa_de'] ? 'De <strong>' . h($t['etapa_de']) . '</strong> para ' : 'Entrou em ' ?><strong><?= h($t['etapa_para']) ?></strong>
          </div>
          <?php else: ?>
          <div class="small"><span class="badge text-bg-light border"><?= h($t['tipo'] ?? 'Nota') ?></span></div>
          <div class="texto-anotacao"><?= nl2br(h($t['texto'])) ?></div>
          <?php if ($t['proximo_followup_em']): ?><div class="small text-primary"><i class="bi bi-alarm" aria-hidden="true"></i> Próximo follow-up: <?= h(data_br($t['proximo_followup_em'])) ?></div><?php endif; ?>
          <?php endif; ?>
          <div class="small text-body-secondary"><?= h($t['autor'] ?? 'Sistema') ?> · <span title="<?= h(data_br($t['criado_em'])) ?>"><?= h(Tempo::ha($t['criado_em'])) ?></span></div>
        </li>
        <?php endforeach; ?>
      </ol>
      <?php endif; ?>
      <form method="post" action="<?= h($base . '/anotacoes') ?>" data-ajax class="card card-body mt-3">
        <?= Csrf::campo() ?>
        <div class="row g-2">
          <div class="col-12 col-sm-5">
            <label class="form-label small mb-1" for="anTipo<?= $suf ?>">Tipo</label>
            <select class="form-select" id="anTipo<?= $suf ?>" name="tipo_id"><?php View::partial('opcoes', ['itens' => $listas['tipo_anotacao'], 'sel' => '', 'vazio' => null]); ?></select>
          </div>
          <div class="col-12 col-sm-7">
            <label class="form-label small mb-1" for="anFollow<?= $suf ?>">Próximo follow-up (opcional)</label>
            <input type="datetime-local" class="form-control" id="anFollow<?= $suf ?>" name="proximo_followup">
          </div>
          <div class="col-12">
            <label class="form-label small mb-1" for="anTexto<?= $suf ?>">Anotação</label>
            <textarea class="form-control" id="anTexto<?= $suf ?>" name="texto" rows="2" maxlength="5000" required></textarea>
          </div>
          <div class="col-12"><button class="btn btn-primary" type="submit">Registrar</button></div>
        </div>
      </form>
    </div>

    <div class="tab-pane fade" id="pTarefas<?= $suf ?>" role="tabpanel" aria-labelledby="tTarefas<?= $suf ?>" tabindex="0">
      <div class="d-flex justify-content-end mb-2">
        <button class="btn btn-primary" type="button" data-nova-tarefa data-oportunidade="<?= $id ?>" data-nome="<?= h($contato['nome']) ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nova tarefa</button>
      </div>
      <?php if (!$tarefasOp): ?>
      <p class="text-body-secondary">Nenhuma tarefa para esta oportunidade.</p>
      <?php else: ?>
      <ul class="list-group lista-tarefas">
        <?php foreach ($tarefasOp as $t): echo View::capturar('tarefas/item', ['t' => $t, 'semOportunidade' => true]); endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
    <div class="tab-pane fade" id="pAgenda<?= $suf ?>" role="tabpanel" aria-labelledby="tAgenda<?= $suf ?>" tabindex="0">
      <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h3 class="h6 mb-0 flex-grow-1">Compromissos</h3>
        <button class="btn btn-primary" type="button" data-novo-compromisso data-oportunidade="<?= $id ?>" data-nome="<?= h($contato['nome']) ?>"><i class="bi bi-calendar-plus" aria-hidden="true"></i> Novo compromisso</button>
      </div>
      <?php if (empty($compromissosOp)): ?>
      <p class="text-body-secondary">Nenhum compromisso com este cliente.</p>
      <?php else: ?>
      <ul class="list-unstyled lista-compromissos">
        <?php foreach ($compromissosOp as $c): echo View::capturar('agenda/item', ['c' => $c, 'voltar' => '/oportunidades/' . $id, 'semCliente' => true, 'comData' => true, 'ajax' => true]); endforeach; ?>
      </ul>
      <?php endif; ?>
      <h3 class="h6 mt-3">Pedido</h3>
      <?php if (!empty($pedidoOp)): ?>
      <div class="d-flex flex-wrap align-items-center gap-2">
        <span><?= $pedidoOp['numero'] ? 'Pedido nº ' . h($pedidoOp['numero']) : 'Pedido #' . (int) $pedidoOp['id'] ?></span>
        <span class="badge <?= $pedidoOp['cancelado_em'] !== null ? 'text-bg-secondary' : 'text-bg-primary' ?>"><?= $pedidoOp['cancelado_em'] !== null ? 'Cancelado' : h(PedidoRepository::STATUS[$pedidoOp['status']] ?? $pedidoOp['status']) ?></span>
        <?php if ($pedidoOp['prazo_entrega']): ?><span class="small text-body-secondary">prazo <?= h(date('d/m/Y', strtotime($pedidoOp['prazo_entrega']))) ?></span><?php endif; ?>
        <a class="btn btn-outline-primary ms-auto" href="<?= h(url('/pedidos/' . (int) $pedidoOp['id'])) ?>">Abrir pedido</a>
      </div>
      <?php elseif ($op['etapa_tipo'] === 'ganho'): ?>
      <p class="small text-body-secondary">Venda fechada antes da Etapa 9, sem pedido. Crie o pedido para acompanhar entrega, montagem e assistência (a recompra passa a contar da montagem).</p>
      <form method="post" action="<?= h($base . '/pedido') ?>">
        <?= Csrf::campo() ?>
        <button class="btn btn-outline-primary" type="submit">Criar pedido</button>
      </form>
      <?php else: ?>
      <p class="small text-body-secondary mb-0">O pedido é criado sozinho quando a oportunidade vira venda fechada.</p>
      <?php endif; ?>
    </div>
    <div class="tab-pane fade" id="pConversa<?= $suf ?>" role="tabpanel" aria-labelledby="tConversa<?= $suf ?>" tabindex="0">
      <?php if (empty($conversa) && !empty($conversaContato)): ?>
      <p class="text-body-secondary">A conversa do WhatsApp deste contato está ligada a outra oportunidade (mais recente).</p>
      <a class="btn btn-outline-primary" href="<?= h(url('/conversas?c=' . (int) $conversaContato)) ?>"><i class="bi bi-chat-dots" aria-hidden="true"></i> Ver conversa do contato</a>
      <?php elseif (empty($conversa)): ?>
      <p class="text-body-secondary">Ainda não há conversa do WhatsApp ligada a esta oportunidade. Quando o cliente mandar mensagem para o número da empresa, ela aparece aqui e na Caixa de entrada.</p>
      <?php else: ?>
      <?php if (!$ultimasMsgs): ?><p class="text-body-secondary">Nenhuma mensagem ainda.</p><?php endif; ?>
      <ol class="list-unstyled ficha-conversa mb-3">
        <?php foreach ($ultimasMsgs as $m): ?>
        <li class="ficha-msg <?= $m['direcao'] === 'entrada' ? 'ficha-msg-entrada' : 'ficha-msg-saida' ?>">
          <div class="small text-body-secondary"><?= $m['direcao'] === 'entrada' ? h($contato['nome']) : h($m['autor'] ?: 'Empresa') ?> · <?= h($m['quando']) ?></div>
          <div class="texto-anotacao"><?php
            if ($m['apagada']) { echo '<em>Mensagem apagada</em>'; }
            elseif ($m['texto'] !== null && $m['texto'] !== '') { echo nl2br(h(mb_strimwidth((string) $m['texto'], 0, 400, '…'))); }
            elseif ($m['midia']) { echo '<em>' . h(['image' => 'Imagem', 'audio' => 'Áudio', 'video' => 'Vídeo', 'document' => 'Documento', 'sticker' => 'Figurinha'][$m['midia']['categoria']] ?? 'Arquivo') . ($m['midia']['nome'] !== '' ? ': ' . h($m['midia']['nome']) : '') . '</em>'; }
            else { echo '<em>' . h($m['tipo']) . '</em>'; }
          ?></div>
        </li>
        <?php endforeach; ?>
      </ol>
      <a class="btn btn-primary" href="<?= h(url('/conversas?c=' . (int) $conversa['id'])) ?>"><i class="bi bi-chat-dots" aria-hidden="true"></i> Abrir a conversa completa</a>
      <?php endif; ?>
    </div>
  </div>
</div>
