/* Helpers comuns das telas do Helpdesk (mesmo modelo de obras/obras.js). */

const STATUS = { novo: 'Novo', em_atendimento: 'Em atendimento', aguardando: 'Aguardando', resolvido: 'Resolvido', fechado: 'Fechado', cancelado: 'Cancelado' };
const JUSTIFICATIVAS = { retorno_cliente: 'Retorno do cliente', chamado_totvs: 'Chamado TOTVS' };
const URGENCIAS = { baixa: 'Baixa', media: 'Média', alta: 'Alta', urgente: 'Urgente' };
/* Aguardando o cliente (justificativa vazia = chamados antigos, também cliente). */
function aguardaCliente(c) { return c.status === 'aguardando' && (!c.justificativa || c.justificativa === 'retorno_cliente'); }
/* Rótulo do status no portal: "Aguardando seu retorno" para o dono do chamado; o gestor que vê
   os chamados da empresa toda lê de quem é a vez ("Aguardando retorno de Fulano") (Felipe, 13/12/2026). */
function rotuloCliente(c) {
  if (!aguardaCliente(c)) return c.status_rotulo || STATUS[c.status];
  const eu = Number(document.querySelector('meta[name="eu"]')?.content);
  return !c.solicitante_id || Number(c.solicitante_id) === eu ? 'Aguardando seu retorno'
    : 'Aguardando retorno de ' + String(c.solicitante || '').split(' ')[0];
}
/* Chave do status na tela da equipe: separa os dois Aguardando. */
function chaveStatus(c) { return c.status === 'aguardando' && c.justificativa === 'chamado_totvs' ? 'aguardando_totvs' : c.status; }

/** Esqueleto de carregamento (barras cinza que brilham) no lugar do "Carregando…". */
function esqueleto(linhas = 6) {
  const larguras = [[46, 14, 12, 16], [38, 14, 10, 18], [52, 12, 14, 12], [41, 16, 12, 14]];
  let h = '<div class="esqueleto" aria-busy="true"><span class="sr">Carregando…</span>';
  for (let i = 0; i < linhas; i++) {
    h += '<div class="esq-linha">' + larguras[i % 4].map(w => `<span class="esq-barra" style="width:${w}%"></span>`).join('') + '</div>';
  }
  return h + '</div>';
}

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
  const totvs = status === 'aguardando' && /TOTVS/.test(rotulo || '');
  return `<span class="chip ${esc(status)}${totvs ? ' totvs' : ''}">${esc(rotulo || STATUS[status] || status)}</span>`;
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
/* Texto em base64 (UTF-8). */
function base64Texto(texto) {
  let bin = '';
  new TextEncoder().encode(texto).forEach(b => bin += String.fromCharCode(b));
  return btoa(bin);
}

/* Os campos de texto vão juntos, em JSON e base64, no campo _dados (api.php abre): o firewall da
   hospedagem recusa (406) formulário com SQL, código HTML ou "|" (16/12/2026). Arquivos vão como sempre. */
async function postar(url, dados) {
  const fd = new FormData();
  const campos = {};
  const ehArquivo = v => v instanceof Blob;
  for (const [k, v] of Object.entries(dados)) {
    if (Array.isArray(v)) {
      v.filter(ehArquivo).forEach(item => fd.append(k + '[]', item));
      const textos = v.filter(item => !ehArquivo(item));
      if (textos.length || !v.length) campos[k] = textos.map(item => String(item ?? ''));
    } else if (ehArquivo(v)) {
      fd.append(k, v);
    } else {
      campos[k] = v === null || v === undefined ? '' : String(v);
    }
  }
  fd.append('_dados', base64Texto(JSON.stringify(campos)));
  const r = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF': csrf() } });
  return tratarResposta(r);
}

/* Limite de cada anexo (parâmetro anexo_max_mb), avisado já na escolha do arquivo (Fernando, 16/12/2026). */
function anexoMaxMb() { return Number(document.querySelector('meta[name="anexo-max-mb"]')?.content) || 20; }
document.addEventListener('change', ev => {
  const t = ev.target;
  if (t.type !== 'file' || !t.files?.length) return;
  const max = anexoMaxMb(), todos = [...t.files], grandes = todos.filter(f => f.size > max * 1048576);
  if (!t.multiple) {
    if (!grandes.length) return;
    alert(grandes.map(f => `"${f.name}" tem ${tamanhoLegivel(f.size)}.`).join('\n') + `\n\nO limite de cada anexo é ${max} MB. Escolha outro arquivo.`);
    t.value = '';
    return;
  }
  // Campo de vários anexos: cada escolha soma à lista (anexosAcumulados, abaixo)
  if (grandes.length) {
    alert(grandes.map(f => `"${f.name}" tem ${tamanhoLegivel(f.size)}.`).join('\n') + `\n\nO limite de cada anexo é ${max} MB. ${grandes.length > 1 ? 'Esses ficaram' : 'Esse ficou'} de fora${grandes.length < todos.length ? '; os demais foram anexados' : ''}.`);
  }
  acumularAnexos(t, todos.filter(f => f.size <= max * 1048576));
}, true);

