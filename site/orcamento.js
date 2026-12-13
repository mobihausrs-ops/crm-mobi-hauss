/* Formulário de orçamento do site → CRM Mobi Hauss (POST https://crm.mobihauss.com.br/api/lead-site).
   Não envia mensagem a ninguém. Sem JavaScript, o envio comum do formulário também funciona.
   No envio certo dispara (window.dataLayer = window.dataLayer || []).push({ event: 'lead_form' }). */
(function () {
  var f = document.getElementById('mh-lead-form');
  if (!f || !window.fetch || !window.FormData) { return; }
  var st = f.querySelector('.mh-status'), bt = f.querySelector('button[type=submit]');
  var q = new URLSearchParams(window.location.search);
  f.pagina.value = window.location.href.split('#')[0].slice(0, 250);
  ['utm_source', 'utm_medium', 'utm_campaign'].forEach(function (k) { if (q.get(k)) { f[k].value = q.get(k).slice(0, 100); } });
  function aviso(t, ok) { st.textContent = t; st.className = 'mh-status ' + (ok ? 'mh-ok' : 'mh-erro'); }
  f.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var nome = f.nome.value.trim(), tel = f.whatsapp.value.replace(/\D/g, '');
    if (nome.length < 2) { aviso('Informe o seu nome.'); f.nome.focus(); return; }
    if (tel.length < 10 || tel.length > 13) { aviso('Informe o WhatsApp com DDD.'); f.whatsapp.focus(); return; }
    if (!f.consentimento.checked) { aviso('Para enviar, marque a autorização de uso dos dados.'); f.consentimento.focus(); return; }
    bt.disabled = true; aviso('Enviando...', true);
    fetch(f.action, { method: 'POST', body: new FormData(f), headers: { 'Accept': 'application/json' }, credentials: 'omit' })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
      .then(function (d) {
        bt.disabled = false;
        if (d && d.ok) {
          (window.dataLayer = window.dataLayer || []).push({ event: 'lead_form' });
          f.reset();
          aviso(d.msg || 'Recebemos seus dados! Em breve falamos com você pelo WhatsApp.', true);
          if (d.redirecionar) { window.location.href = d.redirecionar; }
        } else {
          aviso((d && d.erro) || 'Não foi possível enviar agora. Tente de novo em alguns minutos ou chame a gente no WhatsApp.');
        }
      })
      .catch(function () { bt.disabled = false; aviso('Sem conexão com o servidor. Tente de novo ou chame a gente no WhatsApp.'); });
  });
})();
