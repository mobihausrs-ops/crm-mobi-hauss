/* CRM Mobi Hauss - Lote 3 (v1.3.0): gráfico do painel financeiro (previsto × recebido por mês).
   Sem script inline: os números chegam em <script type="application/json" id="dadosFinanceiro">.
   Mesmo estilo dos painéis (painel.js): barras finas com ponta arredondada, grade clara, legenda com 2 séries. */
(function () {
  'use strict';
  var el = document.getElementById('dadosFinanceiro');
  var cv = document.getElementById('graficoFinanceiro');
  if (!el || !cv || typeof Chart === 'undefined') { return; }
  var d;
  try { d = JSON.parse(el.textContent); } catch (e) { return; }
  var brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
  var brlCurto = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL', notation: 'compact', maximumFractionDigits: 1 });
  // Cores da identidade visual (tema escuro: previsto em marfim, recebido em ouro; textos em marfim a 72%)
  var ESCURO = document.documentElement.getAttribute('data-bs-theme') === 'dark';
  var C = ESCURO ? { previsto: '#F2EEE5', recebido: '#C79B52', texto: '#b5b5b0', eixo: 'rgba(242,238,229,0.3)', grade: 'rgba(242,238,229,0.12)' }
                 : { previsto: '#c77f00', recebido: '#101B20', texto: '#666666', eixo: '#c2c2c2', grade: '#e7e7e7' };
  var reduzir = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  new Chart(cv, {
    type: 'bar',
    data: {
      labels: d.rotulos,
      datasets: [
        { label: 'Previsto', data: d.previsto, backgroundColor: C.previsto, borderRadius: 4, maxBarThickness: 24 },
        { label: 'Recebido', data: d.recebido, backgroundColor: C.recebido, borderRadius: 4, maxBarThickness: 24 }
      ]
    },
    options: {
      responsive: true, maintainAspectRatio: false, animation: reduzir ? false : { duration: 300 },
      plugins: {
        legend: { position: 'bottom', labels: { color: C.texto, boxWidth: 12 } },
        tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + brl.format(c.parsed.y); } } }
      },
      scales: {
        x: { grid: { display: false }, ticks: { color: C.texto }, border: { color: C.eixo } },
        y: { beginAtZero: true, grid: { color: C.grade }, ticks: { color: C.texto, callback: function (v) { return brlCurto.format(v); } }, border: { display: false } }
      }
    }
  });
})();
