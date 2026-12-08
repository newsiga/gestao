<?php
require_once __DIR__ . '/auth.php';
require_login();
require_once __DIR__ . '/layout.php';
topo('Lançamentos', 'lancamentos');
?>
<div class="page-head">
  <div>
    <div class="eyebrow">gastos das obras</div>
    <h1>Lançamentos</h1>
  </div>
  <button class="btn" onclick="novoLancamento()">+ Lançar gasto</button>
</div>

<div class="filtros">
  <select id="f-casa"></select>
  <select id="f-categoria"></select>
  <select id="f-status"></select>
  <select id="f-fornecedor"></select>
  <input type="date" id="f-de" title="De">
  <input type="date" id="f-ate" title="Até">
</div>

<div id="resumo" class="cards" style="margin-bottom:16px"></div>
<div class="panel">
  <table>
    <thead><tr><th>Data</th><th>Descrição</th><th class="esconde-cel">Casa</th><th class="esconde-cel">Categoria / etapa</th><th class="num">Valor</th><th>Situação</th></tr></thead>
    <tbody id="tbody"><tr><td colspan="6" class="vazio">Carregando...</td></tr></tbody>
  </table>
</div>

<div class="modal-fundo" id="modal-lanc">
  <div class="modal">
    <h3 id="modal-titulo">Lançar gasto</h3>
    <form id="form-lanc" onsubmit="salvar(event)">
      <input type="hidden" name="id">
      <div class="linha">
        <div class="field"><label>Data</label><input type="date" name="data" required></div>
        <div class="field"><label>Lote</label><select name="lote_id" id="l-lote" required></select></div>
      </div>
      <div class="field"><label>Casa</label><select name="casa_id" id="l-casa"></select>
        <div class="ajuda">"Lote inteiro" divide o valor igualmente entre as casas do lote (ex.: sapata das duas casas).</div></div>
      <div class="field"><label>Fornecedor / prestador <a href="#" onclick="novoFornecedorRapido(event)" style="font-weight:400">+ novo</a></label><select name="fornecedor_id" id="l-fornecedor"></select></div>
      <div class="linha">
        <div class="field"><label>Categoria</label><select name="categoria" id="l-categoria" required></select></div>
        <div class="field"><label>Etapa</label><select name="etapa" id="l-etapa"></select></div>
      </div>
      <div class="field"><label>Descrição</label><input type="text" name="descricao" required placeholder="Ex.: Cimento Poty 50kg"></div>
      <div class="linha3">
        <div class="field"><label>Quantidade</label><input type="text" name="quantidade" id="l-qtd" inputmode="decimal" placeholder="opcional"></div>
        <div class="field"><label>Valor unitário</label><input type="text" name="valor_unitario" id="l-unit" class="moeda" placeholder="opcional"></div>
        <div class="field"><label>Valor total</label><input type="text" name="valor_total" id="l-total" class="moeda" required></div>
      </div>
      <div class="linha3">
        <div class="field"><label>Situação</label><select name="status" id="l-status"></select></div>
        <div class="field"><label>Quem pagou</label><select name="pago_por" id="l-pagopor"></select></div>
        <div class="field"><label>Forma</label><select name="forma_pagamento" id="l-forma"></select></div>
      </div>
      <div class="field">
        <label>Comprovantes <span class="sub-linha">(foto ou PDF)</span></label>
        <div id="anexos-lista" class="anexos-lista"></div>
        <label class="btn sec peq" style="margin-top:6px; display:inline-block; font-size:12.5px; font-weight:700; margin-bottom:0">+ Anexar comprovante
          <input type="file" id="anexo-input" accept="image/*,application/pdf" multiple hidden>
        </label>
      </div>
      <div class="modal-acoes">
        <button type="button" class="btn perigo esq" id="btn-excluir" onclick="excluir()">Excluir</button>
        <button type="button" class="btn sec" onclick="fecharModal('modal-lanc')">Cancelar</button>
        <button type="submit" class="btn" id="btn-salvar">Salvar</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-fundo" id="modal-pagar">
  <div class="modal">
    <h3>Dar baixa</h3>
    <form id="form-pagar" onsubmit="confirmarPagamento(event)">
      <input type="hidden" name="id">
      <p id="pagar-desc" style="margin-bottom:14px"></p>
      <div class="linha3">
        <div class="field"><label>Data</label><input type="date" name="data_pagamento" required></div>
        <div class="field"><label>Quem pagou</label><select name="pago_por" id="p-pagopor" required></select></div>
        <div class="field"><label>Forma</label><select name="forma_pagamento" id="p-forma"></select></div>
      </div>
      <div class="modal-acoes">
        <button type="button" class="btn sec" onclick="fecharModal('modal-pagar')">Cancelar</button>
        <button type="submit" class="btn">Confirmar pagamento</button>
      </div>
    </form>
  </div>
