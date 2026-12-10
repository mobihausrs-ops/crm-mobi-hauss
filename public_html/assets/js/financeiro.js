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
  var reduzir = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  new Chart(cv, {
    type: 'bar',
    data: {
      labels: d.rotulos,
      datasets: [
        { label: 'Previsto', data: d.previsto, backgroundColor: '#c77f00', borderRadius: 4, maxBarThickness: 24 },
        { label: 'Recebido', data: d.recebido, backgroundColor: '#2f5f94', borderRadius: 4, maxBarThickness: 24 }
      ]
    },
    options: {
      responsive: true, maintainAspectRatio: false, animation: reduzir ? false : { duration: 300 },
      plugins: {
        legend: { position: 'bottom', labels: { color: '#666666', boxWidth: 12 } },
        tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + brl.format(c.parsed.y); } } }
      },
      scales: {
        x: { grid: { display: false }, ticks: { color: '#666666' }, border: { color: '#c2c2c2' } },
        y: { beginAtZero: true, grid: { color: '#e7e7e7' }, ticks: { color: '#666666', callback: function (v) { return brlCurto.format(v); } }, border: { display: false } }
      }
    }
  });
})();
