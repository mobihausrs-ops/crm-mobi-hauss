/* CRM Mobi Hauss - Etapa 9: modal de compromisso (agenda, ficha, Kanban e pedido), aviso de conflito,
   Kanban de pedidos (arrastar) e "Copiar link". Sem dependências além do Bootstrap e do SortableJS (só no Kanban de pedidos). */
(function () {
  'use strict';

  var BASE = document.body.getAttribute('data-base') || '';
  var ERRO_REDE = 'Sem conexão com o servidor. Tente de novo.';
  function csrf() { return (document.querySelector('input[name="_csrf"]') || {}).value || ''; }
  function lerJson(r) {
    return r.json().catch(function () { return { ok: false, erro: 'Resposta inesperada do servidor (' + r.status + ').' }; })
      .then(function (j) { j.status = r.status; return j; });
  }
  function postForm(url, dados) {
    return fetch(url, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch', 'X-CSRF-Token': csrf() },
      body: dados
    }).then(lerJson);
  }
  function postJson(url, corpo) {
    return fetch(url, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf() },
      body: JSON.stringify(corpo)
    }).then(lerJson);
  }
  // Recarrega a página repetindo o aviso depois (oportunidades.js mostra o aviso guardado e leva o foco ao título)
  function recarregarComAviso(msg) {
    try { sessionStorage.setItem('crmAvisoRecarga', msg); } catch (e) { /* ignora */ }
    window.location.reload();
  }
  // "Agora + N horas" no fuso da loja, para o datetime-local
  function localAgora(horas) {
    var d = new Date(Date.now() + (horas || 0) * 3600000);
    var fuso = document.body.getAttribute('data-fuso') || undefined;
    try {
      var p = {};
      new Intl.DateTimeFormat('en-CA', { timeZone: fuso, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', hourCycle: 'h23' })
        .formatToParts(d).forEach(function (x) { p[x.type] = x.value; });
      return p.year + '-' + p.month + '-' + p.day + 'T' + p.hour + ':00';
    } catch (e) {
      return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0') + 'T' + String(d.getHours()).padStart(2, '0') + ':00';
    }
  }
  // datetime-local + minutos (sem fuso: só aritmética de relógio)
  function somarMinutos(valor, min) {
    var m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/.exec(valor || '');
    if (!m) { return ''; }
    var d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]) + min * 60000);
    return d.getUTCFullYear() + '-' + String(d.getUTCMonth() + 1).padStart(2, '0') + '-' + String(d.getUTCDate()).padStart(2, '0') + 'T' +
      String(d.getUTCHours()).padStart(2, '0') + ':' + String(d.getUTCMinutes()).padStart(2, '0');
  }

  // ---------------------------------------------------------------- modal de compromisso
  var modalEl = document.getElementById('modalCompromisso');
  var form = document.getElementById('formCompromisso');
  if (modalEl && form && typeof bootstrap !== 'undefined') {
    var erro = form.querySelector('[data-erro]');
    var conflito = form.querySelector('[data-conflito]');
    var blocoEscolhida = form.querySelector('[data-oportunidade-escolhida]');
    var blocoBusca = form.querySelector('[data-oportunidade-busca]');
    var busca = document.getElementById('cpBusca');
    var resultados = form.querySelector('[data-oportunidade-resultados]');
    var origem = null;
    var fimTocado = false;

    var escolher = function (id, nome) {
      form.elements.oportunidade_id.value = id || '';
      form.querySelector('[data-oportunidade-nome]').textContent = nome || '';
      blocoEscolhida.classList.toggle('d-none', !id);
      blocoBusca.classList.toggle('d-none', !!id);
      resultados.innerHTML = '';
      busca.value = '';
    };
    var limparAvisos = function () {
      erro.classList.add('d-none');
      conflito.classList.add('d-none');
      form.elements.confirmar.value = '';
      form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
    };
    var abrir = function (d, botao) {
      form.reset();
      limparAvisos();
      ['id', 'pedido_id', 'assistencia_id'].forEach(function (k) { form.elements[k].value = d[k] || ''; });
      form.elements.tipo.value = d.tipo || 'visita';
      form.elements.inicio.value = d.inicio || localAgora(24);
      form.elements.fim.value = d.fim || '';
      form.elements.responsavel.value = d.responsavel !== undefined && d.responsavel !== null ? String(d.responsavel) : '';
      form.elements.endereco.value = d.endereco || '';
      form.elements.observacao.value = d.observacao || '';
      form.elements.status.value = d.status || 'agendado';
      fimTocado = !!d.fim;
      escolher(d.oportunidade_id, d.nome);
      var edicao = !!d.id;
      // Na edição o cliente não muda; vindo da ficha/pedido/assistência também não
      form.querySelector('[data-trocar-oportunidade]').classList.toggle('d-none', edicao || !!d.fixo);
      form.querySelector('[data-bloco-oportunidade]').classList.toggle('d-none', edicao && !d.oportunidade_id);
      form.querySelector('[data-bloco-status]').classList.toggle('d-none', !edicao);
      form.elements.tipo.disabled = !!d.assistencia_id;
      document.getElementById('modalCompromissoTitulo').textContent = edicao ? 'Editar compromisso' : 'Novo compromisso';
      origem = botao || null;
      bootstrap.Modal.getOrCreateInstance(modalEl).show();
    };
    modalEl.addEventListener('shown.bs.modal', function () { form.elements.tipo.disabled ? form.elements.inicio.focus() : form.elements.tipo.focus(); });
    modalEl.addEventListener('hidden.bs.modal', function () { if (origem && origem.isConnected) { origem.focus(); } });

    document.addEventListener('click', function (ev) {
      var novo = ev.target.closest('[data-novo-compromisso]');
      var editar = ev.target.closest('[data-editar-compromisso]');
      if (novo) {
        abrir({
          oportunidade_id: novo.getAttribute('data-oportunidade') || '', nome: novo.getAttribute('data-nome') || '',
          pedido_id: novo.getAttribute('data-pedido') || '', assistencia_id: novo.getAttribute('data-assistencia') || '',
          tipo: novo.getAttribute('data-tipo') || '', fixo: !!novo.getAttribute('data-oportunidade')
        }, novo);
      } else if (editar) {
        var d = {};
        try { d = JSON.parse(editar.getAttribute('data-editar-compromisso')); } catch (e) { d = {}; }
        abrir(d, editar);
      }
    });
    form.querySelector('[data-trocar-oportunidade]').addEventListener('click', function () { escolher('', ''); busca.focus(); });

    // Fim acompanha o início (1 h depois) até a pessoa mexer no fim
    form.elements.fim.addEventListener('input', function () { fimTocado = form.elements.fim.value !== ''; });
    form.elements.inicio.addEventListener('change', function () {
      if (!fimTocado && form.elements.inicio.value) { form.elements.fim.value = somarMinutos(form.elements.inicio.value, 60); }
    });

    var timer = null;
    var seq = 0;
    busca.addEventListener('input', function () {
      clearTimeout(timer);
      var q = busca.value.trim();
      if (q.length < 2) { resultados.innerHTML = ''; return; }
      timer = setTimeout(function () {
        var meu = ++seq;
        fetch(busca.getAttribute('data-busca-url') + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
          .then(lerJson).then(function (j) {
            if (meu !== seq) { return; }
            resultados.innerHTML = '';
            (j.itens || []).forEach(function (o) {
              var b = document.createElement('button');
              b.type = 'button';
              b.className = 'list-group-item list-group-item-action';
              b.textContent = o.nome + ' · ' + o.whatsapp + ' · ' + o.funil + ' / ' + o.etapa;
              b.addEventListener('click', function () { escolher(o.id, o.nome); form.elements.tipo.focus(); });
              resultados.appendChild(b);
            });
            if (!(j.itens || []).length) {
              var p = document.createElement('div');
              p.className = 'list-group-item small text-body-secondary';
              p.textContent = 'Nenhuma oportunidade encontrada.';
              resultados.appendChild(p);
            }
          }).catch(function () { erro.textContent = ERRO_REDE; erro.classList.remove('d-none'); });
      }, 300);
    });

    var enviar = function () {
      var botao = form.querySelector('button[type=submit]');
      botao.disabled = true;
      var dados = new FormData(form);
      if (form.elements.tipo.disabled) { dados.set('tipo', 'assistencia'); }
      postForm(form.action, dados).then(function (r) {
        if (r.status === 409 && r.confirmar) {
          // Conflito: mostra o aviso e deixa a pessoa decidir
          form.querySelector('[data-conflito-texto]').textContent = r.erro;
          conflito.classList.remove('d-none');
          conflito.focus();
          return;
        }
        if (!r.ok) {
          (r.exige || []).forEach(function (k) { var el = form.elements[k]; if (el) { el.classList.add('is-invalid'); } });
          throw new Error(r.erro || 'Não foi possível salvar o compromisso.');
        }
        bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        var naFicha = document.querySelector('#painelFichaCorpo [data-ficha], #fichaPagina [data-ficha]');
        if (naFicha || document.querySelector('[data-pagina-tarefas], .lista-tarefas')) {
          document.dispatchEvent(new CustomEvent('crm:recarregar-contexto', { detail: { msg: r.msg } }));
        } else if (document.querySelector('.agenda-semana, .agenda-mes, .lista-compromissos, [data-recarregar-compromisso]')) {
          recarregarComAviso(r.msg || 'Compromisso salvo.');
        } else {
          document.dispatchEvent(new CustomEvent('crm:recarregar-contexto', { detail: { msg: r.msg } }));
        }
      }).catch(function (e) {
        erro.textContent = e.message || ERRO_REDE;
        erro.classList.remove('d-none');
        erro.focus();
      }).then(function () { botao.disabled = false; });
    };
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      limparAvisos();
      if (!form.elements.inicio.value) {
        form.elements.inicio.classList.add('is-invalid');
        erro.textContent = 'Informe a data e a hora de início.';
        erro.classList.remove('d-none');
        form.elements.inicio.focus();
        return;
      }
      enviar();
    });
    form.querySelector('[data-agendar-mesmo-assim]').addEventListener('click', function () {
      form.elements.confirmar.value = '1';
      conflito.classList.add('d-none');
      enviar();
    });
  }

  // ---------------------------------------------------------------- copiar link (ficha do pedido)
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-copiar]');
    if (!b) { return; }
    var campo = document.querySelector(b.getAttribute('data-copiar'));
    if (!campo) { return; }
    var ok = function () { var t = b.textContent; b.textContent = 'Copiado'; setTimeout(function () { b.textContent = t; }, 2000); };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(campo.value).then(ok, function () { campo.select(); });
    } else {
      campo.select();
    }
  });

  // ---------------------------------------------------------------- Kanban de pedidos (arrastar entre status)
  var kp = document.getElementById('kanbanPedidos');
  if (kp && typeof Sortable !== 'undefined') {
    kp.querySelectorAll('ol.kanban-lista').forEach(function (ol) {
      Sortable.create(ol, {
        group: 'pedidos', handle: '.alca', animation: 150, ghostClass: 'kanban-fantasma',
        onEnd: function (ev) {
          if (ev.from === ev.to) { return; }
          var status = ev.to.getAttribute('data-status');
          var id = ev.item.getAttribute('data-id');
          postJson(kp.getAttribute('data-status-url') + id + '/status', { status: status }).then(function (r) {
            if (!r.ok) { throw new Error(r.erro || 'Não foi possível mover o pedido.'); }
            recarregarComAviso(r.msg || 'Pedido movido.');
          }).catch(function (e) {
            recarregarComAviso(e.message || ERRO_REDE);
          });
        }
      });
    });
  }
})();
