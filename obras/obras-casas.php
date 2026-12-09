<?php
require_once __DIR__ . '/auth.php';
require_login();
require_once __DIR__ . '/layout.php';
topo('Casas', 'casas');
?>
<div class="page-head">
  <div>
    <div class="eyebrow">lotes e unidades</div>
    <h1>Casas</h1>
  </div>
  <div style="display:flex; gap:8px">
    <button class="btn sec" onclick="abrirLote({})">+ Lote</button>
    <button class="btn" onclick="abrirCasa({})">+ Casa</button>
  </div>
</div>

<div id="lista"><div class="vazio">Carregando...</div></div>

<div class="modal-fundo" id="modal-casa">
  <div class="modal">
    <h3 id="casa-titulo">Casa</h3>
    <form id="form-casa" onsubmit="salvarCasa(event)">
      <input type="hidden" name="id">
      <div class="linha">
        <div class="field"><label>Nome</label><input type="text" name="nome" required placeholder="Casa 1A"></div>
        <div class="field"><label>Lote</label><select name="lote_id" id="c-lote" required></select></div>
      </div>
      <div class="linha">
        <div class="field"><label>Situação</label><select name="status" id="c-status"></select></div>
        <div class="field"><label>Área (m²)</label><input type="text" name="area_m2" inputmode="decimal"></div>
      </div>
      <div class="linha">
        <div class="field"><label>Início da obra</label><input type="date" name="data_inicio"></div>
        <div class="field"><label>Fim da obra</label><input type="date" name="data_fim"></div>
      </div>
      <div class="linha">
        <div class="field"><label>Orçamento da construção</label><input type="text" name="orcamento" class="moeda"><div class="ajuda">Vazio = valor dos Parâmetros</div></div>
        <div class="field"><label>Valor do terreno</label><input type="text" name="valor_terreno" class="moeda"><div class="ajuda">Vazio = valor dos Parâmetros</div></div>
      </div>
      <div class="field"><label>Terreno repassado à família em</label><input type="date" name="terreno_repassado_em"></div>
      <div class="field"><label>Observação</label><textarea name="observacao"></textarea></div>
      <div class="modal-acoes">
        <button type="button" class="btn perigo esq" id="casa-excluir" onclick="excluirCasa()">Excluir</button>
        <button type="button" class="btn sec" onclick="fecharModal('modal-casa')">Cancelar</button>
        <button type="submit" class="btn">Salvar</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-fundo" id="modal-lote">
  <div class="modal">
    <h3>Lote</h3>
    <form id="form-lote" onsubmit="salvarLote(event)">
      <input type="hidden" name="id">
      <div class="field"><label>Nome</label><input type="text" name="nome" required placeholder="Lote 4"></div>
      <div class="field"><label>Endereço</label><input type="text" name="endereco"></div>
      <div class="field"><label>Observação</label><textarea name="observacao"></textarea></div>
      <div class="modal-acoes">
        <button type="button" class="btn perigo esq" id="lote-excluir" onclick="excluirLote()">Excluir</button>
        <button type="button" class="btn sec" onclick="fecharModal('modal-lote')">Cancelar</button>
        <button type="submit" class="btn">Salvar</button>
      </div>
    </form>
  </div>
</div>

<script>
let lotes = [], casas = [];
const fCasa = document.getElementById('form-casa');
const fLote = document.getElementById('form-lote');

function diasDeObra(c) {
  if (!c.data_inicio) return '';
  const fim = c.data_fim ? new Date(c.data_fim) : new Date();
  const dias = Math.round((fim - new Date(c.data_inicio)) / 86400000);
  return `${dias} dias de obra${c.data_fim ? '' : ' até hoje'}`;
}

