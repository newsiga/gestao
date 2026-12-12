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
  <a class="btn" href="cliente-novo.php">+ Novo chamado</a>
</div>

<div class="cartoes">
  <div class="cartao"><div class="rotulo">Pendentes</div><div class="numero" id="nPend">–</div><div class="suave" id="nPendDet"></div></div>
  <div class="cartao"><div class="rotulo">Abertos hoje</div><div class="numero" id="nHoje">–</div></div>
  <div class="cartao"><div class="rotulo">Resolvidos aguardando sua aprovação</div><div class="numero" id="nAprov">–</div><div class="suave">Concorde ou não com a solução</div></div>
</div>

<section class="tabela-box">
  <div class="abas" id="abas">
    <button type="button" data-aba="pendentes" class="ativa">Pendentes</button>
    <button type="button" data-aba="aprovacao">Aguardando minha aprovação</button>
    <button type="button" data-aba="encerrados">Encerrados</button>
    <button type="button" data-aba="todos">Todos</button>
  </div>
  <div id="lista"><div class="vazio">Carregando…</div></div>
</section>

<script>
avisoChamadoAberto('cliente-chamado.php');
let aba = 'pendentes';

async function carregarPainel() {
  try {
    const d = await getJson('painel-dados.php');
    document.getElementById('nPend').textContent = d.pendentes;
    document.getElementById('nPendDet').textContent = `${d.novos} novo(s) · ${d.em_atendimento} em atendimento · ${d.aguardando} aguardando você`;
    document.getElementById('nHoje').textContent = d.abertos_hoje;
    document.getElementById('nAprov').textContent = d.aguardando_aprovacao;
  } catch (e) { /* os números ficam com traço; a lista mostra o erro */ }
}

async function carregarLista() {
  const box = document.getElementById('lista');
  box.innerHTML = '<div class="vazio">Carregando…</div>';
  try {
    const d = await getJson('listar-chamados.php?aba=' + aba);
    if (!d.chamados.length) { box.innerHTML = '<div class="vazio">Nenhum chamado aqui.</div>'; return; }
    box.innerHTML = `<table class="t"><thead><tr>
        <th scope="col">Nº</th><th scope="col">Assunto</th><th scope="col">Serviço · Categoria</th>
        <th scope="col">Responsável</th><th scope="col">Status</th><th scope="col">Última ação</th>
      </tr></thead><tbody>` + d.chamados.map(c => `<tr>
        <td class="suave">${c.id}</td>
        <td><a class="assunto" href="cliente-chamado.php?id=${c.id}">${esc(c.assunto)}</a></td>
        <td class="suave">${esc([c.servico, c.categoria].filter(Boolean).join(' · '))}</td>
        <td>${c.responsavel ? esc(c.responsavel) : '<span class="suave">A definir</span>'}</td>
        <td>${chipStatus(c.status, c.status === 'aguardando' ? 'Aguardando seu retorno' : c.status_rotulo)}</td>
        <td class="suave">${dataHora(c.ultima_acao_em || c.criado_em, true)}</td>
      </tr>`).join('') + '</tbody></table>';
  } catch (e) {
    box.innerHTML = `<div class="vazio">${esc(e.message)}</div>`;
  }
}

document.getElementById('abas').addEventListener('click', ev => {
  const b = ev.target.closest('button[data-aba]');
  if (!b) return;
  aba = b.dataset.aba;
  document.querySelectorAll('#abas button').forEach(x => x.classList.toggle('ativa', x === b));
  carregarLista();
});

carregarPainel();
carregarLista();
</script>
<?php rodape(); ?>
