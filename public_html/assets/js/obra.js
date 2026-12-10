/* CRM Mobi Hauss - Lote 4 (v1.4.0): medição e montagem no celular.
   - Fotos: antes de enviar, reduz cada foto no próprio celular (até 1600 px, JPEG) para economizar dados; sem suporte,
     o formulário segue normal. O servidor confere o tipo pelo conteúdo e regrava sem EXIF de qualquer forma.
   - Assinatura: quadro (canvas) com dedo, caneta ou mouse; vira PNG num campo escondido ao terminar cada traço.
   - Linhas de paredes e pontos da medição: botões "+" clonam o <template>.
   - Confirmação (data-confirmar) só na tela da montagem: nas telas do CRM o oportunidades.js já faz. */
(function () {
  'use strict';
  var naMontagem = document.body.classList.contains('app-montagem');
  var LADO = 1600;

  // ---------------------------------------------------------------- confirmação (tela da montagem)
  if (naMontagem) {
    document.addEventListener('submit', function (ev) {
      if (ev.defaultPrevented) { return; }
      var b = ev.submitter || null;
      var pergunta = (b && b.getAttribute('data-confirmar')) || ev.target.getAttribute('data-confirmar');
      if (pergunta && !window.confirm(pergunta)) { ev.preventDefault(); }
    });
  }

  // ---------------------------------------------------------------- assinatura
  var quadro = document.querySelector('[data-assinatura]');
  var campo = document.querySelector('[data-assinatura-campo]');
  var status = document.querySelector('[data-assinatura-status]');
  var temTraco = false;
  if (quadro && campo) {
    var ctx = quadro.getContext('2d');
    var dpr = Math.max(1, Math.min(window.devicePixelRatio || 1, 2.5));
    var preparar = function () {
      quadro.width = Math.round(quadro.clientWidth * dpr);
      quadro.height = Math.round(quadro.clientHeight * dpr);
      ctx.lineWidth = 2.6 * dpr;
      ctx.lineCap = 'round';
      ctx.lineJoin = 'round';
      ctx.strokeStyle = '#111111';
    };
    preparar();
    window.addEventListener('resize', function () { if (!temTraco) { preparar(); } });
    var desenhando = false;
    var ultimo = null;
    var ponto = function (ev) {
      var r = quadro.getBoundingClientRect();
      return { x: (ev.clientX - r.left) * dpr, y: (ev.clientY - r.top) * dpr };
    };
    quadro.addEventListener('pointerdown', function (ev) {
      ev.preventDefault();
      desenhando = true;
      ultimo = ponto(ev);
      try { quadro.setPointerCapture(ev.pointerId); } catch (e) { /* sem captura */ }
      ctx.beginPath();
      ctx.arc(ultimo.x, ultimo.y, ctx.lineWidth / 2, 0, Math.PI * 2);
      ctx.fillStyle = '#111111';
      ctx.fill();
    });
    quadro.addEventListener('pointermove', function (ev) {
      if (!desenhando) { return; }
      ev.preventDefault();
      var p = ponto(ev);
      ctx.beginPath();
      ctx.moveTo(ultimo.x, ultimo.y);
      ctx.lineTo(p.x, p.y);
      ctx.stroke();
      ultimo = p;
      temTraco = true;
    });
    var terminar = function () {
      if (!desenhando) { return; }
      desenhando = false;
      temTraco = true;
      campo.value = quadro.toDataURL('image/png');
      if (status) { status.textContent = 'Assinatura feita.'; }
    };
    quadro.addEventListener('pointerup', terminar);
    quadro.addEventListener('pointercancel', terminar);
    quadro.addEventListener('pointerleave', terminar);
    var limpar = document.querySelector('[data-assinatura-limpar]');
    if (limpar) {
      limpar.addEventListener('click', function () {
        ctx.clearRect(0, 0, quadro.width, quadro.height);
        temTraco = false;
        campo.value = '';
        if (status) { status.textContent = 'Quadro em branco.'; }
      });
    }
    // Concluir sem assinatura: avisa antes (o servidor confere de novo)
    document.addEventListener('submit', function (ev) {
      if (ev.defaultPrevented || !ev.submitter || !ev.submitter.hasAttribute('data-concluir')) { return; }
      if (!temTraco || !campo.value) {
        ev.preventDefault();
        window.alert('Peça ao cliente para assinar no quadro antes de concluir.');
        quadro.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    }, true);
  }

  // ---------------------------------------------------------------- fotos reduzidas no celular
  var reduzir = function (arquivo) {
    var carregar = window.createImageBitmap
      ? window.createImageBitmap(arquivo, { imageOrientation: 'from-image' }).catch(function () { return window.createImageBitmap(arquivo); })
      : Promise.reject(new Error('sem createImageBitmap'));
    return carregar.then(function (img) {
      var esc = Math.min(1, LADO / Math.max(img.width, img.height));
      var c = document.createElement('canvas');
      c.width = Math.max(1, Math.round(img.width * esc));
      c.height = Math.max(1, Math.round(img.height * esc));
      var g = c.getContext('2d');
      g.fillStyle = '#ffffff';
      g.fillRect(0, 0, c.width, c.height);
      g.drawImage(img, 0, 0, c.width, c.height);
      return new Promise(function (ok, erro) {
        c.toBlob(function (b) { if (b) { ok(b); } else { erro(new Error('toBlob')); } }, 'image/jpeg', 0.85);
      });
    });
  };

  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (ev.defaultPrevented || !form.hasAttribute('data-fotos-reduzir') || !window.fetch || !window.FormData) { return; }
    var entrada = form.querySelector('input[type=file]');
    var arquivos = entrada && entrada.files ? Array.prototype.slice.call(entrada.files) : [];
    if (!arquivos.length) { return; }
    ev.preventDefault();
    var botao = form.querySelector('button[type=submit]');
    var rotulo = botao ? botao.innerHTML : '';
    if (botao) { botao.disabled = true; botao.textContent = 'Enviando ' + arquivos.length + (arquivos.length === 1 ? ' foto...' : ' fotos...'); }
    Promise.all(arquivos.map(function (a) { return reduzir(a).catch(function () { return a; }); }))
      .then(function (blobs) {
        var dados = new FormData(form);
        dados.delete(entrada.name);
        blobs.forEach(function (b, i) { dados.append(entrada.name, b, 'foto' + (i + 1) + (b.type === 'image/jpeg' ? '.jpg' : '')); });
        return fetch(form.action, { method: 'POST', body: dados, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } });
      })
      .then(function (r) { return r.json().catch(function () { return { ok: false, erro: 'Resposta inválida do servidor.' }; }); })
      .then(function (r) {
        if (!r.ok) { throw new Error(r.erro || 'Não foi possível enviar as fotos.'); }
        window.location.reload();
      })
      .catch(function (e) {
        window.alert(e.message || 'Não foi possível enviar as fotos. Tente de novo.');
        if (botao) { botao.disabled = false; botao.innerHTML = rotulo; }
      });
  });

  // ---------------------------------------------------------------- linhas de paredes e pontos (medição)
  document.addEventListener('click', function (ev) {
    var add = ev.target.closest('[data-add-linha]');
    if (add) {
      var tpl = document.getElementById(add.getAttribute('data-add-linha'));
      var alvo = document.getElementById(add.getAttribute('data-alvo'));
      if (tpl && alvo) {
        var novo = tpl.content.firstElementChild.cloneNode(true);
        alvo.appendChild(novo);
        var primeiro = novo.querySelector('input, select');
        if (primeiro) { primeiro.focus(); }
      }
      return;
    }
    var rem = ev.target.closest('[data-remover-linha]');
    if (rem) {
      var linha = rem.closest('[data-linha]');
      if (linha) { linha.remove(); }
    }
  });
})();
