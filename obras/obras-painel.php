<?php
require_once __DIR__ . '/auth.php';
require_login();
require_once __DIR__ . '/layout.php';
topo('Painel', 'painel');
?>
<div class="page-head">
  <div>
    <div class="eyebrow">visão geral</div>
    <h1>Painel das obras</h1>
  </div>
  <a class="btn" href="obras-lancamentos.php?novo=1">+ Lançar gasto</a>
</div>

<div id="painel"><div class="vazio">Carregando...</div></div>

<script>
const ORDEM_ETAPAS = Object.keys(ROTULOS.etapa);

function pillStatus(s) {
  const cor = { em_obra: 'ambar', pronta: 'verde', vendida: 'verde', recebida: 'verde' }[s] || '';
  return `<span class="pill ${cor}">${esc(ROTULOS.statusCasa[s] || s)}</span>`;
}

function render(d) {
  const casas = d.casas;
  const ativas = casas.filter(c => c.status !== 'planejada');
  const gastoTotal = d.gasto_total;
  const aPagar = d.a_pagar.reduce((s, l) => s + Number(l.valor_total), 0);
  const resultadoAtivas = ativas.reduce((s, c) => s + c.resultado_previsto, 0);
  const terrenoPendente = casas
    .filter(c => (c.status === 'recebida' || c.venda_estagio === 'recebido') && !c.terreno_repassado_em)
    .reduce((s, c) => s + c.terreno_a_repassar, 0);
  const terrenoAbatido = casas.reduce((s, c) => s + c.terreno_abatido, 0);

  // Acerto 50/50: cada sócio deveria ter colocado metade do que os dois colocaram
  const fe = d.aportes.felipe || 0, pa = d.aportes.valencacosta || 0;
  const metade = (fe + pa) / 2;
  let acerto = 'Os dois colocaram o mesmo valor.';
  if (Math.abs(fe - metade) >= 0.01) {
    acerto = fe > metade
      ? `A VCosta deve ${brl(fe - metade)} ao Felipe para igualar.`
      : `Felipe deve ${brl(pa - metade)} à VCosta para igualar.`;
  }

  // Abate do terreno: fora do acerto, quem pagou recebe de volta no repasse do lote
  const rt = d.reembolso_terreno || {};
  const reembolso = [['felipe', 'Felipe'], ['valencacosta', 'a VCosta']]
    .filter(([k]) => rt[k] > 0)
    .map(([k, nome]) => `${nome} recebe ${brl(rt[k])}`);
  const textoReembolso = reembolso.length
    ? ` Abatido do terreno (fora do acerto): ${reembolso.join(' e ')} de volta no repasse do lote à família.`
    : '';

  let html = `
    <div class="cards">
      <div class="card"><div class="rot">Gasto até agora</div><div class="val">${brl(gastoTotal)}</div><div class="sub">todas as casas, pago + a pagar${terrenoAbatido > 0 ? '; fora ' + brl(terrenoAbatido) + ' abatidos do terreno' : ''}</div></div>
      <div class="card"><div class="rot">A pagar</div><div class="val ${aPagar > 0 ? 'neg' : ''}">${brl(aPagar)}</div><div class="sub">${d.a_pagar.length} lançamento(s)</div></div>
      <div class="card"><div class="rot">Resultado previsto (casas iniciadas)</div><div class="val ${resultadoAtivas < 0 ? 'neg' : ''}">${brl(resultadoAtivas)}</div><div class="sub">${brl(resultadoAtivas / 2)} para cada sócio</div></div>
      <div class="card"><div class="rot">Aportes dos sócios</div><div class="val" style="font-size:16px">Felipe ${brl(fe)}<br>VCosta ${brl(pa)}</div><div class="sub">${esc(acerto)}${esc(textoReembolso)}${d.aportes.sem_info ? ' Sem "quem pagou": ' + brl(d.aportes.sem_info) + '.' : ''}</div></div>
    </div>`;

  if (terrenoPendente > 0) {
    html += `<div class="aviso" style="margin-top:16px">Terreno a repassar à família (casas já recebidas): <strong>${brl(terrenoPendente)}</strong>, já descontado o que foi abatido (IPTU etc.). O valor abatido vai para quem o pagou. Registre a data do repasse na tela Casas.</div>`;
  }

  html += `<h2>Casas</h2><div class="panel"><table>
    <thead><tr><th>Casa</th><th>Situação</th><th class="num">Gasto na obra</th><th class="esconde-cel">Orçamento</th><th class="num esconde-cel">R$/m²</th><th class="num">Venda</th><th class="num">Resultado previsto</th></tr></thead><tbody>`;
  for (const c of casas) {
    const pct = c.pct_orcamento || 0;
    html += `<tr class="clicavel" onclick="location.href='obras-lancamentos.php?casa_id=${c.id}'">
      <td class="forte">${esc(c.nome)}<div class="sub-linha">${esc(c.lote_nome)}${c.comprador ? ' · ' + esc(c.comprador) : ''}</div></td>
      <td>${pillStatus(c.status)}${c.venda_estagio ? `<div class="sub-linha">${esc(ROTULOS.estagio[c.venda_estagio])}</div>` : ''}</td>
      <td class="num">${brl(c.custo_obra)}${c.a_pagar > 0 ? `<div class="sub-linha neg">${brl(c.a_pagar)} a pagar</div>` : ''}</td>
      <td class="esconde-cel"><div class="sub-linha">${num(pct, 1)}% de ${brl(c.orcamento)}</div><div class="barra"><div class="${pct > 100 ? 'estouro' : ''}" style="width:${Math.min(pct, 100)}%"></div></div></td>
      <td class="num esconde-cel">${c.custo_m2 ? brl(c.custo_m2) : '—'}</td>
      <td class="num">${brl(c.valor_venda)}</td>
      <td class="num ${c.resultado_previsto < 0 ? 'neg' : 'pos'}">${brl(c.resultado_previsto)}<div class="sub-linha">${brl(c.resultado_por_socio)} cada</div></td>
    </tr>`;
  }
  html += `</tbody></table></div>
    <p class="sub-linha" style="margin:-14px 0 24px">Resultado previsto = venda − terreno − obra (o maior entre o gasto e o orçamento, até a casa ficar pronta) − Paulinho Rocha − Fabrício − imposto. Gastos do lote entram divididos entre as casas dele.</p>`;

  // Gasto por etapa
  const etapas = Object.fromEntries(d.por_etapa.map(e => [e.etapa, Number(e.total)]));
  const totalEtapas = Object.values(etapas).reduce((s, v) => s + v, 0);
  html += `<h2>Gasto por etapa</h2><div class="panel"><table><thead><tr><th>Etapa</th><th class="num">Total</th><th class="num">%</th></tr></thead><tbody>`;
  for (const k of ORDEM_ETAPAS) {
    if (!etapas[k]) continue;
    html += `<tr><td>${esc(ROTULOS.etapa[k])}</td><td class="num">${brl(etapas[k])}</td><td class="num">${num(etapas[k] / totalEtapas * 100, 1)}%</td></tr>`;
  }
  if (!totalEtapas) html += `<tr><td colspan="3" class="vazio">Nenhum gasto lançado ainda.</td></tr>`;
  html += `</tbody></table></div>`;

  // A pagar
  html += `<h2>Contas a pagar</h2><div class="panel"><table><thead><tr><th>Data</th><th>Descrição</th><th class="esconde-cel">Casa</th><th class="num">Valor</th></tr></thead><tbody>`;
  for (const l of d.a_pagar) {
    html += `<tr class="clicavel" onclick="location.href='obras-lancamentos.php?status=a_pagar'"><td>${dataBr(l.data)}</td><td>${esc(l.descricao)}<div class="sub-linha">${esc(l.fornecedor || '')}</div></td><td class="esconde-cel">${esc(l.destino)}</td><td class="num">${brl(l.valor_total)}</td></tr>`;
  }
  if (!d.a_pagar.length) html += `<tr><td colspan="4" class="vazio">Nada a pagar.</td></tr>`;
  html += `</tbody></table></div>`;

  document.getElementById('painel').innerHTML = html;
}

getJson('painel-dados.php').then(render).catch(e => {
  document.getElementById('painel').innerHTML = `<div class="erro">${esc(e.message)}</div>`;
});
</script>
<?php rodape(); ?>
