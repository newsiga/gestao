<?php
/**
 * Horas (13/12/2026): horas apontadas no mês, para o consultor acompanhar as próprias
 * e o administrador conferir as de qualquer consultor (fechamento dos consultores).
 * Dados: horas-dados.php.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login('equipe');

topo('Horas', 'horas');
?>
<div class="linha-topo">
  <div><h1>Horas</h1><div class="suave" id="resumo"><?= eh_admin() ? 'Horas apontadas pela equipe no mês.' : 'As suas horas apontadas no mês.' ?></div></div>
</div>

<form class="cartao filtros" id="filtros">
  <label>Mês<input type="month" name="mes" id="fMes" required></label>
  <?php if (eh_admin()): ?><label>Consultor<select name="consultor_id" id="fConsultor"></select></label><?php endif; ?>
  <button type="submit" class="btn">Ver</button>
  <a class="btn sec" id="baixar" href="#">Baixar planilha (CSV)</a>
</form>

<div class="kpis" id="kpis"></div>

<div class="horas-grade" id="grupos"></div>

<section class="tabela-box"><div id="lista"><div class="vazio">Carregando…</div></div></section>

<script>
const hm = m => { m = Number(m) || 0; return `${Math.floor(m / 60)}h${String(m % 60).padStart(2, '0')}`; };
const filtroH = { mes: parametroUrl('mes') || new Date().toISOString().slice(0, 7), consultor_id: parametroUrl('consultor_id') || '' };
let carregouConsultores = false;

/* Soma minutos por uma chave e devolve [nome, minutos] do maior para o menor. */
function agrupar(lista, chave) {
  const m = new Map();
  lista.forEach(a => m.set(a[chave], (m.get(a[chave]) || 0) + Number(a.minutos)));
  return [...m.entries()].sort((x, y) => y[1] - x[1]);
}
function blocoGrupo(titulo, pares, total) {
  return `<section class="cartao painel-bloco"><div class="bloco-cab"><h2>${titulo}</h2></div>
    <table class="t"><tbody>${pares.map(([nome, min]) => `<tr><td>${esc(nome)}</td>
      <td class="num"><strong>${hm(min)}</strong></td><td class="num suave">${Math.round(min * 100 / Math.max(1, total))}%</td></tr>`).join('')}</tbody></table></section>`;
}

async function carregar() {
  const qs = new URLSearchParams(filtroH);
  document.getElementById('baixar').href = 'horas-dados.php?' + qs + '&formato=csv';
  history.replaceState(null, '', '?' + qs);
  const box = document.getElementById('lista');
  box.innerHTML = '<div class="vazio">Carregando…</div>';
  try {
    const d = await getJson('horas-dados.php?' + qs);
    if (d.admin && !carregouConsultores) {
      document.getElementById('fConsultor').innerHTML = opcoes(d.consultores.map(c => ({ id: c.id, nome: c.nome + (c.status === 'ativo' ? '' : ' (inativo)') })), filtroH.consultor_id, 'Todos');
      carregouConsultores = true;
    }
    const ap = d.apontamentos;
    const total = ap.reduce((s, a) => s + Number(a.minutos), 0);
    const chamados = new Set(ap.map(a => a.chamado_id)).size;
    const todos = d.admin && !d.consultor_id;
    let kpis = `<div class="kpi"><span class="kpi-n">${hm(total)}</span><span class="kpi-r">Total no mês</span></div>
      <div class="kpi"><span class="kpi-n">${chamados}</span><span class="kpi-r">Chamados</span></div>
      <div class="kpi"><span class="kpi-n">${ap.length}</span><span class="kpi-r">Apontamentos</span></div>`;
    if (d.admin) {
      const semCobrar = ap.filter(a => !Number(a.cobrar_cliente)).reduce((s, a) => s + Number(a.minutos), 0);
      kpis += `<div class="kpi"><span class="kpi-n">${hm(semCobrar)}</span><span class="kpi-r">Em chamados sem cobrar do cliente</span></div>`;
    }
    document.getElementById('kpis').innerHTML = kpis;

    document.getElementById('grupos').innerHTML = ap.length
      ? (todos ? blocoGrupo('Por consultor', agrupar(ap, 'consultor'), total) : '')
        + blocoGrupo('Por cliente', agrupar(ap, 'empresa'), total)
        + blocoGrupo('Por tipo de hora', agrupar(ap, 'tipo_hora'), total)
      : '';

    if (!ap.length) { box.innerHTML = '<div class="vazio">Nenhuma hora apontada neste mês.</div>'; return; }
    box.innerHTML = `<table class="t"><thead><tr>
        <th scope="col">Data</th><th scope="col">Horário</th><th scope="col" class="num">Horas</th>
        ${todos ? '<th scope="col">Consultor</th>' : ''}<th scope="col">Cliente</th><th scope="col">Chamado</th><th scope="col">Tipo de hora</th>
        ${d.admin ? '<th scope="col">Cobrar</th>' : ''}
      </tr></thead><tbody>` + ap.map(a => `<tr>
        <td>${dataHora(a.data)}</td>
        <td class="suave">${String(a.inicio || '').slice(0, 5)}–${String(a.fim || '').slice(0, 5)}</td>
        <td class="num"><strong>${hm(a.minutos)}</strong></td>
        ${todos ? `<td>${esc(a.consultor)}</td>` : ''}
        <td>${esc(a.empresa)}</td>
        <td><a href="equipe-chamado.php?id=${a.chamado_id}">#${a.chamado_id}</a> ${esc(a.assunto)}</td>
        <td>${esc(a.tipo_hora)}</td>
        ${d.admin ? `<td>${Number(a.cobrar_cliente) ? 'Sim' : '<span class="suave">Não</span>'}</td>` : ''}
      </tr>`).join('') + `</tbody><tfoot><tr><td colspan="2"><strong>Total</strong></td><td class="num"><strong>${hm(total)}</strong></td><td colspan="${3 + (todos ? 1 : 0) + (d.admin ? 1 : 0)}"></td></tr></tfoot></table>`;
  } catch (e) {
    box.innerHTML = `<div class="vazio">${esc(e.message)}</div>`;
  }
}

document.getElementById('fMes').value = filtroH.mes;
document.getElementById('filtros').addEventListener('submit', ev => {
  ev.preventDefault();
  filtroH.mes = document.getElementById('fMes').value || filtroH.mes;
  const sel = document.getElementById('fConsultor');
  filtroH.consultor_id = sel ? sel.value : '';
  carregar();
});
carregar();
</script>
<?php rodape(); ?>
