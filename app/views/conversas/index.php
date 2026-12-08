<?php
// Caixa de entrada do WhatsApp. O conteúdo das conversas é montado pelo conversas.js só com textContent.
$emojis = ['😀', '😄', '😊', '🙂', '😉', '😍', '🤩', '😅', '😂', '🙏', '👍', '👌', '👏', '💪', '🤝', '👋', '✅', '❤️', '🎉', '✨',
    '🔥', '⭐', '📏', '📐', '🛠️', '🪚', '🏠', '🛋️', '🛏️', '🍳', '🚚', '📅', '⏰', '📷', '📄', '💬', '📞', '💰', '😉', '🤔'];
$emojis = array_values(array_unique($emojis));
?>
<div class="caixa-entrada" id="caixaEntrada" data-cursor="<?= h($cursor) ?>"
     data-aberta="<?= (int) $aberta ?>"
     data-templates="<?= $templatesAtivos ? '1' : '0' ?>"
     data-respostas='<?= h(json_encode($respostas, JSON_UNESCAPED_UNICODE)) ?>'>

  <section class="ce-lista" aria-labelledby="ceListaTitulo">
    <h2 class="visually-hidden" id="ceListaTitulo">Lista de conversas</h2>
    <div class="ce-filtros" role="group" aria-label="Filtrar conversas">
      <?php foreach (ConversaRepository::FILTROS as $chave => $rotulo): ?>
      <button type="button" class="btn btn-sm ce-filtro<?= $chave === 'todas' ? ' active' : '' ?>" data-filtro="<?= h($chave) ?>" aria-pressed="<?= $chave === 'todas' ? 'true' : 'false' ?>"><?= h($rotulo) ?></button>
      <?php endforeach; ?>
    </div>
    <form class="ce-busca" role="search" data-busca>
      <label class="visually-hidden" for="ceBusca">Buscar conversa por nome ou telefone</label>
      <input class="form-control" id="ceBusca" type="search" maxlength="100" placeholder="Buscar nome ou telefone" autocomplete="off">
    </form>
    <?php if (!$configurado): ?>
    <div class="alert alert-warning small m-2 mb-0" role="status">WhatsApp ainda não configurado: as conversas chegam, mas o envio fica bloqueado até preencher o Phone number ID e o token.</div>
    <?php endif; ?>
    <div class="ce-itens" data-itens aria-busy="true">
      <div class="ce-esqueleto" aria-hidden="true"><span></span><span></span><span></span></div>
    </div>
    <p class="ce-vazio-lista d-none text-body-secondary small p-3" data-lista-vazia></p>
    <div class="p-2 d-none" data-mais-wrap><button type="button" class="btn btn-outline-secondary w-100" data-mais>Carregar mais conversas</button></div>
  </section>

  <section class="ce-conversa" aria-labelledby="ceNome">
    <div class="ce-sem-conversa" data-sem-conversa>
      <i class="bi bi-whatsapp" aria-hidden="true"></i>
      <p class="mb-0">Escolha uma conversa na lista.</p>
    </div>

    <div class="ce-aberta d-none" data-aberta-wrap>
      <header class="ce-cabeca">
        <button type="button" class="btn btn-icone ce-voltar" data-voltar aria-label="Voltar para a lista"><i class="bi bi-arrow-left fs-5" aria-hidden="true"></i></button>
        <span class="ce-avatar" data-cab-iniciais aria-hidden="true"></span>
        <div class="ce-cab-texto">
          <h2 class="h6 mb-0 text-truncate" id="ceNome" data-cab-nome></h2>
          <div class="small text-body-secondary text-truncate" data-cab-telefone></div>
        </div>
        <button type="button" class="btn btn-outline-secondary ce-btn-painel" data-alternar-painel aria-expanded="false" aria-controls="cePainel" aria-label="Oportunidade (resumo do lead)">
          <i class="bi bi-person-vcard" aria-hidden="true"></i><span class="d-none d-sm-inline">Oportunidade</span>
        </button>
        <div class="dropdown">
          <button class="btn btn-icone" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações da conversa"><i class="bi bi-three-dots-vertical fs-5" aria-hidden="true"></i></button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="#" data-cab-contato>Ver contato</a></li>
            <li><button class="dropdown-item" type="button" data-encerrar>Encerrar conversa</button></li>
            <li><button class="dropdown-item d-none" type="button" data-reabrir>Reabrir conversa</button></li>
            <li><hr class="dropdown-divider"></li>
            <li><button class="dropdown-item" type="button" data-nao-lead>Não é lead</button></li>
            <li><button class="dropdown-item d-none" type="button" data-e-lead>Desfazer "não é lead"</button></li>
          </ul>
        </div>
      </header>
      <div class="ce-faixa" data-faixa>
        <span class="badge" data-janela></span>
        <span class="badge text-bg-success d-none" data-gratuita></span>
        <span class="badge d-none" data-custo></span>
        <span class="badge text-bg-danger d-none" data-cab-sem-resposta></span>
        <span class="badge text-bg-secondary d-none" data-cab-encerrada>Encerrada</span>
        <span class="badge text-bg-dark d-none" data-cab-nao-lead title="Esta conversa não cria oportunidade automática">Não é lead</span>
        <span class="badge text-bg-light border d-none" data-cab-loja title="A primeira mensagem saiu do celular da loja">Iniciada pela loja</span>
      </div>

      <div class="ce-mensagens" data-mensagens role="log" aria-live="polite" aria-relevant="additions" tabindex="0" aria-label="Mensagens">
        <div class="text-center d-none" data-antigas-wrap><button type="button" class="btn btn-sm btn-outline-secondary my-2" data-antigas>Carregar mensagens anteriores</button></div>
        <div data-lista-msgs></div>
      </div>

      <div class="ce-janela-fechada d-none" data-janela-fechada role="status">
        <i class="bi bi-lock" aria-hidden="true"></i>
        <span data-janela-fechada-texto>Janela fechada: responda pelo celular.</span>
        <button type="button" class="btn btn-sm btn-outline-primary d-none" data-abrir-templates-fechada>Usar um modelo</button>
      </div>

      <form class="ce-compor" data-compor novalidate>
        <div class="ce-sugestoes d-none" data-sugestoes role="listbox" id="ceSugestoes" aria-label="Respostas rápidas"></div>
        <div class="ce-emojis d-none" data-emojis role="group" aria-label="Emojis">
          <?php foreach ($emojis as $e): ?><button type="button" class="btn ce-emoji" data-emoji="<?= h($e) ?>" aria-label="Inserir <?= h($e) ?>"><?= h($e) ?></button><?php endforeach; ?>
        </div>
        <div class="ce-anexo d-none" data-anexo-info>
          <i class="bi bi-paperclip" aria-hidden="true"></i><span class="text-truncate" data-anexo-nome></span>
          <button type="button" class="btn btn-icone" data-anexo-remover aria-label="Remover anexo"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="ce-compor-linha">
          <button type="button" class="btn btn-icone" data-btn-emoji aria-label="Emojis" aria-expanded="false" title="Emojis"><i class="bi bi-emoji-smile fs-5" aria-hidden="true"></i></button>
          <button type="button" class="btn btn-icone" data-btn-anexo aria-label="Anexar arquivo (imagem, PDF, áudio ou vídeo)" title="Anexar"><i class="bi bi-paperclip fs-5" aria-hidden="true"></i></button>
          <input type="file" class="d-none" data-arquivo accept="image/jpeg,image/png,application/pdf,audio/aac,audio/amr,audio/mpeg,audio/mp4,audio/ogg,video/mp4,video/3gpp" tabindex="-1" aria-hidden="true">
          <?php if ($templatesAtivos): ?>
          <button type="button" class="btn btn-icone" data-btn-templates aria-label="Enviar modelo (template)" title="Modelos"><i class="bi bi-journal-text fs-5" aria-hidden="true"></i></button>
          <?php endif; ?>
          <label class="visually-hidden" for="ceTexto">Mensagem</label>
          <textarea class="form-control ce-texto" id="ceTexto" rows="1" maxlength="4096" placeholder="Mensagem ( / atalhos)" title="Digite / para usar as respostas rápidas" data-texto
                    aria-autocomplete="list" aria-controls="ceSugestoes" autocomplete="off"></textarea>
          <button type="submit" class="btn btn-success ce-enviar" data-enviar aria-label="Enviar"><i class="bi bi-send-fill" aria-hidden="true"></i></button>
        </div>
      </form>
    </div>
  </section>

  <aside class="ce-painel" id="cePainel" aria-labelledby="cePainelTitulo" data-painel>
    <div class="d-flex align-items-center justify-content-between mb-2">
      <h2 class="h6 mb-0" id="cePainelTitulo">Oportunidade</h2>
      <button type="button" class="btn btn-icone ce-fechar-painel" data-fechar-painel aria-label="Fechar resumo da oportunidade"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </div>
    <div data-painel-corpo><p class="small text-body-secondary">Escolha uma conversa.</p></div>
  </aside>
