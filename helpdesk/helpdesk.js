/* Helpers comuns das telas do Helpdesk (mesmo modelo de obras/obras.js). */

const STATUS = { novo: 'Novo', em_atendimento: 'Em atendimento', aguardando: 'Aguardando', resolvido: 'Resolvido', fechado: 'Fechado', cancelado: 'Cancelado' };
const JUSTIFICATIVAS = { retorno_cliente: 'Retorno do cliente' };
const URGENCIAS = { baixa: 'Baixa', media: 'Média', alta: 'Alta' };

function esc(v) {
  return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

/* "2026-12-11 10:42:00" -> "11/12/2026 10:42" (curto: "11/12 10:42") */
function dataHora(iso, curto) {
  if (!iso) return '';
  const [d, h] = String(iso).split(/[ T]/);
  const [a, m, dia] = d.split('-');
  const hora = (h || '').slice(0, 5);
  return (curto ? `${dia}/${m}` : `${dia}/${m}/${a}`) + (hora ? ' ' + hora : '');
}

function chipStatus(status, rotulo) {
  return `<span class="chip ${esc(status)}">${esc(rotulo || STATUS[status] || status)}</span>`;
}

function opcoes(lista, selecionado, vazio, campoId = 'id', campoNome = 'nome') {
  let html = vazio !== undefined ? `<option value="">${esc(vazio)}</option>` : '';
  for (const item of lista) {
    const id = item[campoId];
    html += `<option value="${esc(id)}"${String(id) === String(selecionado ?? '') ? ' selected' : ''}>${esc(item[campoNome])}</option>`;
  }
  return html;
}

function opcoesMapa(mapa, selecionado, vazio) {
  return opcoes(Object.entries(mapa).map(([id, nome]) => ({ id, nome })), selecionado, vazio);
}

function csrf() {
  return document.querySelector('meta[name="csrf"]')?.content || '';
}

function mensagemErro(d) {
  if (!d) return 'Falha na comunicação com o servidor.';
  return (d.erro || 'Falha no servidor.') + (d.detalhe ? ' (' + d.detalhe + ')' : '');
}

async function tratarResposta(r) {
  if (r.status === 401) { location.href = '/login.php?voltar=' + encodeURIComponent(location.pathname + location.search); throw new Error('Sessão encerrada.'); }
  let d = {};
  try { d = await r.json(); } catch (e) { /* resposta não-JSON */ }
  if (!r.ok || !d.sucesso) throw new Error(mensagemErro(d));
  return d;
}

async function getJson(url) {
  return tratarResposta(await fetch(url, { credentials: 'same-origin' }));
}

/* POST de campos simples; arquivos (File) também podem ir em "dados", inclusive em lista. */
async function postar(url, dados) {
  const fd = new FormData();
  for (const [k, v] of Object.entries(dados)) {
    if (Array.isArray(v)) v.forEach(item => fd.append(k + '[]', item));
    else fd.append(k, v ?? '');
  }
  const r = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF': csrf() } });
  return tratarResposta(r);
}

function tamanhoLegivel(bytes) {
  return bytes >= 1048576 ? (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
}

/* Lista de anexos de uma ação, com link de download protegido. */
function htmlAnexos(anexos) {
  if (!anexos || !anexos.length) return '';
  return '<div class="anexos">' + anexos.map(a =>
    `<a href="baixar-anexo.php?id=${a.id}" target="_blank" rel="noopener">${esc(a.nome_original)} · ${tamanhoLegivel(a.tamanho)}</a>`
  ).join('') + '</div>';
}

function parametroUrl(nome) {
  return new URLSearchParams(location.search).get(nome);
}

function alerta(el, msg, tipo = 'erro') {
  el.className = 'aviso ' + tipo;
  el.textContent = msg;
  el.classList.remove('oculto');
}

/* Aviso "chamado registrado" nas listas, depois de abrir um chamado (?aberto=N). */
function avisoChamadoAberto(urlChamado) {
  const n = Number(parametroUrl("aberto"));
  if (!n) return;
  const div = document.createElement("div");
  div.className = "aviso verde";
  div.setAttribute("role", "status");
  div.innerHTML = `<strong>Chamado #${n} registrado.</strong> <a href="${urlChamado}?id=${n}">Abrir o chamado</a>`;
  document.querySelector(".wrap").prepend(div);
  history.replaceState(null, "", location.pathname);
}

/* Idade dos chamados (painel novo, 12/12/2026): até 7 dias normal, 8 a 29 atenção, 30 ou mais crítico. */
// Faixas de idade (Felipe, 12/12/2026): até 14 dias normal, 15 a 29 atenção, 30+ crítico
const IDADE_ATENCAO = 15, IDADE_CRITICO = 30;
function textoDias(d) {
  d = Number(d) || 0;
  return d === 0 ? 'hoje' : d === 1 ? '1 dia' : `${d} dias`;
}
/* Alerta de chamado antigo: só a partir de 15 dias aberto (Felipe, 12/12/2026). */
function alertaIdade(d) {
  d = Number(d);
  if (!(d >= IDADE_ATENCAO)) return '';
  return `<span class="alerta-idade${d >= IDADE_CRITICO ? ' critico' : ''}"><span aria-hidden="true">⚠</span> aberto há ${d} dias</span>`;
}
/* Dias corridos desde uma data 'AAAA-MM-DD hh:mm:ss' até hoje. */
function diasDesde(dt) {
  if (!dt) return 0;
  const [a, m, d] = String(dt).slice(0, 10).split('-').map(Number);
  const hoje = new Date(); hoje.setHours(0, 0, 0, 0);
  return Math.round((hoje - new Date(a, m - 1, d)) / 86400000);
}

function chipIdade(d) {
  d = Number(d) || 0;
  const cls = d >= IDADE_CRITICO ? 'critico' : d >= IDADE_ATENCAO ? 'atencao' : 'ok';
  return `<span class="idade ${cls}">${textoDias(d)}</span>`;
}

/* Abas de tickets abertos, como no Movidesk (Felipe, 12/12/2026). Só para a equipe.
   Ficam guardadas neste navegador; cada ticket aberto entra como aba e o × fecha. */
const ABAS_CHAVE = 'hd_abas_tickets', ABAS_MAX = 12;
function abasTickets() { try { return JSON.parse(localStorage.getItem(ABAS_CHAVE)) || []; } catch (e) { return []; } }
function salvarAbas(l) { localStorage.setItem(ABAS_CHAVE, JSON.stringify(l.slice(-ABAS_MAX))); }
function registrarAbaTicket(idTk, titulo) {
  const l = abasTickets();
  const a = l.find(x => x.id === idTk);
  if (a) a.titulo = titulo; else l.push({ id: idTk, titulo });
  salvarAbas(l);
  desenharAbas(idTk);
}
function desenharAbas(atual) {
  const bar = document.getElementById('abasTickets');
  if (!bar) return;
  const l = abasTickets();
  bar.classList.toggle('oculto', !l.length);
  bar.innerHTML = l.map(a => `<div class="aba-tk${a.id === atual ? ' ativa' : ''}">
      <a href="equipe-chamado.php?id=${a.id}" title="#${a.id} · ${esc(a.titulo)}"${a.id === atual ? ' aria-current="page"' : ''}><strong>#${a.id}</strong> ${esc(a.titulo)}</a>
      <button type="button" data-fechar-aba="${a.id}" aria-label="Fechar a aba do ticket ${a.id}">×</button>
    </div>`).join('');
}
document.addEventListener('click', ev => {
  const b = ev.target.closest('[data-fechar-aba]');
  if (!b) return;
  const idTk = Number(b.dataset.fecharAba);
  const l = abasTickets();
  const i = l.findIndex(a => a.id === idTk);
  if (i >= 0) l.splice(i, 1);
  salvarAbas(l);
  localStorage.removeItem('hd_rascunho_' + idTk);
  if (idTk === window.ticketAtual) {
    const prox = l[i] || l[i - 1];
    location.href = prox ? 'equipe-chamado.php?id=' + prox.id : 'equipe-tickets.php';
  } else desenharAbas(window.ticketAtual);
});
document.addEventListener('DOMContentLoaded', () => desenharAbas(window.ticketAtual));