/* ---- Vários anexos, escolhidos aos poucos (Armando, 18/12/2026) ----
   Por padrão, escolher arquivos de novo troca a seleção anterior. Nos campos com "multiple",
   cada escolha soma à lista, que aparece com o nome, o tamanho e um × para retirar cada arquivo.
   As telas enviam arquivosEscolhidos(input) no lugar de input.files. */
const ANEXOS_MAX = 10; // o mesmo ANEXO_MAX_POR_ACAO de anexos.php
function arquivosEscolhidos(input) { return input?._anexos ? [...input._anexos] : []; }
function acumularAnexos(input, novos) {
  const lista = input._anexos || [];
  const chave = f => f.name + '|' + f.size + '|' + f.lastModified;
  novos.forEach(f => { if (!lista.some(g => chave(g) === chave(f))) lista.push(f); });
  if (lista.length > ANEXOS_MAX) {
    alert(`São no máximo ${ANEXOS_MAX} arquivos por envio. Ficaram os ${ANEXOS_MAX} primeiros.`);
    lista.length = ANEXOS_MAX;
  }
  input._anexos = lista;
  input.value = '';   // libera escolher de novo o mesmo arquivo, se ele for retirado
  desenharAnexos(input);
}
function desenharAnexos(input) {
  const lista = input._anexos || [];
  const rotulo = input.closest('label');
  let box = input._lista;
  if (!box || !box.isConnected) {
    box = document.createElement('div');
    box.className = 'anexos-escolhidos';
    box._input = input;
    // Botão de anexar numa linha com o Enviar: a lista vai acima da linha; campo comum: abaixo do campo
    if (rotulo?.classList.contains('tk-anexar')) rotulo.parentElement.before(box); else (rotulo || input).after(box);
    input._lista = box;
  }
  box.innerHTML = lista.map((f, i) => `<span class="anexo-escolhido"><span aria-hidden="true">📎</span> ${esc(f.name)} <span class="suave">${tamanhoLegivel(f.size)}</span>`
    + `<button type="button" data-tirar-anexo="${i}" aria-label="Retirar ${esc(f.name)}" title="Retirar">×</button></span>`).join('');
  box.classList.toggle('oculto', !lista.length);
  const n = rotulo?.querySelector('#nArquivos');
  if (n) n.textContent = lista.length ? `${lista.length} arquivo${lista.length > 1 ? 's' : ''} · anexar mais` : 'Anexar arquivos';
}
document.addEventListener('click', ev => {
  const b = ev.target.closest('[data-tirar-anexo]');
  if (!b) return;
  const input = b.closest('.anexos-escolhidos')._input;
  input._anexos.splice(Number(b.dataset.tirarAnexo), 1);
  desenharAnexos(input);
});
document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-anexo-max]').forEach(el => { el.textContent = anexoMaxMb(); }));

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

/* "há 5 min", "há 3 h", "há 2 dias" a partir de 'AAAA-MM-DD hh:mm:ss'. */
function relativo(dt) {
  if (!dt) return '';
  const [d, h] = String(dt).split(' ');
  const [a, m, di] = d.split('-').map(Number);
  const [hh, mm] = (h || '0:0').split(':').map(Number);
  const min = Math.max(0, Math.round((Date.now() - new Date(a, m - 1, di, hh, mm)) / 60000));
  if (min < 1) return 'agora';
  if (min < 60) return `há ${min} min`;
  if (min < 60 * 24) return `há ${Math.floor(min / 60)} h`;
  const dias = Math.floor(min / 1440);
  return `há ${dias} dia${dias > 1 ? 's' : ''}`;
}
function iniciais(nome) { return String(nome || '?').split(/\s+/).filter(Boolean).slice(0, 2).map(p => p[0]).join('').toUpperCase(); }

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