</div>

<script>
const FORMAS = { PIX: 'PIX', Boleto: 'Boleto', Dinheiro: 'Dinheiro', Cartao: 'Cartão', Transferencia: 'Transferência' };
let lotes = [], casas = [], fornecedores = [], lancamentos = [];
const params = new URLSearchParams(location.search);

function filtroCasaOpcoes() {
  let html = '<option value="">Todas as casas</option>';
  for (const lo of lotes) {
    html += `<option value="lote:${lo.id}">${esc(lo.nome)} (tudo)</option>`;
    for (const c of casas.filter(c => c.lote_id == lo.id)) html += `<option value="casa:${c.id}">&nbsp;&nbsp;${esc(c.nome)}</option>`;
  }
  return html;
}

function montarFiltros() {
  document.getElementById('f-casa').innerHTML = filtroCasaOpcoes();
  document.getElementById('f-categoria').innerHTML = opcoes(ROTULOS.categoria, params.get('categoria'), 'Todas as categorias');
  document.getElementById('f-status').innerHTML = opcoes(ROTULOS.statusLanc, params.get('status'), 'Pagos e a pagar');
  document.getElementById('f-fornecedor').innerHTML = opcoes(Object.fromEntries(fornecedores.map(f => [f.id, f.nome])), params.get('fornecedor_id'), 'Todos os fornecedores');
  if (params.get('casa_id')) document.getElementById('f-casa').value = 'casa:' + params.get('casa_id');
  if (params.get('lote_id')) document.getElementById('f-casa').value = 'lote:' + params.get('lote_id');
  ['f-casa', 'f-categoria', 'f-status', 'f-fornecedor', 'f-de', 'f-ate'].forEach(id => document.getElementById(id).addEventListener('change', carregar));
}

async function carregar() {
  const q = new URLSearchParams();
  const casa = document.getElementById('f-casa').value;
  if (casa.startsWith('casa:')) q.set('casa_id', casa.slice(5));
  if (casa.startsWith('lote:')) q.set('lote_id', casa.slice(5));
  for (const [id, p] of [['f-categoria', 'categoria'], ['f-status', 'status'], ['f-fornecedor', 'fornecedor_id'], ['f-de', 'de'], ['f-ate', 'ate']]) {
    const v = document.getElementById(id).value;
    if (v) q.set(p, v);
  }
  history.replaceState(null, '', '?' + q.toString());
  try {
    const d = await getJson('listar-lancamentos.php?' + q.toString());
    lancamentos = d.lancamentos;
    render(q.has('casa_id'));
  } catch (e) {
    document.getElementById('tbody').innerHTML = `<tr><td colspan="6"><div class="erro">${esc(e.message)}</div></td></tr>`;
  }
}

