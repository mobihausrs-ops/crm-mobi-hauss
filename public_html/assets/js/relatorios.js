/* CRM Mobi Hauss - Relatórios para apresentar (28/12/2026).
   Sem script inline (CSP): os números chegam em <script type="application/json" id="dadosRelatorio">.
   Gráficos Chart.js no documento claro da marca: série principal carbono, meta em ouro tracejado (só fio, nunca
   texto), mês anterior em cinza pontilhado; um eixo por gráfico; legenda só com 2 ou mais séries. */
(function () {
  'use strict';

  var COR = { carbono: '#101B20', ouro: '#C79B52', cinza: '#9AA3A7', grade: '#ECE6DA', texto: '#4F5A5F' };
  var reduzir = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
  var brlCurto = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL', notation: 'compact', maximumFractionDigits: 1 });
  var nf1 = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
  var nf0 = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 0 });

  // ------------------------------------------------------------ larguras das barras (CSSOM, permitido pela CSP)
  function limitar(v) { v = parseInt(v, 10); return isNaN(v) ? 0 : Math.max(0, Math.min(100, v)); }
  function aplicarLarguras() {
    document.querySelectorAll('[data-largura]').forEach(function (b) { b.style.width = limitar(b.getAttribute('data-largura')) + '%'; });
    document.querySelectorAll('[data-esquerda]').forEach(function (b) { b.style.left = 'calc(' + limitar(b.getAttribute('data-esquerda')) + '% - 1px)'; });
  }
  if (reduzir) { aplicarLarguras(); } else { window.requestAnimationFrame(function () { window.requestAnimationFrame(aplicarLarguras); }); }

  // ------------------------------------------------------------ seletor de mês: troca ao escolher (o botão "Ver" fica para teclado/sem JS)
  var sel = document.querySelector('[data-rel-mes-select]');
  if (sel) {
    sel.addEventListener('change', function () { sel.form.submit(); });
    var botao = document.querySelector('[data-rel-mes-botao]');
    if (botao) { botao.classList.add('visually-hidden-focusable'); }
  }

  // ------------------------------------------------------------ Salvar PDF, tela cheia e atualização da TV
  document.querySelectorAll('[data-imprimir]').forEach(function (b) {
    b.addEventListener('click', function () { window.print(); });
  });
  document.querySelectorAll('[data-tela-cheia]').forEach(function (b) {
    if (!document.documentElement.requestFullscreen) { b.classList.add('d-none'); return; }
    b.addEventListener('click', function () {
      if (document.fullscreenElement) { document.exitFullscreen(); } else { document.documentElement.requestFullscreen().catch(function () {}); }
    });
  });
  var seg = parseInt(document.body.getAttribute('data-atualizar-sozinho') || '0', 10);
  if (seg >= 60) {
    window.setTimeout(function () { if (!document.hidden) { window.location.reload(); } else { document.addEventListener('visibilitychange', function () { window.location.reload(); }, { once: true }); } }, seg * 1000);
  }

  // ------------------------------------------------------------ gráficos
  var el = document.getElementById('dadosRelatorio');
  if (!el || typeof window.Chart === 'undefined') { return; }
  var d;
  try { d = JSON.parse(el.textContent || '{}'); } catch (e) { return; }
  var Chart = window.Chart;
  Chart.defaults.font.family = '"Montserrat", system-ui, sans-serif';
  Chart.defaults.font.size = 12;
  Chart.defaults.color = COR.texto;
  Chart.defaults.animation = reduzir ? false : { duration: 700 };
  var graficos = [];

  function eixo(extra) {
    return Object.assign({ grid: { color: COR.grade, drawTicks: false }, border: { display: false }, ticks: { padding: 6 } }, extra || {});
  }
  function dica(formatar) {
    return {
      backgroundColor: COR.carbono, titleColor: '#F2EEE5', bodyColor: '#F2EEE5', padding: 10, cornerRadius: 6, displayColors: true,
      callbacks: { label: function (ctx) { return ' ' + (ctx.dataset.label ? ctx.dataset.label + ': ' : '') + formatar(ctx.parsed.y !== undefined && ctx.chart.options.indexAxis !== 'y' ? ctx.parsed.y : ctx.parsed.x); } }
    };
  }

  // Ritmo do faturamento × meta × mês anterior
  var cRitmo = document.getElementById('gRitmo');
  if (cRitmo && d.ritmo && d.ritmo.length) {
    var temMeta = d.ritmo.some(function (x) { return x.meta !== null; });
    var series = [{
      label: d.rotulo_mes || 'Este mês', data: d.ritmo.map(function (x) { return x.acumulado; }),
      borderColor: COR.carbono, backgroundColor: 'rgba(16,27,32,.07)', fill: true, borderWidth: 2.5, pointRadius: 0, pointHoverRadius: 5, tension: .25, spanGaps: false
    }];
    if (temMeta) {
      series.push({ label: 'Meta', data: d.ritmo.map(function (x) { return x.meta; }), borderColor: COR.ouro, borderDash: [6, 5], borderWidth: 2, pointRadius: 0, fill: false });
    }
    series.push({ label: d.rotulo_anterior || 'Mês anterior', data: d.ritmo.map(function (x) { return x.anterior; }), borderColor: COR.cinza, borderDash: [2, 4], borderWidth: 2, pointRadius: 0, fill: false });
    graficos.push(new Chart(cRitmo, {
      type: 'line',
      data: { labels: d.ritmo.map(function (x) { return x.dia; }), datasets: series },
      options: {
        maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
        plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, pointStyle: 'line', boxWidth: 28 } }, tooltip: Object.assign(dica(function (v) { return v === null ? '—' : brl.format(v); }), { callbacks: { title: function (it) { return 'Dia ' + it[0].label; }, label: function (ctx) { return ' ' + ctx.dataset.label + ': ' + (ctx.parsed.y === null ? '—' : brl.format(ctx.parsed.y)); } } }) },
        scales: { x: eixo({ grid: { display: false }, ticks: { maxTicksLimit: 16 } }), y: eixo({ beginAtZero: true, ticks: { callback: function (v) { return brlCurto.format(v); } } }) }
      }
    }));
  }

  // Faturamento por linha (barras horizontais)
  var cLinhas = document.getElementById('gLinhas');
  if (cLinhas && d.linhas && d.linhas.length) {
    var linhas = d.linhas.slice().sort(function (a, b) { return b.faturamento - a.faturamento; });
    cLinhas.parentNode.style.height = Math.max(180, linhas.length * 34 + 40) + 'px';
    graficos.push(new Chart(cLinhas, {
      type: 'bar',
      data: { labels: linhas.map(function (x) { return x.nome; }), datasets: [{ data: linhas.map(function (x) { return x.faturamento; }), backgroundColor: COR.carbono, borderRadius: 4, barThickness: 18 }] },
      options: {
        indexAxis: 'y', maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: dica(function (v) { return brl.format(v); }) },
        scales: { x: eixo({ beginAtZero: true, ticks: { maxRotation: 0, maxTicksLimit: 5, callback: function (v) { return brlCurto.format(v); } } }), y: eixo({ grid: { display: false } }) }
      }
    }));
  }

  // Conversão por faixa de tempo de resposta
  var cFaixas = document.getElementById('gFaixas');
  if (cFaixas && d.faixas && d.faixas.length) {
    graficos.push(new Chart(cFaixas, {
      type: 'bar',
      data: { labels: d.faixas.map(function (x) { return x.faixa; }), datasets: [{ label: 'Viraram venda', data: d.faixas.map(function (x) { return x.taxa; }), backgroundColor: d.faixas.map(function (x, i) { return i === 0 ? COR.ouro : COR.carbono; }), borderRadius: 4, maxBarThickness: 46 }] },
      options: {
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: { backgroundColor: COR.carbono, padding: 10, callbacks: { label: function (ctx) { var f = d.faixas[ctx.dataIndex]; return ' ' + (ctx.parsed.y === null ? '—' : nf1.format(ctx.parsed.y) + '%') + ' de ' + nf0.format(f.leads) + ' leads'; } } }
        },
        scales: { x: eixo({ grid: { display: false } }), y: eixo({ beginAtZero: true, ticks: { callback: function (v) { return nf0.format(v) + '%'; } } }) }
      }
    }));
  }

  // Impressão: o Chart.js redesenha no tamanho do papel e volta depois
  window.addEventListener('beforeprint', function () { graficos.forEach(function (g) { g.resize(); }); });
  window.addEventListener('afterprint', function () { graficos.forEach(function (g) { g.resize(); }); });
}());