/* ---- Aviso de resposta do cliente, como no Movidesk (Felipe, 13/12/2026) ----
   As telas da equipe consultam novidades.php a cada minuto. Resposta nova em ticket do
   usuário (ou sem responsável) toca um som, mostra um aviso e o número no menu Tickets e
   no título da aba. A marca some quando o responsável abre o ticket (chamado-dados.php).
   Chamado novo sem responsável (Felipe, 18/12/2026): avisa toda a equipe, com som próprio
   (três notas subindo), aviso e selo laranja no menu, até alguém assumir o chamado.
   O navegador só libera som depois do primeiro clique ou tecla na página: até lá, o aviso
   sonoro fica pendente e toca no primeiro clique. */
const RESP_CHAVE = 'hd_respostas_avisadas', NOVOS_CHAVE = 'hd_novos_avisados', RESP_INTERVALO = 60000;
const TITULO_PAGINA = document.title;
let somCtx = null, somPendente = null;
function chipRespondeu(c) {
  return c.cliente_respondeu_em ? `<span class="chip respondeu" title="Cliente respondeu em ${dataHora(c.cliente_respondeu_em)}"><span aria-hidden="true">💬</span> Cliente respondeu</span>` : '';
}
function lerAvisados(chave) { try { return JSON.parse(localStorage.getItem(chave)) || {}; } catch (e) { return {}; } }
function liberarSom() {
  try {
    somCtx = somCtx || new (window.AudioContext || window.webkitAudioContext)();
    if (somCtx.state === 'suspended') somCtx.resume().then(() => { if (somPendente) avisarNovidades(somPendente); });
  } catch (e) { /* navegador sem áudio: fica só o aviso visual */ }
  pedirPermissaoNotificacao();
}
document.addEventListener('pointerdown', liberarSom);
document.addEventListener('keydown', liberarSom);
/* Pop-up do Windows (notificação do navegador, Felipe, 18/12/2026): aparece quando o helpdesk
   não está em foco (navegador minimizado ou atrás de outro programa). A permissão é pedida no
   primeiro clique numa tela da equipe, porque o navegador só pergunta depois de um gesto. */
function pedirPermissaoNotificacao() {
  if (!document.getElementById('abasTickets')) return; // só nas telas da equipe
  if (!('Notification' in window) || Notification.permission !== 'default') return;
  try { Notification.requestPermission(); } catch (e) { /* navegador antigo: fica sem o pop-up */ }
}
function notificarSistema(titulo, itens, urlVarios) {
  if (!itens.length || !('Notification' in window) || Notification.permission !== 'granted' || document.hasFocus()) return false;
  try {
    const n = new Notification(titulo, {
      body: itens.slice(0, 3).map(r => `#${r.id} · ${r.assunto} (${r.empresa})`).join('\n') + (itens.length > 3 ? `\ne mais ${itens.length - 3}` : ''),
      tag: 'hd-' + itens.map(r => r.id).join('-'),
      icon: 'favicon.svg',
    });
    n.onclick = () => { window.focus(); location.href = itens.length === 1 ? 'equipe-chamado.php?id=' + itens[0].id : urlVarios; n.close(); };
    return true;
  } catch (e) { return false; }
}
/* Sons gerados pelo navegador (sem arquivo): "ding-dong" para resposta do cliente,
   três notas subindo para chamado novo. */
const SOM_RESPOSTA = [[988, 0], [740, 0.2]];
const SOM_NOVO = [[659, 0], [880, 0.16], [1175, 0.32]];
function tocarAviso(notas = SOM_RESPOSTA) {
  if (!somCtx || somCtx.state !== 'running') return false;
  const t0 = somCtx.currentTime;
  notas.forEach(([freq, atraso]) => {
    const o = somCtx.createOscillator(), g = somCtx.createGain();
    o.type = 'sine'; o.frequency.value = freq;
    g.gain.setValueAtTime(0.0001, t0 + atraso);
    g.gain.exponentialRampToValueAtTime(0.3, t0 + atraso + 0.02);
    g.gain.exponentialRampToValueAtTime(0.0001, t0 + atraso + 0.6);
    o.connect(g).connect(somCtx.destination);
    o.start(t0 + atraso); o.stop(t0 + atraso + 0.65);
  });
  return true;
}
/* Som + aviso na tela das respostas e dos chamados novos ainda não avisados neste navegador;
   só marca como avisados se o som tocou ou se o pop-up do Windows apareceu (ele tem som próprio).
   Havendo chamado novo, toca o som de chamado novo. */
