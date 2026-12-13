/* CRM Mobi Hauss - contatos, nova oportunidade, Kanban e ficha (sem build, sem dependências além do Bootstrap e SortableJS). */
(function () {
  'use strict';

  var BASE = document.body.getAttribute('data-base') || '';
  function csrf() { return (document.querySelector('input[name="_csrf"]') || {}).value || ''; }

  // ---------------------------------------------------------------- apoio
  var fmtMoeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
  function moeda(v) { return v === null || v === undefined || v === '' ? '—' : fmtMoeda.format(Number(v)); }
  function valorBr(v) {
    if (v === null || v === undefined || v === '') { return ''; }
    return Number(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function hojeLocal() {
    var d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  }
  function lerJson(r) {
    return r.json().catch(function () { return { ok: false, erro: 'Resposta inesperada do servidor (' + r.status + ').' }; })
      .then(function (j) { j.status = r.status; return j; });
  }
  function postJson(url, corpo) {
    return fetch(url, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf() },
      body: JSON.stringify(corpo)
    }).then(lerJson);
  }
  function postForm(url, dados) {
    return fetch(url, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch', 'X-CSRF-Token': csrf() },
      body: dados
    }).then(lerJson);
  }
  var ERRO_REDE = 'Sem conexão com o servidor. Tente de novo.';

  // Aviso flutuante (região viva para leitor de tela)
  var aviso = document.createElement('div');
  aviso.className = 'aviso-ordem';
  aviso.setAttribute('role', 'status');
  aviso.setAttribute('aria-live', 'polite');
  document.body.appendChild(aviso);
  var timerAviso = null;
  function avisar(texto, erro) {
    aviso.textContent = texto;
    aviso.classList.toggle('text-danger', !!erro);
    clearTimeout(timerAviso);
    timerAviso = setTimeout(function () { aviso.textContent = ''; }, erro ? 7000 : 3500);
  }

  // Cor das colunas do Kanban (via JS por causa do CSP)
  document.querySelectorAll('.kanban-cabeca[data-cor]').forEach(function (el) {
    var cor = el.getAttribute('data-cor');
    if (/^#[0-9a-fA-F]{6}$/.test(cor)) { el.style.borderTopColor = cor; }
  });

  // ---------------------------------------------------------------- máscara de WhatsApp
  function formatarWhatsapp(valor) {
    var d = valor.replace(/\D/g, '');
    var internacional = valor.trim().charAt(0) === '+' || (d.length > 11 && d.indexOf('55') === 0);
    if (internacional) {
      if (d.indexOf('55') !== 0) { return valor; } // outro país: não mexe
      d = d.slice(2);
    }
    d = d.slice(0, 11);
    var s = '';
    if (d.length > 0) { s = '(' + d.slice(0, 2); }
    if (d.length >= 3) { s += ') '; }
    if (d.length > 2) {
      var corpo = d.slice(2);
      var corte = d.length === 11 ? 5 : 4;
      s += corpo.length > corte ? corpo.slice(0, corte) + '-' + corpo.slice(corte) : corpo;
    }
    return (internacional ? '+55 ' : '') + s;
  }
  document.addEventListener('input', function (ev) {
    var el = ev.target;
    if (!el.matches || !el.matches('[data-mascara-whatsapp]')) { return; }
    if (ev.inputType && ev.inputType.indexOf('delete') === 0) { return; }
    el.value = formatarWhatsapp(el.value);
  });
  document.addEventListener('blur', function (ev) {
    var el = ev.target;
    if (el.matches && el.matches('[data-mascara-whatsapp]') && el.value) { el.value = formatarWhatsapp(el.value); }
  }, true);

  // ---------------------------------------------------------------- ViaCEP (falha silenciosa)
  document.querySelectorAll('[data-viacep]').forEach(function (campo) {
    var ultimo = campo.value.replace(/\D/g, '');
    function buscar() {
      var cep = campo.value.replace(/\D/g, '');
      if (cep.length === 8) { campo.value = cep.slice(0, 5) + '-' + cep.slice(5); }
      if (cep.length !== 8 || cep === ultimo) { return; }
      ultimo = cep;
      fetch('https://viacep.com.br/ws/' + cep + '/json/', { credentials: 'omit' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (j) {
          if (!j || j.erro) { return; }
          var mapa = { endereco: j.logradouro, bairro: j.bairro, cidadeContato: j.localidade, uf: j.uf };
          Object.keys(mapa).forEach(function (id) {
            var el = document.getElementById(id);
            if (el && mapa[id]) { el.value = mapa[id]; }
          });
        })
        .catch(function () { /* silencioso: a pessoa digita o endereço */ });
    }
    campo.addEventListener('input', buscar);
    campo.addEventListener('blur', buscar);
  });

  // ---------------------------------------------------------------- busca de contato (mesclar)
  document.querySelectorAll('[data-busca-contato]').forEach(function (campo) {
    var alvo = document.querySelector(campo.getAttribute('data-busca-contato'));
    var ignorar = campo.getAttribute('data-ignorar');
    var removerId = document.getElementById('removerId');
    var botao = document.getElementById('botaoMesclar');
    var timer = null;
    var seq = 0;
    function limparEscolha() {
      if (removerId) { removerId.value = ''; }
      if (botao) { botao.disabled = true; }
    }
    campo.addEventListener('input', function () {
      clearTimeout(timer);
      limparEscolha();
      var q = campo.value.trim();
      if (q.length < 2) { alvo.innerHTML = ''; return; }
      timer = setTimeout(function () {
        var meu = ++seq;
        fetch(campo.getAttribute('data-busca-url') + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
          .then(lerJson)
          .then(function (j) {
            if (meu !== seq) { return; }
            alvo.innerHTML = '';
            var itens = (j.itens || []).filter(function (c) { return String(c.id) !== ignorar; });
            if (!itens.length) {
              var p = document.createElement('div');
              p.className = 'list-group-item small text-body-secondary';
              p.textContent = 'Nenhum contato encontrado.';
              alvo.appendChild(p);
              return;
            }
            itens.forEach(function (c) {
              var b = document.createElement('button');
              b.type = 'button';
              b.className = 'list-group-item list-group-item-action';
              b.setAttribute('aria-pressed', 'false');
              b.textContent = c.nome + ' · ' + c.whatsapp + (c.cidade ? ' · ' + c.cidade : '');
              b.addEventListener('click', function () {
                alvo.querySelectorAll('button').forEach(function (o) { o.classList.remove('active'); o.setAttribute('aria-pressed', 'false'); });
                b.classList.add('active');
                b.setAttribute('aria-pressed', 'true');
                if (removerId) { removerId.value = c.id; }
                if (botao) { botao.disabled = false; }
              });
              alvo.appendChild(b);
            });
          })
          .catch(function () { avisar(ERRO_REDE, true); });
      }, 300);
    });
  });

  // ---------------------------------------------------------------- Leads: trocar funil invalida a etapa
  document.querySelectorAll('[data-limpa-etapa]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      var etapa = document.querySelector(sel.getAttribute('data-limpa-etapa'));
      if (etapa) { etapa.value = ''; etapa.disabled = true; }
    });
  });

  // ---------------------------------------------------------------- modal "Mudar de etapa" (regras)
  var modalMoverEl = document.getElementById('modalMover');
  var formMover = document.getElementById('formMover');
  var MOTIVOS_POR_TIPO = { perdido: 'motivo_perda', nao_qualificado: 'motivo_nao_qualificado', cancelado: 'motivo_cancelamento' };

  function camposDaEtapa(etapa) {
    var c = [];
    if (etapa.orc) { c.push('valor_orcamento'); }
    if (etapa.tipo === 'ganho') { c.push('data_venda', 'valor_venda'); }
    if (etapa.tipo === 'perdido' || etapa.tipo === 'nao_qualificado') { c.push('motivo_id'); }
    if (etapa.tipo === 'cancelado') { c.push('data_cancelamento', 'motivo_id'); }
    if (etapa.tipo === 'aberta' && etapa.mot) { c.push('motivo_obs'); }
    return c;
  }

  /** Abre o modal com os campos pedidos. Resolve com os dados ou rejeita se a pessoa cancelar. */
  var fechandoMover = null; // o Bootstrap ignora show() enquanto o modal ainda está fechando
  function pedirExtras(etapa, campos, ctx, erro, anteriores) {
    return (fechandoMover || Promise.resolve()).then(function () { return abrirModalMover(etapa, campos, ctx, erro, anteriores); });
  }
  function abrirModalMover(etapa, campos, ctx, erro, anteriores) {
    return new Promise(function (resolve, reject) {
      if (!modalMoverEl || !formMover || typeof bootstrap === 'undefined') { reject(new Error('Modal indisponível.')); return; }
      var modal = bootstrap.Modal.getOrCreateInstance(modalMoverEl);
      var resolvido = false;
      var origemFoco = document.activeElement && document.activeElement !== document.body ? document.activeElement : null;
      modalMoverEl.addEventListener('hidden.bs.modal', function () {
        if (origemFoco && origemFoco.isConnected && !origemFoco.disabled) { origemFoco.focus(); }
      }, { once: true });
      var q = function (s) { return formMover.querySelector(s); };
      var motivo = q('#mvMotivo');
      var obs = q('#mvObs');
      var rotuloObs = formMover.querySelector('label[for="mvObs"]');
      var caixaErro = q('[data-erro]');
      formMover.reset();
      formMover.querySelectorAll('[data-campo]').forEach(function (el) {
        el.classList.toggle('d-none', campos.indexOf(el.getAttribute('data-campo')) === -1);
      });
      formMover.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
      var aParte = campos.indexOf('motivo_obs') !== -1 && campos.indexOf('motivo_id') === -1;
      q('[data-aviso-ambientes]').classList.toggle('d-none', etapa.tipo !== 'ganho');
      // Motivos da lista certa
      motivo.innerHTML = '';
      var tpl = MOTIVOS_POR_TIPO[etapa.tipo] ? formMover.querySelector('template[data-motivos="' + MOTIVOS_POR_TIPO[etapa.tipo] + '"]') : null;
      if (tpl) { motivo.appendChild(tpl.content.cloneNode(true)); }
      function alternarObs() {
        if (aParte) { return; }
        var opt = motivo.options[motivo.selectedIndex];
        var outro = !!(opt && opt.getAttribute('data-outro') === '1');
        q('[data-campo="motivo_obs"]').classList.toggle('d-none', !outro);
      }
      motivo.onchange = alternarObs;
      rotuloObs.textContent = aParte ? 'Motivo da mudança de etapa' : 'Descreva o motivo';
      // Valores iniciais
      var hoje = hojeLocal();
      q('#mvDataVenda').max = hoje;
      q('#mvDataCanc').max = hoje;
      q('#mvDataVenda').value = hoje;
      q('#mvDataCanc').value = hoje;
      if (ctx && ctx.orcamento) { q('#mvOrcamento').value = valorBr(ctx.orcamento); }
      anteriores = anteriores || {};
      Object.keys(anteriores).forEach(function (k) {
        var el = formMover.elements[k];
        if (!el) { return; }
        if (el.type === 'checkbox') { el.checked = !!anteriores[k]; } else { el.value = anteriores[k]; }
      });
      alternarObs();
      if (erro && Array.isArray(ctx && ctx.exige)) {
        ctx.exige.forEach(function (k) { var el = formMover.elements[k]; if (el) { el.classList.add('is-invalid'); } });
      }
      var textos = {
        ganho: 'Registre a venda.',
        perdido: 'Informe o motivo da perda.',
        nao_qualificado: 'Informe por que o lead não é qualificado.',
        cancelado: 'Informe a data e o motivo do cancelamento.'
      };
      q('[data-mover-texto]').textContent = (ctx && ctx.nome ? ctx.nome + ' → ' : 'Mover para ') + etapa.nome + '. ' + (textos[etapa.tipo] || (etapa.orc ? 'Informe o valor do orçamento enviado.' : 'Informe o motivo.'));
      caixaErro.textContent = erro || '';
      caixaErro.classList.toggle('d-none', !erro);
      q('#modalMoverTitulo').textContent = 'Mudar para ' + etapa.nome;

      function aoEnviar(ev) {
        ev.preventDefault();
        var dados = {};
        var faltando = [];
        formMover.querySelectorAll('[data-campo]:not(.d-none) input, [data-campo]:not(.d-none) select').forEach(function (el) {
          if (!el.name || el.closest('.d-none')) { return; }
          if (el.type === 'checkbox') { if (el.checked) { dados[el.name] = 1; } return; }
          dados[el.name] = el.value.trim();
          var opcional = el.name === 'valor_venda'; // com ambientes o servidor usa a soma
          var vazio = dados[el.name] === '';
          el.classList.toggle('is-invalid', vazio && !opcional);
          if (vazio && !opcional) { faltando.push(el); }
        });
        if (faltando.length) {
          caixaErro.textContent = 'Preencha os campos destacados.';
          caixaErro.classList.remove('d-none');
          faltando[0].focus();
          return;
        }
        resolvido = true;
        limpar();
        fechandoMover = new Promise(function (ok) {
          modalMoverEl.addEventListener('hidden.bs.modal', function () { fechandoMover = null; ok(); }, { once: true });
        });
        modal.hide();
        resolve(dados);
      }
      function aoFechar() {
        limpar();
        if (!resolvido) { reject({ cancelado: true }); }
      }
      function limpar() {
        formMover.removeEventListener('submit', aoEnviar);
        modalMoverEl.removeEventListener('hidden.bs.modal', aoFechar);
      }
      formMover.addEventListener('submit', aoEnviar);
      modalMoverEl.addEventListener('hidden.bs.modal', aoFechar);
      modalMoverEl.addEventListener('shown.bs.modal', function foco() {
        modalMoverEl.removeEventListener('shown.bs.modal', foco);
        var primeiro = formMover.querySelector('.is-invalid') || formMover.querySelector('[data-campo]:not(.d-none) input:not([type=checkbox]), [data-campo]:not(.d-none) select');
        if (primeiro) { primeiro.focus(); }
      });
      modal.show();
    });
  }

  /**
   * Etapa 9 (ajuste): aviso antes de desfazer a venda com o pedido Em produção ou Pronto (o servidor respondeu 409).
   * Resolve se a pessoa confirmar; rejeita com { cancelado: true } se voltar.
   */
  var modalDesfazerEl = document.getElementById('modalDesfazerVenda');
  function confirmarDesfazer(texto) {
    return (fechandoMover || Promise.resolve()).then(function () {
      return new Promise(function (resolve, reject) {
        if (!modalDesfazerEl || typeof bootstrap === 'undefined') {
          // Sem o modal (não deve acontecer): confirmação nativa, que também é acessível
          if (window.confirm(texto + ' Deseja desfazer a venda?')) { resolve(); } else { reject({ cancelado: true }); }
          return;
        }
        var modal = bootstrap.Modal.getOrCreateInstance(modalDesfazerEl);
        var confirmou = false;
        var origemFoco = document.activeElement && document.activeElement !== document.body ? document.activeElement : null;
        var btnSim = modalDesfazerEl.querySelector('[data-desfazer-confirmar]');
        modalDesfazerEl.querySelector('[data-desfazer-texto]').textContent = texto;
        function aoConfirmar() {
          confirmou = true;
          fechandoMover = new Promise(function (ok) {
            modalDesfazerEl.addEventListener('hidden.bs.modal', function () { fechandoMover = null; ok(); }, { once: true });
          });
          modal.hide();
        }
        function aoFechar() {
          btnSim.removeEventListener('click', aoConfirmar);
          if (origemFoco && origemFoco.isConnected && !origemFoco.disabled) { origemFoco.focus(); }
          if (confirmou) { resolve(); } else { reject({ cancelado: true }); }
        }
        btnSim.addEventListener('click', aoConfirmar);
        modalDesfazerEl.addEventListener('hidden.bs.modal', aoFechar, { once: true });
        modalDesfazerEl.addEventListener('shown.bs.modal', function () {
          // Foco na opção que não muda nada (ação destrutiva pede escolha consciente)
          modalDesfazerEl.querySelector('[data-desfazer-voltar]').focus();
        }, { once: true });
        modal.show();
      });
    });
  }

  /**
   * Move a oportunidade de etapa: abre o modal quando a etapa tem regras e repete
   * quando o servidor pede mais dados. Resolve com { ok, cartao } ou rejeita.
   */
  // Correção da venda fechada (decisão da usuária): de ganho só para cancelado. O servidor também bloqueia (409).
  var MSG_VENDA_FECHADA = 'Venda fechada só pode ser cancelada. Para corrigir um lançamento, use Reabrir venda.';
  // Ressalva 27 (decisão da usuária, "só o gestor"): de cancelado para aberta, perdido ou não qualificado só o gestor.
  // O atributo do body só serve para avisar antes; o servidor confere o perfil e responde 409 com este mesmo texto.
  var MSG_CANCELADA_SO_GESTOR = 'Venda cancelada só pode voltar para o funil pelo gestor. Peça ao gestor para mover a oportunidade.';
  var EH_GESTOR = document.body.getAttribute('data-gestor') === '1';
  function moverOportunidade(id, etapa, ctx) {
    ctx = ctx || {};
    if (etapa.tipo === 'cancelado' && ctx.deTipo && ctx.deTipo !== 'ganho') {
      return Promise.reject(new Error('Só uma venda fechada pode ir para cancelada.'));
    }
    if (ctx.deTipo === 'ganho' && etapa.tipo !== 'cancelado') {
      return Promise.reject(new Error(MSG_VENDA_FECHADA));
    }
    if (ctx.deTipo === 'cancelado' && etapa.tipo !== 'ganho' && etapa.tipo !== 'cancelado' && !EH_GESTOR) {
      return Promise.reject(new Error(MSG_CANCELADA_SO_GESTOR));
    }
    var campos = camposDaEtapa(etapa);
    function tentar(extras, confirmado) {
      var corpo = { etapa_id: etapa.id, extras: extras };
      if (confirmado) { corpo.confirmado = 1; }
      return postJson(BASE + '/oportunidades/' + id + '/mover', corpo).then(function (r) {
        if (r.ok) { return r; }
        if (r.status === 409 && r.confirmar && !confirmado) {
          return confirmarDesfazer(r.erro || 'O pedido desta venda já está na fábrica.').then(function () { return tentar(extras, true); });
        }
        if (r.status === 422 && r.exige && r.exige.length) {
          var todos = campos.slice();
          r.exige.forEach(function (c) { if (todos.indexOf(c) === -1) { todos.push(c); } });
          return pedirExtras(etapa, todos, { nome: ctx.nome, orcamento: ctx.orcamento, exige: r.exige }, r.erro, extras).then(function (x) { return tentar(x, confirmado); });
        }
        throw new Error(r.erro || 'Não foi possível mudar a etapa.');
      }, function (e) {
        if (e && e.cancelado) { throw e; }
        throw new Error(ERRO_REDE);
      });
    }
    if (!campos.length) { return tentar({}, false); }
    // Ressalva 22 da Etapa 9: antes de pedir os dados, o servidor confere se o movimento ainda vale (tela desatualizada)
    return postJson(BASE + '/oportunidades/' + id + '/mover', { etapa_id: etapa.id, verificar: 1 }).then(function (r) {
      if (!r.ok) { throw new Error(r.erro || 'Não foi possível mudar a etapa.'); }
    }, function () { throw new Error(ERRO_REDE); }).then(function () {
      return pedirExtras(etapa, campos, ctx, '', null);
    }).then(function (x) { return tentar(x, false); });
  }

  // ---------------------------------------------------------------- Kanban
  var kanban = document.getElementById('kanban');
  var Quadro = null;
  if (kanban) {
    Quadro = (function () {
      var agora = kanban.getAttribute('data-agora');
      var ocupado = 0; // arrastando ou com modal aberto: o polling espera
      var modelo = document.getElementById('modeloCartao');

      function lista(etapaId) { return kanban.querySelector('ol.kanban-lista[data-etapa-id="' + etapaId + '"]'); }
      function etapaDe(ol) { return JSON.parse(ol.getAttribute('data-etapa')); }
      kanban.querySelectorAll('ol.kanban-lista').forEach(function (ol) { ol.setAttribute('data-etapa-id', etapaDe(ol).id); });

      function coluna(ol) { return ol.closest('.kanban-coluna'); }
      function somar(ol, qtd, valor) {
        var col = coluna(ol);
        var elQtd = col.querySelector('[data-qtd]');
        var elSoma = col.querySelector('[data-soma]');
        var n = Math.max(0, parseInt(elQtd.textContent, 10) + qtd);
        var s = Math.max(0, (parseFloat(col.getAttribute('data-soma-valor') || '0')) + valor);
        elQtd.textContent = n;
        col.setAttribute('data-soma-valor', s.toFixed(2));
        elSoma.textContent = moeda(s);
      }
      function valorCartao(li) { var v = li.getAttribute('data-valor'); return v === '' || v === null ? 0 : parseFloat(v); }
      function vazio(ol) { ol.classList.toggle('kanban-vazia', !ol.querySelector('.kanban-cartao')); }

      function preencher(li, c) {
        li.setAttribute('data-id', c.id);
        li.setAttribute('data-valor', c.valor === null ? '' : c.valor);
        li.setAttribute('data-orcamento', c.valor_orcamento === null ? '' : c.valor_orcamento);
        var set = function (k, t) { var el = li.querySelector('[data-c="' + k + '"]'); if (el) { el.textContent = t; } return el; };
        var tog = function (k, mostrar) { var el = li.querySelector('[data-c="' + k + '"]'); if (el) { el.classList.toggle('d-none', !mostrar); } return el; };
        set('nome', c.nome);
        set('linha', c.linha);
        set('cidade', c.cidade);
        set('cidade-sep', c.cidade ? ' · ' : '');
        set('origem', c.origem);
        tog('origem', !!c.origem);
        tog('anuncio', c.anuncio);
        tog('teste', c.teste);
        tog('presencial', c.presencial);
        var elT = set('tarefas', c.tarefas ? c.tarefas + (c.tarefas === 1 ? ' tarefa' : ' tarefas') + (c.tarefa_atrasada ? ' (atrasada)' : '') : '');
        if (elT) {
          elT.classList.toggle('d-none', !c.tarefas);
          elT.classList.toggle('text-bg-danger', !!c.tarefa_atrasada);
          elT.classList.toggle('text-bg-info', !c.tarefa_atrasada);
        }
        set('sem_resposta', c.sem_resposta ? 'Sem resposta há ' + c.sem_resposta : '');
        tog('sem_resposta', !!c.sem_resposta);
        set('valor_txt', c.valor_txt);
        set('dias', c.dias_etapa === 0 ? 'hoje na etapa' : 'há ' + c.dias_etapa + (c.dias_etapa === 1 ? ' dia' : ' dias') + ' na etapa');
        var a = li.querySelector('[data-abrir-ficha]');
        if (a) { a.href = BASE + '/oportunidades/' + c.id; }
        var sel = li.querySelector('[data-mover-cartao]');
        if (sel) {
          sel.id = 'mover' + c.id;
          sel.value = '';
          var lab = li.querySelector('label[for^="mover"]');
          if (lab) { lab.setAttribute('for', 'mover' + c.id); lab.textContent = 'Mover ' + c.nome + ' para'; }
        }
        var nt = li.querySelector('[data-nova-tarefa]');
        if (nt) { nt.setAttribute('data-oportunidade', c.id); nt.setAttribute('data-nome', c.nome); nt.setAttribute('aria-label', 'Nova tarefa para ' + c.nome); }
        var nc = li.querySelector('[data-novo-compromisso]'); // Etapa 9
        if (nc) { nc.setAttribute('data-oportunidade', c.id); nc.setAttribute('data-nome', c.nome); nc.setAttribute('aria-label', 'Novo compromisso com ' + c.nome); }
        var ir = li.querySelector('[data-mover-ir]');
        if (ir) { ir.setAttribute('aria-label', 'Mover ' + c.nome); }
      }
      function novoCartao(c) {
        var li = modelo.content.firstElementChild.cloneNode(true);
        preencher(li, c);
        return li;
      }

      // Totais iniciais em número (para somar sem ler o texto formatado)
      kanban.querySelectorAll('.kanban-coluna').forEach(function (col) {
        var total = 0;
        col.querySelectorAll('.kanban-cartao').forEach(function (li) { total += valorCartao(li); });
        col.setAttribute('data-soma-valor', col.getAttribute('data-soma-inicial') || total.toFixed(2));
      });
      kanban.querySelectorAll('ol.kanban-lista').forEach(vazio);

      /** Move o cartão já solto em "para". Desfaz se o servidor recusar ou a pessoa cancelar. */
      function mover(li, de, para, indiceAntigo) {
        var etapa = etapaDe(para);
        var valorAntes = valorCartao(li);
        var nome = (li.querySelector('[data-c="nome"]') || {}).textContent || '';
        ocupado++;
        li.classList.add('kanban-salvando');
        li.setAttribute('aria-busy', 'true');
        moverOportunidade(li.getAttribute('data-id'), etapa, { nome: nome, orcamento: li.getAttribute('data-orcamento'), deTipo: etapaDe(de).tipo })
          .then(function (r) {
            somar(de, -1, -valorAntes);
            if (r.cartao) { preencher(li, r.cartao); }
            somar(para, 1, valorCartao(li));
            avisar(nome + ' movido para ' + etapa.nome + '.');
          })
          .catch(function (e) {
            var ref = de.children[indiceAntigo] || null;
            de.insertBefore(li, ref);
            if (!(e && e.cancelado)) { avisar(e.message || 'Não foi possível mudar a etapa.', true); } else { avisar('Movimento cancelado.'); }
          })
          .then(function () {
            li.classList.remove('kanban-salvando');
            li.removeAttribute('aria-busy');
            vazio(de); vazio(para);
            var foco = li.querySelector('[data-mover-cartao]');
            if (foco && (document.activeElement === document.body || !document.activeElement)) { foco.focus(); }
            ocupado--;
          });
      }

      // Arrastar (SortableJS)
      if (typeof Sortable !== 'undefined') {
        kanban.querySelectorAll('ol.kanban-lista').forEach(function (ol) {
          Sortable.create(ol, {
            group: 'kanban',
            handle: '.alca',
            animation: 150,
            ghostClass: 'sortable-ghost',
            sort: false,
            onStart: function () { ocupado++; },
            onEnd: function (ev) {
              ocupado--;
              if (ev.from === ev.to) { return; }
              mover(ev.item, ev.from, ev.to, ev.oldIndex);
            }
          });
        });
      }

      // Alternativa sem arrastar: "Mover para…"
      // (só move ao clicar em "Mover": no Windows a seta do teclado já troca a opção do select)
      kanban.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-mover-ir]');
        if (!btn) { return; }
        var li = btn.closest('.kanban-cartao');
        var sel = li.querySelector('[data-mover-cartao]');
        if (!sel.value) { avisar('Escolha a etapa em "Mover para…" e clique em Mover.'); sel.focus(); return; }
        var de = li.parentElement;
        var para = lista(sel.value);
        sel.value = '';
        if (!para || para === de) { return; }
        var indice = Array.prototype.indexOf.call(de.children, li);
        para.insertBefore(li, para.firstChild);
        mover(li, de, para, indice);
      });

      // Atualização automática (a cada 20 s, só com a aba visível)
      function aplicar(r) {
        if (!r || !r.ok) { return; }
        agora = r.agora;
        var porId = {};
        (r.cartoes || []).forEach(function (c) { porId[c.id] = c; });
        (r.alterados || []).forEach(function (id) {
          var li = kanban.querySelector('.kanban-cartao[data-id="' + id + '"]');
          var c = porId[id];
          var destino = c && !c.excluido ? lista(c.etapa_id) : null;
          if (li && li.classList.contains('kanban-salvando')) { return; }
          if (li) {
            var de = li.parentElement;
            if (destino === de) { // mesma coluna: atualiza no lugar
              var antes = valorCartao(li);
              preencher(li, c);
              somar(de, 0, valorCartao(li) - antes);
              return;
            }
            somar(de, -1, -valorCartao(li));
            li.remove();
            vazio(de);
          }
          if (destino) {
            var novo = li || novoCartao(c);
            preencher(novo, c);
            destino.insertBefore(novo, destino.firstChild);
            somar(destino, 1, valorCartao(novo));
            vazio(destino);
          }
        });
      }
      function atualizar() {
        var url = kanban.getAttribute('data-atualizar-url');
        url += (url.indexOf('?') === -1 ? '?' : '&') + 'desde=' + encodeURIComponent(agora);
        return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Polling': '1' } })
          .then(lerJson).then(aplicar).catch(function () { /* tenta no próximo ciclo */ });
      }
      setInterval(function () {
        if (document.visibilityState !== 'visible' || ocupado > 0) { return; }
        atualizar();
      }, 20000);
      document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && ocupado === 0) { atualizar(); }
      });
      return { atualizar: atualizar };
    })();
  }

  // ---------------------------------------------------------------- Ficha (painel lateral ou página)
  var painelEl = document.getElementById('painelFicha');
  var painelCorpo = document.getElementById('painelFichaCorpo');
  var fichaPagina = document.getElementById('fichaPagina');
  var fichaAtual = null; // id da oportunidade aberta no painel
  var origemPainel = null;
  var fichaAtualCartao = null; // elemento que abriu o painel (o foco volta para ele)

  function abaAtiva(raiz) {
    var a = raiz.querySelector('.nav-tabs .nav-link.active');
    return a ? a.getAttribute('data-bs-target') : null;
  }
  function carregarFicha(id, raiz, aba) {
    return fetch(BASE + '/oportunidades/' + id + '?parcial=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) {
        if (!r.ok) { throw new Error(r.status === 404 ? 'Oportunidade não encontrada.' : 'Não foi possível abrir a ficha.'); }
        return r.text();
      })
      .then(function (html) {
        raiz.innerHTML = html;
        if (aba && typeof bootstrap !== 'undefined') {
          var botao = raiz.querySelector('[data-bs-target="' + aba + '"]');
          if (botao) { bootstrap.Tab.getOrCreateInstance(botao).show(); }
        }
        var ficha = raiz.querySelector('[data-ficha]');
        if (ficha && raiz === painelCorpo) {
          document.getElementById('painelFichaTitulo').textContent = ficha.getAttribute('data-titulo') || 'Oportunidade';
        }
      });
  }
  function recarregarFicha(raiz) {
    var ficha = raiz.querySelector('[data-ficha]');
    if (!ficha) { return Promise.resolve(); }
    return carregarFicha(ficha.getAttribute('data-ficha'), raiz, abaAtiva(raiz)).catch(function (e) { avisar(e.message, true); });
  }
  function abrirFichaPainel(id) {
    if (!painelEl || typeof bootstrap === 'undefined') { window.location.href = BASE + '/oportunidades/' + id; return; }
    fichaAtual = id;
    if (!painelEl.classList.contains('show') && !origemPainel) { origemPainel = document.activeElement !== document.body ? document.activeElement : null; }
    painelCorpo.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Carregando…</span></div></div>';
    document.getElementById('painelFichaTitulo').textContent = 'Oportunidade';
    document.getElementById('fichaPaginaInteira').href = BASE + '/oportunidades/' + id;
    bootstrap.Offcanvas.getOrCreateInstance(painelEl).show();
    carregarFicha(id, painelCorpo, null).catch(function (e) {
      painelCorpo.innerHTML = '';
      var p = document.createElement('div');
      p.className = 'alert alert-danger';
      p.textContent = e.message || 'Não foi possível abrir a ficha.';
      painelCorpo.appendChild(p);
    });
  }
  if (painelEl) {
    painelEl.addEventListener('hidden.bs.offcanvas', function () {
      fichaAtual = null;
      painelCorpo.innerHTML = '';
      var alvo = origemPainel;
      if (alvo && !alvo.isConnected && fichaAtualCartao) { alvo = kanban && kanban.querySelector('.kanban-cartao[data-id="' + fichaAtualCartao + '"] [data-abrir-ficha]'); }
      if (alvo && alvo.isConnected) { alvo.focus(); }
      origemPainel = null;
    });
  }
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest('a[data-abrir-ficha]');
    if (!a || !painelEl || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.button !== 0) { return; }
    ev.preventDefault();
    var li = a.closest('.kanban-cartao');
    origemPainel = a;
    fichaAtualCartao = li ? li.getAttribute('data-id') : null;
    abrirFichaPainel(li ? li.getAttribute('data-id') : a.getAttribute('href').split('/').pop());
  });

  // Mudar etapa pela ficha
  document.addEventListener('change', function (ev) {
    var sel = ev.target.closest('[data-ficha-mover]');
    if (!sel) { return; }
    var atual = sel.getAttribute('data-etapa-atual');
    var opt = sel.options[sel.selectedIndex];
    if (!opt || sel.value === atual) { return; }
    var etapa = JSON.parse(opt.getAttribute('data-etapa'));
    var optAtual = sel.querySelector('option[value="' + atual + '"]');
    var deTipo = optAtual ? JSON.parse(optAtual.getAttribute('data-etapa')).tipo : null;
    var raiz = sel.closest('#painelFichaCorpo, #fichaPagina');
    var ficha = sel.closest('[data-ficha]');
    moverOportunidade(sel.getAttribute('data-ficha-mover'), etapa, { nome: ficha ? ficha.getAttribute('data-titulo') : '', orcamento: sel.getAttribute('data-orcamento'), deTipo: deTipo })
      .then(function () {
        avisar('Etapa alterada para ' + etapa.nome + '.');
        sel.setAttribute('data-etapa-atual', String(etapa.id));
        sel.dispatchEvent(new CustomEvent('crm:etapa-movida', { bubbles: true, detail: { oportunidade: sel.getAttribute('data-ficha-mover'), etapa: etapa } }));
        if (Quadro) { Quadro.atualizar(); }
        return raiz ? recarregarFicha(raiz).then(function () {
          var novo = raiz.querySelector('[data-ficha-mover]');
          if (novo) { novo.focus(); }
        }) : null;
      })
      .catch(function (e) {
        sel.value = atual;
        if (!(e && e.cancelado)) { avisar(e.message || 'Não foi possível mudar a etapa.', true); }
        if (sel.isConnected) { sel.focus(); }
      });
  });

  // ---------------------------------------------------------------- Reabrir venda (só gestor)
  var modalReabrirEl = document.getElementById('modalReabrirVenda');
  var formReabrir = document.getElementById('formReabrir');
  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest('[data-reabrir-venda]');
    if (!btn || !modalReabrirEl || !formReabrir || typeof bootstrap === 'undefined') { return; }
    if (modalReabrirEl.classList.contains('show') || modalReabrirEl.classList.contains('reabrir-aberto')) { return; } // clique duplo
    modalReabrirEl.classList.add('reabrir-aberto');
    var d = JSON.parse(btn.getAttribute('data-reabrir') || '{}');
    var id = btn.getAttribute('data-reabrir-venda');
    var raiz = btn.closest('#painelFichaCorpo, #fichaPagina');
    var modal = bootstrap.Modal.getOrCreateInstance(modalReabrirEl);
    var q = function (s) { return formReabrir.querySelector(s); };
    var sel = q('#rbEtapa');
    var caixaErro = q('[data-erro]');
    var enviando = false;
    formReabrir.reset();
    formReabrir.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
    caixaErro.textContent = '';
    caixaErro.classList.add('d-none');
    sel.innerHTML = '';
    var vazio = document.createElement('option');
    vazio.value = '';
    vazio.textContent = 'Escolha a etapa';
    sel.appendChild(vazio);
    (d.etapas || []).forEach(function (e) {
      var o = document.createElement('option');
      o.value = String(e.id);
      o.textContent = e.nome;
      o.setAttribute('data-orc', String(e.orc));
      o.setAttribute('data-mot', String(e.mot));
      sel.appendChild(o);
    });
    q('[data-reabrir-nome]').textContent = (d.nome ? d.nome + ': ' : '') + 'a oportunidade sai de Venda fechada e volta para a etapa aberta escolhida.';
    var texto;
    if (d.pedido) {
      texto = d.pedido.rotulo + ' está "' + d.pedido.status + '" e será cancelado. ' +
        (d.compromissos > 0
          ? d.compromissos + (d.compromissos === 1 ? ' compromisso futuro ligado a ele (entrega, montagem, medição ou assistência) será cancelado.' : ' compromissos futuros ligados a ele (entrega, montagem, medição ou assistência) serão cancelados.')
          : 'Não há compromissos futuros ligados a ele para cancelar.') +
        ' Será criada a tarefa "Avisar cliente e montador do cancelamento".';
    } else {
      texto = 'Esta venda não tem pedido ativo: nenhum pedido ou compromisso será cancelado.';
    }
    q('[data-reabrir-texto]').textContent = texto;
    if (d.orcamento) { q('#rbOrcamento').value = valorBr(d.orcamento); }
    function campos() {
      var opt = sel.options[sel.selectedIndex];
      q('[data-rb-campo="valor_orcamento"]').classList.toggle('d-none', !(opt && opt.getAttribute('data-orc') === '1'));
      q('[data-rb-campo="motivo_obs"]').classList.toggle('d-none', !(opt && opt.getAttribute('data-mot') === '1'));
    }
    sel.onchange = campos;
    campos();
    function erro(msg, exige) {
      caixaErro.textContent = msg;
      caixaErro.classList.remove('d-none');
      (exige || []).forEach(function (k) {
        var c = q('[data-rb-campo="' + k + '"]');
        if (c) { c.classList.remove('d-none'); }
        var el = formReabrir.elements[k];
        if (el) { el.classList.add('is-invalid'); }
      });
      var primeiro = formReabrir.querySelector('.is-invalid') || sel;
      primeiro.focus();
    }
    function aoEnviar(e) {
      e.preventDefault();
      if (enviando) { return; }
      formReabrir.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
      if (!sel.value) { erro('Escolha a etapa para onde a oportunidade volta.', ['etapa_id']); return; }
      var extras = {};
      ['valor_orcamento', 'motivo_obs'].forEach(function (k) {
        var c = q('[data-rb-campo="' + k + '"]');
        if (c && !c.classList.contains('d-none')) { extras[k] = formReabrir.elements[k].value.trim(); }
      });
      enviando = true;
      var botoes = formReabrir.querySelectorAll('button');
      botoes.forEach(function (b) { b.disabled = true; });
      postJson(BASE + '/oportunidades/' + id + '/reabrir-venda', { etapa_id: parseInt(sel.value, 10), extras: extras, confirmado: 1 })
        .then(function (r) {
          if (!r.ok) { erro(r.erro || 'Não foi possível reabrir a venda.', r.exige); return; }
          modalReabrirEl.addEventListener('hidden.bs.modal', function () {
            avisar(r.msg || 'Venda reaberta.');
            if (Quadro) { Quadro.atualizar(); }
            if (raiz) {
              recarregarFicha(raiz).then(function () {
                var novo = raiz.querySelector('[data-ficha-mover]');
                if (novo) { novo.focus(); }
              });
            }
          }, { once: true });
          modal.hide();
        }, function () { erro(ERRO_REDE); })
        .then(function () { enviando = false; botoes.forEach(function (b) { b.disabled = false; }); });
    }
    function aoFechar() {
      modalReabrirEl.classList.remove('reabrir-aberto');
      formReabrir.removeEventListener('submit', aoEnviar);
      if (btn.isConnected) { btn.focus(); }
    }
    formReabrir.addEventListener('submit', aoEnviar);
    modalReabrirEl.addEventListener('hidden.bs.modal', aoFechar, { once: true });
    modalReabrirEl.addEventListener('shown.bs.modal', function () {
      // Foco na opção que não muda nada (ação destrutiva pede escolha consciente)
      modalReabrirEl.querySelector('[data-reabrir-voltar]').focus();
    }, { once: true });
    modal.show();
  });

  // ---------------------------------------------------------------- confirmação e formulários por fetch
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    var botao = ev.submitter || null;
    var pergunta = (botao && botao.getAttribute('data-confirmar')) || form.getAttribute('data-confirmar');
    if (pergunta && !window.confirm(pergunta)) { ev.preventDefault(); return; }
    if (!form.hasAttribute('data-ajax')) { return; }
    ev.preventDefault();
    var raiz = form.closest('#painelFichaCorpo, #fichaPagina');
    var dados = new FormData(form);
    if (botao && botao.name) { dados.append(botao.name, botao.value); } // botão com valor (ex.: situação do compromisso)
    var acao = botao && botao.hasAttribute('formaction') ? botao.formAction : form.action;
    var botoes = form.querySelectorAll('button[type=submit]');
    botoes.forEach(function (b) { b.disabled = true; });
    postForm(acao, dados)
      .then(function (r) {
        if (!r.ok) { throw new Error(r.erro || 'Não foi possível salvar.'); }
        avisar(r.msg || 'Salvo.');
        if (Quadro) { Quadro.atualizar(); }
        if (raiz) { return recarregarFicha(raiz); }
        return null;
      })
      .catch(function (e) { avisar(e.message || ERRO_REDE, true); })
      .then(function () { botoes.forEach(function (b) { if (b.isConnected) { b.disabled = false; } }); });
  });

  // ---------------------------------------------------------------- Nova oportunidade (modal rápido)
  var modalNovaEl = document.getElementById('modalNovaOportunidade');
  var formNova = document.getElementById('formNovaOportunidade');
  if (modalNovaEl && formNova) {
    var sugestao = {};
    try { sugestao = JSON.parse(formNova.getAttribute('data-sugestao-funil') || '{}'); } catch (e) { sugestao = {}; }
    var erroNova = formNova.querySelector('[data-erro]');
    var existeNova = formNova.querySelector('[data-existe]');
    var funilEscolhidoAMao = false;
    var origemNova = null;
    var saindoDaPagina = false;
    modalNovaEl.addEventListener('hidden.bs.modal', function () {
      if (saindoDaPagina) { saindoDaPagina = false; return; }
      if (origemNova && origemNova.isConnected) { origemNova.focus(); }
    });

    function limparAvisos() {
      erroNova.classList.add('d-none');
      existeNova.classList.add('d-none');
      formNova.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
    }
    document.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-nova-oportunidade]');
      if (!b) { return; }
      formNova.reset();
      limparAvisos();
      funilEscolhidoAMao = false;
      origemNova = b;
      var kb = document.getElementById('kanban');
      if (kb) { formNova.elements.funil_id.value = kb.getAttribute('data-funil'); }
      ['nome', 'whatsapp', 'cidade'].forEach(function (k) {
        var v = b.getAttribute('data-' + k);
        if (v) { formNova.elements[k].value = v; }
      });
      bootstrap.Modal.getOrCreateInstance(modalNovaEl).show(b);
    });
    modalNovaEl.addEventListener('shown.bs.modal', function () {
      var alvo = formNova.elements.nome.value ? formNova.elements.linha_principal_id : formNova.elements.nome;
      alvo.focus();
    });
    formNova.elements.funil_id.addEventListener('change', function () { funilEscolhidoAMao = true; });
    formNova.elements.linha_principal_id.addEventListener('change', function () {
      var f = sugestao[this.value];
      if (f && !funilEscolhidoAMao) { formNova.elements.funil_id.value = f; }
    });
    formNova.addEventListener('submit', function (ev) {
      ev.preventDefault();
      limparAvisos();
      var faltando = [];
      ['nome', 'whatsapp', 'linha_principal_id', 'funil_id', 'origem_id'].forEach(function (k) {
        var el = formNova.elements[k];
        if (!el.value.trim()) { el.classList.add('is-invalid'); faltando.push(el); }
      });
      if (faltando.length) {
        erroNova.textContent = 'Preencha os campos obrigatórios destacados.';
        erroNova.classList.remove('d-none');
        faltando[0].focus();
        return;
      }
      var enviar = formNova.querySelector('button[type=submit]');
      enviar.disabled = true;
      postForm(formNova.action, new FormData(formNova))
        .then(function (r) {
          if (r.ok) {
            saindoDaPagina = true; // o foco vai para a ficha nova, não para o botão
            bootstrap.Modal.getOrCreateInstance(modalNovaEl).hide();
            avisar(r.msg || 'Oportunidade criada.');
            var kb = document.getElementById('kanban');
            if (Quadro && kb && kb.getAttribute('data-funil') === formNova.elements.funil_id.value) {
              Quadro.atualizar().then(function () { fichaAtualCartao = String(r.oportunidade_id); origemPainel = null; abrirFichaPainel(r.oportunidade_id); });
            } else {
              window.location.href = BASE + '/oportunidades/' + r.oportunidade_id;
            }
            return;
          }
          if (r.status === 409 && r.oportunidade_id) {
            existeNova.querySelector('[data-abrir-existente]').href = BASE + '/oportunidades/' + r.oportunidade_id;
            existeNova.classList.remove('d-none');
            existeNova.querySelector('[data-abrir-existente]').focus();
            return;
          }
          erroNova.textContent = r.erro || 'Não foi possível criar a oportunidade.';
          erroNova.classList.remove('d-none');
          erroNova.focus();
        })
        .catch(function () {
          erroNova.textContent = ERRO_REDE;
          erroNova.classList.remove('d-none');
        })
        .then(function () { enviar.disabled = false; });
    });
    existeNova.querySelector('[data-abrir-existente]').addEventListener('click', function (ev) {
      if (!painelEl) { return; }
      ev.preventDefault();
      saindoDaPagina = true;
      origemPainel = origemNova;
      bootstrap.Modal.getOrCreateInstance(modalNovaEl).hide();
      abrirFichaPainel(this.getAttribute('href').split('/').pop());
    });
  }

  // ---------------------------------------------------------------- Tarefas (Etapa 3)
  function recarregarContexto() {
    var raiz = (painelCorpo && painelCorpo.querySelector('[data-ficha]')) ? painelCorpo : (fichaPagina || null);
    atualizarAlertas();
    if (raiz && raiz.querySelector('[data-ficha]')) { return recarregarFicha(raiz); }
    if (document.querySelector('.lista-tarefas, [data-pagina-tarefas]')) {
      // Depois de recarregar, repete o aviso e leva o foco ao título (não ao topo da página)
      try { sessionStorage.setItem('crmAvisoRecarga', aviso.textContent || 'Tarefas atualizadas.'); } catch (e) { /* ignora */ }
      window.location.reload();
    }
    return Promise.resolve();
  }
  // Etapa 9: o modal de compromisso (agenda.js) pede para recarregar a ficha/tarefas depois de salvar
  document.addEventListener('crm:recarregar-contexto', function (ev) {
    if (ev.detail && ev.detail.msg) { avisar(ev.detail.msg); }
    recarregarContexto();
  });
  (function () {
    var msg = null;
    try { msg = sessionStorage.getItem('crmAvisoRecarga'); sessionStorage.removeItem('crmAvisoRecarga'); } catch (e) { msg = null; }
    if (!msg) { return; }
    var titulo = document.querySelector('h1');
    if (titulo) { titulo.setAttribute('tabindex', '-1'); titulo.focus(); }
    setTimeout(function () { avisar(msg); }, 300);
  })();
  // Data e hora "agora + N horas" no fuso da loja (não no do navegador), para o campo datetime-local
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

  var modalTarefaEl = document.getElementById('modalTarefa');
  var formTarefa = document.getElementById('formTarefa');
  if (modalTarefaEl && formTarefa) {
    var erroTarefa = formTarefa.querySelector('[data-erro]');
    var blocoEscolhida = formTarefa.querySelector('[data-oportunidade-escolhida]');
    var blocoBusca = formTarefa.querySelector('[data-oportunidade-busca]');
    var buscaOp = document.getElementById('tfBusca');
    var resultadosOp = formTarefa.querySelector('[data-oportunidade-resultados]');
    var origemTarefa = null;
    function escolherOportunidade(id, nome) {
      formTarefa.elements.oportunidade_id.value = id || '';
      formTarefa.querySelector('[data-oportunidade-nome]').textContent = nome || '';
      blocoEscolhida.classList.toggle('d-none', !id);
      blocoBusca.classList.toggle('d-none', !!id);
      resultadosOp.innerHTML = '';
      buscaOp.value = '';
    }
    function abrirTarefa(dados, origem) {
      formTarefa.reset();
      erroTarefa.classList.add('d-none');
      formTarefa.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
      formTarefa.elements.id.value = dados.id || '';
      formTarefa.elements.titulo.value = dados.titulo || '';
      formTarefa.elements.tipo.value = dados.tipo || 'follow_up';
      formTarefa.elements.vence.value = dados.vence || localAgora(1);
      formTarefa.elements.descricao.value = dados.descricao || '';
      escolherOportunidade(dados.oportunidade_id, dados.nome);
      // Na edição o vínculo com a oportunidade não muda
      formTarefa.querySelector('[data-trocar-oportunidade]').classList.toggle('d-none', !!dados.id);
      formTarefa.querySelector('[data-bloco-oportunidade]').classList.toggle('d-none', !!dados.id && !dados.oportunidade_id);
      document.getElementById('modalTarefaTitulo').textContent = dados.id ? 'Editar tarefa' : 'Nova tarefa';
      origemTarefa = origem || null;
      bootstrap.Modal.getOrCreateInstance(modalTarefaEl).show();
    }
    modalTarefaEl.addEventListener('shown.bs.modal', function () { formTarefa.elements.titulo.focus(); });
    modalTarefaEl.addEventListener('hidden.bs.modal', function () {
      if (origemTarefa && origemTarefa.isConnected) { origemTarefa.focus(); }
    });
    document.addEventListener('click', function (ev) {
      var nova = ev.target.closest('[data-nova-tarefa]');
      var editar = ev.target.closest('[data-editar-tarefa]');
      if (nova) {
        abrirTarefa({ oportunidade_id: nova.getAttribute('data-oportunidade'), nome: nova.getAttribute('data-nome') }, nova);
      } else if (editar) {
        var d = {};
        try { d = JSON.parse(editar.getAttribute('data-editar-tarefa')); } catch (e) { d = {}; }
        abrirTarefa(d, editar);
      }
    });
    formTarefa.querySelector('[data-trocar-oportunidade]').addEventListener('click', function () {
      escolherOportunidade('', '');
      buscaOp.focus();
    });
    var timerBuscaOp = null;
    var seqBuscaOp = 0;
    buscaOp.addEventListener('input', function () {
      clearTimeout(timerBuscaOp);
      var q = buscaOp.value.trim();
      if (q.length < 2) { resultadosOp.innerHTML = ''; return; }
      timerBuscaOp = setTimeout(function () {
        var meu = ++seqBuscaOp;
        fetch(buscaOp.getAttribute('data-busca-url') + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
          .then(lerJson).then(function (j) {
            if (meu !== seqBuscaOp) { return; }
            resultadosOp.innerHTML = '';
            (j.itens || []).forEach(function (o) {
              var b = document.createElement('button');
              b.type = 'button';
              b.className = 'list-group-item list-group-item-action';
              b.textContent = o.nome + ' · ' + o.whatsapp + ' · ' + o.funil + ' / ' + o.etapa;
              b.addEventListener('click', function () { escolherOportunidade(o.id, o.nome); formTarefa.elements.titulo.focus(); });
              resultadosOp.appendChild(b);
            });
            if (!(j.itens || []).length) {
              var p = document.createElement('div');
              p.className = 'list-group-item small text-body-secondary';
              p.textContent = 'Nenhuma oportunidade encontrada.';
              resultadosOp.appendChild(p);
            }
          }).catch(function () { avisar(ERRO_REDE, true); });
      }, 300);
    });
    formTarefa.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var faltando = [];
      ['titulo', 'vence'].forEach(function (k) {
        var el = formTarefa.elements[k];
        el.classList.toggle('is-invalid', !el.value.trim());
        if (!el.value.trim()) { faltando.push(el); }
      });
      if (faltando.length) {
        erroTarefa.textContent = 'Preencha o título e a data.';
        erroTarefa.classList.remove('d-none');
        faltando[0].focus();
        return;
      }
      var botao = formTarefa.querySelector('button[type=submit]');
      botao.disabled = true;
      postForm(formTarefa.action, new FormData(formTarefa)).then(function (r) {
        if (!r.ok) { throw new Error(r.erro || 'Não foi possível salvar a tarefa.'); }
        var novaNoCartao = !formTarefa.elements.id.value && origemTarefa && origemTarefa.closest('.kanban-cartao');
        bootstrap.Modal.getOrCreateInstance(modalTarefaEl).hide();
        avisar(r.msg || 'Tarefa salva.');
        if (novaNoCartao) {
          // Atualiza na hora o indicador de tarefas pendentes do cartão
          var elT = novaNoCartao.querySelector('[data-c="tarefas"]');
          if (elT) {
            var n = (parseInt(elT.textContent, 10) || 0) + 1;
            var atrasada = / \(atrasada\)$/.test(elT.textContent);
            elT.textContent = n + (n === 1 ? ' tarefa' : ' tarefas') + (atrasada ? ' (atrasada)' : '');
            elT.classList.remove('d-none');
          }
        }
        return recarregarContexto();
      }).catch(function (e) {
        erroTarefa.textContent = e.message || ERRO_REDE;
        erroTarefa.classList.remove('d-none');
        erroTarefa.focus();
      }).then(function () { botao.disabled = false; });
    });
  }

  // Concluir / reabrir
  var modalPosEl = document.getElementById('modalPosFollowup');
  var formPos = document.getElementById('formPosFollowup');
  var posOrigem = null;
  function enviarAcaoTarefa(url) {
    var dados = new FormData();
    dados.append('_csrf', csrf());
    return postForm(url, dados);
  }
  document.addEventListener('click', function (ev) {
    var concluir = ev.target.closest('[data-concluir-tarefa]');
    var reabrir = ev.target.closest('[data-reabrir-tarefa]');
    var botao = concluir || reabrir;
    if (!botao) { return; }
    botao.disabled = true;
    enviarAcaoTarefa(botao.getAttribute(concluir ? 'data-concluir-tarefa' : 'data-reabrir-tarefa')).then(function (r) {
      if (!r.ok) { throw new Error(r.erro || 'Não foi possível atualizar a tarefa.'); }
      avisar(r.msg || 'Tarefa atualizada.');
      if (concluir && r.follow_up && r.oportunidade_id && modalPosEl && formPos) {
        formPos.reset();
        formPos.setAttribute('action', formPos.getAttribute('data-acao-base') + r.oportunidade_id + '/anotacoes');
        formPos.querySelector('[data-pos-texto]').textContent = 'Follow-up com ' + (r.nome || 'o cliente') + ' concluído. Quer registrar o que aconteceu e agendar o próximo?';
        formPos.querySelector('[data-erro]').classList.add('d-none');
        posOrigem = botao.closest('.tarefa') ? null : botao;
        bootstrap.Modal.getOrCreateInstance(modalPosEl).show();
        return null;
      }
      return recarregarContexto();
    }).catch(function (e) {
      avisar(e.message || ERRO_REDE, true);
    }).then(function () { if (botao.isConnected) { botao.disabled = false; } });
  });
  if (modalPosEl && formPos) {
    var tipoPadrao = Array.prototype.find.call(formPos.elements.tipo_id.options, function (o) { return /whats/i.test(o.text); });
    modalPosEl.addEventListener('show.bs.modal', function () { if (tipoPadrao) { formPos.elements.tipo_id.value = tipoPadrao.value; } });
    modalPosEl.addEventListener('shown.bs.modal', function () { formPos.elements.texto.focus(); });
    modalPosEl.addEventListener('hidden.bs.modal', function () {
      recarregarContexto();
      if (posOrigem && posOrigem.isConnected) { posOrigem.focus(); }
    });
    formPos.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var erro = formPos.querySelector('[data-erro]');
      var semTexto = !formPos.elements.texto.value.trim();
      var proximo = formPos.elements.proximo_followup.value;
      if (semTexto && !proximo) {
        erro.textContent = 'Escreva a anotação, agende o próximo follow-up ou clique em "Agora não".';
        erro.classList.remove('d-none');
        formPos.elements.texto.focus();
        return;
      }
      var botao = formPos.querySelector('button[type=submit]');
      botao.disabled = true;
      var envio;
      if (semTexto) {
        // Só agendar o próximo: cria a tarefa de follow-up direto, sem anotação
        var fTarefa = document.getElementById('formTarefa');
        var dados = new FormData();
        dados.append('_csrf', csrf());
        dados.append('oportunidade_id', (formPos.getAttribute('action').match(/\/(\d+)\/anotacoes$/) || [])[1] || '');
        dados.append('titulo', 'Follow-up');
        dados.append('tipo', 'follow_up');
        dados.append('vence', proximo);
        envio = postForm(fTarefa ? fTarefa.getAttribute('action') : BASE + '/tarefas/salvar', dados);
      } else {
        envio = postForm(formPos.getAttribute('action'), new FormData(formPos));
      }
      envio.then(function (r) {
        if (!r.ok) { throw new Error(r.erro || 'Não foi possível registrar.'); }
        avisar(r.msg || 'Anotação registrada.');
        bootstrap.Modal.getOrCreateInstance(modalPosEl).hide();
      }).catch(function (e) {
        erro.textContent = e.message || ERRO_REDE;
        erro.classList.remove('d-none');
      }).then(function () { botao.disabled = false; });
    });
  }

  // ---------------------------------------------------------------- Alertas do cabeçalho (polling a cada 30 s)
  var URL_ALERTAS = document.body.getAttribute('data-alertas-url');
  var somAlertas = document.getElementById('somAlertas');
  try { if (somAlertas) { somAlertas.checked = localStorage.getItem('crmSomAlertas') === '1'; } } catch (e) { /* sem localStorage */ }
  if (somAlertas) {
    somAlertas.addEventListener('change', function () {
      try { localStorage.setItem('crmSomAlertas', somAlertas.checked ? '1' : '0'); } catch (e) { /* ignora */ }
      if (somAlertas.checked) { tocarAlerta(); }
    });
  }
  // O navegador só libera áudio depois de um clique ou tecla na página: até lá o som espera
  var interagiu = false;
  ['pointerdown', 'keydown'].forEach(function (ev) {
    document.addEventListener(ev, function () { interagiu = true; }, { once: true, capture: true });
  });
  function tocarAlerta() {
    if (!interagiu) { return; }
    try {
      var Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) { return; }
      var ctx = new Ctx();
      var osc = ctx.createOscillator();
      var ganho = ctx.createGain();
      osc.type = 'sine';
      osc.frequency.value = 880;
      ganho.gain.setValueAtTime(0.0001, ctx.currentTime);
      ganho.gain.exponentialRampToValueAtTime(0.08, ctx.currentTime + 0.02);
      ganho.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.35);
      osc.connect(ganho);
      ganho.connect(ctx.destination);
      osc.start();
      osc.stop(ctx.currentTime + 0.4);
      osc.onended = function () { ctx.close(); };
    } catch (e) { /* navegador sem áudio */ }
  }
  function badge(nome, n, vermelho, azul) {
    var el = document.querySelector('[data-contador="' + nome + '"]');
    if (!el) { return; }
    el.textContent = n;
    el.classList.remove('text-bg-danger', 'text-bg-primary', 'text-bg-secondary');
    el.classList.add(vermelho ? 'text-bg-danger' : (azul ? 'text-bg-primary' : 'text-bg-secondary'));
  }
  function aplicarAlertas(a) {
    if (!a || !a.ok) { return; }
    badge('tarefas', a.tarefas_hoje, a.atrasadas > 0, a.tarefas_hoje > 0);
    badge('sem_atendimento', a.sem_atendimento, a.sem_atendimento > 0, false);
    badge('notificacoes', a.notificacoes, a.notificacoes > 0, false);
    var lt = document.querySelector('[data-contador-link="tarefas"]');
    if (lt) { lt.setAttribute('aria-label', 'Tarefas de hoje e atrasadas: ' + a.tarefas_hoje); }
    var ls = document.querySelector('[data-contador-link="sem_atendimento"]');
    if (ls) { ls.setAttribute('aria-label', 'Leads sem atendimento: ' + a.sem_atendimento); }
    var sino = document.querySelector('[data-sino]');
    if (sino) { sino.setAttribute('aria-label', 'Notificações: ' + a.notificacoes + ' não lidas'); }
    var faixa = document.querySelector('[data-alerta-atendimento]');
    if (faixa) {
      faixa.classList.toggle('d-none', !a.sem_atendimento);
      faixa.querySelector('[data-alerta-texto]').textContent = a.sem_atendimento
        ? a.sem_atendimento + (a.sem_atendimento === 1 ? ' lead sem atendimento' : ' leads sem atendimento') + ' há mais de ' + a.minutos + ' min.' : '';
    }
    // Som só quando um lead novo passa do tempo de alerta (o alerta mais recente avança); não repete a cada consulta
    var ultimo = a.ultimo_alerta_em || '';
    var visto = null;
    try { visto = sessionStorage.getItem('crmUltimoAlerta'); } catch (e) { visto = null; }
    try { sessionStorage.setItem('crmUltimoAlerta', ultimo); } catch (e) { /* ignora */ }
    if (visto !== null && ultimo !== '' && ultimo > visto && somAlertas && somAlertas.checked) { tocarAlerta(); }
    if (a.ultimas) { montarNotificacoes(a.ultimas); }
  }
  // Lista do sino, refeita a cada consulta (só com textContent: nada de HTML vindo do servidor)
  function montarNotificacoes(itens) {
    var caixa = document.querySelector('[data-lista-notificacoes]');
    var aberto = document.querySelector('#sino .dropdown-menu.show');
    if (!caixa || aberto) { return; } // com o sino aberto, não troca a lista que a pessoa está lendo
    caixa.textContent = '';
    if (!itens.length) {
      var p = document.createElement('p');
      p.className = 'px-3 py-3 mb-0 small text-body-secondary';
      p.textContent = 'Nenhuma notificação.';
      caixa.appendChild(p);
      return;
    }
    var ul = document.createElement('ul');
    ul.className = 'list-unstyled mb-0';
    itens.forEach(function (n) {
      var li = document.createElement('li');
      var aEl = document.createElement('a');
      aEl.className = 'dropdown-item text-wrap py-2' + (n.lida ? '' : ' fw-semibold');
      aEl.setAttribute('href', n.link || '#');
      aEl.setAttribute('data-notificacao-id', String(n.id));
      if (!n.lida) { aEl.setAttribute('data-nao-lida', ''); }
      var t = document.createElement('span');
      t.className = 'd-block small';
      t.textContent = n.texto;
      var q = document.createElement('span');
      q.className = 'd-block small text-body-secondary fw-normal';
      q.textContent = n.quando;
      aEl.appendChild(t);
      aEl.appendChild(q);
      li.appendChild(aEl);
      ul.appendChild(li);
    });
    caixa.appendChild(ul);
  }
  function atualizarAlertas() {
    if (!URL_ALERTAS) { return Promise.resolve(); }
    return fetch(URL_ALERTAS, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Polling': '1' } })
      .then(lerJson).then(aplicarAlertas).catch(function () { /* tenta de novo no próximo ciclo */ });
  }
  // Na caixa de entrada (data-polling-proprio) o /api/novidades traz os alertas junto: nunca dois pollings na mesma aba
  window.crmAplicarAlertas = aplicarAlertas;
  if (URL_ALERTAS && !document.body.hasAttribute('data-polling-proprio')) {
    atualizarAlertas();
    setInterval(function () { if (document.visibilityState === 'visible') { atualizarAlertas(); } }, 30000);
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') { atualizarAlertas(); } });
  }

  // Sino: ao abrir, marca como lidas só as notificações que estão na lista exibida
  var sinoEl = document.getElementById('sino');
  if (sinoEl) {
    sinoEl.addEventListener('shown.bs.dropdown', function () {
      var ids = Array.prototype.map.call(sinoEl.querySelectorAll('[data-nao-lida]'), function (el) {
        return parseInt(el.getAttribute('data-notificacao-id'), 10);
      });
      if (!ids.length) { return; }
      postJson(sinoEl.querySelector('[data-sino]').getAttribute('data-lidas-url'), { ids: ids }).then(function (r) {
        if (!r.ok) { return; }
        sinoEl.querySelectorAll('[data-nao-lida]').forEach(function (el) { el.removeAttribute('data-nao-lida'); });
        var n = typeof r.notificacoes === 'number' ? r.notificacoes : 0;
        badge('notificacoes', n, n > 0, false);
        var b = sinoEl.querySelector('[data-sino]');
        if (b) { b.setAttribute('aria-label', 'Notificações: ' + n + ' não lidas'); }
      }).catch(function () { /* tenta na próxima abertura */ });
    });
    // Ao fechar, os itens lidos perdem o negrito
    sinoEl.addEventListener('hidden.bs.dropdown', function () {
      sinoEl.querySelectorAll('[data-notificacao-id]:not([data-nao-lida])').forEach(function (el) { el.classList.remove('fw-semibold'); });
    });
  }
})();
