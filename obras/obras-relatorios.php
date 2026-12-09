<?php
require_once __DIR__ . '/auth.php';
require_login();
require_once __DIR__ . '/layout.php';
topo('Relatórios', 'relatorios');
?>
<style>
  /* Papéis de cor dos gráficos (paleta validada: categórica slots 1–7, fundo branco) */
  .viz{
    --surface-1:#ffffff; --ink-1:#191919; --ink-2:#666666; --grid:#e7e7e7; --axis:#c2c2c2;
    --s1:#257de0; --s2:#f47230; --s3:#00b894; --s4:#f2a600; --s5:#ee7fac; --s6:#008a17; --s7:#6a4ce2;
  }
  .viz-card{background:var(--surface-1); border:1px solid var(--border); border-radius:12px; padding:20px 22px; margin-bottom:20px; min-width:0; overflow:hidden;}
  .linha-bar > *{min-width:0;}
  #acumulado-svg svg{display:block; width:100%; height:auto;}
  .viz-card h2{margin:0 0 2px; font-size:17px;}
  .viz-sub{color:var(--ink-2); font-size:12.5px; margin-bottom:16px;}
  .legenda{display:flex; flex-wrap:wrap; gap:6px 16px; font-size:12.5px; color:var(--ink-2); margin-bottom:14px;}
  .legenda span{display:inline-flex; align-items:center; gap:6px;}
  .sw{width:10px; height:10px; border-radius:2px; display:inline-block;}
  .sw-alvo{width:2px; height:14px; background:var(--ink-1); display:inline-block;}

  .linha-bar{display:grid; grid-template-columns:150px 1fr; align-items:center; gap:12px; padding:7px 0;}
  .linha-bar .rot{font-size:13px; font-weight:600; color:var(--ink-1); line-height:1.25;}
  .linha-bar .rot small{display:block; font-weight:400; color:var(--ink-2); font-size:11.5px;}
  .trilho{position:relative; height:24px; display:flex; align-items:center;}
  .barra-h{height:20px; border-radius:0 4px 4px 0; background:var(--s1); min-width:2px;}
  .alvo{position:absolute; top:0; width:2px; height:24px; background:var(--ink-1);}
  .valor-ponta{font-size:12.5px; color:var(--ink-1); margin-left:8px; white-space:nowrap; font-variant-numeric:tabular-nums;}
  .pilha{display:flex; gap:2px; height:20px;}
  .pilha > div{height:100%;}
  .pilha > div:last-child{border-radius:0 4px 4px 0;}
  .hit{cursor:default;}
  .hit:hover .barra-h, .pilha > div:hover{filter:brightness(0.92);}

  .viz svg text{font-family:var(--font-ui); font-size:11.5px; fill:var(--ink-2);}
  .tooltip{position:fixed; pointer-events:none; background:#191919; color:#fff; box-shadow:0 4px 14px rgba(0,0,0,.25); font-size:12.5px; line-height:1.45; padding:8px 11px; border-radius:8px; z-index:70; display:none; max-width:260px; font-variant-numeric:tabular-nums;}
  .tooltip b{font-weight:700;}
  details.tabela{margin-top:12px;}
  details.tabela summary{cursor:pointer; font-size:12.5px; font-weight:600; color:var(--ink-2);}
  details.tabela table{margin-top:8px; font-size:12.5px;}
  details.tabela td, details.tabela th{padding:7px 10px;}
  @media (max-width:760px){ .linha-bar{grid-template-columns:96px 1fr;} .viz-card{padding:16px 14px;} }
</style>

<div class="page-head">
  <div>
    <div class="eyebrow">análise</div>
    <h1>Relatórios</h1>
  </div>
</div>

<div id="relatorios" class="viz"><div class="vazio">Carregando...</div></div>
<div class="tooltip" id="tip"></div>

<script>
const CORES_CAT = { material: 'var(--s1)', mao_de_obra: 'var(--s2)', servico: 'var(--s3)', documentacao: 'var(--s4)', comissao: 'var(--s5)', imposto: 'var(--s6)', outros: 'var(--s7)' };
const ORDEM_CAT = Object.keys(CORES_CAT);

/* ---------- tooltip comum ---------- */
const tip = document.getElementById('tip');
function mostrarTip(ev, html) {
  tip.innerHTML = html;
  tip.style.display = 'block';
  const w = tip.offsetWidth, h = tip.offsetHeight;
  let x = ev.clientX + 14, y = ev.clientY + 14;
  if (x + w > window.innerWidth - 8) x = ev.clientX - w - 14;
  if (y + h > window.innerHeight - 8) y = ev.clientY - h - 14;
  tip.style.left = x + 'px';
  tip.style.top = y + 'px';
}
function esconderTip() { tip.style.display = 'none'; }
function ligarTips(raiz) {
  raiz.querySelectorAll('[data-tip]').forEach(el => {
    el.addEventListener('mousemove', ev => mostrarTip(ev, el.dataset.tip));
    el.addEventListener('mouseleave', esconderTip);
  });
}

/* Rótulo na ponta da barra: reais sem centavos, para caber no celular */
function brlCurto(v) { return 'R$ ' + num(Math.round(v), 0); }

/* Valor compacto para eixos: 0 · 20 mil · 1,2 mi */
function compacto(v) {
  if (v >= 1e6) return num(v / 1e6, 1).replace(',0', '') + ' mi';
  if (v >= 1e4) return num(v / 1e3, 0) + ' mil';
  return num(v, 0);
}
/* Passo "redondo" para o eixo (1, 2, 2,5 ou 5 × 10^n) */
function passoRedondo(max, divisoes) {
  const bruto = max / divisoes;
  const pot = Math.pow(10, Math.floor(Math.log10(bruto || 1)));
  for (const m of [1, 2, 2.5, 5, 10]) if (m * pot >= bruto) return m * pot;
  return 10 * pot;
}

/* ---------- 1. orçado × realizado ---------- */
function graficoOrcamento(casas) {
  const max = Math.max(1, ...casas.map(c => Math.max(c.custo_obra, c.orcamento))) * 1.3;
  const linhas = casas.map(c => {
    const pct = c.orcamento > 0 ? c.custo_obra / c.orcamento * 100 : 0;
    const acima = c.custo_obra > c.orcamento;
    const t = `<b>${esc(c.nome)}</b><br>Gasto: ${brl(c.custo_obra)}<br>Orçamento: ${brl(c.orcamento)}<br>${num(pct, 1)}% do orçamento` +
      (acima ? `<br>⚠ ${brl(c.custo_obra - c.orcamento)} acima` : `<br>Falta: ${brl(c.orcamento - c.custo_obra)}`);
    return `<div class="linha-bar hit" data-tip="${esc(t)}">
      <div class="rot">${esc(c.nome)}<small>${acima ? '⚠ acima do orçamento' : num(pct, 0) + '% do orçamento'}</small></div>
      <div class="trilho">
        <div class="barra-h" style="width:${c.custo_obra / max * 100}%"></div>
        <div class="alvo" style="left:${c.orcamento / max * 100}%"></div>
        <span class="valor-ponta" style="position:absolute; left:calc(${Math.max(c.custo_obra, c.orcamento) / max * 100}% + 6px)">${brlCurto(c.custo_obra)}</span>
      </div>
    </div>`;
  }).join('');

  const tabela = `<table><thead><tr><th>Casa</th><th class="num">Gasto na obra</th><th class="num">Orçamento</th><th class="num">%</th><th class="num">R$/m²</th><th class="num">Resultado previsto</th></tr></thead><tbody>` +
    casas.map(c => `<tr><td>${esc(c.nome)}</td><td class="num">${brl(c.custo_obra)}</td><td class="num">${brl(c.orcamento)}</td><td class="num">${num(c.pct_orcamento || 0, 1)}%</td><td class="num">${c.custo_m2 ? brl(c.custo_m2) : '—'}</td><td class="num">${brl(c.resultado_previsto)}</td></tr>`).join('') +
    `</tbody></table>`;

  return `<div class="viz-card">
    <h2>Orçado × realizado por casa</h2>
    <div class="viz-sub">Gasto na obra (sem comissões e impostos), com a parte de cada casa nos gastos do lote.</div>
    <div class="legenda"><span><i class="sw" style="background:var(--s1)"></i>Gasto</span><span><i class="sw-alvo"></i>Orçamento</span></div>
    ${linhas}
    <details class="tabela"><summary>Ver tabela</summary>${tabela}</details>
  </div>`;
}

/* ---------- 2. composição por categoria ---------- */
function graficoCategorias(casas, categorias) {
  const comGasto = casas.filter(c => Object.values(categorias[c.id] || {}).some(v => v > 0));
  if (!comGasto.length) return '';
  const totais = comGasto.map(c => Object.values(categorias[c.id]).reduce((s, v) => s + v, 0));
  const max = Math.max(...totais) * 1.3;
  const usadas = ORDEM_CAT.filter(k => comGasto.some(c => (categorias[c.id][k] || 0) > 0));

  const linhas = comGasto.map((c, i) => {
    const total = totais[i];
    const segs = usadas.filter(k => (categorias[c.id][k] || 0) > 0).map(k => {
      const v = categorias[c.id][k];
      const t = `<b>${esc(c.nome)} · ${esc(ROTULOS.categoria[k])}</b><br>${brl(v)}<br>${num(v / total * 100, 1)}% do gasto da casa`;
      return `<div data-tip="${esc(t)}" style="background:${CORES_CAT[k]}; width:${v / max * 100}%"></div>`;
    }).join('');
    return `<div class="linha-bar">
      <div class="rot">${esc(c.nome)}</div>
      <div class="trilho"><div class="pilha" style="width:100%">${segs}</div><span class="valor-ponta" style="position:absolute; left:calc(${total / max * 100}% + 2px)">${brlCurto(total)}</span></div>
    </div>`;
  }).join('');

  const tabela = `<table><thead><tr><th>Casa</th>${usadas.map(k => `<th class="num">${esc(ROTULOS.categoria[k])}</th>`).join('')}<th class="num">Total</th></tr></thead><tbody>` +
    comGasto.map((c, i) => `<tr><td>${esc(c.nome)}</td>${usadas.map(k => `<td class="num">${brl(categorias[c.id][k] || 0)}</td>`).join('')}<td class="num">${brl(totais[i])}</td></tr>`).join('') +
    `</tbody></table>`;

  return `<div class="viz-card">
    <h2>Para onde foi o dinheiro</h2>
    <div class="viz-sub">Gasto de cada casa por categoria, incluindo comissões e impostos já lançados.</div>
    <div class="legenda">${usadas.map(k => `<span><i class="sw" style="background:${CORES_CAT[k]}"></i>${esc(ROTULOS.categoria[k])}</span>`).join('')}</div>
    ${linhas}
    <details class="tabela"><summary>Ver tabela</summary>${tabela}</details>
  </div>`;
}

/* ---------- 3. gasto acumulado ---------- */
function graficoAcumulado(semanas) {
  if (semanas.length < 2) {
    return `<div class="viz-card"><h2>Gasto acumulado</h2><div class="viz-sub">O gráfico aparece quando houver gastos em pelo menos duas semanas diferentes.</div></div>`;
  }
  const tabela = `<table><thead><tr><th>Semana de</th><th class="num">Gasto na semana</th><th class="num">Acumulado</th></tr></thead><tbody>` +
    semanas.map(s => `<tr><td>${dataBr(s.semana)}</td><td class="num">${brl(s.total)}</td><td class="num">${brl(s.acumulado)}</td></tr>`).join('') +
    `</tbody></table>`;
  return `<div class="viz-card">
    <h2>Gasto acumulado</h2>
    <div class="viz-sub">Soma de todos os lançamentos, semana a semana. Mostra o ritmo do dinheiro saindo.</div>
    <div id="acumulado-svg"></div>
    <details class="tabela"><summary>Ver tabela</summary>${tabela}</details>
  </div>`;
}

function desenharAcumulado(semanas) {
  const box = document.getElementById('acumulado-svg');
  if (!box) return;
  const W = Math.max(280, box.clientWidth), H = 240, m = { t: 16, r: 70, b: 28, l: 56 };
  const iw = W - m.l - m.r, ih = H - m.t - m.b;
  const maxV = semanas[semanas.length - 1].acumulado;
  const passo = passoRedondo(maxV, 4);
  const topo = Math.ceil(maxV / passo) * passo || 1;
  const x = i => m.l + (semanas.length === 1 ? iw / 2 : i / (semanas.length - 1) * iw);
  const y = v => m.t + ih - v / topo * ih;

  let grade = '';
  for (let v = 0; v <= topo + 0.5; v += passo) {
    grade += `<line x1="${m.l}" x2="${m.l + iw}" y1="${y(v)}" y2="${y(v)}" stroke="${v === 0 ? 'var(--axis)' : 'var(--grid)'}" stroke-width="1"/>` +
      `<text x="${m.l - 8}" y="${y(v) + 4}" text-anchor="end">${compacto(v)}</text>`;
  }
  // Rótulos do eixo x: no máximo ~6, sempre a primeira e a última semana
  const cada = Math.max(1, Math.ceil(semanas.length / 6));
  let eixoX = '';
  semanas.forEach((s, i) => {
    if ((i % cada === 0 && semanas.length - 1 - i >= Math.max(2, cada * 0.6)) || i === semanas.length - 1) {
      eixoX += `<text x="${x(i)}" y="${H - 8}" text-anchor="middle">${dataBr(s.semana).slice(0, 5)}</text>`;
    }
  });
  const pts = semanas.map((s, i) => `${x(i)},${y(s.acumulado)}`).join(' ');
  const area = `${m.l},${y(0)} ${pts} ${x(semanas.length - 1)},${y(0)}`;
  const ult = semanas[semanas.length - 1];

  box.innerHTML = `<svg viewBox="0 0 ${W} ${H}" width="${W}" height="${H}" role="img" aria-label="Gasto acumulado por semana">
    ${grade}${eixoX}
    <polygon points="${area}" fill="var(--s1)" fill-opacity="0.1"/>
    <polyline points="${pts}" fill="none" stroke="var(--s1)" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
    <circle cx="${x(semanas.length - 1)}" cy="${y(ult.acumulado)}" r="4" fill="var(--s1)" stroke="var(--surface-1)" stroke-width="2"/>
    <text x="${x(semanas.length - 1) + 8}" y="${y(ult.acumulado) + 4}" style="fill:var(--ink-1); font-weight:600">${compacto(ult.acumulado)}</text>
    <line id="mira" y1="${m.t}" y2="${m.t + ih}" stroke="var(--axis)" stroke-width="1" visibility="hidden"/>
    <circle id="mira-ponto" r="4" fill="var(--s1)" stroke="var(--surface-1)" stroke-width="2" visibility="hidden"/>
    <rect x="${m.l}" y="${m.t}" width="${iw}" height="${ih}" fill="transparent" id="mira-area"/>
  </svg>`;

  const svg = box.querySelector('svg'), mira = svg.querySelector('#mira'), ponto = svg.querySelector('#mira-ponto');
  svg.querySelector('#mira-area').addEventListener('mousemove', ev => {
    const r = svg.getBoundingClientRect();
    const rel = ((ev.clientX - r.left) * (W / r.width) - m.l) / iw;
    const i = Math.max(0, Math.min(semanas.length - 1, Math.round(rel * (semanas.length - 1))));
    const s = semanas[i];
    mira.setAttribute('x1', x(i)); mira.setAttribute('x2', x(i)); mira.setAttribute('visibility', 'visible');
    ponto.setAttribute('cx', x(i)); ponto.setAttribute('cy', y(s.acumulado)); ponto.setAttribute('visibility', 'visible');
    mostrarTip(ev, `<b>Semana de ${dataBr(s.semana)}</b><br>Na semana: ${brl(s.total)}<br>Acumulado: ${brl(s.acumulado)}`);
  });
  svg.querySelector('#mira-area').addEventListener('mouseleave', () => {
    mira.setAttribute('visibility', 'hidden'); ponto.setAttribute('visibility', 'hidden'); esconderTip();
  });
}

/* ---------- 4. fornecedores ---------- */
function graficoFornecedores(fornecedores) {
  if (!fornecedores.length) return '';
  const max = Math.max(...fornecedores.map(f => Number(f.total))) * 1.3;
  const total = fornecedores.reduce((s, f) => s + Number(f.total), 0);
  const linhas = fornecedores.map(f => {
    const t = `<b>${esc(f.nome)}</b><br>${brl(f.total)} em ${f.qtd} lançamento(s)<br>${num(f.total / total * 100, 1)}% do total destes fornecedores`;
    return `<div class="linha-bar hit" data-tip="${esc(t)}">
      <div class="rot">${esc(f.nome)}</div>
      <div class="trilho"><div class="barra-h" style="width:${f.total / max * 100}%"></div><span class="valor-ponta">${brlCurto(f.total)}</span></div>
    </div>`;
  }).join('');
  const tabela = `<table><thead><tr><th>Fornecedor</th><th class="num">Total</th><th class="num">Lançamentos</th></tr></thead><tbody>` +
    fornecedores.map(f => `<tr><td>${esc(f.nome)}</td><td class="num">${brl(f.total)}</td><td class="num">${f.qtd}</td></tr>`).join('') + `</tbody></table>`;
  return `<div class="viz-card">
    <h2>Onde mais compramos</h2>
    <div class="viz-sub">Os 10 fornecedores e prestadores que mais receberam, todas as casas somadas.</div>
    ${linhas}
    <details class="tabela"><summary>Ver tabela</summary>${tabela}</details>
  </div>`;
}

/* ---------- montagem ---------- */
let dados = null;
function render() {
  const casas = dados.casas;
  const temGasto = casas.some(c => c.custo_obra > 0) || dados.semanas.length;
  const raiz = document.getElementById('relatorios');
  if (!temGasto) {
    raiz.innerHTML = '<div class="viz-card vazio">Ainda não há gastos lançados. Os relatórios aparecem aqui conforme os lançamentos forem feitos.</div>';
    return;
  }
  raiz.innerHTML = graficoOrcamento(casas.filter(c => c.status !== 'planejada' || c.custo_obra > 0))
    + graficoCategorias(casas, dados.categorias)
    + graficoAcumulado(dados.semanas)
    + graficoFornecedores(dados.fornecedores);
  ligarTips(raiz);
  if (dados.semanas.length >= 2) desenharAcumulado(dados.semanas);
}

let redim;
window.addEventListener('resize', () => {
  clearTimeout(redim);
  redim = setTimeout(() => { if (dados && dados.semanas.length >= 2) desenharAcumulado(dados.semanas); }, 150);
});

getJson('relatorios-dados.php').then(d => { dados = d; render(); }).catch(e => {
  document.getElementById('relatorios').innerHTML = `<div class="erro">${esc(e.message)}</div>`;
});
</script>
<?php rodape(); ?>