function avisarNovidades(d) {
  const respAvisadas = lerAvisados(RESP_CHAVE), novosAvisados = lerAvisados(NOVOS_CHAVE);
  const respostas = d.respostas.filter(r => respAvisadas[r.id] !== r.em);
  const novos = d.novos.filter(c => novosAvisados[c.id] !== c.em);
  if (!respostas.length && !novos.length) { somPendente = null; return; }
  const tocou = tocarAviso(novos.length ? SOM_NOVO : SOM_RESPOSTA);
  const popNovos = notificarSistema(novos.length > 1 ? `🆕 ${novos.length} chamados novos sem responsável` : '🆕 Chamado novo sem responsável',
    novos, 'equipe-tickets.php?escopo=sem_responsavel');
  const popResp = notificarSistema('💬 Cliente respondeu', respostas, 'equipe-tickets.php?status=cliente_respondeu');
  if (!tocou && !popNovos && !popResp) { somPendente = d; return; }
  somPendente = null;
  const guardar = (chave, lista) => {
    const m = {};
    lista.forEach(r => { m[r.id] = r.em; });
    localStorage.setItem(chave, JSON.stringify(m));
  };
  guardar(RESP_CHAVE, d.respostas);
  guardar(NOVOS_CHAVE, d.novos);
  const itens = l => l.slice(0, 5).map(r =>
    `<a href="equipe-chamado.php?id=${r.id}">#${r.id} · ${esc(r.assunto)} <span class="suave">${esc(r.empresa)}</span></a>`).join('');
  let box = document.getElementById('avisoRespostas');
  if (!box) { box = document.createElement('div'); box.id = 'avisoRespostas'; box.className = 'aviso-resp'; box.setAttribute('role', 'status'); document.body.appendChild(box); }
  box.innerHTML = `<button type="button" aria-label="Fechar o aviso" data-fechar-aviso-resp>×</button>`
    + (novos.length ? `<strong>🆕 ${novos.length > 1 ? novos.length + ' chamados novos' : 'Chamado novo'} sem responsável</strong>` + itens(novos) : '')
    + (respostas.length ? `<strong${novos.length ? ' class="aviso-resp-sep"' : ''}>💬 Cliente respondeu</strong>` + itens(respostas) : '');
  box.classList.toggle('novo', novos.length > 0);
  box.classList.remove('oculto');
}
document.addEventListener('click', ev => { if (ev.target.closest('[data-fechar-aviso-resp]')) document.getElementById('avisoRespostas').classList.add('oculto'); });
/* Número no menu Tickets: um selo para respostas do cliente e outro, laranja, para chamados novos. */
function seloMenu(link, classes, n, titulo) {
  let b = link.querySelector('.' + classes.split(' ').join('.'));
  if (n && !b) { b = document.createElement('span'); b.className = classes; link.appendChild(b); }
  if (b) { b.textContent = n; b.title = titulo; b.classList.toggle('oculto', !n); }
}
async function vigiarRespostas() {
  let d;
  try { d = await getJson('novidades.php'); } catch (e) { return; }
  // O ticket aberto nesta tela já está sendo visto (a marca de resposta dele cai ao carregar)
  const fora = r => Number(r.id) !== Number(window.ticketAtual);
  d.respostas = (d.respostas || []).filter(fora);
  d.novos = (d.novos || []).filter(fora);
  const n = d.respostas.length, nNovos = d.novos.length;
  document.title = (n + nNovos ? `(${n + nNovos}) ` : '') + TITULO_PAGINA;
  const link = document.querySelector('.topo nav a[href^="equipe-tickets.php"]');
  if (link) {
    seloMenu(link, 'badge-resp', n, `${n} ticket(s) com resposta do cliente`);
    seloMenu(link, 'badge-novo', nNovos, `${nNovos} chamado(s) novo(s) sem responsável`);
    link.href = n ? 'equipe-tickets.php?status=cliente_respondeu' : nNovos ? 'equipe-tickets.php?escopo=sem_responsavel' : 'equipe-tickets.php';
  }
  avisarNovidades(d);
  document.dispatchEvent(new CustomEvent('novidades-equipe', { detail: d }));
}
/* Assinatura das novidades, para o painel e a lista recarregarem só quando algo mudou. */
function chaveNovidades(d) {
  return d.respostas.map(r => r.id + '@' + r.em).join(',') + '|' + d.novos.map(c => c.id).join(',');
}
document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('abasTickets')) return; // só nas telas da equipe
  vigiarRespostas();
  setInterval(vigiarRespostas, RESP_INTERVALO);
});

