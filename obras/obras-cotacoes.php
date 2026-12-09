<?php
require_once __DIR__ . '/auth.php';
require_login();
require_once __DIR__ . '/layout.php';
topo('Cotações', 'cotacoes');
?>
<div class="page-head">
  <div>
    <div class="eyebrow">preços das lojas antes de comprar</div>
    <h1>Cotações</h1>
  </div>
  <button class="btn" onclick="novaCotacao()">+ Nova cotação</button>
</div>

<div id="lista"><div class="vazio">Carregando...</div></div>

<div class="modal-fundo" id="modal-cot">
  <div class="modal">
    <h3>Nova cotação</h3>
    <form id="form-cot" onsubmit="salvar(event)">
      <div class="field"><label>Nome</label><input type="text" name="nome" required placeholder="Ex.: Material da fundação, lote 21"></div>
      <div class="linha">
        <div class="field"><label>Lote</label><select name="lote_id" id="c-lote" required></select></div>
        <div class="field"><label>Casa</label><select name="casa_id" id="c-casa"></select></div>
      </div>
      <div class="field"><label>Etapa</label><select name="etapa" id="c-etapa"></select></div>
      <div class="modal-acoes">
        <button type="button" class="btn sec" onclick="fecharModal('modal-cot')">Cancelar</button>
        <button type="submit" class="btn">Criar e incluir itens</button>
      </div>
    </form>
  </div>
</div>

<script>
let lotes = [], casas = [];
const fCot = document.getElementById('form-cot');

function casasDoLote(loteId, selecionada) {
  const mapa = Object.fromEntries(casas.filter(c => c.lote_id == loteId).map(c => [c.id, c.nome]));
  document.getElementById('c-casa').innerHTML = opcoes(mapa, selecionada, 'Lote inteiro');
}

function render(cotacoes) {
  if (!cotacoes.length) {
    document.getElementById('lista').innerHTML = `<div class="panel"><div class="vazio">Nenhuma cotação ainda.<br>Crie uma, inclua os itens (pode colar a lista do WhatsApp) e depois os preços de cada loja.</div></div>`;
    return;
  }
  const linhas = cotacoes.map(c => `
    <tr class="clicavel" onclick="location.href='obras-cotacao.php?id=${c.id}'">
      <td class="forte">${esc(c.nome)}<div class="sub-linha">${esc(c.casa_nome || c.lote_nome + ' (lote inteiro)')} · ${esc(ROTULOS.etapa[c.etapa])}</div></td>
      <td>${c.status === 'aberta' ? '<span class="pill ambar">Aberta</span>' : '<span class="pill verde">Fechada</span>'}</td>
      <td class="num">${c.qtd_itens}<div class="sub-linha">itens</div></td>
      <td class="num">${c.qtd_lojas}<div class="sub-linha">lojas</div></td>
      <td class="num esconde-cel">${c.status === 'fechada' ? brl(c.total_lancado) + `<div class="sub-linha">em ${dataBr(c.fechada_em)}</div>` : '—'}</td>
    </tr>`).join('');
  document.getElementById('lista').innerHTML = `<div class="panel"><table>
    <thead><tr><th>Cotação</th><th>Situação</th><th class="num">Itens</th><th class="num">Lojas</th><th class="num esconde-cel">Comprado</th></tr></thead>
    <tbody>${linhas}</tbody></table></div>`;
}

function novaCotacao() {
  fCot.reset();
  document.getElementById('c-lote').innerHTML = opcoes(Object.fromEntries(lotes.map(l => [l.id, l.nome])), (lotes[0] || {}).id);
  casasDoLote(document.getElementById('c-lote').value, '');
  document.getElementById('c-etapa').innerHTML = opcoes(ROTULOS.etapa, 'geral');
  abrirModal('modal-cot');
}

async function salvar(ev) {
  ev.preventDefault();
  try {
    const r = await postar('salvar-cotacao.php', lerForm(fCot));
    location.href = 'obras-cotacao.php?id=' + r.id;
  } catch (e) { erroNoModal('modal-cot', e.message); }
}

document.getElementById('c-lote').addEventListener('change', e => casasDoLote(e.target.value, ''));

(async () => {
  try {
    const [cs, cot] = await Promise.all([getJson('listar-casas.php'), getJson('listar-cotacoes.php')]);
    lotes = cs.lotes; casas = cs.casas;
    render(cot.cotacoes);
  } catch (e) { document.getElementById('lista').innerHTML = `<div class="erro">${esc(e.message)}</div>`; }
})();
</script>
<?php rodape(); ?>
