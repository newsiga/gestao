<?php
require_once __DIR__ . '/auth.php';
require_login();
require_once __DIR__ . '/layout.php';
topo('Cotação', 'cotacoes');
?>
<style>
  .voltar{font-size:12.5px; color:var(--muted); text-decoration:none; font-weight:600;}
  .lojas-grid{display:grid; grid-template-columns:repeat(auto-fill, minmax(230px, 1fr)); gap:12px; margin-bottom:24px;}
  .loja-card{background:var(--white); border:1px solid var(--border); border-radius:12px; padding:16px; cursor:pointer;}
  .loja-card:hover{border-color:var(--forest);}
  .loja-card .nome{font-family:var(--font-display); font-weight:800; font-size:15.5px;}
  .loja-card .total{font-family:var(--font-display); font-weight:800; font-size:20px; margin:6px 0 2px; font-variant-numeric:tabular-nums;}
  .loja-card.nova{display:flex; align-items:center; justify-content:center; color:var(--muted); font-weight:700; border-style:dashed; min-height:110px;}
  .comp td, .comp th{white-space:nowrap;}
  .comp td:first-child, .comp th:first-child{position:sticky; left:0; background:var(--white); z-index:1; white-space:normal; min-width:150px;}
  .comp tfoot td:first-child{background:#faf9f6;}
  .comp td.preco{text-align:right; font-variant-numeric:tabular-nums;}
  .comp td.preco.clicavel{cursor:pointer;}
  .comp td.preco.clicavel:hover{background:#f3f2ec;}
  .comp td.menor .v{color:var(--green); font-weight:700;}
  .comp td.escolhido{background:var(--green-soft) !important; box-shadow:inset 0 0 0 2px var(--green);}
  .comp td.escolhido .v::before{content:'✓ '; color:var(--green);}
  .precos-lista{display:flex; flex-direction:column; gap:8px; margin-bottom:14px;}
  .preco-linha{display:grid; grid-template-columns:1fr 140px; gap:10px; align-items:center; background:var(--white); border:1px solid var(--border); border-radius:8px; padding:8px 10px;}
  .preco-linha .desc{font-size:13.5px; font-weight:600; line-height:1.3;}
  .preco-linha input{width:100%; height:42px; border-radius:8px; border:1px solid var(--border); padding:0 10px; font-size:15px; text-align:right; font-family:var(--font-ui);}
  .preco-linha input:focus{outline:none; border-color:var(--forest);}
  .acoes-escolha{display:flex; flex-wrap:wrap; gap:8px; margin:-8px 0 16px;}
  .previa{max-height:220px; overflow-y:auto; margin-bottom:14px;}
  .barra-fechar{display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; background:var(--white); border:1px solid var(--border); border-radius:12px; padding:14px 18px; margin-bottom:32px;}
  .barra-fechar .val{font-family:var(--font-display); font-weight:800; font-size:20px; font-variant-numeric:tabular-nums;}
  @media (max-width:760px){ .preco-linha{grid-template-columns:1fr 120px;} }
</style>

<div id="conteudo"><div class="vazio">Carregando...</div></div>

<!-- cabeçalho -->
<div class="modal-fundo" id="modal-cab">
  <div class="modal">
    <h3>Editar cotação</h3>
    <form id="form-cab" onsubmit="salvarCabecalho(event)">
      <div class="field"><label>Nome</label><input type="text" name="nome" required></div>
      <div class="linha">
        <div class="field"><label>Lote</label><select name="lote_id" id="cab-lote" required></select></div>
        <div class="field"><label>Casa</label><select name="casa_id" id="cab-casa"></select></div>
      </div>
      <div class="field"><label>Etapa</label><select name="etapa" id="cab-etapa"></select></div>
      <div class="field"><label>Observação</label><textarea name="observacao"></textarea></div>
      <div class="modal-acoes">
        <button type="button" class="btn perigo esq" onclick="excluirCotacao()">Excluir cotação</button>
        <button type="button" class="btn sec" onclick="fecharModal('modal-cab')">Cancelar</button>
        <button type="submit" class="btn">Salvar</button>
      </div>
    </form>
  </div>
</div>

<!-- item -->
<div class="modal-fundo" id="modal-item">
  <div class="modal">
    <h3 id="item-titulo">Item</h3>
    <form id="form-item" onsubmit="salvarItem(event)">
      <input type="hidden" name="id">
      <div class="field"><label>Item</label><input type="text" name="descricao" required placeholder="Ex.: Cimento CP-II 50 kg"></div>
      <div class="linha">
        <div class="field"><label>Quantidade</label><input type="text" name="quantidade" inputmode="decimal" required></div>
        <div class="field"><label>Unidade</label><input type="text" name="unidade" list="unidades" placeholder="sc, m³, barra..."></div>
      </div>
      <div class="modal-acoes">
        <button type="button" class="btn perigo esq" id="item-excluir" onclick="excluirItem()">Excluir</button>
        <button type="button" class="btn sec" onclick="fecharModal('modal-item')">Cancelar</button>
        <button type="submit" class="btn">Salvar</button>
      </div>
    </form>
  </div>
</div>
<datalist id="unidades"><option value="un"><option value="sc"><option value="kg"><option value="m"><option value="m²"><option value="m³"><option value="barra"><option value="milheiro"><option value="lata"><option value="rolo"><option value="cx"><option value="pç"></datalist>

<!-- colar lista -->
<div class="modal-fundo" id="modal-colar">
  <div class="modal">
    <h3>Colar lista de itens</h3>
    <div class="field">
      <label>Um item por linha</label>
      <textarea id="colar-texto" style="height:150px" placeholder="40 sc cimento CP-II&#10;3 m³ areia lavada&#10;Ferro 3/8 - 30 barras&#10;Brita 1"></textarea>
      <div class="ajuda">Quantidade e unidade no começo ("40 sc cimento") ou no fim ("Ferro 3/8 - 30 barras"). Sem quantidade, fica 1. Dá para corrigir depois.</div>
    </div>
    <div id="colar-previa" class="previa"></div>
    <div class="modal-acoes">
      <button type="button" class="btn sec" onclick="fecharModal('modal-colar')">Cancelar</button>
      <button type="button" class="btn" id="colar-ok" onclick="importarItens()">Incluir itens</button>
    </div>
  </div>
</div>

<!-- loja -->
<div class="modal-fundo" id="modal-loja">
  <div class="modal">
    <h3 id="loja-titulo">Preços da loja</h3>
    <form id="form-loja" onsubmit="salvarLoja(event)">
      <input type="hidden" name="id">
      <div class="field"><label>Loja <a href="#" onclick="novoFornecedorRapido(event)" style="font-weight:400">+ nova</a></label><select name="fornecedor_id" id="loja-forn" required></select></div>
      <div class="linha3">
        <div class="field"><label>Frete</label><input type="text" name="frete" class="moeda" placeholder="0,00"></div>
        <div class="field"><label>Prazo de entrega</label><input type="text" name="prazo" placeholder="Ex.: 2 dias"></div>
        <div class="field"><label>Pagamento</label><select name="forma_pagamento" id="loja-forma"></select></div>
      </div>
      <label style="display:block; font-size:12.5px; font-weight:600; margin-bottom:6px">Preço unitário de cada item <span class="sub-linha">(vazio = a loja não tem)</span></label>
      <div id="loja-precos" class="precos-lista"></div>
      <div class="field">
        <label>Foto ou PDF do orçamento</label>
        <div id="loja-anexos" class="anexos-lista"></div>
        <label class="btn sec peq" style="margin-top:6px; display:inline-block; font-size:12.5px; font-weight:700; margin-bottom:0">+ Anexar orçamento
          <input type="file" id="loja-anexo-input" accept="image/*,application/pdf" multiple hidden>
        </label>
      </div>
      <div class="field"><label>Observação</label><textarea name="observacao" placeholder="Ex.: preço válido até sexta; entrega só de manhã"></textarea></div>
      <div class="modal-acoes">
        <button type="button" class="btn perigo esq" id="loja-excluir" onclick="excluirLoja()">Tirar loja</button>
        <button type="button" class="btn sec" onclick="fecharModal('modal-loja')">Cancelar</button>
        <button type="submit" class="btn">Salvar</button>
      </div>
    </form>
  </div>
</div>

<!-- fechar -->
<div class="modal-fundo" id="modal-fechar">
  <div class="modal">
    <h3>Fechar cotação</h3>
    <div id="fechar-resumo"></div>
    <div class="field"><label>Data da compra</label><input type="date" id="fechar-data"></div>
    <div class="modal-acoes">
      <button type="button" class="btn sec" onclick="fecharModal('modal-fechar')">Cancelar</button>
      <button type="button" class="btn" onclick="confirmarFechamento()">Fechar e lançar</button>
    </div>
  </div>
</div>

<script>
const FORMAS = { PIX: 'PIX', Boleto: 'Boleto', Dinheiro: 'Dinheiro', Cartao: 'Cartão', Transferencia: 'Transferência' };
const ID = new URLSearchParams(location.search).get('id');
let d = null, lotes = [], casas = [], fornecedores = [];
let preco = {}; // preco[itemId][lojaId] = unitário

const qtdTxt = q => Number(q) % 1 ? num(q, 2) : num(q, 0);
const itemTxt = i => `${qtdTxt(i.quantidade)}${i.unidade ? ' ' + i.unidade : ''}`;
const sub = (i, lojaId) => Math.round(Number(i.quantidade) * preco[i.id][lojaId] * 100) / 100;
const temPreco = (i, lojaId) => preco[i.id] && preco[i.id][lojaId] !== undefined;
const aberta = () => d.cotacao.status === 'aberta';

/* ---------- contas ---------- */
function contas() {
  const itens = d.itens, lojas = d.lojas;
  const porLoja = lojas.map(l => {
    const cobertos = itens.filter(i => temPreco(i, l.id));
    const itensTotal = cobertos.reduce((s, i) => s + sub(i, l.id), 0);
    return { loja: l, cobertos: cobertos.length, itensTotal, total: itensTotal + Number(l.frete) };
  });
  const completas = porLoja.filter(p => itens.length && p.cobertos === itens.length).sort((a, b) => a.total - b.total);

  // Melhor preço de cada item (o frete entra uma vez por loja usada)
  const melhor = {};
  for (const i of itens) {
    let m = null;
    for (const l of lojas) if (temPreco(i, l.id) && (m === null || sub(i, l.id) < sub(i, m))) m = l.id;
    melhor[i.id] = m;
  }
  const lojasMelhor = new Set(Object.values(melhor).filter(Boolean));
  const totalMelhor = itens.reduce((s, i) => s + (melhor[i.id] ? sub(i, melhor[i.id]) : 0), 0)
    + lojas.filter(l => lojasMelhor.has(l.id)).reduce((s, l) => s + Number(l.frete), 0);
  const semPreco = itens.filter(i => !melhor[i.id]).length;

  // O que está escolhido
  const escolhidos = itens.filter(i => i.loja_vencedora_id && temPreco(i, i.loja_vencedora_id));
  const lojasEsc = new Set(escolhidos.map(i => Number(i.loja_vencedora_id)));
  const totalEscolhido = escolhidos.reduce((s, i) => s + sub(i, i.loja_vencedora_id), 0)
    + lojas.filter(l => lojasEsc.has(Number(l.id))).reduce((s, l) => s + Number(l.frete), 0);

  return { porLoja, completas, melhor, lojasMelhor, totalMelhor, semPreco, escolhidos, lojasEsc, totalEscolhido };
}

/* ---------- tela ---------- */
function render() {
  const c = d.cotacao, k = contas();
  const onde = c.casa_nome || `${c.lote_nome} (lote inteiro)`;
  let html = `
    <div class="page-head">
      <div>
        <a class="voltar" href="obras-cotacoes.php">← Cotações</a>
        <h1 style="margin-top:6px">${esc(c.nome)}</h1>
        <div class="sub-linha" style="margin-top:4px">${esc(onde)} · ${esc(ROTULOS.etapa[c.etapa])} · ${aberta() ? '<span class="pill ambar">Aberta</span>' : '<span class="pill verde">Fechada em ' + dataBr(c.fechada_em) + '</span>'}</div>
        ${c.observacao ? `<div class="sub-linha" style="margin-top:4px">${esc(c.observacao)}</div>` : ''}
      </div>
      <div style="display:flex; gap:8px">
        ${aberta() ? `<button class="btn sec" onclick="abrirCabecalho()">Editar</button>` : `<button class="btn sec" onclick="reabrir()">Reabrir</button>`}
      </div>
    </div>`;

  if (!aberta()) {
    html += `<div class="aviso">Cotação fechada. Lançamentos gerados (a pagar, categoria Material):<br>${
      d.lancamentos.map(l => `${esc(l.fornecedor || '')}: <strong>${brl(l.valor_total)}</strong> (${l.status === 'pago' ? 'pago' : 'a pagar'})`).join('<br>') || 'nenhum (foram excluídos)'
    }<br><a href="obras-lancamentos.php?status=a_pagar" style="color:inherit">Ver em Lançamentos</a>. Para mudar algo, use Reabrir: os lançamentos ainda não pagos são apagados e a cotação volta a ficar aberta.</div>`;
  }

  // 1. Itens
  html += `<h2 style="display:flex; align-items:center; gap:10px; flex-wrap:wrap">1. Itens <span class="sub-linha">${d.itens.length}</span>
      ${aberta() ? `<button class="btn sec peq" onclick="abrirItem({})">+ Item</button><button class="btn sec peq" onclick="abrirColar()">Colar lista</button>` : ''}</h2>
    <div class="panel"><table><tbody>${
      d.itens.map(i => `<tr ${aberta() ? `class="clicavel" onclick="abrirItem(d.itens.find(x => x.id == ${i.id}))"` : ''}>
        <td>${esc(i.descricao)}</td><td class="num">${esc(itemTxt(i))}</td></tr>`).join('')
      || `<tr><td class="vazio">Nenhum item. Use "Colar lista" para trazer a lista do WhatsApp de uma vez.</td></tr>`
    }</tbody></table></div>`;

  // 2. Lojas
  html += `<h2>2. Lojas <span class="sub-linha">${d.lojas.length}</span></h2><div class="lojas-grid">`;
  for (const p of k.porLoja) {
    const l = p.loja, anexos = d.anexos.filter(a => a.loja_id == l.id).length;
    html += `<div class="loja-card" onclick="abrirLoja(d.lojas.find(x => x.id == ${l.id}))">
      <div class="nome">${esc(l.fornecedor_nome)}</div>
      <div class="total">${brl(p.total)}</div>
      <div class="sub-linha">${p.cobertos} de ${d.itens.length} itens${Number(l.frete) > 0 ? ' · frete ' + brl(l.frete) : ' · sem frete'}</div>
      <div class="sub-linha">${[l.prazo, FORMAS[l.forma_pagamento] || l.forma_pagamento].filter(Boolean).map(esc).join(' · ')}${anexos ? ' · 📎 ' + anexos : ''}</div>
    </div>`;
  }
  if (aberta()) html += `<div class="loja-card nova" onclick="abrirLoja({})">${d.itens.length ? '+ Loja' : 'Inclua os itens antes'}</div>`;
  html += `</div>`;

  // 3. Comparativo
  if (d.itens.length && d.lojas.length) {
    html += `<h2>3. Comparativo</h2><div class="cards" style="margin-bottom:16px">`;
    const m = k.completas[0];
    html += `<div class="card"><div class="rot">Tudo numa loja só</div>${m
      ? `<div class="val">${brl(m.total)}</div><div class="sub">${esc(m.loja.fornecedor_nome)}, com frete</div>`
      : `<div class="val" style="font-size:16px">—</div><div class="sub">Nenhuma loja cotou todos os itens.</div>`}</div>`;
    const economia = m ? m.total - k.totalMelhor : 0;
    html += `<div class="card"><div class="rot">Melhor preço de cada item</div><div class="val">${brl(k.totalMelhor)}</div>
      <div class="sub">em ${k.lojasMelhor.size} loja(s), com frete${economia > 0.009 ? '; economiza ' + brl(economia) : ''}${k.semPreco ? '; ' + k.semPreco + ' item(ns) sem preço' : ''}</div></div>`;
    html += `</div>`;

    if (aberta()) {
      html += `<div class="acoes-escolha"><button class="btn sec peq" onclick="escolherMelhores()">Escolher o melhor preço de cada item</button>${
        k.completas.map(p => `<button class="btn sec peq" onclick="escolherLoja(${p.loja.id})">Tudo na ${esc(p.loja.fornecedor_nome)}</button>`).join('')
      }</div><p class="sub-linha" style="margin:-8px 0 10px">Toque num preço para comprar aquele item naquela loja. Verde = menor preço; ✓ = escolhido.</p>`;
    }

    html += `<div class="panel"><table class="comp"><thead><tr><th>Item</th>${d.lojas.map(l => `<th class="num">${esc(l.fornecedor_nome)}</th>`).join('')}</tr></thead><tbody>`;
    for (const i of d.itens) {
      html += `<tr><td>${esc(i.descricao)}<div class="sub-linha">${esc(itemTxt(i))}</div></td>`;
      for (const l of d.lojas) {
        if (!temPreco(i, l.id)) { html += `<td class="preco sub-linha">—</td>`; continue; }
        const cls = ['preco'];
        if (k.melhor[i.id] == l.id) cls.push('menor');
        if (i.loja_vencedora_id == l.id) cls.push('escolhido');
        if (aberta()) cls.push('clicavel');
        html += `<td class="${cls.join(' ')}" ${aberta() ? `onclick="escolherCelula(${i.id}, ${l.id})"` : ''}><span class="v">${brl(sub(i, l.id))}</span><div class="sub-linha">${brl(preco[i.id][l.id])} / ${esc(i.unidade || 'un')}</div></td>`;
      }
      html += `</tr>`;
    }
    html += `</tbody><tfoot>
      <tr><td>Itens</td>${k.porLoja.map(p => `<td class="num">${brl(p.itensTotal)}</td>`).join('')}</tr>
      <tr><td>Frete</td>${k.porLoja.map(p => `<td class="num">${brl(p.loja.frete)}</td>`).join('')}</tr>
      <tr><td>Total</td>${k.porLoja.map(p => `<td class="num">${brl(p.total)}${p.cobertos < d.itens.length ? `<div class="sub-linha">faltam ${d.itens.length - p.cobertos}</div>` : ''}</td>`).join('')}</tr>
    </tfoot></table></div>`;

    if (aberta()) {
      const falta = d.itens.length - k.escolhidos.length;
      html += `<div class="barra-fechar">
        <div><div class="sub-linha">Escolhido: ${k.escolhidos.length} de ${d.itens.length} itens em ${k.lojasEsc.size} loja(s), com frete</div><div class="val">${brl(k.totalEscolhido)}</div>
          ${falta && k.escolhidos.length ? `<div class="sub-linha">${falta} item(ns) sem loja escolhida ficam de fora da compra.</div>` : ''}</div>
        <button class="btn" ${k.escolhidos.length ? '' : 'disabled'} onclick="abrirFechar()">Fechar cotação</button>
      </div>`;
    }
  }

  document.getElementById('conteudo').innerHTML = html;
}

async function carregar() {
  try {
    d = await getJson('cotacao-dados.php?id=' + encodeURIComponent(ID));
    preco = {};
    for (const p of d.precos) (preco[p.item_id] = preco[p.item_id] || {})[p.loja_id] = Number(p.preco_unitario);
    render();
  } catch (e) { document.getElementById('conteudo').innerHTML = `<div class="erro" style="margin-top:24px">${esc(e.message)}</div>`; }
}

/* ---------- cabeçalho ---------- */
const fCab = document.getElementById('form-cab');
function casasDoLote(loteId, sel) {
  document.getElementById('cab-casa').innerHTML = opcoes(Object.fromEntries(casas.filter(c => c.lote_id == loteId).map(c => [c.id, c.nome])), sel, 'Lote inteiro');
}
function abrirCabecalho() {
  const c = d.cotacao;
  fCab.nome.value = c.nome;
  document.getElementById('cab-lote').innerHTML = opcoes(Object.fromEntries(lotes.map(l => [l.id, l.nome])), c.lote_id);
  casasDoLote(c.lote_id, c.casa_id);
  document.getElementById('cab-etapa').innerHTML = opcoes(ROTULOS.etapa, c.etapa);
  fCab.observacao.value = c.observacao || '';
  abrirModal('modal-cab');
}
document.getElementById('cab-lote').addEventListener('change', e => casasDoLote(e.target.value, ''));
async function salvarCabecalho(ev) {
  ev.preventDefault();
  try { await postar('salvar-cotacao.php', { id: ID, ...lerForm(fCab) }); fecharModal('modal-cab'); toast('Cotação salva.'); carregar(); }
  catch (e) { erroNoModal('modal-cab', e.message); }
}
async function excluirCotacao() {
  const msg = d.cotacao.status === 'fechada'
    ? 'Excluir esta cotação? Os lançamentos que ela gerou continuam em Lançamentos.'
    : 'Excluir esta cotação, com itens, lojas, preços e fotos dos orçamentos?';
  if (!confirm(msg)) return;
  try { await postar('excluir-cotacao.php', { id: ID }); location.href = 'obras-cotacoes.php'; }
  catch (e) { erroNoModal('modal-cab', e.message); }
}

/* ---------- itens ---------- */
const fItem = document.getElementById('form-item');
function abrirItem(i) {
  fItem.reset();
  fItem.elements['id'].value = i.id || '';
  fItem.descricao.value = i.descricao || '';
  fItem.quantidade.value = i.quantidade ? qtdTxt(i.quantidade) : '';
  fItem.unidade.value = i.unidade || '';
  document.getElementById('item-titulo').textContent = i.id ? 'Editar item' : 'Novo item';
  document.getElementById('item-excluir').style.display = i.id ? '' : 'none';
  abrirModal('modal-item');
  setTimeout(() => fItem.descricao.focus(), 50);
}
async function salvarItem(ev) {
  ev.preventDefault();
  const dados = lerForm(fItem);
  dados.quantidade = numeroBr(dados.quantidade);
  try {
    await postar('salvar-item-cotacao.php', { cotacao_id: ID, ...dados });
    const novo = !dados.id;
    fecharModal('modal-item'); await carregar();
    if (novo) abrirItem({}); // segue incluindo
  } catch (e) { erroNoModal('modal-item', e.message); }
}
async function excluirItem() {
  if (!confirm('Excluir este item? Os preços dele nas lojas saem junto.')) return;
  try { await postar('excluir-item-cotacao.php', { id: fItem.elements['id'].value }); fecharModal('modal-item'); carregar(); }
  catch (e) { erroNoModal('modal-item', e.message); }
}

/* "1.000" = mil, "1,5" = um e meio, "2.5" = dois e meio */
function numeroBr(t) {
  t = String(t || '').trim();
  if (!t) return '';
  if (t.includes(',')) return t.replace(/\./g, '').replace(',', '.');
  if (/^\d{1,3}(\.\d{3})+$/.test(t)) return t.replace(/\./g, '');
  return t;
}

/* ---------- colar lista ---------- */
const UNIDADES = ['un','und','unid','unidade','unidades','sc','saco','sacos','kg','m','mt','mts','metro','metros','m2','m²','m3','m³','l','lt','lts','litro','litros','br','barra','barras','vara','varas','pc','pç','pç.','pçs','peça','peças','cx','caixa','caixas','rolo','rolos','milheiro','milheiros','mil','tb','tubo','tubos','lata','latas','gl','galão','galões','balde','baldes','t','ton','par','pares','jg','jogo','jogos','carrada','carradas','viagem','viagens','saco(s)'];
const QTD = '(\\d+(?:[.,]\\d+)*)';
function ehUnidade(t) { return t && UNIDADES.includes(t.toLowerCase().replace(/\.$/, '')); }

function interpretarLinha(linha) {
  const t = linha.replace(/^[\s\-•*–·]+/, '').replace(/\s+/g, ' ').trim();
  if (!t) return null;
  // "40 sc cimento", "40x cimento", "40 cimento"
  let m = t.match(new RegExp('^' + QTD + '\\s*(?:x\\s+)?(\\S+)\\s+(.+)$', 'i'));
  if (m && ehUnidade(m[2])) return { quantidade: numeroBr(m[1]), unidade: m[2].toLowerCase().replace(/\.$/, ''), descricao: m[3] };
  m = t.match(new RegExp('^' + QTD + '\\s*(?:x\\s+|\\s+)(.+)$', 'i'));
  if (m) return { quantidade: numeroBr(m[1]), unidade: '', descricao: m[2] };
  // "Ferro 3/8 - 30 barras", "Areia: 3 m³"
  m = t.match(new RegExp('^(.+?)\\s*[-–:=]\\s*' + QTD + '\\s*(\\S+)?$', 'i'));
  if (m && (!m[3] || ehUnidade(m[3]))) return { quantidade: numeroBr(m[2]), unidade: m[3] ? m[3].toLowerCase() : '', descricao: m[1] };
  return { quantidade: '1', unidade: '', descricao: t };
}
function itensColados() {
  return document.getElementById('colar-texto').value.split(/\r?\n/).map(interpretarLinha).filter(Boolean);
}
function previaColar() {
  const itens = itensColados();
  document.getElementById('colar-previa').innerHTML = itens.length
    ? `<div class="panel" style="margin:0"><table><tbody>${itens.map(i => `<tr><td>${esc(i.descricao)}</td><td class="num">${esc(qtdTxt(Number(i.quantidade) || 1))}${i.unidade ? ' ' + esc(i.unidade) : ''}</td></tr>`).join('')}</tbody></table></div>`
    : '';
  const b = document.getElementById('colar-ok');
  b.textContent = itens.length ? `Incluir ${itens.length} ${itens.length === 1 ? 'item' : 'itens'}` : 'Incluir itens';
  b.disabled = !itens.length;
}
function abrirColar() {
  document.getElementById('colar-texto').value = '';
  previaColar();
  abrirModal('modal-colar');
}
document.getElementById('colar-texto').addEventListener('input', previaColar);
async function importarItens() {
  try {
    const r = await postar('importar-itens-cotacao.php', { cotacao_id: ID, itens: JSON.stringify(itensColados()) });
    fecharModal('modal-colar'); toast(r.incluidos + ' item(ns) incluído(s).'); carregar();
  } catch (e) { erroNoModal('modal-colar', e.message); }
}

/* ---------- lojas ---------- */
const fLoja = document.getElementById('form-loja');
let lojaAtual = null, anexosPendentes = [];

function preencherFornecedores(sel) {
  const usados = new Set(d.lojas.filter(l => !lojaAtual || l.id != lojaAtual.id).map(l => String(l.fornecedor_id)));
  const lista = fornecedores.filter(f => !usados.has(String(f.id)) && (f.status === 'ativo' || f.id == sel));
  document.getElementById('loja-forn').innerHTML = opcoes(Object.fromEntries(lista.map(f => [f.id, f.nome])), sel, '— escolha a loja —');
}

function abrirLoja(l) {
  if (!l.id && !aberta()) return;
  if (!l.id && !d.itens.length) { toast('Inclua os itens antes das lojas.'); return; }
  lojaAtual = l.id ? l : null;
  anexosPendentes = [];
  fLoja.reset();
  fLoja.elements['id'].value = l.id || '';
  preencherFornecedores(l.fornecedor_id || '');
  fLoja.frete.value = decimalParaMoeda(l.frete && Number(l.frete) ? l.frete : '');
  fLoja.prazo.value = l.prazo || '';
  document.getElementById('loja-forma').innerHTML = opcoes(FORMAS, l.forma_pagamento || '', '—');
  fLoja.observacao.value = l.observacao || '';
  document.getElementById('loja-precos').innerHTML = d.itens.map(i => `
    <div class="preco-linha">
      <div><div class="desc">${esc(i.descricao)}</div><div class="sub-linha">${esc(itemTxt(i))} · <span id="sub-${i.id}"></span></div></div>
      <input type="text" class="moeda preco-item" data-item="${i.id}" placeholder="—" value="${l.id && temPreco(i, l.id) ? num(preco[i.id][l.id]) : ''}">
    </div>`).join('');
  fLoja.querySelectorAll('.preco-item').forEach(aplicarMascaraMoeda);
  fLoja.querySelectorAll('.preco-item').forEach(inp => { inp.addEventListener('input', () => subtotalLinha(inp)); subtotalLinha(inp); });
  const so = !aberta();
  fLoja.querySelectorAll('input, select, textarea').forEach(el => { el.disabled = so; });
  fLoja.querySelector('[type=submit]').style.display = so ? 'none' : '';
  document.getElementById('loja-excluir').style.display = l.id && !so ? '' : 'none';
  document.getElementById('loja-titulo').textContent = l.id ? l.fornecedor_nome : 'Nova loja';
  renderAnexosLoja();
  abrirModal('modal-loja');
}

function subtotalLinha(inp) {
  const i = d.itens.find(x => x.id == inp.dataset.item);
  const v = Number(moedaParaDecimal(inp.value));
  document.getElementById('sub-' + i.id).textContent = v > 0 ? 'total ' + brl(Math.round(Number(i.quantidade) * v * 100) / 100) : 'sem preço';
}

async function salvarLoja(ev) {
  ev.preventDefault();
  const dados = lerForm(fLoja);
  const precos = {};
  fLoja.querySelectorAll('.preco-item').forEach(inp => { precos[inp.dataset.item] = moedaParaDecimal(inp.value); });
  try {
    const r = await postar('salvar-loja-cotacao.php', { cotacao_id: ID, ...dados, precos: JSON.stringify(precos) });
    const falhas = await enviarAnexosLoja(r.id, anexosPendentes);
    fecharModal('modal-loja');
    toast(falhas.length ? 'Loja salva, mas falhou o envio de: ' + falhas.join(' | ') : 'Loja salva.');
    carregar();
  } catch (e) { erroNoModal('modal-loja', e.message); }
}

async function excluirLoja() {
  if (!confirm('Tirar esta loja da cotação? Os preços e as fotos dela saem junto.')) return;
  try { await postar('excluir-loja-cotacao.php', { id: lojaAtual.id }); fecharModal('modal-loja'); carregar(); }
  catch (e) { erroNoModal('modal-loja', e.message); }
}

async function novoFornecedorRapido(ev) {
  ev.preventDefault();
  const nome = prompt('Nome da loja:');
  if (!nome || !nome.trim()) return;
  try {
    const r = await postar('salvar-fornecedor.php', { nome: nome.trim(), categoria: 'material' });
    fornecedores.push({ id: r.id, nome: nome.trim(), status: 'ativo' });
    fornecedores.sort((a, b) => a.nome.localeCompare(b.nome));
    preencherFornecedores(r.id);
  } catch (e) { erroNoModal('modal-loja', e.message); }
}

/* fotos do orçamento: loja salva envia na hora; loja nova envia depois de salvar */
function renderAnexosLoja() {
  const salvos = lojaAtual ? d.anexos.filter(a => a.loja_id == lojaAtual.id) : [];
  const html = salvos.map(a => `
    <div class="anexo-item">${a.tipo === 'application/pdf' ? '📄' : '🖼️'}
      <a href="baixar-anexo-cotacao.php?id=${a.id}" target="_blank" rel="noopener">${esc(a.nome_original)}</a>
      <span class="sub-linha">${tamanhoLegivel(a.tamanho)}</span>
      ${aberta() ? `<button type="button" onclick="excluirAnexoLoja(${a.id})">remover</button>` : ''}
    </div>`).concat(anexosPendentes.map((f, i) => `
    <div class="anexo-item">⏳ <span class="pendente">${esc(f.name)} · vai junto ao salvar</span>
      <button type="button" onclick="anexosPendentes.splice(${i}, 1); renderAnexosLoja()">remover</button>
    </div>`));
  document.getElementById('loja-anexos').innerHTML = html.join('') || '<div class="sub-linha">Nenhum arquivo.</div>';
}
async function enviarAnexosLoja(lojaId, arquivos) {
  const falhas = [];
  for (const f of arquivos) {
    try { await enviarArquivo('enviar-anexo-cotacao.php', { loja_id: lojaId }, f); }
    catch (e) { falhas.push(`${f.name}: ${e.message}`); }
  }
  return falhas;
}
document.getElementById('loja-anexo-input').addEventListener('change', async ev => {
  const input = ev.target;
  const arquivos = await Promise.all([...input.files].map(comprimirImagem));
  input.value = '';
  if (!arquivos.length) return;
  if (!lojaAtual) { anexosPendentes.push(...arquivos); renderAnexosLoja(); return; }
  document.getElementById('loja-anexos').insertAdjacentHTML('beforeend', '<div class="sub-linha">Enviando...</div>');
  const falhas = await enviarAnexosLoja(lojaAtual.id, arquivos);
  d.anexos = (await getJson('cotacao-dados.php?id=' + encodeURIComponent(ID))).anexos;
  renderAnexosLoja();
  render();
  if (falhas.length) erroNoModal('modal-loja', falhas.join(' | ')); else toast('Orçamento anexado.');
});
async function excluirAnexoLoja(id) {
  if (!confirm('Remover este arquivo?')) return;
  try {
    await postar('excluir-anexo-cotacao.php', { id });
    d.anexos = d.anexos.filter(a => a.id != id);
    renderAnexosLoja(); render();
  } catch (e) { erroNoModal('modal-loja', e.message); }
}

/* ---------- escolha ---------- */
async function gravarEscolha(vencedores) {
  try { await postar('escolher-vencedores.php', { cotacao_id: ID, vencedores: JSON.stringify(vencedores) }); await carregar(); }
  catch (e) { toast(e.message); }
}
function escolherCelula(itemId, lojaId) {
  const i = d.itens.find(x => x.id == itemId);
  gravarEscolha({ [itemId]: i.loja_vencedora_id == lojaId ? null : lojaId });
}
function escolherMelhores() {
  const k = contas();
  gravarEscolha(Object.fromEntries(d.itens.map(i => [i.id, k.melhor[i.id]])));
}
function escolherLoja(lojaId) {
  gravarEscolha(Object.fromEntries(d.itens.map(i => [i.id, temPreco(i, lojaId) ? lojaId : null])));
}

/* ---------- fechar e reabrir ---------- */
function abrirFechar() {
  const k = contas();
  const linhas = d.lojas.filter(l => k.lojasEsc.has(Number(l.id))).map(l => {
    const itens = k.escolhidos.filter(i => i.loja_vencedora_id == l.id);
    const total = itens.reduce((s, i) => s + sub(i, l.id), 0) + Number(l.frete);
    return `<tr><td>${esc(l.fornecedor_nome)}<div class="sub-linha">${itens.length} item(ns)${Number(l.frete) > 0 ? ' + frete ' + brl(l.frete) : ''}</div></td><td class="num">${brl(total)}</td></tr>`;
  });
  const falta = d.itens.length - k.escolhidos.length;
  document.getElementById('fechar-resumo').innerHTML = `
    <p style="margin-bottom:10px">Vai criar um lançamento <strong>a pagar</strong> por loja, na categoria Material, em ${esc(d.cotacao.casa_nome || d.cotacao.lote_nome + ' (lote inteiro)')}:</p>
    <div class="panel"><table><tbody>${linhas.join('')}</tbody><tfoot><tr><td>Total</td><td class="num">${brl(k.totalEscolhido)}</td></tr></tfoot></table></div>
    ${falta ? `<div class="aviso">${falta} item(ns) sem loja escolhida ficam de fora.</div>` : ''}
    <p class="sub-linha" style="margin-bottom:14px">Quando pagar, dê baixa em Lançamentos informando quem pagou.</p>`;
  document.getElementById('fechar-data').value = hojeIso();
  abrirModal('modal-fechar');
}
async function confirmarFechamento() {
  try {
    const r = await postar('fechar-cotacao.php', { cotacao_id: ID, data: document.getElementById('fechar-data').value });
    fecharModal('modal-fechar'); toast(r.lancamentos + ' lançamento(s) criado(s).'); carregar();
  } catch (e) { erroNoModal('modal-fechar', e.message); }
}
async function reabrir() {
  if (!confirm('Reabrir a cotação? Os lançamentos que ela gerou (ainda não pagos) serão apagados.')) return;
  try { await postar('reabrir-cotacao.php', { cotacao_id: ID }); toast('Cotação reaberta.'); carregar(); }
  catch (e) { toast(e.message); }
}

aplicarMascaraMoeda(fLoja.frete);

(async () => {
  try {
    const [cs, fs] = await Promise.all([getJson('listar-casas.php'), getJson('listar-fornecedores.php')]);
    lotes = cs.lotes; casas = cs.casas; fornecedores = fs.fornecedores;
  } catch (e) { /* a cotação ainda abre; só os combos ficam vazios */ }
  carregar();
})();
</script>
<?php rodape(); ?>