function render(filtrandoCasa) {
  const tbody = document.getElementById('tbody');
  // Com filtro de uma casa, o gasto do lote conta pela parte dela
  const casaFiltro = filtrandoCasa ? casas.find(c => c.id == new URLSearchParams(location.search).get('casa_id')) : null;
  const qtdNoLote = loteId => casas.filter(c => c.lote_id == loteId).length || 1;
  const valorEfetivo = l => (casaFiltro && !l.casa_id) ? l.valor_total / qtdNoLote(l.lote_id) : Number(l.valor_total);

  const total = lancamentos.reduce((s, l) => s + valorEfetivo(l), 0);
  const aPagar = lancamentos.filter(l => l.status === 'a_pagar').reduce((s, l) => s + valorEfetivo(l), 0);
  document.getElementById('resumo').innerHTML = `
    <div class="card"><div class="rot">Total filtrado</div><div class="val">${brl(total)}</div><div class="sub">${lancamentos.length} lançamento(s)${casaFiltro ? ' · gastos do lote pela parte da casa' : ''}</div></div>
    <div class="card"><div class="rot">A pagar</div><div class="val ${aPagar > 0 ? 'neg' : ''}">${brl(aPagar)}</div></div>`;

  if (!lancamentos.length) {
    tbody.innerHTML = '<tr><td colspan="6" class="vazio">Nenhum lançamento.</td></tr>';
    return;
  }
  tbody.innerHTML = lancamentos.map(l => {
    const destino = l.casa_nome ? esc(l.casa_nome) : `${esc(l.lote_nome)} <span class="sub-linha">(rateio)</span>`;
    const qtd = l.quantidade ? `${num(l.quantidade, 2).replace(',00', '')} × ${brl(l.valor_unitario)}` : '';
    const parte = (casaFiltro && !l.casa_id) ? `<div class="sub-linha">parte da casa: ${brl(valorEfetivo(l))}</div>` : '';
    const situacao = l.status === 'a_pagar'
      ? `<button class="btn peq" onclick="event.stopPropagation(); pagar(${l.id})">Pagar</button>`
      : `<span class="pill verde">Pago</span>${l.pago_por ? `<div class="sub-linha">${esc(ROTULOS.pagoPor[l.pago_por])}</div>` : ''}`;
    return `<tr class="clicavel" onclick="editar(${l.id})">
      <td>${dataBr(l.data)}</td>
      <td>${esc(l.descricao)}${Number(l.qtd_anexos) ? ` <span title="${l.qtd_anexos} comprovante(s)">📎</span>` : ''}<div class="sub-linha">${esc(l.fornecedor_nome || '')}${qtd ? ' · ' + qtd : ''}</div></td>
      <td class="esconde-cel">${destino}</td>
      <td class="esconde-cel">${esc(ROTULOS.categoria[l.categoria])}<div class="sub-linha">${esc(ROTULOS.etapa[l.etapa])}</div></td>
      <td class="num">${brl(l.valor_total)}${parte}</td>
      <td>${situacao}</td>
    </tr>`;
  }).join('');
}

/* ---------- formulário ---------- */
const form = document.getElementById('form-lanc');

function preencherCasasDoLote(loteId, casaId) {
  const doLote = casas.filter(c => c.lote_id == loteId);
  document.getElementById('l-casa').innerHTML = '<option value="">Lote inteiro (rateio entre as casas)</option>' +
    doLote.map(c => `<option value="${c.id}"${c.id == casaId ? ' selected' : ''}>${esc(c.nome)}</option>`).join('');
}

function preencherFornecedores(sel) {
  const ativos = fornecedores.filter(f => f.status === 'ativo' || f.id == sel);
  document.getElementById('l-fornecedor').innerHTML = opcoes(Object.fromEntries(ativos.map(f => [f.id, f.nome])), sel, '— sem fornecedor —');
}

function abrirForm(l) {
  form.reset();
  form.elements['id'].value = l.id || '';
  form.data.value = l.data || hojeIso();
  document.getElementById('l-lote').innerHTML = opcoes(Object.fromEntries(lotes.map(x => [x.id, x.nome])), l.lote_id);
  preencherCasasDoLote(form.lote_id.value, l.casa_id);
  preencherFornecedores(l.fornecedor_id);
  document.getElementById('l-categoria').innerHTML = opcoes(ROTULOS.categoria, l.categoria || 'material');
  document.getElementById('l-etapa').innerHTML = opcoes(ROTULOS.etapa, l.etapa || 'geral');
  document.getElementById('l-status').innerHTML = opcoes(ROTULOS.statusLanc, l.status || 'pago');
  document.getElementById('l-pagopor').innerHTML = opcoes(ROTULOS.pagoPor, l.pago_por, '—');
  document.getElementById('l-forma').innerHTML = opcoes(FORMAS, l.forma_pagamento || 'PIX', '—');
  form.descricao.value = l.descricao || '';
  form.quantidade.value = l.quantidade ? num(l.quantidade).replace(',00', '') : '';
  form.valor_unitario.value = decimalParaMoeda(l.valor_unitario);
  form.valor_total.value = decimalParaMoeda(l.valor_total);
  document.getElementById('modal-titulo').textContent = l.id ? 'Editar lançamento' : 'Lançar gasto';
  document.getElementById('btn-excluir').style.display = l.id ? '' : 'none';
  prepararAnexos(l.id);
  abrirModal('modal-lanc');
}

