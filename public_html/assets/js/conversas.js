/* CRM Mobi Hauss - caixa de entrada do WhatsApp (Etapa 4).
 * Todo dado de mensagem entra na tela por textContent (nunca innerHTML).
 * Um único polling por aba (/api/novidades): 5 s com conversa aberta, 15 s só a lista, apenas com a aba visível;
 * a cada 30 s ele traz também os alertas do cabeçalho (o polling de alertas do layout fica desligado nesta página). */
(function () {
  'use strict';
  var raiz = document.getElementById('caixaEntrada');
  if (!raiz) { return; }
  var BASE = document.body.getAttribute('data-base') || '';
  function csrf() { return (document.querySelector('input[name="_csrf"]') || {}).value || ''; }
  function $(sel, el) { return (el || raiz).querySelector(sel); }
  function el(tag, classe, texto) {
    var e = document.createElement(tag);
    if (classe) { e.className = classe; }
    if (texto !== undefined && texto !== null) { e.textContent = texto; }
    return e;
  }
  function icone(nome, extra) { var i = el('i', 'bi ' + nome + (extra ? ' ' + extra : '')); i.setAttribute('aria-hidden', 'true'); return i; }
  /** Avatar: iniciais do nome; contato sem nome (só o número) ganha o ícone de pessoa em vez de "+9". */
  function preencherAvatar(av, nome) {
    av.textContent = '';
    var partes = String(nome || '').trim().split(/\s+/).filter(function (p) { return /\p{L}/u.test(p); });
    if (!partes.length) { av.appendChild(icone('bi-person-fill')); return; }
    var ini = partes[0].match(/\p{L}/u)[0] + (partes.length > 1 ? partes[partes.length - 1].match(/\p{L}/u)[0] : '');
    av.textContent = ini.toUpperCase();
  }
  function lerJson(r) {
    if (r.status === 204) { return Promise.resolve({ status: 204 }); }
    return r.json().catch(function () { return { ok: false, erro: 'Resposta inesperada do servidor (' + r.status + ').' }; })
      .then(function (j) { j.status = r.status; return j; });
  }
  function getJson(url, polling) {
    var h = { 'Accept': 'application/json' };
    if (polling) { h['X-Polling'] = '1'; }
    return fetch(url, { credentials: 'same-origin', headers: h }).then(lerJson);
  }
  function postar(url, corpo, json) {
    var h = { 'Accept': 'application/json', 'X-Requested-With': 'fetch', 'X-CSRF-Token': csrf() };
    if (json) { h['Content-Type'] = 'application/json'; }
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: h, body: json ? JSON.stringify(corpo) : corpo }).then(lerJson);
  }
  var ERRO_REDE = 'Sem conexão com o servidor. Tente de novo.';

  // Aviso flutuante (o mesmo estilo do resto do sistema)
  var aviso = document.querySelector('.aviso-ordem');
  if (!aviso) { aviso = el('div', 'aviso-ordem'); aviso.setAttribute('role', 'status'); aviso.setAttribute('aria-live', 'polite'); document.body.appendChild(aviso); }
  var timerAviso = null;
  function avisar(texto, erro) {
    aviso.textContent = texto;
    aviso.classList.toggle('text-danger', !!erro);
    clearTimeout(timerAviso);
    timerAviso = setTimeout(function () { aviso.textContent = ''; }, erro ? 7000 : 3500);
  }

  // ------------------------------------------------------------------ estado
  var filtro = 'todas';
  var busca = '';
  var offset = 0;
  var aberta = 0;
  var cursor = null;
  var cab = null; // cabeçalho da conversa aberta
  var janelaFim = 0; // Date.now() em que a janela fecha
  var maisAntigas = false;
  var templatesAtivos = raiz.getAttribute('data-templates') === '1';
  var respostas = [];
  try { respostas = JSON.parse(raiz.getAttribute('data-respostas') || '[]'); } catch (e) { respostas = []; }

  var itens = $('[data-itens]');
  var listaVazia = $('[data-lista-vazia]');
  var maisWrap = $('[data-mais-wrap]');
  var semConversa = $('[data-sem-conversa]');
  var abertaWrap = $('[data-aberta-wrap]');
  var caixaMsgs = $('[data-mensagens]');
  var listaMsgs = $('[data-lista-msgs]');
  var antigasWrap = $('[data-antigas-wrap]');
  var form = $('[data-compor]');
  var texto = $('[data-texto]');
  var arquivo = $('[data-arquivo]');
  var painel = $('[data-painel-corpo]');

  // ------------------------------------------------------------------ lista
  function itemEl(it) {
    var b = el('button', 'ce-item');
    b.type = 'button';
    b.setAttribute('data-conversa', String(it.id));
    if (it.id === aberta) { b.setAttribute('aria-current', 'true'); }
    var av = el('span', 'ce-avatar');
    preencherAvatar(av, it.nome);
    av.setAttribute('aria-hidden', 'true');
    b.appendChild(av);
    var corpo = el('span', 'ce-item-corpo');
    var l1 = el('span', 'ce-item-linha');
    l1.appendChild(el('span', 'ce-item-nome', it.nome));
    var hora = el('span', 'ce-item-hora' + (it.nao_lidas ? ' nao-lida' : ''), it.quando);
    hora.title = it.quando_completo;
    l1.appendChild(hora);
    corpo.appendChild(l1);
    var l2 = el('span', 'ce-item-linha');
    l2.appendChild(el('span', 'ce-item-previa', (it.de_mim ? 'Você: ' : '') + it.previa));
    if (it.nao_lidas) {
      var n = el('span', 'ce-contador', String(it.nao_lidas));
      n.setAttribute('aria-label', it.nao_lidas + (it.nao_lidas === 1 ? ' mensagem não lida' : ' mensagens não lidas'));
      l2.appendChild(n);
    }
    corpo.appendChild(l2);
    if (it.anuncio || it.sem_resposta || it.encerrada) {
      var selos = el('span', 'ce-selos');
      if (it.anuncio) { selos.appendChild(el('span', 'badge text-bg-primary', 'Anúncio')); }
      if (it.sem_resposta) { selos.appendChild(el('span', 'badge text-bg-danger', it.sem_resposta)); }
      if (it.encerrada) { selos.appendChild(el('span', 'badge text-bg-secondary', 'Encerrada')); }
      corpo.appendChild(selos);
    }
    b.appendChild(corpo);
    return b;
  }
  var carregandoLista = false;
  function carregarLista(acrescentar) {
    if (carregandoLista) { return Promise.resolve(); }
    carregandoLista = true;
    var off = acrescentar ? offset : 0;
    var url = BASE + '/conversas/lista?filtro=' + encodeURIComponent(filtro) + '&q=' + encodeURIComponent(busca) + '&offset=' + off;
    return getJson(url, !acrescentar && cursor !== null).then(function (r) {
      if (r.status === 401) { sessaoEncerrada(); return; }
      if (!r.ok) { throw new Error(r.erro || 'Não foi possível carregar as conversas.'); }
      var focoId = document.activeElement && document.activeElement.getAttribute && document.activeElement.getAttribute('data-conversa');
      var topo = itens.scrollTop;
      if (!acrescentar) { itens.textContent = ''; offset = 0; }
      r.itens.forEach(function (it) { itens.appendChild(itemEl(it)); });
      offset = off + r.itens.length;
      itens.setAttribute('aria-busy', 'false');
      if (!acrescentar) { itens.scrollTop = topo; }
      if (focoId) { var f = itens.querySelector('[data-conversa="' + focoId + '"]'); if (f) { f.focus(); } }
      maisWrap.classList.toggle('d-none', !r.mais);
      var vazio = !itens.querySelector('.ce-item');
      listaVazia.classList.toggle('d-none', !vazio);
      listaVazia.textContent = busca ? 'Nenhuma conversa encontrada para "' + busca + '".'
        : ({ sem_resposta: 'Nenhuma conversa esperando resposta. Tudo em dia!', minhas: 'Nenhuma conversa sua por enquanto.', encerradas: 'Nenhuma conversa encerrada.' }[filtro]
          || 'Nenhuma conversa ainda. Quando um cliente escrever no WhatsApp da loja, ela aparece aqui.');
    }).catch(function (e) {
      itens.setAttribute('aria-busy', 'false');
      if (!itens.querySelector('.ce-item')) {
        itens.textContent = '';
        var p = el('div', 'alert alert-danger m-2', (e.message || ERRO_REDE) + ' ');
        var tentar = el('button', 'btn btn-sm btn-outline-danger', 'Tentar de novo');
        tentar.type = 'button';
        tentar.addEventListener('click', function () { carregarLista(false); });
        p.appendChild(tentar);
        itens.appendChild(p);
      } else { avisar(e.message || ERRO_REDE, true); }
    }).then(function () { carregandoLista = false; });
  }
  raiz.querySelectorAll('[data-filtro]').forEach(function (b) {
    b.addEventListener('click', function () {
      filtro = b.getAttribute('data-filtro');
      raiz.querySelectorAll('[data-filtro]').forEach(function (o) { o.classList.toggle('active', o === b); o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
      carregarLista(false);
    });
  });
  var timerBusca = null;
  $('#ceBusca').addEventListener('input', function (ev) {
    clearTimeout(timerBusca);
    timerBusca = setTimeout(function () { busca = ev.target.value.trim(); carregarLista(false); }, 350);
  });
  $('[data-busca]').addEventListener('submit', function (ev) { ev.preventDefault(); clearTimeout(timerBusca); busca = $('#ceBusca').value.trim(); carregarLista(false); });
  $('[data-mais]').addEventListener('click', function () { carregarLista(true); });
  itens.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-conversa]');
    if (b) { abrir(parseInt(b.getAttribute('data-conversa'), 10), true); }
  });

  // ------------------------------------------------------------------ mensagens
  var ICONES = { enviando: ['bi-clock', 'Enviando'], enviada: ['bi-check2', 'Enviada'], entregue: ['bi-check2-all', 'Entregue'],
    lida: ['bi-check2-all ce-status-lida', 'Lida'], reproduzida: ['bi-check2-all ce-status-lida', 'Reproduzida'], falhou: ['bi-exclamation-circle-fill ce-status-falhou', 'Falhou'] };
  function bolha(m) {
    var linha = el('div', 'ce-msg ' + m.direcao + (m.status === 'falhou' ? ' falhou' : ''));
    linha.setAttribute('data-msg', String(m.id));
    linha.setAttribute('data-ordem', m.ordem);
    linha.setAttribute('data-dia', m.dia);
    linha.setAttribute('data-dia-txt', m.dia_txt);
    var b = el('div', 'ce-bolha');
    if (m.tipo === 'reaction') {
      b.appendChild(el('div', 'ce-reacao', m.texto ? 'Reagiu ' + m.texto + ' a uma mensagem' : 'Removeu uma reação'));
    } else {
      if (m.midia) { b.appendChild(midiaEl(m)); }
      if (m.apagada) {
        b.appendChild(el('div', 'ce-texto-msg apagada', 'Mensagem apagada'));
      } else if (m.texto) {
        if (m.template) { b.appendChild(el('div', 'small text-body-secondary', 'Modelo: ' + m.template)); }
        b.appendChild(el('div', 'ce-texto-msg', m.texto));
      }
    }
    if (m.erro) { b.appendChild(el('div', 'ce-erro', m.erro)); }
    var meta = el('div', 'ce-meta');
    if (m.historico) { meta.appendChild(el('span', '', 'histórico ·')); }
    if (m.editada) { meta.appendChild(el('span', '', 'editada ·')); }
    if (m.cobrada) { meta.appendChild(el('span', '', 'cobrada ·')); }
    if (m.autor) { meta.appendChild(el('span', '', m.autor + ' ·')); }
    var hora = el('span', '', m.hora);
    hora.title = m.quando;
    meta.appendChild(hora);
    if (m.direcao === 'saida' && ICONES[m.status]) {
      var ic = icone(ICONES[m.status][0]);
      meta.appendChild(ic);
      var vh = el('span', 'visually-hidden', ICONES[m.status][1]);
      meta.appendChild(vh);
    }
    b.appendChild(meta);
    linha.appendChild(b);
    return linha;
  }
  function midiaEl(m) {
    var md = m.midia;
    var caixa = el('div');
    if (!md.url) {
      caixa.appendChild(el('div', 'ce-midia-aviso', md.aviso || 'Arquivo não disponível'));
      return caixa;
    }
    var de = m.direcao === 'entrada' ? 'do cliente' : 'enviada';
    if (md.categoria === 'image' || md.categoria === 'sticker') {
      var a = el('a');
      a.href = md.url; a.target = '_blank'; a.rel = 'noopener';
      var img = el('img', 'ce-midia-img' + (md.categoria === 'sticker' ? ' figurinha' : ''));
      img.src = md.url; img.loading = 'lazy';
      img.alt = md.categoria === 'sticker' ? 'Figurinha ' + de : 'Imagem ' + de + (m.texto ? ': ' + m.texto : '');
      a.appendChild(img);
      caixa.appendChild(a);
    } else if (md.categoria === 'audio') {
      var au = el('audio', 'ce-midia-audio');
      au.controls = true; au.preload = 'none'; au.src = md.url;
      au.setAttribute('aria-label', 'Áudio ' + de);
      caixa.appendChild(au);
    } else if (md.categoria === 'video') {
      var v = el('video', 'ce-midia-video');
      v.controls = true; v.preload = 'metadata'; v.src = md.url;
      v.setAttribute('aria-label', 'Vídeo ' + de);
      caixa.appendChild(v);
    } else {
      var d = el('a', 'ce-midia-doc');
      d.href = md.baixar; d.rel = 'noopener';
      d.appendChild(icone('bi-file-earmark-arrow-down fs-4'));
      var t = el('span');
      t.appendChild(el('span', 'd-block text-break', md.nome || 'Documento'));
      t.appendChild(el('small', 'text-body-secondary', (md.tamanho ? md.tamanho + ' · ' : '') + 'Baixar'));
      d.appendChild(t);
      caixa.appendChild(d);
    }
    return caixa;
  }
  function pertoDoFim() { return caixaMsgs.scrollHeight - caixaMsgs.scrollTop - caixaMsgs.clientHeight < 120; }
  function rolarFim() { caixaMsgs.scrollTop = caixaMsgs.scrollHeight; }
  function separadores() {
    listaMsgs.querySelectorAll('.ce-dia').forEach(function (s) { s.remove(); });
    var ultimo = null;
    listaMsgs.querySelectorAll('.ce-msg').forEach(function (m) {
      var d = m.getAttribute('data-dia');
      if (d !== ultimo) {
        var s = el('div', 'ce-dia');
        s.appendChild(el('span', '', m.getAttribute('data-dia-txt')));
        listaMsgs.insertBefore(s, m);
        ultimo = d;
      }
    });
  }
  /** Insere ou troca a mensagem no lugar certo (ordem por data e id). */
  function colocar(m) {
    var novo = bolha(m);
    var velho = listaMsgs.querySelector('[data-msg="' + m.id + '"]');
    if (velho) { velho.replaceWith(novo); return false; }
    var depois = null;
    var todas = listaMsgs.querySelectorAll('.ce-msg');
    for (var i = todas.length - 1; i >= 0; i--) {
      if (todas[i].getAttribute('data-ordem') <= m.ordem) { depois = todas[i]; break; }
    }
    if (depois) { depois.after(novo); } else { listaMsgs.insertBefore(novo, listaMsgs.firstChild); }
    return true;
  }

  // ------------------------------------------------------------------ conversa aberta
  var carregandoConversa = 0;
  function abrir(id, foco) {
    aberta = id;
    if (timerCiclo !== null && !emAndamento) { agendar(); } // passa para o ritmo de 5 s da conversa aberta
    var pedido = ++carregandoConversa;
    raiz.classList.add('mostrar-conversa');
    semConversa.classList.add('d-none');
    abertaWrap.classList.remove('d-none');
    listaMsgs.textContent = '';
    listaMsgs.appendChild(el('div', 'text-center text-body-secondary small py-4', 'Carregando a conversa…'));
    antigasWrap.classList.add('d-none');
    itens.querySelectorAll('[data-conversa]').forEach(function (b) {
      if (b.getAttribute('data-conversa') === String(id)) { b.setAttribute('aria-current', 'true'); } else { b.removeAttribute('aria-current'); }
    });
    try { history.replaceState(null, '', BASE + '/conversas?c=' + id); } catch (e) { /* ignora */ }
    return getJson(BASE + '/conversas/' + id).then(function (r) {
      if (pedido !== carregandoConversa) { return; }
      if (r.status === 401) { sessaoEncerrada(); return; }
      if (r.status === 404) {
        // Conversa que deixou de ser desta pessoa (lead passou para outro vendedor): tira da lista
        fechar(); avisar('Esta conversa não está mais disponível.', true); carregarLista(false); return;
      }
      if (!r.ok) { throw new Error(r.erro || 'Não foi possível abrir a conversa.'); }
      listaMsgs.textContent = '';
      r.mensagens.forEach(colocar);
      separadores();
      maisAntigas = r.mais_antigas;
      antigasWrap.classList.toggle('d-none', !maisAntigas);
      aplicarCabecalho(r.conversa);
      rolarFim();
      var item = itens.querySelector('[data-conversa="' + id + '"] .ce-contador');
      if (item) { item.remove(); }
      if (foco && !texto.disabled && window.matchMedia('(pointer: fine)').matches) { texto.focus(); } else if (foco) { $('#ceNome').setAttribute('tabindex', '-1'); $('#ceNome').focus(); }
    }).catch(function (e) {
      listaMsgs.textContent = '';
      listaMsgs.appendChild(el('div', 'alert alert-danger m-2', e.message || ERRO_REDE));
    });
  }
  function fechar() {
    aberta = 0;
    cab = null;
    raiz.classList.remove('mostrar-conversa', 'painel-aberto');
    abertaWrap.classList.add('d-none');
    semConversa.classList.remove('d-none');
    try { history.replaceState(null, '', BASE + '/conversas'); } catch (e) { /* ignora */ }
  }
  $('[data-voltar]').addEventListener('click', function () {
    var id = aberta;
    fechar();
    var item = itens.querySelector('[data-conversa="' + id + '"]');
    if (item) { item.focus(); }
  });
  $('[data-antigas]').addEventListener('click', function () {
    var primeira = listaMsgs.querySelector('.ce-msg');
    if (!primeira) { return; }
    var altura = caixaMsgs.scrollHeight;
    getJson(BASE + '/conversas/' + aberta + '/mensagens?antes=' + primeira.getAttribute('data-msg')).then(function (r) {
      if (!r.ok) { throw new Error(r.erro || 'Não foi possível carregar.'); }
      r.mensagens.forEach(colocar);
      separadores();
      antigasWrap.classList.toggle('d-none', !r.mais_antigas);
      caixaMsgs.scrollTop = caixaMsgs.scrollHeight - altura;
    }).catch(function (e) { avisar(e.message || ERRO_REDE, true); });
  });

  function aplicarCabecalho(c) {
    if (!c || c.id !== aberta) { return; }
    cab = c;
    $('[data-cab-nome]').textContent = c.nome;
    $('[data-cab-telefone]').textContent = c.telefone;
    preencherAvatar($('[data-cab-iniciais]'), c.nome);
    $('[data-cab-contato]').href = c.contato_link;
    $('[data-encerrar]').classList.toggle('d-none', c.encerrada);
    $('[data-reabrir]').classList.toggle('d-none', !c.encerrada);
    $('[data-cab-encerrada]').classList.toggle('d-none', !c.encerrada);
    $('[data-cab-nao-lead]').classList.toggle('d-none', !c.nao_lead);
    $('[data-cab-loja]').classList.toggle('d-none', !c.iniciada_pela_loja);
    $('[data-nao-lead]').classList.toggle('d-none', !!c.nao_lead);
    $('[data-e-lead]').classList.toggle('d-none', !c.nao_lead);
    var sr = $('[data-cab-sem-resposta]');
    sr.textContent = c.sem_resposta;
    sr.classList.toggle('d-none', !c.sem_resposta);
    var grat = $('[data-gratuita]');
    grat.textContent = c.gratuita_ate ? 'Grátis (anúncio) até ' + c.gratuita_ate : '';
    grat.classList.toggle('d-none', !c.gratuita_ate);
    var custo = $('[data-custo]');
    custo.classList.toggle('d-none', !c.custo);
    if (c.custo) {
      custo.textContent = c.custo.cobrada ? 'Próxima resposta: cobrada' : 'Próxima resposta: grátis';
      custo.className = 'badge ' + (c.custo.cobrada ? 'text-bg-warning' : 'text-bg-light border');
      custo.title = c.custo.motivo;
    }
    janelaFim = Date.now() + c.janela_restante_s * 1000;
    atualizarJanela();
    montarPainel(c.oportunidade);
  }
  function atualizarJanela() {
    if (!cab) { return; }
    var resta = Math.max(0, Math.floor((janelaFim - Date.now()) / 1000));
    var badge = $('[data-janela]');
    var aberta24 = resta > 0;
    if (aberta24) {
      var h = Math.floor(resta / 3600), m = Math.floor((resta % 3600) / 60), s = resta % 60;
      badge.textContent = 'Janela aberta: ' + (h ? h + ' h ' + String(m).padStart(2, '0') + ' min' : (m ? m + ' min ' + String(s).padStart(2, '0') + ' s' : s + ' s'));
      badge.className = 'badge ' + (resta < 3600 ? 'text-bg-warning' : 'text-bg-success');
      badge.title = 'Fecha em ' + cab.janela_ate;
    } else {
      badge.textContent = 'Janela fechada';
      badge.className = 'badge text-bg-secondary';
      badge.title = cab.janela_ate ? 'Fechou em ' + cab.janela_ate : 'O cliente ainda não escreveu';
    }
    var fechada = $('[data-janela-fechada]');
    fechada.classList.toggle('d-none', aberta24);
    $('[data-janela-fechada-texto]').textContent = templatesAtivos ? 'Janela fechada: responda pelo celular ou use um modelo (cobrado).' : 'Janela fechada: responda pelo celular.';
    var bt = $('[data-abrir-templates-fechada]');
    if (bt) { bt.classList.toggle('d-none', !templatesAtivos); }
    // Texto livre e anexo só com a janela aberta
    texto.disabled = !aberta24;
    $('[data-btn-anexo]').disabled = !aberta24;
    $('[data-btn-emoji]').disabled = !aberta24;
    $('[data-enviar]').disabled = !aberta24;
    texto.placeholder = aberta24 ? 'Mensagem ( / atalhos)' : 'Janela fechada';
  }
  setInterval(atualizarJanela, 1000);

  function montarPainel(op) {
    painel.textContent = '';
    if (!op) {
      painel.appendChild(el('p', 'small text-body-secondary', 'Esta conversa não está ligada a uma oportunidade aberta (por exemplo, conversa iniciada pelo celular ou importada do histórico).'));
      return;
    }
    var wrap = el('div');
    wrap.setAttribute('data-ficha', String(op.id));
    wrap.setAttribute('data-titulo', cab ? cab.nome : '');
    var dl = el('dl');
    [['Funil', op.funil], ['Linha', op.linha || '—'], [op.valor_rotulo, op.valor || '—'], ['Origem', op.origem || '—']].forEach(function (p) {
      dl.appendChild(el('dt', '', p[0]));
      dl.appendChild(el('dd', '', p[1]));
    });
    if (op.anuncio) { dl.appendChild(el('dt', '', 'Anúncio')); dl.appendChild(el('dd', '', op.anuncio)); }
    wrap.appendChild(dl);
    var rot = el('label', 'form-label small mb-1', 'Etapa');
    rot.htmlFor = 'cePainelEtapa';
    wrap.appendChild(rot);
    var sel = el('select', 'form-select mb-3');
    sel.id = 'cePainelEtapa';
    sel.setAttribute('data-ficha-mover', String(op.id));
    sel.setAttribute('data-etapa-atual', String(op.etapa_id));
    sel.setAttribute('data-orcamento', op.orcamento);
    op.etapas.forEach(function (e) {
      var o = el('option', '', e.nome);
      o.value = String(e.id);
      o.setAttribute('data-etapa', JSON.stringify(e));
      if (e.id === op.etapa_id) { o.selected = true; }
      sel.appendChild(o);
    });
    wrap.appendChild(sel);
    var a = el('a', 'btn btn-outline-primary w-100', 'Abrir a ficha');
    a.href = op.link;
    a.insertBefore(icone('bi-box-arrow-up-right'), a.firstChild);
    wrap.appendChild(a);
    painel.appendChild(wrap);
  }
  // Etapa movida pelo painel (o fluxo de mover é o mesmo do Kanban, em oportunidades.js): atualiza o resumo
  raiz.addEventListener('crm:etapa-movida', function () { recarregarCabecalho(); });
  function recarregarCabecalho() {
    if (!aberta) { return; }
    getJson(BASE + '/conversas/' + aberta).then(function (r) { if (r.ok) { aplicarCabecalho(r.conversa); } }).catch(function () { /* próximo ciclo */ });
  }
  $('[data-alternar-painel]').addEventListener('click', function (ev) {
    var abrirP = !raiz.classList.contains('painel-aberto');
    raiz.classList.toggle('painel-aberto', abrirP);
    ev.currentTarget.setAttribute('aria-expanded', abrirP ? 'true' : 'false');
    if (abrirP) { $('[data-fechar-painel]').focus(); }
  });
  $('[data-fechar-painel]').addEventListener('click', function () {
    raiz.classList.remove('painel-aberto');
    var b = $('[data-alternar-painel]');
    b.setAttribute('aria-expanded', 'false');
    b.focus();
  });

  function acaoConversa(caminho) {
    postar(BASE + '/conversas/' + aberta + '/' + caminho, new FormData(), false).then(function (r) {
      if (!r.ok) { throw new Error(r.erro || 'Não foi possível concluir.'); }
      avisar(r.msg);
      aplicarCabecalho(r.conversa);
      carregarLista(false);
    }).catch(function (e) { avisar(e.message || ERRO_REDE, true); });
  }
  $('[data-encerrar]').addEventListener('click', function () {
    // Encerrar não responde o cliente: o alerta continua até alguém responder
    if (cab && cab.aguardando && !window.confirm('O cliente está esperando resposta. Encerrar não responde: o alerta de lead sem atendimento continua até alguém responder. Encerrar mesmo assim?')) { return; }
    acaoConversa('encerrar');
  });
  $('[data-reabrir]').addEventListener('click', function () { acaoConversa('reabrir'); });
  $('[data-nao-lead]').addEventListener('click', function () {
    if (!window.confirm('Marcar esta conversa como "não é lead"? Novas mensagens dela não vão criar oportunidade. Dá para desfazer depois.')) { return; }
    acaoConversa('nao-lead');
  });
  $('[data-e-lead]').addEventListener('click', function () { acaoConversa('e-lead'); });

  // ------------------------------------------------------------------ envio
  var modalCustoEl = document.getElementById('modalCusto');
  var modalCusto = modalCustoEl && window.bootstrap ? bootstrap.Modal.getOrCreateInstance(modalCustoEl) : null;
  var acaoConfirmada = null;
  /** Mostra "Esta mensagem será cobrada pela Meta..." e só segue se a pessoa clicar em "Enviar mesmo assim". */
  function confirmarCusto(r, seguir) {
    modalCustoEl.querySelector('[data-custo-aviso]').textContent = r.aviso;
    modalCustoEl.querySelector('[data-custo-motivo]').textContent = r.motivo || '';
    acaoConfirmada = seguir;
    modalCusto.show();
  }
  if (modalCustoEl) {
    modalCustoEl.querySelector('[data-custo-confirmar]').addEventListener('click', function () {
      var f = acaoConfirmada;
      acaoConfirmada = null;
      modalCusto.hide();
      if (f) { f(); }
    });
    modalCustoEl.addEventListener('hidden.bs.modal', function () { acaoConfirmada = null; if (!texto.disabled) { texto.focus(); } });
  }

  var enviando = false;
  function enviar(confirmado) {
    if (enviando || !aberta) { return; }
    var t = texto.value;
    var f = arquivo.files && arquivo.files[0];
    if (!t.trim() && !f) { texto.focus(); return; }
    var dados = new FormData();
    dados.append('texto', t);
    if (f) { dados.append('arquivo', f); }
    if (confirmado) { dados.append('confirmar', '1'); }
    enviando = true;
    var botao = $('[data-enviar]');
    botao.disabled = true;
    var idConversa = aberta;
    postar(BASE + '/conversas/' + idConversa + '/enviar', dados, false).then(function (r) {
      if (r.confirmar) { confirmarCusto(r, function () { enviar(true); }); return; }
      if (r.status === 401) { sessaoEncerrada(); return; }
      if (r.mensagem && idConversa === aberta) { colocar(r.mensagem); separadores(); rolarFim(); }
      if (r.conversa) { aplicarCabecalho(r.conversa); }
      if (!r.ok) { throw new Error(r.erro || 'Não foi possível enviar.'); }
      texto.value = '';
      ajustarAltura();
      limparAnexo();
      carregarLista(false);
    }).catch(function (e) { avisar(e.message || ERRO_REDE, true); })
      .then(function () { enviando = false; atualizarJanela(); });
  }
  form.addEventListener('submit', function (ev) { ev.preventDefault(); fecharSugestoes(); enviar(false); });
  function ajustarAltura() { texto.style.height = 'auto'; texto.style.height = Math.min(texto.scrollHeight + 2, 160) + 'px'; }
  texto.addEventListener('input', function () { ajustarAltura(); sugerir(); });

  // Enter envia no computador (Shift+Enter quebra a linha); no celular o Enter quebra a linha
  texto.addEventListener('keydown', function (ev) {
    if (navegarSugestoes(ev)) { return; }
    if (ev.key === 'Enter' && !ev.shiftKey && !ev.isComposing && window.matchMedia('(pointer: fine)').matches) {
      ev.preventDefault();
      enviar(false);
    }
  });

  // Anexo
  var LIMITES = { image: 5, audio: 16, video: 16, application: 100 };
  $('[data-btn-anexo]').addEventListener('click', function () { arquivo.click(); });
  arquivo.addEventListener('change', function () {
    var f = arquivo.files && arquivo.files[0];
    if (!f) { limparAnexo(); return; }
    var lim = LIMITES[(f.type || '').split('/')[0]] || 100;
    if (f.size > lim * 1048576) { avisar('Arquivo maior que o limite do WhatsApp (' + lim + ' MB).', true); limparAnexo(); return; }
    $('[data-anexo-nome]').textContent = f.name + ' (' + (f.size >= 1048576 ? (f.size / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB') + ')';
    $('[data-anexo-info]').classList.remove('d-none');
    texto.placeholder = 'Legenda (opcional)';
    texto.focus();
  });
  function limparAnexo() {
    arquivo.value = '';
    $('[data-anexo-info]').classList.add('d-none');
  }
  $('[data-anexo-remover]').addEventListener('click', function () { limparAnexo(); $('[data-btn-anexo]').focus(); });

  // Emojis (teclado do sistema também funciona)
  var painelEmoji = $('[data-emojis]');
  $('[data-btn-emoji]').addEventListener('click', function (ev) {
    var mostrar = painelEmoji.classList.contains('d-none');
    painelEmoji.classList.toggle('d-none', !mostrar);
    ev.currentTarget.setAttribute('aria-expanded', mostrar ? 'true' : 'false');
    if (mostrar) { var p = painelEmoji.querySelector('button'); if (p) { p.focus(); } }
  });
  painelEmoji.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-emoji]');
    if (!b) { return; }
    inserir(b.getAttribute('data-emoji'));
  });
  painelEmoji.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') { painelEmoji.classList.add('d-none'); $('[data-btn-emoji]').setAttribute('aria-expanded', 'false'); $('[data-btn-emoji]').focus(); }
  });
  function inserir(s) {
    var ini = texto.selectionStart || texto.value.length, fim = texto.selectionEnd || ini;
    texto.value = texto.value.slice(0, ini) + s + texto.value.slice(fim);
    texto.focus();
    texto.selectionStart = texto.selectionEnd = ini + s.length;
    ajustarAltura();
  }

  // Respostas rápidas: "/" + atalho no campo
  var sug = $('[data-sugestoes]');
  var sugItens = [];
  var sugIndice = -1;
  var sugInicio = -1;
  function sugerir() {
    var pos = texto.selectionStart || 0;
    var antes = texto.value.slice(0, pos);
    var m = /(^|\s)\/([a-z0-9_-]*)$/i.exec(antes);
    if (!m || !respostas.length) { fecharSugestoes(); return; }
    var termo = m[2].toLowerCase();
    sugInicio = pos - m[2].length - 1;
    sugItens = respostas.filter(function (r) { return r.atalho.indexOf(termo) === 0; }).slice(0, 8);
    if (!sugItens.length) { fecharSugestoes(); return; }
    sug.textContent = '';
    sugItens.forEach(function (r, i) {
      var b = el('button', 'ce-sugestao');
      b.type = 'button';
      b.id = 'ceSug' + i;
      b.setAttribute('role', 'option');
      b.setAttribute('aria-selected', i === 0 ? 'true' : 'false');
      b.appendChild(el('strong', '', '/' + r.atalho));
      b.appendChild(el('small', '', r.texto));
      b.addEventListener('mousedown', function (ev) { ev.preventDefault(); escolher(i); });
      sug.appendChild(b);
    });
    sugIndice = 0;
    texto.setAttribute('aria-activedescendant', 'ceSug0');
    sug.classList.remove('d-none');
  }
  function fecharSugestoes() {
    sug.classList.add('d-none');
    sugItens = [];
    sugIndice = -1;
    texto.removeAttribute('aria-activedescendant');
  }
  function escolher(i) {
    var r = sugItens[i];
    if (!r) { return; }
    var pos = texto.selectionStart || texto.value.length;
    texto.value = texto.value.slice(0, sugInicio) + r.texto + texto.value.slice(pos);
    var fim = sugInicio + r.texto.length;
    fecharSugestoes();
    texto.focus();
    texto.selectionStart = texto.selectionEnd = fim;
    ajustarAltura();
  }
  function navegarSugestoes(ev) {
    if (sug.classList.contains('d-none') || !sugItens.length) { return false; }
    if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
      ev.preventDefault();
      sugIndice = (sugIndice + (ev.key === 'ArrowDown' ? 1 : -1) + sugItens.length) % sugItens.length;
      sug.querySelectorAll('.ce-sugestao').forEach(function (b, i) { b.setAttribute('aria-selected', i === sugIndice ? 'true' : 'false'); });
      texto.setAttribute('aria-activedescendant', 'ceSug' + sugIndice);
      var atual = document.getElementById('ceSug' + sugIndice);
      if (atual) { atual.scrollIntoView({ block: 'nearest' }); }
      return true;
    }
    if (ev.key === 'Enter' || ev.key === 'Tab') { ev.preventDefault(); escolher(sugIndice); return true; }
    if (ev.key === 'Escape') { ev.preventDefault(); fecharSugestoes(); return true; }
    return false;
  }
  texto.addEventListener('blur', function () { setTimeout(fecharSugestoes, 150); });

  // ------------------------------------------------------------------ modelos (templates)
  var modalTplEl = document.getElementById('modalTemplates');
  if (modalTplEl && templatesAtivos) {
    var modalTpl = bootstrap.Modal.getOrCreateInstance(modalTplEl);
    var formTpl = modalTplEl.querySelector('[data-form-template]');
    var escolha = modalTplEl.querySelector('[data-tpl-escolha]');
    var previa = modalTplEl.querySelector('[data-tpl-previa]');
    var vars = modalTplEl.querySelector('[data-tpl-vars]');
    var erroTpl = modalTplEl.querySelector('[data-tpl-erro]');
    var btTpl = modalTplEl.querySelector('[data-tpl-enviar]');
    var lista = [];
    var abrirTemplates = function () {
      erroTpl.classList.add('d-none');
      escolha.textContent = '';
      escolha.appendChild(el('option', '', 'Carregando…'));
      vars.textContent = '';
      previa.classList.add('d-none');
      btTpl.disabled = true;
      modalTpl.show();
      getJson(BASE + '/conversas/templates').then(function (r) {
        if (!r.ok) { throw new Error(r.erro || 'Não foi possível listar os modelos.'); }
        lista = r.itens;
        escolha.textContent = '';
        var o0 = el('option', '', lista.length ? 'Escolha um modelo' : 'Nenhum modelo aprovado');
        o0.value = '';
        escolha.appendChild(o0);
        lista.forEach(function (t, i) {
          var o = el('option', '', t.nome + ' (' + t.idioma + ', ' + t.categoria.toLowerCase() + ')' + (t.suportado ? '' : ' — não suportado pelo CRM'));
          o.value = String(i);
          o.disabled = !t.suportado;
          escolha.appendChild(o);
        });
      }).catch(function (e) { erroTpl.textContent = e.message || ERRO_REDE; erroTpl.classList.remove('d-none'); });
    };
    var montarPrevia = function () {
      var t = lista[parseInt(escolha.value, 10)];
      if (!t) { previa.classList.add('d-none'); return; }
      var valores = Array.prototype.map.call(vars.querySelectorAll('input'), function (i) { return i.value.trim(); });
      previa.textContent = t.corpo.replace(/\{\{(\d+)\}\}/g, function (x, n) { return valores[n - 1] || x; });
      previa.classList.remove('d-none');
    };
    escolha.addEventListener('change', function () {
      vars.textContent = '';
      var t = lista[parseInt(escolha.value, 10)];
      btTpl.disabled = !t;
      if (!t) { montarPrevia(); return; }
      for (var i = 1; i <= t.variaveis; i++) {
        var lb = el('label', 'form-label', 'Variável {{' + i + '}}');
        lb.htmlFor = 'tplVar' + i;
        var inp = el('input', 'form-control mb-2');
        inp.id = 'tplVar' + i; inp.maxLength = 500; inp.required = true;
        if (i === 1 && cab) { inp.value = cab.nome.split(/\s+/)[0]; }
        inp.addEventListener('input', montarPrevia);
        vars.appendChild(lb);
        vars.appendChild(inp);
      }
      montarPrevia();
    });
    var enviarTpl = function (confirmado) {
      var t = lista[parseInt(escolha.value, 10)];
      if (!t || !aberta) { return; }
      var valores = Array.prototype.map.call(vars.querySelectorAll('input'), function (i) { return i.value; });
      if (valores.some(function (v) { return !v.trim(); })) { erroTpl.textContent = 'Preencha todas as variáveis.'; erroTpl.classList.remove('d-none'); return; }
      btTpl.disabled = true;
      postar(BASE + '/conversas/' + aberta + '/template', { nome: t.nome, idioma: t.idioma, valores: valores, confirmar: confirmado ? 1 : 0 }, true).then(function (r) {
        if (r.confirmar) {
          modalTpl.hide();
          confirmarCusto(r, function () { enviarTpl(true); });
          return;
        }
        if (r.mensagem) { colocar(r.mensagem); separadores(); rolarFim(); }
        if (r.conversa) { aplicarCabecalho(r.conversa); }
        if (!r.ok) { throw new Error(r.erro || 'Não foi possível enviar o modelo.'); }
        modalTpl.hide();
        avisar('Modelo enviado.');
        carregarLista(false);
      }).catch(function (e) { avisar(e.message || ERRO_REDE, true); })
        .then(function () { btTpl.disabled = false; });
    };
    formTpl.addEventListener('submit', function (ev) { ev.preventDefault(); enviarTpl(false); });
    var b1 = $('[data-btn-templates]');
    if (b1) { b1.addEventListener('click', abrirTemplates); }
    var b2 = $('[data-abrir-templates-fechada]');
    if (b2) { b2.addEventListener('click', abrirTemplates); }
  }

  // ------------------------------------------------------------------ polling único da aba
  var ultimoAlerta = 0;
  var emAndamento = false;
  var timerCiclo = null;
  var parado = false;
  function agendar() {
    clearTimeout(timerCiclo);
    if (parado) { return; }
    timerCiclo = setTimeout(ciclo, aberta ? 5000 : 15000);
  }
  function ciclo() {
    if (parado || emAndamento) { return; }
    if (document.visibilityState !== 'visible') { agendar(); return; }
    emAndamento = true;
    var comAlertas = Date.now() - ultimoAlerta >= 30000;
    var url = BASE + '/api/novidades?desde=' + encodeURIComponent(cursor || '') + (aberta ? '&conversa=' + aberta : '') + (comAlertas ? '&alertas=1' : '');
    getJson(url, true).then(function (r) {
      if (r.status === 401) { sessaoEncerrada(); return; }
      if (r.status === 204) { return; }
      if (!r.ok) { return; }
      if (comAlertas && r.alertas) { ultimoAlerta = Date.now(); if (window.crmAplicarAlertas) { window.crmAplicarAlertas(r.alertas); } }
      if (r.cursor) { cursor = r.cursor; }
      if (r.conversa_removida && r.conversa_removida === aberta) { fechar(); avisar('Esta conversa não está mais disponível.', true); carregarLista(false); }
      if (r.mensagens && aberta) {
        var fim = pertoDoFim();
        var novas = false;
        r.mensagens.forEach(function (m) { novas = colocar(m) || novas; });
        separadores();
        if (novas && fim) { rolarFim(); }
      }
      if (r.conversa) { aplicarCabecalho(r.conversa); }
      if (r.lista) { return carregarLista(false); }
    }).catch(function () { /* tenta no próximo ciclo */ })
      .then(function () { emAndamento = false; agendar(); });
  }
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible' && !emAndamento) { clearTimeout(timerCiclo); ciclo(); }
  });
  function sessaoEncerrada() {
    parado = true;
    clearTimeout(timerCiclo);
    avisar('Sessão encerrada. Recarregue a página e entre de novo.', true);
  }

  // ------------------------------------------------------------------ início
  carregarLista(false).then(function () {
    var inicial = parseInt(raiz.getAttribute('data-aberta') || '0', 10);
    if (inicial) { abrir(inicial, false); }
  });
  cursor = raiz.getAttribute('data-cursor') || null;
  ultimoAlerta = Date.now() - 25000;
  agendar();
})();
