<?php
require_once __DIR__ . '/auth.php';
require_login();
require_once __DIR__ . '/layout.php';
topo('Vendas', 'vendas');
?>
<div class="page-head">
  <div>
    <div class="eyebrow">do interessado ao dinheiro na conta</div>
    <h1>Vendas</h1>
  </div>
  <button class="btn" onclick="abrir({})">+ Negociação</button>
</div>

<div id="funil" class="cards" style="margin-bottom:20px"></div>
<div class="panel">
  <table>
    <thead><tr><th>Comprador</th><th>Casa</th><th>Estágio</th><th class="num">Venda</th><th class="num esconde-cel">Financiado</th><th class="esconde-cel">Contrato</th></tr></thead>
    <tbody id="tbody"><tr><td colspan="6" class="vazio">Carregando...</td></tr></tbody>
  </table>
</div>

<div class="modal-fundo" id="modal-venda">
  <div class="modal">
    <h3 id="titulo">Negociação</h3>
    <form id="form-venda" onsubmit="salvar(event)">
      <input type="hidden" name="id">
      <div class="linha">
        <div class="field"><label>Comprador</label><input type="text" name="comprador" required></div>
        <div class="field"><label>Telefone</label><input type="text" name="telefone" inputmode="tel"></div>
      </div>
      <div class="linha">
        <div class="field"><label>Casa</label><select name="casa_id" id="v-casa" required></select></div>
        <div class="field"><label>Estágio</label><select name="estagio" id="v-estagio"></select></div>
      </div>
      <div class="linha">
        <div class="field"><label>Valor de venda</label><input type="text" name="valor_venda" id="v-venda" class="moeda"><div class="ajuda">Vazio = preço padrão</div></div>
        <div class="field"><label>Valor financiado pela Caixa</label><input type="text" name="valor_financiado" id="v-fin" class="moeda"><div class="ajuda" id="v-fin-ajuda"></div></div>
      </div>
      <div class="linha">
        <div class="field"><label>Data do contrato</label><input type="date" name="data_contrato"></div>
        <div class="field"><label>Data do recebimento</label><input type="date" name="data_recebimento"></div>
      </div>
      <div class="field"><label>Observação</label><textarea name="observacao" placeholder="Renda, FGTS, pendências de documentação..."></textarea></div>
      <div class="modal-acoes">
        <button type="button" class="btn perigo esq" id="btn-excluir" onclick="excluir()">Excluir</button>
        <button type="button" class="btn sec" onclick="fecharModal('modal-venda')">Cancelar</button>
        <button type="submit" class="btn">Salvar</button>
      </div>
    </form>
  </div>
</div>

<script>
let vendas = [], casas = [], param = {};
const f = document.getElementById('form-venda');

function render() {
  const ativos = vendas.filter(v => v.estagio !== 'desistiu');
  document.getElementById('funil').innerHTML = Object.entries(ROTULOS.estagio).filter(([k]) => k !== 'desistiu').map(([k, rot]) => {
    const n = ativos.filter(v => v.estagio === k).length;
    return `<div class="card"><div class="rot">${esc(rot)}</div><div class="val">${n}</div></div>`;
  }).join('');

  const tbody = document.getElementById('tbody');
  if (!vendas.length) { tbody.innerHTML = '<tr><td colspan="6" class="vazio">Nenhuma negociação ainda.</td></tr>'; return; }
  tbody.innerHTML = vendas.map(v => {
    const cor = v.estagio === 'desistiu' ? 'vermelho' : (['registrado', 'recebido'].includes(v.estagio) ? 'verde' : 'ambar');
    return `<tr class="clicavel" onclick="abrir(vendas.find(x => x.id == ${v.id}))">
      <td class="forte">${esc(v.comprador)}<div class="sub-linha">${esc(v.telefone || '')}</div></td>
      <td>${esc(v.casa_nome)}<div class="sub-linha">${esc(v.lote_nome)}</div></td>
      <td><span class="pill ${cor}">${esc(ROTULOS.estagio[v.estagio])}</span></td>
      <td class="num">${v.valor_venda ? brl(v.valor_venda) : '<span class="sub-linha">padrão</span>'}</td>
      <td class="num esconde-cel">${v.valor_financiado ? brl(v.valor_financiado) : '—'}</td>
      <td class="esconde-cel">${dataBr(v.data_contrato) || '—'}</td>
    </tr>`;
  }).join('');
}

function atualizarAjudaFinanciado() {
  const venda = Number(moedaParaDecimal(f.valor_venda.value)) || param.preco_venda || 0;
  const fin = venda * (param.financiamento_pct || 0) / 100;
  document.getElementById('v-fin-ajuda').textContent =
    `Vazio = ${num(param.financiamento_pct || 0, 0)}% (${brl(fin)}). Fabrício: ${brl(fin * (param.fabricio_pct || 0) / 100)}`;
}

function abrir(v) {
  f.reset();
  f.elements['id'].value = v.id || '';
  f.comprador.value = v.comprador || '';
  f.telefone.value = v.telefone || '';
  document.getElementById('v-casa').innerHTML = opcoes(Object.fromEntries(casas.map(c => [c.id, `${c.nome} (${c.lote_nome})`])), v.casa_id, '— escolha —');
  document.getElementById('v-estagio').innerHTML = opcoes(ROTULOS.estagio, v.estagio || 'interessado');
  f.valor_venda.value = decimalParaMoeda(v.valor_venda);
  f.valor_financiado.value = decimalParaMoeda(v.valor_financiado);
  f.data_contrato.value = v.data_contrato || '';
  f.data_recebimento.value = v.data_recebimento || '';
  f.observacao.value = v.observacao || '';
  document.getElementById('titulo').textContent = v.id ? 'Editar negociação' : 'Nova negociação';
  document.getElementById('btn-excluir').style.display = v.id ? '' : 'none';
  atualizarAjudaFinanciado();
  abrirModal('modal-venda');
}

async function salvar(ev) {
  ev.preventDefault();
  try {
    await postar('salvar-venda.php', lerForm(f));
    fecharModal('modal-venda'); toast('Negociação salva.'); carregar();
  } catch (e) { erroNoModal('modal-venda', e.message); }
}

async function excluir() {
  if (!confirm('Excluir esta negociação? Para desistência, prefira o estágio "Desistiu".')) return;
  try {
    await postar('excluir-venda.php', { id: f.elements['id'].value });
    fecharModal('modal-venda'); toast('Negociação excluída.'); carregar();
  } catch (e) { erroNoModal('modal-venda', e.message); }
}

async function carregar() {
  try {
    const [v, c, p] = await Promise.all([getJson('listar-vendas.php'), getJson('listar-casas.php'), getJson('listar-parametros.php')]);
    vendas = v.vendas; casas = c.casas;
    param = Object.fromEntries(p.parametros.map(x => [x.chave, Number(x.valor)]));
    render();
  } catch (e) { document.getElementById('tbody').innerHTML = `<tr><td colspan="6"><div class="erro">${esc(e.message)}</div></td></tr>`; }
}

document.querySelectorAll('#form-venda .moeda').forEach(aplicarMascaraMoeda);
document.getElementById('v-venda').addEventListener('input', atualizarAjudaFinanciado);
carregar();
</script>
<?php rodape(); ?>
