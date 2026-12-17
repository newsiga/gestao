<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login('equipe');

topo('Tickets', 'tickets');
?>
<div class="linha-topo">
  <div><h1>Tickets</h1><div class="suave" id="resumo"></div></div>
  <div style="display:flex;flex-wrap:wrap;gap:8px">
    <div class="abas" id="escopos" style="border:0;padding:0">
      <button type="button" data-escopo="todos">Todos</button>
      <button type="button" data-escopo="meus">Meus</button>
      <button type="button" data-escopo="sem_responsavel">Sem responsável</button>
    </div>
    <a class="btn" href="cliente-novo.php">+ Abrir para um cliente</a>
  </div>
</div>

<form class="cartao filtros" id="filtros">
  <label style="flex:2 1 240px">Buscar<input type="search" name="busca" placeholder="Nº, assunto ou texto das ações"></label>
  <label>Cliente<select name="empresa_id" id="fEmpresa"></select></label>
  <label>Status<select name="status" id="fStatus"></select></label>
  <label>Responsável<select name="responsavel_id" id="fResp"></select></label>
  <label>Serviço<select name="servico_id" id="fServico"></select></label>
  <button type="submit" class="btn">Filtrar</button>
  <button type="button" class="filtro-tag oculto" id="tagHoje" title="Remover este filtro">Abertos hoje ✕</button>
  <button type="button" class="filtro-tag oculto" id="tagIdade" title="Remover este filtro"></button>
  <button type="button" class="filtro-tag oculto" id="tagResolvem" title="Remover este filtro">Resolvem sozinhos amanhã ✕</button>
</form>

<section class="tabela-box"><div id="lista"><div class="vazio">Carregando…</div></div></section>
<div id="paginas" style="display:flex;gap:8px;justify-content:flex-end"></div>

<script>
avisoChamadoAberto('equipe-chamado.php');
/* Ordem pelas colunas da lista: clicar ordena, clicar de novo inverte (Felipe, 16/12/2026).
   Os links do painel ainda mandam ordem=antigos ou ordem=parados. */
const COLUNAS = [['ticket', 'Ticket', 'desc'], ['status', 'Status', 'asc'], ['urgencia', 'Urgência', 'desc'],
  ['responsavel', 'Responsável', 'asc'], ['aberto', 'Aberto', 'asc'], ['atualizado', 'Atualizado', 'desc']];
function ordemInicial() {
  const o = parametroUrl('ordem') || '';
  if (o === 'antigos') return { ordem: 'aberto', dir: 'asc' };
  if (o === 'parados') return { ordem: 'atualizado', dir: 'asc' };
  return COLUNAS.some(([k]) => k === o) ? { ordem: o, dir: parametroUrl('dir') === 'asc' ? 'asc' : 'desc' } : { ordem: 'atualizado', dir: 'desc' };
}
function cabecalho() {
  return COLUNAS.map(([k, rot]) => {
    const ativa = filtro.ordem === k;
    const seta = ativa ? (filtro.dir === 'asc' ? '▲' : '▼') : '↕';
    return `<th scope="col" aria-sort="${ativa ? (filtro.dir === 'asc' ? 'ascending' : 'descending') : 'none'}"><button type="button" class="th-ordem${ativa ? ' ativa' : ''}" data-ordem="${k}">${rot} <span aria-hidden="true">${seta}</span></button></th>`;
  }).join('');
}

const filtro = {
  escopo: parametroUrl('escopo') || 'todos', status: parametroUrl('status') || 'pendentes',
  periodo: parametroUrl('periodo') || '', idade: parametroUrl('idade') || '', resolvem: parametroUrl('resolvem') || '', pagina: 1,
  ...ordemInicial(),
};


async function iniciar() {
  const d = await getJson('listar-opcoes.php');
  document.getElementById('fEmpresa').innerHTML = opcoes(d.empresas, parametroUrl('empresa_id'), 'Todos');
  document.getElementById('fResp').innerHTML = opcoes(d.consultores, parametroUrl('responsavel_id'), 'Todos');
  document.getElementById('fServico').innerHTML = opcoes(d.servicos, parametroUrl('servico_id'), 'Todos');
  document.getElementById('fStatus').innerHTML = opcoesMapa({ pendentes: 'Pendentes', novo: STATUS.novo, em_atendimento: STATUS.em_atendimento, aguardando_cliente: 'Aguardando » Retorno do cliente', aguardando_totvs: 'Aguardando » Chamado TOTVS', cliente_respondeu: 'Cliente respondeu', resolvido: STATUS.resolvido, fechado: STATUS.fechado, cancelado: STATUS.cancelado, todos: 'Todos' }, filtro.status);
  marcarEscopo();
  carregar();
}

function marcarEscopo() {
  document.querySelectorAll('#escopos button').forEach(b => b.classList.toggle('ativa', b.dataset.escopo === filtro.escopo));
}