/* ---------- comprovantes ---------- */
// Lançamento já salvo: envia na hora. Lançamento novo: guarda e envia depois de salvar.
let anexosSalvos = [], anexosPendentes = [], anexosLancId = null;

async function prepararAnexos(id) {
  anexosLancId = id || null;
  anexosSalvos = [];
  anexosPendentes = [];
  renderAnexos();
  if (!id) return;
  try {
    anexosSalvos = (await getJson('listar-anexos.php?lancamento_id=' + id)).anexos;
    renderAnexos();
  } catch (e) { erroNoModal('modal-lanc', e.message); }
}

function renderAnexos() {
  const box = document.getElementById('anexos-lista');
  const salvos = anexosSalvos.map(a => `
    <div class="anexo-item">${a.tipo === 'application/pdf' ? '📄' : '🖼️'}
      <a href="baixar-anexo.php?id=${a.id}" target="_blank" rel="noopener">${esc(a.nome_original)}</a>
      <span class="sub-linha">${tamanhoLegivel(a.tamanho)}</span>
      <button type="button" onclick="excluirAnexo(${a.id})">remover</button>
    </div>`);
  const pendentes = anexosPendentes.map((f, i) => `
    <div class="anexo-item">⏳ <span class="pendente">${esc(f.name)} · vai junto ao salvar</span>
      <button type="button" onclick="anexosPendentes.splice(${i}, 1); renderAnexos()">remover</button>
    </div>`);
  box.innerHTML = salvos.concat(pendentes).join('') || '<div class="sub-linha">Nenhum comprovante.</div>';
}

async function enviarAnexos(lancamentoId, arquivos) {
  const falhas = [];
  for (const f of arquivos) {
    try { await enviarArquivo('enviar-anexo.php', { lancamento_id: lancamentoId }, f); }
    catch (e) { falhas.push(`${f.name}: ${e.message}`); }
  }
  return falhas;
}

document.getElementById('anexo-input').addEventListener('change', async ev => {
  const input = ev.target;
  const arquivos = await Promise.all([...input.files].map(comprimirImagem));
  input.value = '';
  if (!arquivos.length) return;
  if (!anexosLancId) {
    anexosPendentes.push(...arquivos);
    renderAnexos();
    return;
  }
  document.getElementById('anexos-lista').insertAdjacentHTML('beforeend', '<div class="sub-linha">Enviando...</div>');
  const falhas = await enviarAnexos(anexosLancId, arquivos);
  await prepararAnexos(anexosLancId);
  if (falhas.length) erroNoModal('modal-lanc', falhas.join(' | '));
  else toast('Comprovante anexado.');
  carregar();
});

async function excluirAnexo(id) {
  if (!confirm('Remover este comprovante?')) return;
  try {
    await postar('excluir-anexo.php', { id });
    await prepararAnexos(anexosLancId);
    carregar();
  } catch (e) { erroNoModal('modal-lanc', e.message); }
}

function novoLancamento() {
  const casa = casas.find(c => c.id == params.get('casa_id'));
  abrirForm({ lote_id: casa ? casa.lote_id : (lotes[0] || {}).id, casa_id: casa ? casa.id : '' });
}
function editar(id) { abrirForm(lancamentos.find(l => l.id == id)); }