/* ---- Bloco de código (17/12/2026) ----
   Trecho entre linhas com ``` vira bloco em fonte de largura fixa (texto_para_html); na exibição,
   cada bloco ganha o botão Copiar. O botão "Código" das telas foi tirado a pedido do Felipe (17/12). */
function prepararCodigos(raiz) {
  raiz.querySelectorAll('pre.codigo:not([data-copiar])').forEach(pre => {
    pre.dataset.copiar = '1';
    const texto = pre.textContent;
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'copiar-codigo'; b.textContent = 'Copiar';
    b.addEventListener('click', async () => {
      try { await navigator.clipboard.writeText(texto); b.textContent = 'Copiado!'; }
      catch (e) { b.textContent = 'Não copiou'; }
      setTimeout(() => { b.textContent = 'Copiar'; }, 1600);
    });
    pre.appendChild(b);
  });
}
new MutationObserver(() => prepararCodigos(document)).observe(document.documentElement, { childList: true, subtree: true });

/* ---- Prints colados no corpo da mensagem (Felipe, 12/12/2026) ----
   Ctrl+V de uma imagem num textarea com data-colar-prints: a imagem vira anexo
   e o texto recebe a marca [print-...png] no ponto do cursor. Ao exibir a ação,
   corpoComPrints() troca a marca pela imagem, no meio do texto. */
const PRINTS = [];
const ANEXO_LIMITE_MB = 20;
function doisDig(n) { return String(n).padStart(2, '0'); }
function nomePrint() {
  const d = new Date();
  return `print-${d.getFullYear()}${doisDig(d.getMonth() + 1)}${doisDig(d.getDate())}-${doisDig(d.getHours())}${doisDig(d.getMinutes())}${doisDig(d.getSeconds())}-${PRINTS.length + 1}.png`;
}
document.addEventListener('paste', ev => {
  const ta = ev.target;
  if (!ta.matches || !ta.matches('textarea[data-colar-prints]')) return;
  const imagens = [...(ev.clipboardData?.items || [])].filter(i => i.kind === 'file' && i.type.startsWith('image/'));
  if (!imagens.length) return;
  ev.preventDefault();
  let marcas = '';
  imagens.forEach(item => {
    const blob = item.getAsFile();
    if (!blob) return;
    if (blob.size > ANEXO_LIMITE_MB * 1048576) { alert(`A imagem colada passa de ${ANEXO_LIMITE_MB} MB.`); return; }
    const nome = nomePrint();
    PRINTS.push({ nome, arquivo: new File([blob], nome, { type: blob.type || 'image/png' }), url: URL.createObjectURL(blob) });
    marcas += `\n[${nome}]\n`;
  });
  if (!marcas) return;
  const ini = ta.selectionStart, fim = ta.selectionEnd;
  ta.value = ta.value.slice(0, ini) + marcas + ta.value.slice(fim);
  ta.selectionStart = ta.selectionEnd = ini + marcas.length;
  ta.dispatchEvent(new Event('input', { bubbles: true }));
  desenharPrints(ta);
});
/* Miniaturas dos prints colados, logo abaixo do campo de texto. */
function desenharPrints(ta) {
  if (!ta) return;
  let box = ta.parentElement.querySelector(':scope > .prints-colados');
  if (!box) { box = document.createElement('div'); box.className = 'prints-colados'; ta.insertAdjacentElement('afterend', box); }
  const vivos = PRINTS.filter(p => ta.value.includes(`[${p.nome}]`));
  box.innerHTML = vivos.map(p => `<figure><img src="${p.url}" alt="Print colado"><figcaption>${esc(p.nome)}</figcaption>
      <button type="button" data-tirar-print="${esc(p.nome)}" aria-label="Remover ${esc(p.nome)}">×</button></figure>`).join('')
    // Enquanto se escreve, o print é só a marca no texto: o aviso evita achar que ele foi como anexo (Armando, 18/12/2026)
    + (vivos.length ? `<p class="prints-dica">${vivos.length > 1 ? 'Os prints aparecem' : 'O print aparece'} no meio do texto, no lugar de [print-…], quando a mensagem for enviada (na tela e no e-mail).</p>` : '');
  box.classList.toggle('oculto', !vivos.length);
}
document.addEventListener('click', ev => {
  const b = ev.target.closest('[data-tirar-print]');
  if (!b) return;
  const nome = b.dataset.tirarPrint;
  const ta = b.closest('.prints-colados').parentElement.querySelector(':scope > textarea[data-colar-prints]');
  const i = PRINTS.findIndex(p => p.nome === nome);
  if (i >= 0) { URL.revokeObjectURL(PRINTS[i].url); PRINTS.splice(i, 1); }
  if (ta) { ta.value = ta.value.split(`\n[${nome}]\n`).join('\n').split(`[${nome}]`).join(''); ta.dispatchEvent(new Event('input', { bubbles: true })); desenharPrints(ta); }
});
/* Arquivos a enviar: só os prints cuja marca ainda está no texto. */
function printsParaEnviar(ta) { return PRINTS.filter(p => ta && ta.value.includes(`[${p.nome}]`)).map(p => p.arquivo); }
function limparPrints() { PRINTS.forEach(p => URL.revokeObjectURL(p.url)); PRINTS.length = 0; document.querySelectorAll('.prints-colados').forEach(b => { b.innerHTML = ''; b.classList.add('oculto'); }); }
/* Corpo da ação com as imagens no lugar das marcas; os demais anexos vão para a lista. */
function corpoComPrints(html, anexos) {
  const resto = [];
  (anexos || []).forEach(a => {
    const marca = `[${esc(a.nome_original)}]`;
    if (/^image\/(png|jpeg|gif|webp)$/.test(a.mime || 'image/png') && /^(print-[\w-]+\.png|imagem-\d+-\d+\.(png|jpg|gif|webp))$/.test(a.nome_original) && html.includes(marca)) {
      html = html.split(marca).join(`<a class="print-inline" href="baixar-anexo.php?id=${a.id}" target="_blank" rel="noopener"><img src="baixar-anexo.php?id=${a.id}" alt="Print ${esc(a.nome_original)}" loading="lazy"></a>`);
    } else resto.push(a);
  });
  return html + htmlAnexos(resto);
}

