/* CRM Mobi Hauss - Etapa 5: tela Campanhas e Configurações > Anúncios Meta.
   Sincronizar agora, carga inicial em lotes com progresso, atribuição manual de leads sem origem.
   Todo texto vindo do servidor entra com textContent (nunca innerHTML). */
(function () {
  'use strict';

  function csrf() { return (document.querySelector('input[name="_csrf"]') || {}).value || ''; }

  function postar(url, dados) {
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch', 'X-CSRF-Token': csrf() },
      body: dados || new FormData()
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, erro: 'Resposta inesperada do servidor (HTTP ' + r.status + ').' }; });
    });
  }

  // Barras de progresso (largura por JS: o CSP não permite style no HTML)
  function pintarBarra(pct) {
    document.querySelectorAll('[data-carga-barra]').forEach(function (b) {
      var p = Math.max(0, Math.min(100, parseInt(pct, 10) || 0));
      b.style.width = p + '%';
      b.textContent = p + '%';
      var ext = b.closest('[data-carga-barra-externa]');
      if (ext) { ext.setAttribute('aria-valuenow', String(p)); }
    });
  }
  var barra = document.querySelector('[data-carga-barra]');
  if (barra) { pintarBarra(barra.getAttribute('data-pct')); }

  // "Sincronizar agora": evita clique duplo e mostra que está trabalhando (pode levar alguns segundos)
  document.querySelectorAll('form[data-sincronizar]').forEach(function (f) {
    f.addEventListener('submit', function () {
      var btn = f.querySelector('button[type="submit"]');
      if (btn) {
        btn.disabled = true;
        var r = btn.querySelector('[data-rotulo]');
        if (r) { r.textContent = 'Sincronizando…'; }
      }
    });
  });

  // Frase inicial: mesma regra do servidor (helpers.php frase_inicial_suficiente sobre texto_normalizado):
  // no texto normalizado (minúsculas, sem acento, só letras e números), 3 palavras com 2+ letras ou 15 letras/números.
  function normalizar(t) {
    return String(t).toLowerCase().normalize('NFD').replace(/\p{Mn}+/gu, '')
      .replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
  }
  function fraseSuficiente(norm) {
    var palavras = norm === '' ? 0 : norm.split(' ').filter(function (p) { return (p.match(/\p{L}/gu) || []).length >= 2; }).length;
    var caracteres = (norm.match(/[\p{L}\p{N}]/gu) || []).length;
    return palavras >= 3 || caracteres >= 15;
  }
  document.querySelectorAll('input[data-frase]').forEach(function (campo) {
    function conferir() {
      var v = campo.value.trim();
      var norm = normalizar(v);
      var msg = '';
      if (v !== '' && norm === '') { msg = 'A frase precisa ter letras ou números.'; }
      else if (v !== '' && !fraseSuficiente(norm)) { msg = 'Use pelo menos 3 palavras ou 15 letras e números: a mensagem pronta do anúncio, nunca uma saudação genérica.'; }
      campo.setCustomValidity(msg);
    }
    campo.addEventListener('input', conferir);
    conferir();
  });

  // Leads sem origem: um único <template> com as campanhas, copiado para cada seletor (a página não repete a lista no HTML)
  var tpl = document.getElementById('tplCampanhas');
  if (tpl) {
    document.querySelectorAll('select[data-campanhas]').forEach(function (sel) {
      sel.appendChild(tpl.content.cloneNode(true));
    });
  }

  // Carga inicial em lotes
  var estado = document.querySelector('[data-carga-estado]');
  var texto = document.querySelector('[data-carga-texto]');
  var rodando = false;
  function dataBr(d) { return d ? d.slice(8, 10) + '/' + d.slice(5, 7) + '/' + d.slice(0, 4) : ''; }
  function mostrar(c, extra) {
    if (!texto || !c) { return; }
    var rot = { andamento: 'Em andamento', concluida: 'Concluída', erro: 'Parada por erro', cancelada: 'Cancelada' }[c.status] || c.status;
    texto.textContent = rot + ': ' + dataBr(c.de) + ' a ' + dataBr(c.ate) + ' — ' + c.dias_feitos + ' de ' + c.dias_total + ' dias (' + c.pct + '%).'
      + (c.erro ? ' Último erro: ' + c.erro : '') + (extra ? ' ' + extra : '');
    pintarBarra(c.pct);
    if (estado) { estado.setAttribute('data-status', c.status); }
  }
  function rodarLotes(url) {
    if (rodando) { return; }
    rodando = true;
    var botoes = document.querySelectorAll('[data-carga-iniciar] button, [data-carga-continuar]');
    botoes.forEach(function (b) { b.disabled = true; });
    function proximo() {
      postar(url).then(function (j) {
        if (j.carga) { mostrar(j.carga, j.fim ? '' : 'Importando…'); }
        if (j.ocupado) { setTimeout(proximo, 5000); return; }
        if (!j.ok && j.erro && (!j.carga || j.carga.status !== 'andamento')) { terminar(j.erro); return; }
        if (j.fim || !j.carga) { terminar(); return; }
        setTimeout(proximo, j.ok ? 300 : 5000);
      }).catch(function () { terminar('Sem conexão com o servidor. O cron continua a carga.'); });
    }
    function terminar(erro) {
      rodando = false;
      botoes.forEach(function (b) { b.disabled = false; });
      if (erro && texto) { texto.textContent = texto.textContent + ' ' + erro; }
      if (!erro) { setTimeout(function () { window.location.reload(); }, 800); }
    }
    proximo();
  }
  var formCarga = document.querySelector('form[data-carga-iniciar]');
  if (formCarga) {
    formCarga.addEventListener('submit', function (ev) {
      ev.preventDefault();
      if (rodando) { return; }
      postar(formCarga.action, new FormData(formCarga)).then(function (j) {
        if (!j.ok) {
          if (texto) { texto.textContent = j.erro || 'Não foi possível iniciar.'; }
          if (j.carga) { mostrar(j.carga); }
          return;
        }
        mostrar(j.carga, 'Importando…');
        rodarLotes(formCarga.getAttribute('data-lote-url'));
      }).catch(function () { if (texto) { texto.textContent = 'Sem conexão com o servidor.'; } });
    });
  }
  var continuar = document.querySelector('[data-carga-continuar]');
  if (continuar) {
    continuar.addEventListener('click', function () { rodarLotes(continuar.getAttribute('data-lote-url')); });
  }

  // Leads sem origem: atribuição manual (mesma ação da ficha, com auditoria)
  document.querySelectorAll('form[data-atribuir]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var msg = f.querySelector('[data-mensagem]');
      var camp = f.querySelector('[name="campanha_id"]').value;
      var anuncio = f.querySelector('[name="anuncio_id"]').value.trim();
      if (!camp && !anuncio) {
        if (msg) { msg.className = 'col-12 small mb-0 text-danger'; msg.textContent = 'Escolha a campanha ou informe o ID do anúncio.'; }
        return;
      }
      var btn = f.querySelector('button[type="submit"]');
      btn.disabled = true;
      postar(f.action, new FormData(f)).then(function (j) {
        btn.disabled = false;
        if (!j.ok) {
          if (msg) { msg.className = 'col-12 small mb-0 text-danger'; msg.textContent = j.erro || 'Não foi possível atribuir.'; }
          return;
        }
        var item = f.closest('[data-sem-origem]');
        if (item) {
          var aviso = document.createElement('p');
          aviso.className = 'mb-0 text-success';
          aviso.setAttribute('role', 'status');
          aviso.textContent = 'Atribuído. O lead sai desta lista ao recarregar.';
          f.replaceWith(aviso);
        }
      }).catch(function () {
        btn.disabled = false;
        if (msg) { msg.className = 'col-12 small mb-0 text-danger'; msg.textContent = 'Sem conexão com o servidor.'; }
      });
    });
  });
}());