</div>

<!-- Confirmação de custo -->
<div class="modal fade" id="modalCusto" tabindex="-1" aria-labelledby="modalCustoTitulo" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="modalCustoTitulo"><i class="bi bi-cash-coin text-warning" aria-hidden="true"></i> Mensagem cobrada</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cancelar"></button>
      </div>
      <div class="modal-body">
        <p class="fw-semibold" data-custo-aviso>Esta mensagem será cobrada pela Meta. Prefira responder pelo celular.</p>
        <p class="small text-body-secondary mb-0" data-custo-motivo></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="button" class="btn btn-warning" data-custo-confirmar>Enviar mesmo assim</button>
      </div>
    </div>
  </div>
</div>

<?php if ($templatesAtivos): ?>
<!-- Modelos (templates) -->
<div class="modal fade" id="modalTemplates" tabindex="-1" aria-labelledby="modalTemplatesTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable">
    <form class="modal-content" data-form-template novalidate>
      <div class="modal-header">
        <h2 class="modal-title h5" id="modalTemplatesTitulo">Enviar modelo aprovado</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <div class="modal-body">
        <p class="small text-body-secondary">Modelos são sempre cobrados pela Meta. Use quando a janela de 24 h estiver fechada e não der para responder pelo celular.</p>
        <div class="alert alert-danger d-none" role="alert" data-tpl-erro></div>
        <label class="form-label" for="tplEscolha">Modelo</label>
        <select class="form-select mb-3" id="tplEscolha" data-tpl-escolha><option value="">Carregando…</option></select>
        <div class="border rounded p-2 mb-3 small ce-tpl-previa d-none" data-tpl-previa></div>
        <div data-tpl-vars></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-primary" data-tpl-enviar disabled>Continuar</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php View::partial('modal_mover', ['motivos' => $motivos]); ?>
