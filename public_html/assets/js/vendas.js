/* CRM Mobi Hauss - Lote 2 (v1.2.0, vendas). Arquivo pequeno e separado para publicar sem mexer nos JS grandes.
   - [data-copiar="#campo"]: copia o link do cliente (2.2).
   - Modal "Mudar de etapa": motivo "Adiou / ainda não é o momento" mostra a data de retorno (2.3; o servidor exige).
   - Nova versão da proposta: mostra o desconto em % e o aviso de aprovação (2.4; só informativo, o servidor calcula). */
(function () {
  'use strict';

  document.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('[data-copiar]') : null;
    if (!b) { return; }
    var campo = document.querySelector(b.getAttribute('data-copiar'));
    if (!campo) { return; }
    var texto = b.innerHTML;
    function pronto() {
      b.textContent = 'Copiado!';
      setTimeout(function () { b.innerHTML = texto; }, 2000);
    }
    campo.focus();
    campo.select();
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(campo.value).then(pronto, function () { document.execCommand('copy'); pronto(); });
    } else {
      try { document.execCommand('copy'); } catch (e) { /* o texto fica selecionado para copiar à mão */ }
      pronto();
    }
  });

  document.addEventListener('change', function (ev) {
    var sel = ev.target;
    if (!sel || sel.id !== 'mvMotivo') { return; }
    var bloco = document.querySelector('#formMover [data-campo="data_retorno"]');
    if (!bloco) { return; }
    var opt = sel.options[sel.selectedIndex];
    var adiou = !!(opt && opt.getAttribute('data-adiou') === '1');
    bloco.classList.toggle('d-none', !adiou);
    var data = bloco.querySelector('input');
    if (!adiou) { data.value = ''; data.classList.remove('is-invalid'); return; }
    var amanha = new Date(Date.now() + 86400000);
    data.min = amanha.getFullYear() + '-' + String(amanha.getMonth() + 1).padStart(2, '0') + '-' + String(amanha.getDate()).padStart(2, '0');
  });

  function numero(v) {
    var s = String(v || '').replace(/^R\$\s*/, '').trim();
    if (/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/.test(s) || /^\d+,\d{1,2}$/.test(s)) { s = s.replace(/\./g, '').replace(',', '.'); }
    return /^\d+(\.\d{1,2})?$/.test(s) ? parseFloat(s) : NaN;
  }
  document.addEventListener('input', function (ev) {
    var form = ev.target.closest ? ev.target.closest('form[data-desconto-limite]') : null;
    if (!form || form.getAttribute('data-desconto-limite') === '') { return; }
    var info = form.querySelector('[data-desconto-info]');
    var valor = numero(form.querySelector('[data-campo-valor]').value);
    var desc = numero(form.querySelector('[data-campo-desconto]').value || '0');
    var limite = parseFloat(form.getAttribute('data-desconto-limite'));
    if (!info || !(valor > 0) || isNaN(desc)) { return; }
    var pct = Math.round(desc / valor * 10000) / 100;
    var acima = pct > limite + 0.000001;
    info.textContent = 'Desconto de ' + String(pct).replace('.', ',') + '%' + (acima ? ': passa do limite de ' + String(limite).replace('.', ',') + '%, a proposta vai para a aprovação do gestor.' : ' (dentro do limite de ' + String(limite).replace('.', ',') + '%).');
    info.classList.toggle('text-danger', acima);
  });
})();
