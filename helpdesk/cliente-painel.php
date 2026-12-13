<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login();
if (eh_equipe()) { header('Location: /equipe-painel.php'); exit; }

$primeiroNome = explode(' ', usuario()['nome'])[0];
topo('Chamados', 'painel');
?>
<div class="linha-topo">
  <div>
    <h1>Olá, <?= htmlspecialchars($primeiroNome) ?></h1>
    <div class="suave">Acompanhe e abra seus chamados.</div>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <button type="button" class="btn sec oculto" id="btnAvisos">🔔 Avisos <span class="badge oculto" id="nAvisos"></span></button>
    <a class="btn" href="cliente-novo.php">+ Novo chamado</a>
  </div>
</div>
<div class="aviso-novo oculto" id="avisoNovo" role="status"></div>
<dialog class="dlg-avisos" id="dlgAvisos" aria-labelledby="dlgTitulo">
  <div class="dlg-cab"><h2 id="dlgTitulo">Avisos da Newsiga</h2><button type="button" class="btn-mini" data-fechar-dlg aria-label="Fechar">✕</button></div>
  <div id="dlgCorpo"></div>
  <div class="dlg-rodape"><button type="button" class="btn" data-fechar-dlg>Entendi</button></div>
</dialog>

<div class="cartoes">
  <div class="cartao clicavel" data-ir="pendentes" role="button" tabindex="0"><div class="rotulo">Pendentes</div><div class="numero" id="nPend">–</div><div class="suave" id="nPendDet"></div></div>
  <div class="cartao clicavel" data-ir="hoje" role="button" tabindex="0"><div class="rotulo">Abertos hoje</div><div class="numero" id="nHoje">–</div><div class="suave">Inclui cancelados</div></div>
  <div class="cartao clicavel" data-ir="aprovacao" role="button" tabindex="0"><div class="rotulo">Resolvidos aguardando sua aprovação</div><div class="numero" id="nAprov">–</div><div class="suave">Concorde ou não com a solução</div></div>
</div>

<section class="tabela-box">
  <div class="abas" id="abas">
    <button type="button" data-aba="pendentes" class="ativa">Pendentes</button>
    <button type="button" data-aba="aprovacao">Aguardando minha aprovação</button>
    <button type="button" data-aba="encerrados">Encerrados</button>
    <button type="button" data-aba="todos">Todos</button>
    <button type="button" class="filtro-tag oculto" id="tagHoje" title="Remover este filtro" style="margin:6px 0 6px auto;min-height:36px;padding:6px 12px">Abertos hoje ✕</button>
  </div>
  <div id="lista"><div class="vazio">Carregando…</div></div>
</section>

<script>
avisoChamadoAberto('cliente-chamado.php');
let aba = 'pendentes', hoje = false;

/* Mural como notificação (Felipe, 12/12/2026): aviso novo aparece numa faixa discreta;
   depois de lido fica guardado no botão "Avisos". Lidos ficam marcados neste navegador. */
let avisos = [];
const VE_EMPRESA = <?= !empty(usuario()['ve_chamados_empresa']) ? 'true' : 'false' ?>, EU_ID = <?= (int) usuario()['id'] ?>;
const CHAVE_LIDOS = 'hd_avisos_lidos_<?= (int) usuario()['id'] ?>';
const lidos = () => { try { return JSON.parse(localStorage.getItem(CHAVE_LIDOS)) || []; } catch (e) { return []; } };
const naoLidos = () => avisos.filter(a => !lidos().includes(Number(a.id)));
function htmlAviso(a) {
  return `<article class="aviso-cliente${lidos().includes(Number(a.id)) ? '' : ' novo'}">
      <h3>${esc(a.titulo)}</h3><div class="suave mini">${dataHora(a.criado_em, true)}</div>
      ${a.texto ? `<p>${esc(a.texto).replace(/\n/g, '<br>')}</p>` : ''}
      <div class="aviso-links">${Number(a.tem_arquivo) ? `<a href="baixar-aviso.php?id=${a.id}" target="_blank" rel="noopener">📎 ${esc(a.arquivo_nome)}</a>` : ''}${a.link ? `<a href="${esc(a.link)}" target="_blank" rel="noopener">🔗 Abrir link</a>` : ''}</div>
    </article>`;
}
function desenharAvisos() {
  const novos = naoLidos();
  document.getElementById('btnAvisos').classList.toggle('oculto', !avisos.length);
  const n = document.getElementById('nAvisos');
  n.textContent = novos.length; n.classList.toggle('oculto', !novos.length);
  const faixa = document.getElementById('avisoNovo');
  faixa.classList.toggle('oculto', !novos.length);
  faixa.innerHTML = novos.length ? `<span>📢 ${novos.length === 1 ? 'Novo aviso da Newsiga: <strong>' + esc(novos[0].titulo) + '</strong>' : `Você tem <strong>${novos.length} avisos novos</strong> da Newsiga`}</span>
      <button type="button" class="btn-mini" data-abrir-avisos>Ler</button>` : '';
}
function abrirAvisos() {
  const novos = naoLidos();
  document.getElementById('dlgCorpo').innerHTML = (novos.length ? novos : avisos).map(htmlAviso).join('')
    + (novos.length && avisos.length > novos.length ? '<div class="suave mini" style="margin-top:8px">Os avisos já lidos ficam no botão Avisos.</div>' : '');
  document.getElementById('dlgAvisos').showModal();
}
document.addEventListener('click', ev => {
  if (ev.target.closest('[data-abrir-avisos]') || ev.target.closest('#btnAvisos')) { abrirAvisos(); return; }
  if (ev.target.closest('[data-fechar-dlg]')) document.getElementById('dlgAvisos').close();
});
document.getElementById('dlgAvisos').addEventListener('close', () => {
  // Fechou o aviso: marca todos os exibidos como lidos
  localStorage.setItem(CHAVE_LIDOS, JSON.stringify([...new Set([...lidos(), ...avisos.map(a => Number(a.id))])]));
  desenharAvisos();
});

