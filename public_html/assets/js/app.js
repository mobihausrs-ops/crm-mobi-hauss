/* CRM Mobi Hauss - JavaScript da interface (sem dependências além do Bootstrap e SortableJS). */
(function () {
  'use strict';

  var csrf = (document.querySelector('input[name="_csrf"]') || {}).value || '';

  // Menu lateral recolhível (computador). Preferência guardada no navegador.
  var botaoRecolher = document.getElementById('recolherMenu');
  function aplicarRecolhido(recolhido) {
    document.body.classList.toggle('menu-recolhido', recolhido);
    if (botaoRecolher) {
      botaoRecolher.setAttribute('aria-pressed', recolhido ? 'true' : 'false');
      var rotulo = recolhido ? 'Expandir menu' : 'Recolher menu';
      botaoRecolher.setAttribute('aria-label', rotulo);
      botaoRecolher.setAttribute('title', rotulo);
      var span = botaoRecolher.querySelector('.rotulo');
      if (span) { span.textContent = rotulo; }
    }
  }
  try { aplicarRecolhido(localStorage.getItem('crmMenuRecolhido') === '1'); } catch (e) { /* sem localStorage */ }

  // Abas que rolam de lado (Configurações): mostra a aba ativa quando ela fica fora da faixa visível (ex.: Saúde do sistema
  // em 1366 px). Mexe só na rolagem da faixa de abas, nunca na da página.
  Array.prototype.forEach.call(document.querySelectorAll('.abas-rolaveis'), function (faixa) {
    var ativa = faixa.querySelector('.nav-link.active');
    if (!ativa || faixa.scrollWidth <= faixa.clientWidth) { return; }
    var rf = faixa.getBoundingClientRect();
    var ri = (ativa.parentElement || ativa).getBoundingClientRect();
    if (ri.right > rf.right) {
      faixa.scrollLeft += ri.right - rf.right + 16;
    } else if (ri.left < rf.left) {
      faixa.scrollLeft -= rf.left - ri.left + 16;
    }
  });
  if (botaoRecolher) {
    botaoRecolher.addEventListener('click', function () {
      var novo = !document.body.classList.contains('menu-recolhido');
      aplicarRecolhido(novo);
      try { localStorage.setItem('crmMenuRecolhido', novo ? '1' : '0'); } catch (e) { /* ignora */ }
    });
  }

  // Mostrar/ocultar senha
  document.querySelectorAll('[data-mostrar-senha]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var campo = document.getElementById(btn.getAttribute('data-mostrar-senha'));
      if (!campo) { return; }
      var mostrar = campo.type === 'password';
      campo.type = mostrar ? 'text' : 'password';
      btn.setAttribute('aria-label', mostrar ? 'Ocultar senha' : 'Mostrar senha');
      var i = btn.querySelector('i');
      if (i) { i.className = mostrar ? 'bi bi-eye-slash' : 'bi bi-eye'; }
    });
  });

  // Cor das bolinhas das etapas (via JS para respeitar o CSP)
  document.querySelectorAll('.bolinha[data-cor]').forEach(function (el) {
    var cor = el.getAttribute('data-cor');
    if (/^#[0-9a-fA-F]{6}$/.test(cor)) { el.style.backgroundColor = cor; }
  });

  // Seletor que navega para a URL escolhida (listas no celular)
  document.querySelectorAll('select[data-navegar]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      var destino = sel.value;
      if (destino.charAt(0) === '/' || destino.indexOf(window.location.origin + '/') === 0) {
        window.location.href = destino;
      }
    });
  });

  // Horário comercial: liga/desliga os campos do dia
  document.querySelectorAll('[data-alterna-dia]').forEach(function (chk) {
    chk.addEventListener('change', function () {
      var dia = chk.getAttribute('data-alterna-dia');
      document.querySelectorAll('input[data-dia="' + dia + '"]').forEach(function (campo) {
        campo.disabled = !chk.checked;
      });
    });
  });

  // Modal de etapa: preenche para editar ou limpa para nova
  var modalEtapa = document.getElementById('modalEtapa');
  if (modalEtapa) {
    modalEtapa.addEventListener('show.bs.modal', function (ev) {
      var origem = ev.relatedTarget;
      var dados = null;
      if (origem && origem.hasAttribute('data-etapa')) {
        try { dados = JSON.parse(origem.getAttribute('data-etapa')); } catch (e) { dados = null; }
      }
      var f = function (id) { return document.getElementById(id); };
      f('modalEtapaTitulo').textContent = dados ? 'Editar etapa' : 'Nova etapa';
      f('etapaId').value = dados ? dados.id : '';
      f('etapaNome').value = dados ? dados.nome : '';
      f('etapaTipo').value = dados ? dados.tipo : 'aberta';
      f('etapaCor').value = dados ? dados.cor : '#6c757d';
      f('etapaProb').value = dados ? dados.probabilidade : '0';
      f('etapaQual').checked = dados ? dados.marca_qualificado === '1' : false;
      f('etapaOrc').checked = dados ? dados.exige_valor_orcamento === '1' : false;
      f('etapaMot').checked = dados ? dados.exige_motivo === '1' : false;
      f('etapaAtiva').checked = dados ? dados.ativa === '1' : true;
      f('etapaDias').value = dados ? (dados.dias_parada || '') : '';
    });
    modalEtapa.addEventListener('shown.bs.modal', function () {
      document.getElementById('etapaNome').focus();
    });
  }

  // Ordenação das listas (etapas e listas): arrastar (SortableJS) ou botões subir/descer.
  // Salva via POST JSON com CSRF; desfaz na tela se o servidor recusar.
  document.querySelectorAll('.lista-ordenavel').forEach(function (lista) {
    var status = document.getElementById('statusOrdem');
    function ids() {
      return Array.prototype.map.call(lista.querySelectorAll(':scope > [data-id]'), function (li) { return li.getAttribute('data-id'); });
    }
    var timerAviso = null;
    function avisar(texto, erro) {
      if (!status) { return; }
      status.textContent = texto;
      status.classList.toggle('text-danger', !!erro);
      clearTimeout(timerAviso);
      timerAviso = setTimeout(function () { status.textContent = ''; }, erro ? 6000 : 3000);
    }
    function restaurar(ordem) {
      ordem.forEach(function (id) {
        var li = lista.querySelector(':scope > [data-id="' + id + '"]');
        if (li) { lista.appendChild(li); }
      });
    }
    function salvar(ordemAnterior) {
      var corpo = { ids: ids() };
      corpo[lista.getAttribute('data-ordenar-chave')] = lista.getAttribute('data-ordenar-valor');
      avisar('Salvando a nova ordem...');
      fetch(lista.getAttribute('data-ordenar-url'), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(corpo)
      }).then(function (r) {
        return r.json().catch(function () { return { ok: false }; }).then(function (j) {
          if (!r.ok || !j.ok) { throw new Error(j.erro || 'Não foi possível salvar a ordem.'); }
          avisar('Ordem salva.');
        });
      }).catch(function (e) {
        restaurar(ordemAnterior);
        avisar(e.message || 'Não foi possível salvar a ordem.', true);
      });
    }

    // Botões subir/descer (teclado e toque, sem precisar arrastar)
    lista.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-mover]');
      if (!btn || !lista.contains(btn)) { return; }
      var li = btn.closest('[data-id]');
      var anterior = ids();
      var passo = parseInt(btn.getAttribute('data-mover'), 10);
      var vizinho = passo < 0 ? li.previousElementSibling : li.nextElementSibling;
      if (!vizinho) { avisar(passo < 0 ? 'Já é o primeiro da lista.' : 'Já é o último da lista.'); return; }
      if (passo < 0) { lista.insertBefore(li, vizinho); } else { lista.insertBefore(vizinho, li); }
      btn.focus();
      salvar(anterior);
    });

    if (typeof Sortable === 'undefined') { return; }
    var ordemAnterior = null;
    Sortable.create(lista, {
      handle: '.alca',
      animation: 150,
      ghostClass: 'sortable-ghost',
      onStart: function () { ordemAnterior = ids(); },
      onEnd: function (ev) {
        if (ev.oldIndex === ev.newIndex) { return; }
        salvar(ordemAnterior);
      }
    });
  });
})();

/* Etapa 5: campos excludentes na atribuição (campanha OU anúncio). Ao preencher um, o outro é limpo:
   com anúncio, campanha e conjunto vêm do próprio anúncio (o servidor recusa campanha diferente).
   Delegação no documento: vale também para a ficha carregada depois na tela de Conversas. */
(function () {
  'use strict';
  function limparOutros(ev) {
    var campo = ev.target;
    if (!campo || !campo.matches || !campo.matches('[data-excl]')) { return; }
    var form = campo.closest('form[data-excludente]');
    if (!form || String(campo.value).trim() === '') { return; }
    form.querySelectorAll('[data-excl]').forEach(function (outro) {
      if (outro !== campo && outro.value !== '') {
        outro.value = '';
        var aviso = form.querySelector('[data-excl-aviso]');
        if (aviso) { aviso.textContent = 'Use a campanha ou o anúncio, não os dois: o outro campo foi limpo.'; }
      }
    });
  }
  document.addEventListener('input', limparOutros);
  document.addEventListener('change', limparOutros);
})();
