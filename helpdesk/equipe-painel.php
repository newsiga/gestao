<?php
/**
 * Painel da equipe (novo, 12/12/2026). Foco na idade dos chamados, para nenhum
 * ticket ficar esquecido com um consultor. Versão anterior: tag Git
 * helpdesk-antes-painel-novo.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login('equipe');

$primeiroNome = explode(' ', usuario()['nome'])[0];
topo('Painel', 'painel');
?>
<div class="painel-cab">
  <div>
    <h1>Olá, <?= htmlspecialchars($primeiroNome) ?></h1>
    <p class="painel-frase" id="frase">Carregando…</p>
  </div>
  <a class="btn" href="cliente-novo.php">+ Abrir para um cliente</a>
</div>

<div class="kpis" id="kpis"></div>

<div class="painel-grade">
  <section class="cartao painel-bloco">
    <div class="bloco-cab">
      <h2>Chamados pendentes</h2>
      <div class="abas abas-mini" role="tablist" aria-label="De quem">
        <button type="button" role="tab" data-lista="meus" class="ativa" aria-selected="true">Meus</button>
        <button type="button" role="tab" data-lista="todos" aria-selected="false">Todos</button>
      </div>
    </div>
    <p class="suave bloco-sub">Do mais novo para o mais antigo. Novos e em atendimento abertos há 15 dias ou mais ficam destacados: precisam ser finalizados ou ter um próximo passo combinado com o cliente.</p>
    <ol class="antigos" id="antigos"><li class="vazio">Carregando…</li></ol>
    <a class="bloco-link" id="verAntigos" href="equipe-tickets.php?escopo=meus">Ver todos na lista →</a>
  </section>

  <div class="painel-coluna">
    <section class="cartao painel-bloco">
      <div class="bloco-cab"><h2>Abertos por serviço</h2></div>
      <div class="barras" id="servicos"></div>
    </section>
    <section class="cartao painel-bloco">
      <div class="bloco-cab"><h2>Ranking da equipe</h2></div>
      <div id="carga"></div>
    </section>
  </div>
</div>

<div class="painel-duas">
  <section class="cartao painel-bloco"><div class="bloco-cab"><h2>Acessos dos clientes</h2><a class="bloco-link" href="equipe-acessos.php">Abrir →</a></div>
    <input type="search" id="buscaAcesso" class="busca-mini" placeholder="Buscar cliente…" aria-label="Buscar cliente nos acessos">
    <ul class="lista-acessos" id="acessos"></ul></section>
  <section class="cartao painel-bloco"><div class="bloco-cab"><h2>E-mails para revisão</h2></div>
    <div id="emails"></div></section>
</div>

<script>
const ehAdminPainel = <?= eh_admin() ? 'true' : 'false' ?>;
let painel = null, listaAtual = 'meus';

function kpi(rotulo, n, href, extra = '') {
  return `<a class="kpi ${extra}" href="${href}"><span class="kpi-n">${n}</span><span class="kpi-r">${rotulo}</span></a>`;
}

function htmlAntigos() {
  const lista = listaAtual === 'meus' ? painel.antigos_meus : painel.antigos_todos;
  // Idade só conta com o chamado na mão da Newsiga (Novo ou Em atendimento); aguardando cliente não alerta
  const idade = c => ['novo', 'em_atendimento'].includes(c.status) ? Number(c.dias_aberto) : 0;
  if (!lista.length) return `<li class="vazio">${listaAtual === 'meus' ? 'Você não tem chamados pendentes.' : 'Nenhum chamado pendente.'}</li>`;
  return lista.map(c => `<li class="${idade(c) >= IDADE_CRITICO ? 'velho critico' : idade(c) >= IDADE_ATENCAO ? 'velho' : ''}${c.cliente_respondeu_em ? ' respondeu' : ''}">
      <a href="equipe-chamado.php?id=${c.id}">
        <span class="antigo-txt">
          <span class="antigo-tit">#${c.id} · ${esc(c.assunto)} ${chipRespondeu(c)}</span>
          <span class="suave">${esc(c.empresa)} · ${Number(c.dias_parado) ? "parado há " + textoDias(c.dias_parado) : "última ação hoje"}${listaAtual === 'todos' ? ' · ' + (c.responsavel ? esc(c.responsavel) : '<strong>sem responsável</strong>') : ''}</span>
        </span>
        <span class="antigo-dir">${alertaIdade(idade(c))}${chipStatus(c.status, c.status_rotulo)}</span>
      </a>
    </li>`).join('');
}

function render() {
  const k = painel.kpi;
  const frase = !k.meus ? 'Você não tem chamados pendentes.'
    : `Você tem <strong>${k.meus} chamado${k.meus > 1 ? 's' : ''} pendente${k.meus > 1 ? 's' : ''}</strong>. O mais antigo está aberto há <strong class="${k.meu_mais_antigo >= IDADE_ATENCAO ? 'txt-critico' : ''}">${textoDias(k.meu_mais_antigo)}</strong>.`;
  document.getElementById('frase').innerHTML = frase;

  document.getElementById('kpis').innerHTML =
    // Ordem dos cards definida pelo Felipe (12/12/2026)
    kpi('Em aberto', k.em_aberto, 'equipe-tickets.php') +
    kpi('Sem responsável', k.sem_responsavel, 'equipe-tickets.php?escopo=sem_responsavel', k.sem_responsavel ? 'atencao' : '') +
    kpi('Aguardando cliente', k.aguardando, 'equipe-tickets.php?status=aguardando_cliente&ordem=parados') +
    kpi('Abertos hoje', k.abertos_hoje, 'equipe-tickets.php?status=todos&periodo=hoje') +
    kpi(`Abertos há ${k.dias_critico}+ dias`, k.mais_antigos, `equipe-tickets.php?idade=${k.dias_critico}&ordem=antigos`, k.mais_antigos ? 'alerta' : '') +
    kpi('Resolvem sozinhos amanhã', k.resolvem_amanha, 'equipe-tickets.php?status=aguardando_cliente&ordem=parados');

  document.getElementById('antigos').innerHTML = htmlAntigos();
  document.getElementById('verAntigos').href = `equipe-tickets.php?escopo=${listaAtual}`;

  const total = painel.por_servico.reduce((s, x) => s + Number(x.n), 0);
  const max = Math.max(1, ...painel.por_servico.map(x => Number(x.n)));
  document.getElementById('servicos').innerHTML = painel.por_servico.length ? painel.por_servico.map(s => {
    const n = Number(s.n), pct = Math.round(n * 100 / Math.max(1, total));
    const nome = s.servico_id ? `<a href="equipe-tickets.php?servico_id=${s.servico_id}">${esc(s.nome)}</a>` : esc(s.nome);
    return `<div class="barra">
        <div class="barra-cab"><span>${nome}</span><span><strong>${n}</strong> <span class="suave">· ${pct}%</span></span></div>
        <div class="barra-trilho" aria-hidden="true"><div class="barra-cheia" style="width:${Math.max(4, n * 100 / max)}%"></div></div>
      </div>`;
  }).join('') : '<div class="vazio">Nenhum chamado pendente.</div>';

  // Ranking da equipe (Felipe, 12/12/2026): pendentes, novo, em atendimento, atrasados e resolvidos no mês
  // Coluna estreita: cabeçalhos curtos, com o nome completo no title
  const cab = (curto, longo) => `<th scope="col" title="${longo}"><abbr title="${longo}">${curto}</abbr></th>`;
  document.getElementById('carga').innerHTML = `<table class="t ranking">
      <thead><tr><th scope="col">#</th><th scope="col">Consultor</th>${cab('Resolv.', 'Resolvidos no mês')}${cab('Pend.', 'Pendentes')}${cab('Novo', 'Novo')}${cab('Atend.', 'Em atendimento')}${cab('Atras.', 'Atrasados (15+ dias)')}</tr></thead>
      <tbody>${painel.carga.map((c, i) => `<tr>
        <td class="rk-pos${i < 3 && Number(c.resolvidos_mes) ? ' top' : ''}">${i < 3 && Number(c.resolvidos_mes) ? `<span class="medalha" role="img" aria-label="${i + 1}º lugar" title="${i + 1}º lugar em resolvidos no mês">${['🥇', '🥈', '🥉'][i]}</span>` : `${i + 1}º`}</td>
        <td><a class="rk-nome" href="equipe-tickets.php?responsavel_id=${c.id}"><span class="avatar" aria-hidden="true">${esc(iniciais(c.nome))}</span><span>${esc(c.nome)}</span></a></td>
        <td>${Number(c.resolvidos_mes) ? `<strong class="txt-ok">${c.resolvidos_mes}</strong>` : '<span class="suave">0</span>'}</td>
        <td><strong>${c.pendentes}</strong></td>
        <td>${Number(c.novos) || '<span class="suave">0</span>'}</td>
        <td>${Number(c.em_atendimento) || '<span class="suave">0</span>'}</td>
        <td>${Number(c.antigos) ? `<span class="alerta-idade">${c.antigos}</span>` : '<span class="suave">—</span>'}</td>
      </tr>`).join('')}</tbody></table>`;

  desenharAcessosPainel();
  document.getElementById('emails').innerHTML = (painel.emails_revisao
    ? `<strong>${painel.emails_revisao}</strong> resposta(s) de cliente aguardando revisão`
    : '<span class="suave">Nenhuma resposta aguardando revisão.</span>')
    + (ehAdminPainel ? ' · <a href="admin-emails.php">abrir E-mails</a>' : '');
}

function desenharAcessosPainel() {
  const q = (document.getElementById('buscaAcesso').value || '').trim().toLowerCase();
  const lista = painel.acessos.filter(e => !q || e.nome.toLowerCase().includes(q));
  document.getElementById('acessos').innerHTML = lista.length ? lista.map(e => `<li><a href="equipe-acessos.php?empresa_id=${e.id}">
      <span>🔑 ${esc(e.nome)}</span><span class="suave">${Number(e.n) ? e.n + ' acesso' + (e.n > 1 ? 's' : '') : 'nenhum'}</span></a></li>`).join('')
    : '<li class="suave">Nenhuma empresa.</li>';
}
document.getElementById('buscaAcesso').addEventListener('input', () => painel && desenharAcessosPainel());

document.querySelector('.abas-mini').addEventListener('click', ev => {
  const b = ev.target.closest('button[data-lista]');
  if (!b || !painel) return;
  listaAtual = b.dataset.lista;
  document.querySelectorAll('.abas-mini button').forEach(x => { x.classList.toggle('ativa', x === b); x.setAttribute('aria-selected', x === b); });
  document.getElementById('antigos').innerHTML = htmlAntigos();
  document.getElementById('verAntigos').href = `equipe-tickets.php?escopo=${listaAtual}`;
});

function carregarPainel() {
  getJson('painel-dados.php')
    .then(d => { painel = d; render(); })
    .catch(e => { document.getElementById('kpis').innerHTML = `<div class="vazio">${esc(e.message)}</div>`; });
}
carregarPainel();
// Resposta nova do cliente (aviso de helpdesk.js): recarrega para mostrar o destaque
let respostasVistas = null;
document.addEventListener('respostas-cliente', ev => {
  const chave = ev.detail.map(r => r.id + '@' + r.em).join(',');
  if (respostasVistas !== null && chave !== respostasVistas) carregarPainel();
  respostasVistas = chave;
});
</script>
<?php rodape(); ?>
