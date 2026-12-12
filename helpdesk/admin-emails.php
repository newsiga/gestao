<?php
/**
 * E-mails (admin): respostas para revisão, todos os recebidos e a fila de envio
 * com prévia de cada e-mail. Mostra também o modo de envio (desligado, teste, produção).
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login('admin');

topo('E-mails', 'emails');
?>
<div class="linha-topo">
  <div><h1>E-mails</h1>
    <div class="suave">Respostas de clientes que precisam de decisão, tudo o que chegou e tudo o que o sistema enviou.</div></div>
</div>
<div id="modo" class="aviso info oculto"></div>
<div id="msg" class="oculto"></div>

<div class="cartao">
  <div class="abas" role="tablist">
    <button type="button" data-aba="revisao" class="ativa">Para revisão <span class="badge oculto" id="nRev"></span></button>
    <button type="button" data-aba="recebidos">Recebidos</button>
    <button type="button" data-aba="enviados">Enviados <span class="badge oculto" id="nErro"></span></button>
  </div>
  <div id="lista" class="tabela-box sem-borda"><div class="vazio">Carregando…</div></div>
</div>

<dialog id="dlg" class="dlg-email">
  <div class="dlg-cab"><strong id="dlgTitulo"></strong><button type="button" class="btn sec btn-mini" id="dlgFechar">Fechar</button></div>
  <div id="dlgCorpo"></div>
</dialog>

<script>
let aba = 'revisao', dados = null;
const ROT_REC = { processado: 'Gravado no chamado', em_revisao: 'Para revisão', descartado: 'Descartado', fechado_avisado: 'Chamado fechado: avisado', recebendo: 'Recebendo' };
const ROT_FILA = { pendente: 'Na fila', enviado: 'Enviado', erro: 'Erro', suspenso: 'Não enviado (desligado)', cancelado: 'Cancelado' };
const msg = document.getElementById('msg');

function linkChamado(id) { return id ? `<a href="equipe-chamado.php?id=${id}">#${id}</a>` : '<span class="suave">—</span>'; }

function desenharModo() {
  const el = document.getElementById('modo');
  const m = dados.modo;
  el.className = 'aviso ' + (m === 'producao' ? 'verde' : m === 'teste' ? 'info' : 'erro');
  el.innerHTML = m === 'producao' ? '<strong>Envio ligado (produção):</strong> os e-mails vão para os destinatários reais.'
    : m === 'teste' ? `<strong>Modo teste:</strong> todos os e-mails vão para <strong>${esc(dados.teste_para)}</strong>. Nenhum cliente recebe nada.`
    : '<strong>Envio desligado:</strong> os e-mails são montados e ficam em "Enviados" só para conferência; nada sai. Para ligar, ajuste EMAIL_MODO no config-helpdesk.php.';
  const nr = document.getElementById('nRev'), ne = document.getElementById('nErro');
  nr.textContent = dados.contadores.revisao; nr.classList.toggle('oculto', !dados.contadores.revisao);
  ne.textContent = dados.contadores.erro; ne.classList.toggle('oculto', !dados.contadores.erro);
}

function desenhar() {
  const box = document.getElementById('lista');
  if (!dados.lista.length) { box.innerHTML = `<div class="vazio">${aba === 'revisao' ? 'Nenhuma resposta aguardando revisão.' : 'Nada por aqui ainda.'}</div>`; return; }
  if (aba === 'enviados') {
    box.innerHTML = `<table><thead><tr><th>Quando</th><th>Tipo</th><th>Chamado</th><th>Para</th><th>Assunto</th><th>Situação</th><th></th></tr></thead><tbody>` +
      dados.lista.map(e => `<tr>
        <td class="suave">${dataHora(e.enviado_em || e.criado_em, true)}</td>
        <td>${esc(dados.tipos[e.tipo] || e.tipo)}</td><td>${linkChamado(e.chamado_id)}</td>
        <td>${esc(e.para)}${e.cc ? `<div class="suave mini">cc ${esc(e.cc)}</div>` : ''}</td>
        <td>${esc(e.assunto)}</td>
        <td><span class="chip-fila ${e.status}">${ROT_FILA[e.status] || e.status}</span>${e.erro && e.status !== 'enviado' ? `<div class="suave mini" title="${esc(e.erro)}">${esc(String(e.erro).slice(0, 80))}</div>` : ''}
          ${e.status === 'pendente' && e.enviar_apos ? `<div class="suave mini">sai ${dataHora(e.enviar_apos, true)}</div>` : ''}</td>
        <td class="acoes-linha"><button type="button" class="btn sec btn-mini" data-ver-fila="${e.id}">Ver</button>
          ${e.status === 'erro' ? `<button type="button" class="btn sec btn-mini" data-reenviar="${e.id}">Reenviar</button>` : ''}
          ${e.status === 'pendente' ? `<button type="button" class="btn perigo btn-mini" data-cancelar="${e.id}">Cancelar</button>` : ''}</td>
      </tr>`).join('') + '</tbody></table>';
  } else {
    box.innerHTML = `<table><thead><tr><th>Recebido</th><th>De</th><th>Assunto</th><th>Chamado</th><th>Situação</th><th></th></tr></thead><tbody>` +
      dados.lista.map(e => `<tr>
        <td class="suave">${dataHora(e.recebido_em, true)}</td>
        <td>${esc(e.remetente)}</td>
        <td>${esc(e.assunto || '(sem assunto)')}<div class="suave mini">${esc(e.trecho || '')}</div></td>
        <td>${linkChamado(e.chamado_id)}</td>
        <td><span class="chip-rec ${e.status}">${ROT_REC[e.status] || e.status}</span>${e.motivo ? `<div class="suave mini">${esc(e.motivo)}</div>` : ''}</td>
        <td><button type="button" class="btn sec btn-mini" data-ver-rec="${e.id}">${e.status === 'em_revisao' ? 'Revisar' : 'Ver'}</button></td>
      </tr>`).join('') + '</tbody></table>';
  }
}

async function carregar() {
  try {
    dados = await getJson('emails-dados.php?aba=' + aba);
    desenharModo(); desenhar();
  } catch (e) { alerta(msg, e.message); }
}

function abrirDlg(titulo, html) {
  document.getElementById('dlgTitulo').textContent = titulo;
  document.getElementById('dlgCorpo').innerHTML = html;
  document.getElementById('dlg').showModal();
}

async function verFila(id) {
  const { email: e } = await getJson('emails-dados.php?fila_id=' + id);
  abrirDlg(e.assunto, `<div class="email-meta"><div><strong>Para:</strong> ${esc(e.para)}${e.cc ? ` · <strong>Cc:</strong> ${esc(e.cc)}` : ''}</div>
      ${e.reply_to ? `<div><strong>Responder para:</strong> ${esc(e.reply_to)}</div>` : ''}
      ${e.erro ? `<div class="erro-txt"><strong>Erro:</strong> ${esc(e.erro)}</div>` : ''}</div>
    <iframe class="email-previa" sandbox="" title="Prévia do e-mail"></iframe>`);
  // srcdoc sem scripts (sandbox vazio): a prévia não executa nada
  document.querySelector('.email-previa').srcdoc = e.corpo_html;
}

async function verRecebido(id) {
  const { email: e } = await getJson('emails-dados.php?recebido_id=' + id);
  const revisar = e.status === 'em_revisao';
  abrirDlg(e.assunto || '(sem assunto)', `<div class="email-meta">
      <div><strong>De:</strong> ${esc(e.remetente)} · <strong>Para:</strong> ${esc(e.destinatario)}</div>
      <div><strong>Recebido:</strong> ${dataHora(e.recebido_em)} · <strong>Situação:</strong> ${ROT_REC[e.status] || e.status}${e.motivo ? ' · ' + esc(e.motivo) : ''}</div>
      ${e.anexos.length ? `<div><strong>Anexos:</strong> ${e.anexos.map(a => esc(a.nome) + (a.tamanho ? ' (' + tamanhoLegivel(a.tamanho) + ')' : '')).join(', ')}</div>` : ''}</div>
    <div class="email-texto"><div class="suave mini">Resposta (sem o histórico citado)</div>${esc(e.texto_resposta || '(vazia)').replace(/\n/g, '<br>')}</div>
    <details><summary class="suave">Ver o e-mail completo</summary><pre class="email-completo">${esc(e.texto_completo)}</pre></details>
    ${revisar ? `<form id="formRevisao" class="form-revisao">
        <label class="campo">Gravar no chamado nº<input type="number" name="chamado_id" min="1" value="${e.chamado_id || ''}" required></label>
        <div class="suave mini">Entra como ação pública, com os anexos. Se o remetente não for um usuário cliente, a ação mostra o e-mail dele.</div>
        <div class="botoes"><button type="submit" class="btn">Gravar no chamado</button>
          <button type="button" class="btn perigo" data-descartar="${e.id}">Descartar</button></div>
        <input type="hidden" name="recebido_id" value="${e.id}"></form>` : ''}`);
}

document.addEventListener('click', async ev => {
  const b = ev.target.closest('button');
  if (!b) return;
  try {
    if (b.dataset.aba) {
      aba = b.dataset.aba;
      document.querySelectorAll('.abas button').forEach(x => x.classList.toggle('ativa', x === b));
      await carregar();
    } else if (b.id === 'dlgFechar') document.getElementById('dlg').close();
    else if (b.dataset.verFila) await verFila(b.dataset.verFila);
    else if (b.dataset.verRec) await verRecebido(b.dataset.verRec);
    else if (b.dataset.reenviar) { await postar('emails-acao.php', { acao: 'reenviar', fila_id: b.dataset.reenviar }); alerta(msg, 'E-mail de volta à fila.', 'verde'); await carregar(); }
    else if (b.dataset.cancelar) {
      if (!confirm('Cancelar o envio deste e-mail?')) return;
      await postar('emails-acao.php', { acao: 'cancelar', fila_id: b.dataset.cancelar }); await carregar();
    } else if (b.dataset.descartar) {
      if (!confirm('Descartar este e-mail? Ele continua guardado em Recebidos.')) return;
      await postar('emails-acao.php', { acao: 'descartar', recebido_id: b.dataset.descartar });
      document.getElementById('dlg').close(); await carregar();
    }
  } catch (e) { alerta(msg, e.message); document.getElementById('dlg').close(); }
});

document.addEventListener('submit', async ev => {
  if (ev.target.getAttribute('id') !== 'formRevisao') return;
  ev.preventDefault();
  const f = ev.target, btn = f.querySelector('button[type=submit]');
  btn.disabled = true;
  try {
    const r = await postar('emails-acao.php', { acao: 'gravar', recebido_id: f.recebido_id.value, chamado_id: f.chamado_id.value });
    document.getElementById('dlg').close();
    alerta(msg, `Resposta gravada no chamado #${r.chamado_id}.`, 'verde');
    await carregar();
  } catch (e) { erroNoFormRevisao(f, e.message); }
  btn.disabled = false;
});
function erroNoFormRevisao(f, texto) {
  let el = f.querySelector('.form-erro');
  if (!el) { el = document.createElement('div'); el.className = 'form-erro'; f.appendChild(el); }
  el.textContent = texto;
}

if (parametroUrl('aba')) { aba = parametroUrl('aba'); document.querySelectorAll('.abas button').forEach(x => x.classList.toggle('ativa', x.dataset.aba === aba)); }
carregar();
</script>
<?php rodape(); ?>