function render() {
  let html = '';
  for (const lo of lotes) {
    const doLote = casas.filter(c => c.lote_id == lo.id);
    html += `<h2 style="display:flex; align-items:center; gap:10px">${esc(lo.nome)} <button class="btn sec peq" onclick="abrirLote(lotes.find(x => x.id == ${lo.id}))">editar</button></h2>
      ${lo.endereco ? `<p class="sub-linha" style="margin:-8px 0 10px">${esc(lo.endereco)}</p>` : ''}
      <div class="panel"><table><thead><tr><th>Casa</th><th>Situação</th><th class="num">Gasto</th><th class="num esconde-cel">Orçamento</th><th class="esconde-cel">Obra</th><th class="esconde-cel">Terreno</th><th></th></tr></thead><tbody>`;
    for (const c of doLote) {
      html += `<tr class="clicavel" onclick="abrirCasa(casas.find(x => x.id == ${c.id}))">
        <td class="forte">${esc(c.nome)}<div class="sub-linha">${c.area_m2 ? num(c.area_m2) + ' m²' : ''}</div></td>
        <td><span class="pill">${esc(ROTULOS.statusCasa[c.status])}</span></td>
        <td class="num">${brl(c.custo_obra)}</td>
        <td class="num esconde-cel">${brl(c.orcamento)}<div class="sub-linha">${num(c.pct_orcamento || 0, 1)}%</div></td>
        <td class="esconde-cel sub-linha">${c.data_inicio ? dataBr(c.data_inicio) + (c.data_fim ? ' a ' + dataBr(c.data_fim) : '') : '—'}<div>${diasDeObra(c)}</div></td>
        <td class="esconde-cel sub-linha">${brl(c.terreno)}${c.terreno_abatido > 0 ? `<div>abatido ${brl(c.terreno_abatido)} · falta ${brl(c.terreno_a_repassar)}</div>` : ''}<div>${c.terreno_repassado_em ? 'repassado em ' + dataBr(c.terreno_repassado_em) : 'não repassado'}</div></td>
        <td><a class="btn sec peq" href="obras-lancamentos.php?casa_id=${c.id}" onclick="event.stopPropagation()">gastos</a></td>
      </tr>`;
    }
    if (!doLote.length) html += '<tr><td colspan="7" class="vazio">Nenhuma casa neste lote.</td></tr>';
    html += '</tbody></table></div>';
  }
  document.getElementById('lista').innerHTML = html || '<div class="vazio">Nenhum lote cadastrado.</div>';
}

function abrirCasa(c) {
  fCasa.reset();
  fCasa.elements['id'].value = c.id || '';
  fCasa.nome.value = c.nome || '';
  document.getElementById('c-lote').innerHTML = opcoes(Object.fromEntries(lotes.map(l => [l.id, l.nome])), c.lote_id);
  document.getElementById('c-status').innerHTML = opcoes(ROTULOS.statusCasa, c.status || 'planejada');
  fCasa.area_m2.value = c.area_m2 ? num(c.area_m2) : '';
  fCasa.data_inicio.value = c.data_inicio || '';
  fCasa.data_fim.value = c.data_fim || '';
  fCasa.orcamento.value = decimalParaMoeda(c.orcamento_proprio);
  fCasa.valor_terreno.value = decimalParaMoeda(c.terreno_proprio);
  fCasa.terreno_repassado_em.value = c.terreno_repassado_em || '';
  fCasa.observacao.value = c.observacao || '';
  document.getElementById('casa-titulo').textContent = c.id ? 'Editar casa' : 'Nova casa';
  document.getElementById('casa-excluir').style.display = c.id ? '' : 'none';
  abrirModal('modal-casa');
}

function abrirLote(l) {
  fLote.reset();
  fLote.elements['id'].value = l.id || '';
  fLote.nome.value = l.nome || '';
  fLote.endereco.value = l.endereco || '';
  fLote.observacao.value = l.observacao || '';
  document.getElementById('lote-excluir').style.display = l.id ? '' : 'none';
  abrirModal('modal-lote');
}

async function enviar(url, dados, modal, msg) {
  try {
    await postar(url, dados);
    fecharModal(modal);
    toast(msg);
    carregar();
  } catch (e) { erroNoModal(modal, e.message); }
}

function salvarCasa(ev) {
  ev.preventDefault();
  const d = lerForm(fCasa);
  d.area_m2 = d.area_m2 ? String(d.area_m2).replace(/\./g, '').replace(',', '.') : '';
  enviar('salvar-casa.php', d, 'modal-casa', 'Casa salva.');
}
function salvarLote(ev) { ev.preventDefault(); enviar('salvar-lote.php', lerForm(fLote), 'modal-lote', 'Lote salvo.'); }
function excluirCasa() { if (confirm('Excluir esta casa?')) enviar('excluir-casa.php', { id: fCasa.elements['id'].value }, 'modal-casa', 'Casa excluída.'); }
function excluirLote() { if (confirm('Excluir este lote?')) enviar('excluir-lote.php', { id: fLote.elements['id'].value }, 'modal-lote', 'Lote excluído.'); }

async function carregar() {
  try {
    const d = await getJson('listar-casas.php');
    lotes = d.lotes; casas = d.casas;
    render();
  } catch (e) {
    document.getElementById('lista').innerHTML = `<div class="erro">${esc(e.message)}</div>`;
  }
}

document.querySelectorAll('#form-casa .moeda').forEach(aplicarMascaraMoeda);
carregar();
</script>
<?php rodape(); ?>