document.getElementById('l-lote').addEventListener('change', e => preencherCasasDoLote(e.target.value, ''));
['l-qtd', 'l-unit'].forEach(id => document.getElementById(id).addEventListener('input', () => {
  const q = Number(String(form.quantidade.value).replace(/\./g, '').replace(',', '.'));
  const u = Number(moedaParaDecimal(form.valor_unitario.value));
  if (q > 0 && u > 0) form.valor_total.value = num(q * u);
}));

async function salvar(ev) {
  ev.preventDefault();
  const dados = lerForm(form);
  dados.quantidade = dados.quantidade ? String(dados.quantidade).replace(/\./g, '').replace(',', '.') : '';
  if (dados.status === 'pago' && !dados.pago_por) {
    erroNoModal('modal-lanc', 'Informe quem pagou (para o acerto entre os sócios).');
    return;
  }
  document.getElementById('btn-salvar').disabled = true;
  try {
    const r = await postar('salvar-lancamento.php', dados);
    if (anexosPendentes.length) {
      const falhas = await enviarAnexos(r.id, anexosPendentes);
      anexosPendentes = [];
      if (falhas.length) {
        // O lançamento foi salvo; mantém a janela aberta para tentar de novo
        form.elements['id'].value = r.id;
        await prepararAnexos(r.id);
        erroNoModal('modal-lanc', 'Lançamento salvo, mas o comprovante não subiu: ' + falhas.join(' | '));
        carregar();
        return;
      }
    }
    fecharModal('modal-lanc');
    toast('Lançamento salvo.');
    carregar();
  } catch (e) {
    erroNoModal('modal-lanc', e.message);
  } finally {
    document.getElementById('btn-salvar').disabled = false;
  }
}

async function excluir() {
  if (!confirm('Excluir este lançamento?')) return;
  try {
    await postar('excluir-lancamento.php', { id: form.elements['id'].value });
    fecharModal('modal-lanc');
    toast('Lançamento excluído.');
    carregar();
  } catch (e) { erroNoModal('modal-lanc', e.message); }
}

async function novoFornecedorRapido(ev) {
  ev.preventDefault();
  const nome = prompt('Nome do fornecedor ou prestador:');
  if (!nome || !nome.trim()) return;
  const cat = form.categoria.value;
  const categoria = ['material', 'mao_de_obra', 'servico', 'documentacao'].includes(cat) ? cat : 'outros';
  try {
    const r = await postar('salvar-fornecedor.php', { nome: nome.trim(), categoria });
    fornecedores.push({ id: r.id, nome: nome.trim(), status: 'ativo' });
    fornecedores.sort((a, b) => a.nome.localeCompare(b.nome));
    preencherFornecedores(r.id);
  } catch (e) { erroNoModal('modal-lanc', e.message); }
}

/* ---------- baixa ---------- */
const formPagar = document.getElementById('form-pagar');
function pagar(id) {
  const l = lancamentos.find(x => x.id == id);
  formPagar.elements['id'].value = id;
  formPagar.data_pagamento.value = hojeIso();
  document.getElementById('pagar-desc').textContent = `${l.descricao} — ${brl(l.valor_total)}`;
  document.getElementById('p-pagopor').innerHTML = opcoes(ROTULOS.pagoPor, '', '—');
  document.getElementById('p-forma').innerHTML = opcoes(FORMAS, l.forma_pagamento || 'PIX', '—');
  abrirModal('modal-pagar');
}
async function confirmarPagamento(ev) {
  ev.preventDefault();
  try {
    await postar('pagar-lancamento.php', lerForm(formPagar));
    fecharModal('modal-pagar');
    toast('Pagamento registrado.');
    carregar();
  } catch (e) { erroNoModal('modal-pagar', e.message); }
}

document.querySelectorAll('#form-lanc .moeda').forEach(aplicarMascaraMoeda);

Promise.all([getJson('listar-casas.php'), getJson('listar-fornecedores.php')]).then(([c, f]) => {
  lotes = c.lotes; casas = c.casas; fornecedores = f.fornecedores;
  montarFiltros();
  carregar();
  if (params.get('novo')) novoLancamento();
}).catch(e => {
  document.getElementById('tbody').innerHTML = `<tr><td colspan="6"><div class="erro">${esc(e.message)}</div></td></tr>`;
});
</script>
<?php rodape(); ?>
