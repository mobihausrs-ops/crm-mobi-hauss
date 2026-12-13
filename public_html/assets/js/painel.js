/* CRM Mobi Hauss - Etapa 7: painéis (filtros, ordenação, expansão, barras de meta e gráficos Chart.js).
   Sem script inline: os números chegam em <script type="application/json" id="dadosPainel">.
   Especificação visual (método dataviz): barras finas (até 24 px) com ponta arredondada de 4 px, linhas de 2 px,
   marcadores de 8 px, grade e eixos em linha fina e clara, texto nunca na cor da série, legenda só com 2+ séries,
   um eixo por gráfico (investimento e quantidades ficam em gráficos separados). */
(function () {
  'use strict';

  // Cores da identidade visual. Tema escuro (<html data-bs-theme="dark">): série 1 ouro, série 2 marfim, texto marfim a 72%.
  var ESCURO = document.documentElement.getAttribute('data-bs-theme') === 'dark';
  var COR = ESCURO
    ? { serie1: '#C79B52', serie2: '#F2EEE5', grade: 'rgba(242,238,229,0.12)', eixo: 'rgba(242,238,229,0.3)', texto: '#b5b5b0', tinta: '#F2EEE5', ponto: '#192328', dica: '#0b1316' }
    : { serie1: '#101B20', serie2: '#c77f00', grade: '#e7e7e7', eixo: '#c2c2c2', texto: '#666666', tinta: '#101B20', ponto: '#ffffff', dica: '#101B20' };
  var reduzir = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var nf0 = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 0 });
  var nf1 = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
  var brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
  var brlCurto = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL', notation: 'compact', maximumFractionDigits: 1 });

  // ------------------------------------------------------------ filtro de período: datas só no "Personalizado"
  var periodo = document.querySelector('[data-periodo]');
  if (periodo) {
    var campos = document.querySelectorAll('[data-personalizado]');
    var alternar = function () {
      var p = periodo.value === 'personalizado';
      campos.forEach(function (c) {
        c.classList.toggle('d-none', !p);
        c.querySelectorAll('input').forEach(function (i) { i.disabled = !p; });
      });
    };
    periodo.addEventListener('change', alternar);
    alternar();
  }

  // ------------------------------------------------------------ barras de progresso (largura via CSSOM, permitido pela CSP)
  document.querySelectorAll('[data-largura]').forEach(function (b) {
    var v = parseInt(b.getAttribute('data-largura'), 10);
    b.style.width = (isNaN(v) ? 0 : Math.max(0, Math.min(100, v))) + '%';
  });

  // ------------------------------------------------------------ expandir campanha > conjunto > anúncio
  function recolher(id) {
    document.querySelectorAll('tr[data-pai="' + id + '"]').forEach(function (tr) {
      tr.classList.add('d-none');
      var b = tr.querySelector('[data-expandir]');
      if (b) { b.setAttribute('aria-expanded', 'false'); recolher(b.getAttribute('data-expandir')); }
    });
  }
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-expandir]');
    if (!b) { return; }
    var id = b.getAttribute('data-expandir');
    var abrir = b.getAttribute('aria-expanded') !== 'true';
    b.setAttribute('aria-expanded', abrir ? 'true' : 'false');
    var dica = b.querySelector('.visually-hidden');
    if (dica) { dica.textContent = dica.textContent.replace(abrir ? 'mostrar' : 'esconder', abrir ? 'esconder' : 'mostrar'); }
    if (abrir) {
      document.querySelectorAll('tr[data-pai="' + id + '"]').forEach(function (tr) { tr.classList.remove('d-none'); });
    } else {
      recolher(id);
    }
  });

  // ------------------------------------------------------------ ordenação por qualquer coluna (cada campanha = um tbody)
  document.querySelectorAll('table[data-ordenavel]').forEach(function (tabela) {
    tabela.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-ordenar]');
      if (!b) { return; }
      var col = b.getAttribute('data-ordenar');
      var th = b.closest('th');
      var desc = th.getAttribute('aria-sort') !== 'descending';
      if (col === 'nome' && th.getAttribute('aria-sort') === 'none') { desc = false; }
      tabela.querySelectorAll('thead th').forEach(function (x) { x.setAttribute('aria-sort', 'none'); });
      th.setAttribute('aria-sort', desc ? 'descending' : 'ascending');
      var grupos = Array.prototype.slice.call(tabela.querySelectorAll('tbody[data-valores]'));
      grupos.sort(function (a, c) {
        var va = JSON.parse(a.getAttribute('data-valores'))[col];
        var vc = JSON.parse(c.getAttribute('data-valores'))[col];
        // "—" (sem valor) sempre no fim
        if (va === null && vc === null) { return 0; }
        if (va === null) { return 1; }
        if (vc === null) { return -1; }
        var r = typeof va === 'string' ? va.localeCompare(vc, 'pt-BR') : va - vc;
        return desc ? -r : r;
      });
      var pe = tabela.querySelector('tfoot');
      grupos.forEach(function (g) { tabela.insertBefore(g, pe); });
    });
  });

  // ------------------------------------------------------------ gráficos
  var fonte = document.getElementById('dadosPainel');
  if (!fonte || typeof window.Chart === 'undefined') { return; }
  var dados;
  try { dados = JSON.parse(fonte.textContent || '{}'); } catch (e) { return; }
  var Chart = window.Chart;
  Chart.defaults.font.family = 'Montserrat, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif'; // fonte de texto da identidade visual
  Chart.defaults.font.size = 13;
  Chart.defaults.color = COR.texto;
  Chart.defaults.locale = 'pt-BR';
  Chart.defaults.animation = reduzir ? false : Chart.defaults.animation;
  Chart.defaults.maintainAspectRatio = false;
  Chart.defaults.plugins.tooltip.backgroundColor = COR.dica;
  if (ESCURO) { Chart.defaults.plugins.tooltip.borderColor = 'rgba(199,155,82,0.45)'; Chart.defaults.plugins.tooltip.borderWidth = 1; Chart.defaults.plugins.tooltip.titleColor = '#C79B52'; Chart.defaults.plugins.tooltip.bodyColor = '#F2EEE5'; }
  Chart.defaults.plugins.tooltip.padding = 10;

  function eixo(extra) {
    var base = { grid: { color: COR.grade, lineWidth: 1, drawTicks: false }, border: { color: COR.eixo }, ticks: { color: COR.texto, padding: 6 } };
    return Object.assign(base, extra || {});
  }
  function barra(cor) {
    return { backgroundColor: cor, hoverBackgroundColor: cor, borderRadius: 4, borderSkipped: 'start', maxBarThickness: 24 };
  }
  // Rótulo do valor na ponta da barra (um número só, na cor do texto, nunca na cor da série)
  var rotuloPonta = {
    id: 'rotuloPonta',
    afterDatasetsDraw: function (chart, args, opt) {
      if (!opt || !opt.formatar) { return; }
      var ctx = chart.ctx;
      ctx.save();
      ctx.fillStyle = COR.tinta;
      ctx.font = '600 12px ' + Chart.defaults.font.family;
      var horizontal = chart.options.indexAxis === 'y';
      chart.getDatasetMeta(0).data.forEach(function (el, i) {
        var v = chart.data.datasets[0].data[i];
        if (v === null || v === undefined) { return; }
        var t = opt.formatar(v);
        if (horizontal) {
          ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
          ctx.fillText(t, el.x + 6, el.y);
        } else {
          ctx.textAlign = 'center'; ctx.textBaseline = 'bottom';
          ctx.fillText(t, el.x, el.y - 4);
        }
      });
      ctx.restore();
    }
  };
  function diaCurto(iso) { var p = iso.split('-'); return p[2] + '/' + p[1]; }
  function barrasHorizontais(id, rotulos, valores, formatar, folga, nomes) {
    var el = document.getElementById(id);
    if (!el) { return; }
    var max = Math.max.apply(null, valores.concat([0]));
    new Chart(el, {
      type: 'bar',
      data: { labels: rotulos, datasets: [Object.assign({ data: valores, label: '' }, barra(COR.serie1))] },
      options: {
        indexAxis: 'y',
        layout: { padding: { right: 56, left: 8 } },
        scales: { x: eixo({ beginAtZero: true, suggestedMax: max * (folga || 1.1), ticks: { color: COR.texto, callback: function (v) { return formatar(v); } } }), y: eixo({ grid: { display: false } }) },
        plugins: { legend: { display: false }, rotuloPonta: { formatar: formatar }, tooltip: { callbacks: { title: function (itens) { return nomes ? nomes[itens[0].dataIndex] : itens[0].label; }, label: function (c) { return ' ' + formatar(c.parsed.x); } } } }
      },
      plugins: [rotuloPonta]
    });
  }

  // Tráfego: funil (uma série, sem legenda)
  if (dados.funil) {
    barrasHorizontais('graficoFunil', dados.funil.map(function (e) { return e.rotulo; }), dados.funil.map(function (e) { return e.n; }), function (v) { return nf0.format(v); });
  }

  // Tráfego: diário em dois gráficos com o mesmo eixo de dias (nunca dois eixos y no mesmo gráfico)
  if (dados.diario) {
    var dias = dados.diario.map(function (x) { return diaCurto(x.dia); });
    var tooltipDia = { mode: 'index', intersect: false };
    var elInv = document.getElementById('graficoInvestimento');
    if (elInv && dados.financeiro) {
      new Chart(elInv, {
        type: 'bar',
        data: { labels: dias, datasets: [Object.assign({ label: 'Investimento', data: dados.diario.map(function (x) { return x.investimento; }) }, barra(COR.serie1))] },
        options: {
          interaction: tooltipDia,
          scales: { x: eixo({ grid: { display: false }, ticks: { color: COR.texto, maxRotation: 0, autoSkipPadding: 12 } }), y: eixo({ beginAtZero: true, ticks: { color: COR.texto, callback: function (v) { return brlCurto.format(v); } } }) },
          plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return ' Investimento: ' + brl.format(c.parsed.y); } } } }
        }
      });
    }
    var elDia = document.getElementById('graficoDiario');
    if (elDia) {
      var linha = function (rotulo, campo, cor) {
        return { label: rotulo, data: dados.diario.map(function (x) { return x[campo]; }), borderColor: cor, backgroundColor: cor, borderWidth: 2,
          pointRadius: dados.diario.length > 45 ? 0 : 4, pointHoverRadius: 5, pointBorderColor: COR.ponto, pointBorderWidth: 2, tension: 0, borderCapStyle: 'round', borderJoinStyle: 'round' };
      };
      new Chart(elDia, {
        type: 'line',
        data: { labels: dias, datasets: [linha('Leads qualificados', 'qualificados', COR.serie1), linha('Vendas', 'vendas', COR.serie2)] },
        options: {
          interaction: tooltipDia,
          scales: { x: eixo({ grid: { display: false }, ticks: { color: COR.texto, maxRotation: 0, autoSkipPadding: 12 } }), y: eixo({ beginAtZero: true, ticks: { color: COR.texto, precision: 0 } }) },
          plugins: { legend: { display: true, position: 'top', align: 'start', labels: { color: COR.tinta, usePointStyle: true, pointStyle: 'line', boxWidth: 24 } } }
        }
      });
    }
  }

  // Atendimento: taxa de fechamento por faixa (faixas têm ordem; uma série só, então uma cor)
  if (dados.faixas) {
    var elF = document.getElementById('graficoFaixas');
    if (elF) {
      var taxas = dados.faixas.map(function (x) { return x.taxa; });
      new Chart(elF, {
        type: 'bar',
        data: { labels: dados.faixas.map(function (x) { var p = x.rotulo.split(' '); var m = Math.ceil(p.length / 2); return [p.slice(0, m).join(' '), p.slice(m).join(' ')]; }), datasets: [Object.assign({ label: 'Taxa de fechamento', data: taxas }, barra(COR.serie1))] },
        options: {
          layout: { padding: { top: 20 } },
          scales: { x: eixo({ grid: { display: false }, ticks: { color: COR.texto, maxRotation: 0, autoSkip: false } }), y: eixo({ beginAtZero: true, suggestedMax: Math.max.apply(null, taxas.concat([1])) * 1.15, ticks: { color: COR.texto, callback: function (v) { return nf0.format(v) + '%'; } } }) },
          plugins: {
            legend: { display: false },
            rotuloPonta: { formatar: function (v) { return nf1.format(v) + '%'; } },
            tooltip: { callbacks: { label: function (c) { var f = dados.faixas[c.dataIndex]; return c.parsed.y === null ? ' sem leads' : ' ' + nf1.format(c.parsed.y) + '% de ' + nf0.format(f.leads) + ' leads'; } } }
          }
        },
        plugins: [rotuloPonta]
      });
    }
  }

  // Pós-venda (Etapa 9): pedidos por status, na ordem do funil
  if (dados.pedidos_status && document.getElementById('graficoPedidosStatus')) {
    var ps = dados.pedidos_status;
    document.getElementById('graficoPedidosStatus').parentNode.style.height = Math.max(140, 40 + ps.length * 34) + 'px';
    barrasHorizontais('graficoPedidosStatus', ps.map(function (x) { return x.rotulo; }), ps.map(function (x) { return x.n; }), function (v) { return nf0.format(v); }, 1.15);
  }

  // Atendimento: motivos (barras horizontais, maior primeiro)
  [['perda', 'graficoPerda'], ['nao_qualificado', 'graficoNq']].forEach(function (p) {
    var lista = dados[p[0]];
    if (!lista || !lista.length) { return; }
    var el = document.getElementById(p[1]);
    if (!el) { return; }
    el.parentNode.style.height = Math.max(140, 40 + lista.length * 34) + 'px';
    // Rótulo longo encurtado (o nome inteiro está na tabela e na dica); no celular, mais curto para caber
    var max = el.parentNode.clientWidth < 480 ? 16 : 28;
    barrasHorizontais(p[1], lista.map(function (x) { return x.rotulo.length > max ? x.rotulo.slice(0, max - 1) + '…' : x.rotulo; }), lista.map(function (x) { return x.n; }), function (v) { return nf0.format(v); }, 1.15, lista.map(function (x) { return x.rotulo; }));
  });
})();
