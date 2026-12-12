<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login('equipe');

$primeiroNome = explode(' ', usuario()['nome'])[0];
topo('Painel', 'painel');
?>
<div>
  <h1>Olá, <?= htmlspecialchars($primeiroNome) ?></h1>
  <div class="suave">Clique em um número para abrir a lista de tickets já filtrada.</div>
</div>

<div class="cartoes" id="contadores" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr))"><div class="vazio">Carregando…</div></div>
<div class="cartoes" id="extras" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr))"></div>

<script>
function blocoContador(titulo, escopo, n) {
  const link = (status, texto) => `<a href="equipe-tickets.php?escopo=${escopo}&status=${status}" style="text-decoration:none">${texto}</a>`;
  return `<section class="cartao" style="display:flex;flex-direction:column;gap:14px">
    <h2 style="padding-bottom:10px;border-bottom:2px solid var(--primaria);margin:0">${titulo}</h2>
    <div style="display:flex;justify-content:space-between;gap:16px">
      <div style="display:flex;flex-direction:column;gap:6px">
        ${link('pendentes', `<strong style="font-size:20px;color:var(--texto)">${n.pendentes} pendentes</strong>`)}
        ${link('novo', `${n.novos} novos`)}
        ${link('em_atendimento', `${n.em_atendimento} em atendimento`)}
        ${link('aguardando', `${n.aguardando} aguardando cliente`)}
      </div>
      <div style="min-width:100px;text-align:center;border:1px solid var(--borda);border-radius:10px;padding:10px">
        <div style="font-size:38px;font-weight:300;line-height:1">${n.abertos_hoje}</div>
        <div style="font-size:13px;font-weight:600;margin-top:6px">abertos hoje</div>
      </div>
    </div>
  </section>`;
}

async function carregar() {
  try {
    const d = await getJson('painel-dados.php');
    document.getElementById('contadores').innerHTML =
      blocoContador('Meus tickets', 'meus', d.meus) +
      blocoContador('Tickets da minha equipe' + (d.minhas_equipes ? ` <span class="suave">· ${esc(d.minhas_equipes)}</span>` : ''), 'equipe', d.equipe) +
      blocoContador('Tickets de todos os consultores', 'todos', d.todos);

    const avisos = d.avisos.length ? d.avisos.map(a => `<div style="border:1px solid var(--linha);border-radius:10px;padding:12px 14px">
        <strong>${esc(a.titulo)}</strong>${a.texto ? `<div class="suave" style="margin-top:4px">${esc(a.texto)}</div>` : ''}
        <div class="suave" style="display:flex;justify-content:space-between;font-size:12px;margin-top:6px"><span>${dataHora(a.criado_em)}</span><span>${esc(a.autor)}</span></div>
      </div>`).join('') : '<div class="suave">Nenhum aviso.</div>';

    document.getElementById('extras').innerHTML = `
      <section class="cartao" style="display:flex;flex-direction:column;gap:12px"><h2 style="margin:0">Mural de avisos</h2>${avisos}</section>
      <section class="cartao" style="display:flex;flex-direction:column;gap:12px"><h2 style="margin:0">E-mails para revisão</h2>
        <div>${d.emails_revisao} resposta(s) aguardando revisão</div><div class="suave">Disponível na fase 3 (e-mail).</div></section>
      <section class="cartao" style="display:flex;flex-direction:column;gap:12px"><h2 style="margin:0">Resolvem sozinhos amanhã</h2>
        <div>${d.resolvem_amanha} ticket(s) completam o prazo aguardando o cliente</div>
        <a href="equipe-tickets.php?status=aguardando" style="align-self:flex-end;font-weight:700;text-decoration:none">VER TICKETS</a></section>`;
  } catch (e) {
    document.getElementById('contadores').innerHTML = `<div class="vazio">${esc(e.message)}</div>`;
  }
}
carregar();
</script>
<?php rodape(); ?>