async function carregarPainel() {
  try {
    const d = await getJson('painel-dados.php');
    document.getElementById('nPend').textContent = d.pendentes;
    document.getElementById('nPendDet').textContent = `${d.novos} novo(s) · ${d.em_atendimento} em atendimento · ${d.aguardando} aguardando você`;
    document.getElementById('nHoje').textContent = d.abertos_hoje;
    document.getElementById('nAprov').textContent = d.aguardando_aprovacao;
    avisos = d.avisos || [];
    desenharAvisos();
  } catch (e) { /* os números ficam com traço; a lista mostra o erro */ }
}

async function carregarLista() {
  const box = document.getElementById('lista');
  box.innerHTML = '<div class="vazio">Carregando…</div>';
  try {
    const d = await getJson('listar-chamados.php?' + (hoje ? 'aba=todos&periodo=hoje' : 'aba=' + aba));
    if (!d.chamados.length) { box.innerHTML = '<div class="vazio">Nenhum chamado aqui.</div>'; return; }
    // Perfil de gestão (vê os chamados da empresa toda): coluna com o dono do chamado (Felipe, 13/12/2026)
    box.innerHTML = `<table class="t"><thead><tr>
        <th scope="col">Nº</th><th scope="col">Assunto</th>${VE_EMPRESA ? '<th scope="col">Solicitante</th>' : ''}<th scope="col">Serviço · Categoria</th>
        <th scope="col">Responsável</th><th scope="col">Status</th><th scope="col">Última ação</th>
      </tr></thead><tbody>` + d.chamados.map(c => `<tr>
        <td class="suave">${c.id}</td>
        <td><a class="assunto" href="cliente-chamado.php?id=${c.id}">${esc(c.assunto)}</a></td>
        ${VE_EMPRESA ? `<td>${Number(c.solicitante_id) === EU_ID ? '<strong>Você</strong>' : esc(c.solicitante)}${c.departamento ? `<div class="suave mini">${esc(c.departamento)}</div>` : ''}</td>` : ''}
        <td class="suave">${esc([c.servico, c.categoria].filter(Boolean).join(' · '))}</td>
        <td>${c.responsavel ? esc(c.responsavel) : '<span class="suave">A definir</span>'}</td>
        <td>${chipStatus(c.status, rotuloCliente(c))}</td>
        <td class="suave">${dataHora(c.ultima_acao_em || c.criado_em, true)}</td>
      </tr>`).join('') + '</tbody></table>';
  } catch (e) {
    box.innerHTML = `<div class="vazio">${esc(e.message)}</div>`;
  }
}

function irPara(novaAba, soHoje) {
  aba = novaAba; hoje = soHoje;
  document.querySelectorAll('#abas button[data-aba]').forEach(x => x.classList.toggle('ativa', !hoje && x.dataset.aba === aba));
  document.getElementById('tagHoje').classList.toggle('oculto', !hoje);
  carregarLista();
}

document.getElementById('abas').addEventListener('click', ev => {
  if (ev.target.id === 'tagHoje') { irPara('pendentes', false); return; }
  const b = ev.target.closest('button[data-aba]');
  if (b) irPara(b.dataset.aba, false);
});

/* Cards clicáveis: abrem a lista correspondente (Felipe, 12/12/2026) */
function clicouCard(ev) {
  const c = ev.target.closest('[data-ir]');
  if (!c || (ev.type === 'keydown' && ev.key !== 'Enter' && ev.key !== ' ')) return;
  ev.preventDefault();
  if (c.dataset.ir === 'hoje') irPara('todos', true); else irPara(c.dataset.ir, false);
  document.getElementById('abas').scrollIntoView({ behavior: 'smooth', block: 'start' });
}
document.querySelector('.cartoes').addEventListener('click', clicouCard);
document.querySelector('.cartoes').addEventListener('keydown', clicouCard);

carregarPainel();
carregarLista();
</script>
<?php rodape(); ?>
