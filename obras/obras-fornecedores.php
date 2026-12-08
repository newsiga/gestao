<?php
require_once __DIR__ . '/auth.php';
require_login();
require_once __DIR__ . '/layout.php';
topo('Fornecedores', 'fornecedores');
?>
<div class="page-head">
  <div>
    <div class="eyebrow">lojas, prestadores e serviços</div>
    <h1>Fornecedores</h1>
  </div>
  <button class="btn" onclick="abrir({})">+ Fornecedor</button>
</div>

<div class="filtros"><input type="text" id="busca" placeholder="Buscar por nome..." style="min-width:240px"></div>

<div class="panel">
  <table>
    <thead><tr><th>Fornecedor</th><th class="esconde-cel">PIX / telefone</th><th class="num">Total comprado</th><th class="num">A pagar</th><th class="esconde-cel">Última compra</th></tr></thead>
    <tbody id="tbody"><tr><td colspan="5" class="vazio">Carregando...</td></tr></tbody>
  </table>
</div>

<div class="modal-fundo" id="modal-forn">
  <div class="modal">
    <h3 id="titulo">Fornecedor</h3>
    <form id="form-forn" onsubmit="salvar(event)">
      <input type="hidden" name="id">
      <div class="field"><label>Nome</label><input type="text" name="nome" required></div>
      <div class="linha">
        <div class="field"><label>Categoria</label><select name="categoria" id="fo-cat"></select></div>
        <div class="field"><label>Situação</label><select name="status" id="fo-status"></select></div>
      </div>
      <div class="linha">
        <div class="field"><label>PIX</label><input type="text" name="pix"></div>
        <div class="field"><label>Telefone</label><input type="text" name="telefone" inputmode="tel"></div>
      </div>
      <div class="field"><label>Observação</label><textarea name="observacao"></textarea></div>
      <div class="modal-acoes">
        <button type="button" class="btn perigo esq" id="btn-excluir" onclick="excluir()">Excluir</button>
        <a class="btn sec" id="btn-compras" href="#">Ver compras</a>
        <button type="button" class="btn sec" onclick="fecharModal('modal-forn')">Cancelar</button>
        <button type="submit" class="btn">Salvar</button>
      </div>
    </form>
  </div>
</div>

<script>
const CATEGORIAS = { material: 'Material', mao_de_obra: 'Mão de obra', servico: 'Serviço', documentacao: 'Documentação', outros: 'Outros' };
let fornecedores = [];
const f = document.getElementById('form-forn');

function render() {
  const termo = document.getElementById('busca').value.trim().toLowerCase();
  const lista = fornecedores.filter(x => !termo || x.nome.toLowerCase().includes(termo));
  const tbody = document.getElementById('tbody');
  if (!lista.length) { tbody.innerHTML = `<tr><td colspan="5" class="vazio">Nenhum fornecedor${termo ? ' encontrado' : ' cadastrado'}.</td></tr>`; return; }
  tbody.innerHTML = lista.map(x => `
    <tr class="clicavel" onclick="abrir(fornecedores.find(y => y.id == ${x.id}))">
      <td class="forte">${esc(x.nome)}<div class="sub-linha">${esc(CATEGORIAS[x.categoria])}${x.status === 'inativo' ? ' · inativo' : ''}</div></td>
      <td class="esconde-cel sub-linha">${esc(x.pix || '')}<div>${esc(x.telefone || '')}</div></td>
      <td class="num">${brl(x.total_comprado)}</td>
      <td class="num ${Number(x.total_a_pagar) > 0 ? 'neg' : ''}">${brl(x.total_a_pagar)}</td>
      <td class="esconde-cel">${dataBr(x.ultima_compra) || '—'}</td>
    </tr>`).join('');
}

function abrir(x) {
  f.reset();
  f.elements['id'].value = x.id || '';
  f.nome.value = x.nome || '';
  document.getElementById('fo-cat').innerHTML = opcoes(CATEGORIAS, x.categoria || 'material');
  document.getElementById('fo-status').innerHTML = opcoes({ ativo: 'Ativo', inativo: 'Inativo' }, x.status || 'ativo');
  f.pix.value = x.pix || '';
  f.telefone.value = x.telefone || '';
  f.observacao.value = x.observacao || '';
  document.getElementById('titulo').textContent = x.id ? 'Editar fornecedor' : 'Novo fornecedor';
  document.getElementById('btn-excluir').style.display = x.id ? '' : 'none';
  const compras = document.getElementById('btn-compras');
  compras.style.display = x.id ? '' : 'none';
  compras.href = 'obras-lancamentos.php?fornecedor_id=' + (x.id || '');
  abrirModal('modal-forn');
}

async function salvar(ev) {
  ev.preventDefault();
  try {
    await postar('salvar-fornecedor.php', lerForm(f));
    fecharModal('modal-forn'); toast('Fornecedor salvo.'); carregar();
  } catch (e) { erroNoModal('modal-forn', e.message); }
}

async function excluir() {
  if (!confirm('Excluir este fornecedor?')) return;
  try {
    await postar('excluir-fornecedor.php', { id: f.elements['id'].value });
    fecharModal('modal-forn'); toast('Fornecedor excluído.'); carregar();
  } catch (e) { erroNoModal('modal-forn', e.message); }
}

async function carregar() {
  try { fornecedores = (await getJson('listar-fornecedores.php')).fornecedores; render(); }
  catch (e) { document.getElementById('tbody').innerHTML = `<tr><td colspan="5"><div class="erro">${esc(e.message)}</div></td></tr>`; }
}

document.getElementById('busca').addEventListener('input', render);
carregar();
</script>
<?php rodape(); ?>
