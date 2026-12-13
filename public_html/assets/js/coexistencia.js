// Configurações > WhatsApp: cadastro da Coexistência pela janela da Meta (Embedded Signup v4).
// O navegador só repassa ao servidor o código (vale 5 min) e os IDs; a troca do código é feita no servidor.
(function () {
  'use strict';
  var btn = document.getElementById('btnCoexistencia');
  if (!btn) { return; }
  var situacao = document.getElementById('coexistenciaSituacao');
  var csrf = (document.querySelector('input[name="_csrf"]') || {}).value || '';
  var sessao = null; // dados do evento WA_EMBEDDED_SIGNUP
  var codigo = null;
  var enviado = false;
  var sdkPronto = false;
  var carregando = false;
  var pediuAntes = false;
  var espera = null; // relógio de espera pelos IDs

  function aviso(texto, tipo) {
    situacao.className = 'small mt-3 alert alert-' + (tipo || 'info');
    situacao.textContent = texto;
  }

  function digitos(v) { return typeof v === 'string' && /^\d{5,25}$/.test(v) ? v : ''; }

  // Eventos da janela da Meta (IDs, cancelamento ou erro)
  window.addEventListener('message', function (ev) {
    var origem = '';
    try { origem = new URL(ev.origin).hostname; } catch (e) { return; }
    if (origem !== 'facebook.com' && !/\.facebook\.com$/.test(origem)) { return; }
    var d;
    try { d = typeof ev.data === 'string' ? JSON.parse(ev.data) : ev.data; } catch (e) { return; }
    if (!d || d.type !== 'WA_EMBEDDED_SIGNUP') { return; }
    if (d.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING') {
      sessao = { waba: digitos((d.data || {}).waba_id), phone: digitos((d.data || {}).phone_number_id) };
      concluir(false);
    } else if (d.event === 'FINISH') {
      // Cadastro comum (número novo, sem o app do celular): este botão é só para a Coexistência
      sessao = { ignorar: true };
      clearTimeout(espera);
      aviso('A Meta concluiu um cadastro comum, sem o app WhatsApp Business do celular. O CRM não foi alterado. Se era o número da loja, comece de novo e escolha a opção do app WhatsApp Business.', 'warning');
      btn.disabled = false;
    } else if (d.event === 'CANCEL') {
      aviso('Cadastro interrompido na etapa ' + String((d.data || {}).current_step || '').slice(0, 60) + '. Nada foi alterado.', 'warning');
      btn.disabled = false;
    } else if (d.event === 'ERROR') {
      aviso('A Meta mostrou um erro: ' + String((d.data || {}).error_message || '').slice(0, 300) + ' (código ' + String((d.data || {}).error_code || '').slice(0, 20) + ').', 'danger');
      btn.disabled = false;
    }
  });

  // Envia ao servidor quando já houver o código e os IDs (chegam por caminhos diferentes, em qualquer ordem).
  // semIds: a Meta não mandou os IDs a tempo; o servidor descobre pela autorização e confere antes de gravar.
  function concluir(semIds) {
    if (enviado || !codigo) { return; }
    if (sessao && sessao.ignorar) { return; }
    var completo = sessao && sessao.waba && sessao.phone;
    if (!completo && !semIds) { return; }
    enviado = true;
    clearTimeout(espera);
    aviso('Conectando no CRM e pedindo o histórico à Meta…', 'info');
    fetch(btn.dataset.url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ code: codigo, waba_id: (sessao && sessao.waba) || '', phone_number_id: (sessao && sessao.phone) || '' })
    }).then(function (r) { return r.json().catch(function () { return { ok: false, mensagem: 'Resposta inválida do servidor.' }; }); })
      .then(function (j) {
        aviso((j.mensagem || j.erro || 'Concluído.') + ' A página vai recarregar.', j.ok ? 'success' : 'warning');
        setTimeout(function () { window.location.reload(); }, j.ok ? 4000 : 9000);
      })
      .catch(function () {
        aviso('Sem conexão com o CRM. O código da Meta vale 5 minutos: recarregue e tente de novo.', 'danger');
        btn.disabled = false;
      });
  }

  // O SDK é carregado assim que a página abre. Assim o clique chama a janela da Meta na hora,
  // sem esperar download (o Safari só deixa abrir janela no mesmo gesto do clique).
  function carregarSdk() {
    if (sdkPronto || carregando) { return; }
    carregando = true;
    window.fbAsyncInit = function () {
      window.FB.init({ appId: btn.dataset.appId, autoLogAppEvents: false, xfbml: false, version: btn.dataset.versao });
      sdkPronto = true;
      carregando = false;
      if (pediuAntes) { aviso('Pronto. Clique de novo em "' + btn.textContent.trim() + '".', 'info'); }
    };
    var s = document.createElement('script');
    s.src = 'https://connect.facebook.net/pt_BR/sdk.js';
    s.async = true;
    s.crossOrigin = 'anonymous';
    s.onerror = function () {
      carregando = false;
      aviso('Não foi possível carregar o SDK da Meta. Confira a internet ou um bloqueador de anúncios e recarregue a página.', 'danger');
    };
    document.head.appendChild(s);
  }

  btn.addEventListener('click', function () {
    if (!sdkPronto || !window.FB) {
      pediuAntes = true;
      aviso('Carregando a janela da Meta… clique de novo em alguns segundos.', 'info');
      carregarSdk();
      return;
    }
    btn.disabled = true;
    sessao = null; codigo = null; enviado = false;
    clearTimeout(espera);
    aviso('Abrindo a janela da Meta…', 'info');
    // Chamado direto no clique, sem esperar nada antes
    window.FB.login(function (resp) {
      if (resp && resp.authResponse && resp.authResponse.code) {
        codigo = resp.authResponse.code;
        concluir(false);
        if (!enviado && !(sessao && sessao.ignorar)) {
          aviso('Aguardando os dados da conta enviados pela Meta…', 'info');
          // Se os IDs não chegarem em 8 segundos, o servidor descobre e confere (o código vale 5 min)
          espera = setTimeout(function () { concluir(true); }, 8000);
        }
      } else if (!sessao) {
        aviso('Janela fechada sem concluir. Nada foi alterado.', 'warning');
        btn.disabled = false;
      }
    }, {
      config_id: btn.dataset.configId,
      response_type: 'code',
      override_default_response_type: true,
      extras: { setup: {}, featureType: 'whatsapp_business_app_onboarding', sessionInfoVersion: '3' }
    });
  });

  if (!btn.disabled) { carregarSdk(); }
})();