async function carregar() {
  const box = document.getElementById('lista');
  const f = Object.fromEntries(new FormData(document.getElementById('filtros')).entries());
  const qs = new URLSearchParams({ ...f, escopo: filtro.escopo, periodo: filtro.periodo, idade: filtro.idade, resolvem: filtro.resolvem, pagina: filtro.pagina, ordem: filtro.ordem, dir: filtro.dir });
  document.getElementById('tagHoje').classList.toggle('oculto', filtro.periodo !== 'hoje');
  const tagIdade = document.getElementById('tagIdade');
  tagIdade.classList.toggle('oculto', !filtro.idade);
  tagIdade.textContent = `Novo ou Em atendimento, abertos há ${filtro.idade} dias ou mais ✕`;
  document.getElementById('tagResolvem').classList.toggle('oculto', filtro.resolvem !== 'amanha');
  box.innerHTML = '<div class="vazio">Carregando…</div>';
  try {
    const d = await getJson('listar-chamados.php?' + qs);
    const ate = Math.min(d.total, d.pagina * d.por_pagina);
    document.getElementById('resumo').textContent = d.total ? `Exibindo ${(d.pagina - 1) * d.por_pagina + 1} a ${ate} de ${d.total}` : '';
    if (!d.chamados.length) { box.innerHTML = '<div class="vazio">Nenhum ticket com esses filtros.</div>'; document.getElementById('paginas').innerHTML = ''; return; }
    // Lista enxuta (Felipe, 12/12/2026): ticket com cliente/serviço na 2ª linha, idade só como alerta (15+ dias, Novo/Em atendimento)
    box.innerHTML = `<table class="t lista-tk"><thead><tr>${cabecalho()}</tr></thead><tbody>` + d.chamados.map(c => {
        const ativo = ['novo', 'em_atendimento'].includes(c.status);
        const alerta = ativo ? alertaIdade(c.dias_aberto) : '';
        return `<tr${c.cliente_respondeu_em ? ' class="respondeu"' : ''}>
        <td><a class="tk-linha" href="equipe-chamado.php?id=${c.id}"><strong>#${c.id}</strong> ${esc(c.assunto)}</a> ${chipRespondeu(c)}
          <div class="suave mini">${[c.empresa, c.solicitante, c.servico, c.categoria].filter(Boolean).map(esc).join(' · ')}</div></td>
        <td>${chipStatus(c.status, c.status_rotulo)}</td>
        <td>${c.urgencia ? `<span class="urg ${c.urgencia}">${URGENCIAS[c.urgencia]}</span>` : '<span class="suave">—</span>'}</td>
        <td>${c.responsavel ? esc(c.responsavel) : '<a href="equipe-chamado.php?id=' + c.id + '" class="suave">Sem responsável</a>'}</td>
        <td>${alerta || `<span class="suave">${Number(c.dias_aberto) ? textoDias(c.dias_aberto) : 'hoje'}</span>`}</td>
        <td class="suave">${relativo(c.ultima_acao_em || c.criado_em)}</td>
      </tr>`; }).join('') + '</tbody></table>';
    const paginas = Math.ceil(d.total / d.por_pagina);
    document.getElementById('paginas').innerHTML = paginas > 1
      ? `<button class="btn sec" ${d.pagina <= 1 ? 'disabled' : ''} data-pag="${d.pagina - 1}">Anterior</button><button class="btn sec" ${d.pagina >= paginas ? 'disabled' : ''} data-pag="${d.pagina + 1}">Próxima</button>`
      : '';
  } catch (e) {
    box.innerHTML = `<div class="vazio">${esc(e.message)}</div>`;
  }
}

document.getElementById('filtros').addEventListener('submit', ev => { ev.preventDefault(); filtro.pagina = 1; carregar(); });
document.getElementById('lista').addEventListener('click', ev => {
  const b = ev.target.closest('[data-ordem]');
  if (!b) return;
  const k = b.dataset.ordem;
  filtro.dir = filtro.ordem === k ? (filtro.dir === 'asc' ? 'desc' : 'asc') : COLUNAS.find(([c]) => c === k)[2];
  filtro.ordem = k; filtro.pagina = 1; carregar();
});
document.getElementById('escopos').addEventListener('click', ev => {
  const b = ev.target.closest('button[data-escopo]');
  if (!b) return;
  filtro.escopo = b.dataset.escopo; filtro.pagina = 1; marcarEscopo(); carregar();
});
document.getElementById('tagHoje').addEventListener('click', () => { filtro.periodo = ''; filtro.pagina = 1; carregar(); });
document.getElementById('tagIdade').addEventListener('click', () => { filtro.idade = ''; filtro.pagina = 1; carregar(); });
document.getElementById('tagResolvem').addEventListener('click', () => { filtro.resolvem = ''; filtro.pagina = 1; carregar(); });
document.getElementById('paginas').addEventListener('click', ev => {
  const p = ev.target.dataset?.pag;
  if (p) { filtro.pagina = Number(p); carregar(); }
});

// Resposta nova do cliente (aviso de helpdesk.js): atualiza a lista para mostrar o destaque
let respostasVistas = null;
document.addEventListener('respostas-cliente', ev => {
  const chave = ev.detail.map(r => r.id + '@' + r.em).join(',');
  if (respostasVistas !== null && chave !== respostasVistas) carregar();
  respostasVistas = chave;
});

iniciar().catch(e => { document.getElementById('lista').innerHTML = `<div class="vazio">${esc(e.message)}</div>`; });
</script>
<?php rodape(); ?>