/* ---- Em cópia (Felipe, 13/12/2026) ----
   Cliente e equipe incluem ou tiram e-mails em cópia pelo próprio ticket (ticket extenso que
   passa a envolver outros colaboradores). Quem está em cópia recebe os e-mails do chamado.
   Depois de gravar, recarrega a tela pela função carregar() da página. */
function htmlCopias(chamadoId, copias, podeAlterar) {
  return `<div class="copias-box" data-copias="${chamadoId}" data-lista="${esc(copias.join(', '))}">
    <div class="copias-lista">${copias.length ? copias.map(esc).join('<br>') : '<span class="suave">Ninguém</span>'}</div>
    ${podeAlterar ? `<button type="button" class="link" data-alterar-copias>${copias.length ? 'Incluir ou retirar' : 'Incluir e-mails em cópia'}</button>` : ''}
  </div>`;
}
document.addEventListener('click', async ev => {
  const box = ev.target.closest('[data-copias]');
  if (!box) return;
  if (ev.target.closest('[data-alterar-copias]')) {
    box.innerHTML = `<label class="campo copias-campo"><span class="ajuda">E-mails separados por vírgula (até 10). Eles recebem os e-mails deste chamado.</span>
        <textarea rows="3" data-copias-texto>${esc(box.dataset.lista)}</textarea></label>
      <div class="copias-msg suave oculto" role="alert"></div>
      <div class="copias-botoes"><button type="button" class="btn-mini" data-cancelar-copias>Cancelar</button><button type="button" class="btn" data-salvar-copias>Salvar</button></div>`;
    box.querySelector('textarea').focus();
  } else if (ev.target.closest('[data-cancelar-copias]')) {
    const lista = box.dataset.lista ? box.dataset.lista.split(', ') : [];
    box.outerHTML = htmlCopias(box.dataset.copias, lista, true);
  } else if (ev.target.closest('[data-salvar-copias]')) {
    const btn = ev.target.closest('[data-salvar-copias]');
    btn.disabled = true;
    try {
      await postar('salvar-copias.php', { chamado_id: box.dataset.copias, copias: box.querySelector('[data-copias-texto]').value });
      if (typeof carregar === 'function') carregar();
    } catch (e) {
      const m = box.querySelector('.copias-msg');
      m.textContent = e.message; m.classList.remove('oculto'); m.style.color = 'var(--erro)';
      btn.disabled = false;
    }
  }
});
