<?php
/**
 * Acessos dos clientes (equipe). Lista de empresas à esquerda; à direita, os acessos
 * da empresa escolhida. A senha só aparece ao clicar em Mostrar ou Copiar, e cada
 * clique fica registrado. Excluir e ver o registro: só admin.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login('equipe');

topo('Acessos dos clientes', 'acessos');
?>
<div class="linha-topo">
  <div><h1>Acessos dos clientes</h1>
    <div class="suave">Servidores, bancos, Protheus e VPN de cada cliente. Só a equipe vê. Cada senha exibida ou copiada fica registrada.</div></div>
</div>
<div id="msg" class="oculto"></div>

<div class="acessos-grade">
  <aside class="cartao acessos-empresas">
    <label class="sr" for="buscaEmpresa">Buscar empresa</label>
    <input type="search" id="buscaEmpresa" placeholder="Buscar empresa…" autocomplete="off">
    <ul id="listaEmpresas"><li class="suave">Carregando…</li></ul>
  </aside>
  <section id="painelAcessos"><div class="cartao vazio">Escolha uma empresa.</div></section>
</div>

<script>
const ehAdmin = <?= eh_admin() ? 'true' : 'false' ?>;
let empresas = [], empresaId = Number(parametroUrl('empresa_id')) || null, dadosEmp = null, editando = null;
const msg = document.getElementById('msg');

function desenharEmpresas() {
  const q = document.getElementById('buscaEmpresa').value.trim().toLowerCase();
  const lista = empresas.filter(e => !q || e.nome.toLowerCase().includes(q));
  document.getElementById('listaEmpresas').innerHTML = lista.length ? lista.map(e => `<li>
      <a href="?empresa_id=${e.id}" data-empresa="${e.id}" class="${Number(e.id) === empresaId ? 'ativa' : ''}">
        <span>${esc(e.nome)}</span><span class="n">${Number(e.n) || ''}</span></a></li>`).join('')
    : '<li class="suave">Nenhuma empresa.</li>';
}

function campoForm(a = {}) {
  const tipos = dadosEmp.tipos;
  return `<form class="cartao acesso-form" id="formAcesso">
      <h2>${a.id ? 'Alterar acesso' : 'Novo acesso'}</h2>
      <input type="hidden" name="id" value="${a.id ?? ''}">
      <div class="grade-campos">
        <label class="campo">Título<input type="text" name="titulo" required maxlength="150" value="${esc(a.titulo ?? '')}" placeholder="Ex.: SQL Server produção"></label>
        <label class="campo">Tipo<select name="tipo">${opcoesMapa(tipos, a.tipo || 'servidor')}</select></label>
        <label class="campo">Endereço / IP / URL<input type="text" name="endereco" maxlength="255" value="${esc(a.endereco ?? '')}" autocomplete="off"></label>
        <label class="campo">Usuário<input type="text" name="usuario" maxlength="150" value="${esc(a.usuario ?? '')}" autocomplete="off"></label>
        <label class="campo">Senha <span class="ajuda">${a.id && a.tem_senha ? 'Em branco mantém a atual.' : ''}</span>
          <input type="password" name="senha" maxlength="500" autocomplete="new-password"></label>
        ${a.id && a.tem_senha ? '<label class="check"><input type="checkbox" name="remover_senha" value="1"><span>Apagar a senha gravada</span></label>' : ''}
      </div>
      <label class="campo">Observações <span class="ajuda">Porta, instância, ambiente, como conectar. Também ficam criptografadas.</span>
        <textarea name="observacoes" rows="3" maxlength="5000">${esc(a.observacoes ?? '')}</textarea></label>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button class="btn" type="submit">${a.id ? 'Salvar' : 'Incluir'}</button>
        <button class="btn sec" type="button" data-cancelar>Cancelar</button>
      </div>
    </form>`;
}

function htmlAcesso(a) {
  const copiar = (txt, rot) => txt ? `<button type="button" class="btn-mini" data-copiar="${esc(txt)}" title="Copiar ${rot}">Copiar</button>` : '';
  return `<article class="cartao acesso" data-id="${a.id}">
    <header><div><span class="acesso-tipo">${esc(dadosEmp.tipos[a.tipo] || a.tipo)}</span><h3>${esc(a.titulo)}</h3></div>
      <div class="acesso-acoes"><button type="button" class="btn-mini" data-editar="${a.id}">Alterar</button>
        ${ehAdmin ? `<button type="button" class="btn-mini perigo" data-excluir="${a.id}">Excluir</button>` : ''}</div></header>
    <dl>
      ${a.endereco ? `<div><dt>Endereço</dt><dd><code>${esc(a.endereco)}</code>${copiar(a.endereco, 'endereço')}</dd></div>` : ''}
      ${a.usuario ? `<div><dt>Usuário</dt><dd><code>${esc(a.usuario)}</code>${copiar(a.usuario, 'usuário')}</dd></div>` : ''}
      ${a.tem_senha ? `<div><dt>Senha</dt><dd><code class="senha" id="senha-${a.id}">••••••••</code>
          <button type="button" class="btn-mini" data-ver-senha="${a.id}">Mostrar</button>
          <button type="button" class="btn-mini" data-copiar-senha="${a.id}">Copiar</button></dd></div>` : ''}
    </dl>
    ${a.observacoes ? `<div class="acesso-obs">${esc(a.observacoes).replace(/\n/g, '<br>')}</div>` : ''}
    ${a.erro_cripto ? '<div class="form-erro">Não foi possível ler as observações (chave diferente?).</div>' : ''}
    <div class="suave mini">Incluído por ${esc(a.criado_por)} em ${dataHora(a.criado_em, true)}${a.atualizado_em ? ` · alterado por ${esc(a.atualizado_por)} em ${dataHora(a.atualizado_em, true)}` : ''}</div>
  </article>`;
}

function desenharAcessos() {
  const box = document.getElementById('painelAcessos');
  if (!dadosEmp) { box.innerHTML = '<div class="cartao vazio">Escolha uma empresa.</div>'; return; }
  if (!dadosEmp.cripto_ok) {
    box.innerHTML = `<div class="cartao aviso">A chave de criptografia dos acessos ainda não foi configurada no servidor (ACESSOS_CHAVE no config-helpdesk.php). Até lá, não é possível gravar nem ler senhas.</div>`;
    return;
  }
  const lista = dadosEmp.acessos;
  box.innerHTML = `<div class="acessos-cab"><h2>${esc(dadosEmp.empresa.nome)}</h2>
      <div style="display:flex;gap:8px;flex-wrap:wrap">${ehAdmin ? '<button type="button" class="btn sec" data-log>Registro de uso</button>' : ''}
      <button type="button" class="btn" data-novo>+ Novo acesso</button></div></div>
    <div id="areaForm">${editando !== null ? campoForm(editando) : ''}</div>
    <div id="areaLog"></div>
    ${lista.length ? lista.map(htmlAcesso).join('') : '<div class="cartao vazio">Nenhum acesso cadastrado para esta empresa.</div>'}`;
}

async function carregarEmpresas() {
  const d = await getJson('acessos-dados.php');
  empresas = d.empresas;
  desenharEmpresas();
}
async function carregarAcessos() {
  if (!empresaId) { dadosEmp = null; desenharAcessos(); return; }
  try { dadosEmp = await getJson('acessos-dados.php?empresa_id=' + empresaId); desenharAcessos(); }
  catch (e) { alerta(msg, e.message); }
}

document.getElementById('buscaEmpresa').addEventListener('input', desenharEmpresas);
document.getElementById('listaEmpresas').addEventListener('click', ev => {
  const a = ev.target.closest('[data-empresa]');
  if (!a) return;
  ev.preventDefault();
  empresaId = Number(a.dataset.empresa); editando = null;
  history.replaceState(null, '', '?empresa_id=' + empresaId);
  desenharEmpresas(); carregarAcessos();
});

async function copiarTexto(txt) {
  try { await navigator.clipboard.writeText(txt); alerta(msg, 'Copiado.', 'verde'); }
  catch (e) { alerta(msg, 'Não foi possível copiar. Selecione e copie manualmente.'); }
}

document.getElementById('painelAcessos').addEventListener('click', async ev => {
  const t = ev.target;
  if (t.dataset.copiar !== undefined) return copiarTexto(t.dataset.copiar);
  if (t.closest('[data-novo]')) { editando = {}; desenharAcessos(); document.querySelector('#formAcesso input[name=titulo]').focus(); return; }
  if (t.closest('[data-cancelar]')) { editando = null; desenharAcessos(); return; }
  if (t.dataset.editar) { editando = dadosEmp.acessos.find(a => String(a.id) === t.dataset.editar); desenharAcessos(); window.scrollTo(0, 0); return; }
  const idSenha = t.dataset.verSenha || t.dataset.copiarSenha;
  if (idSenha) {
    const el = document.getElementById('senha-' + idSenha);
    if (t.dataset.verSenha && el.dataset.aberta) { el.textContent = '••••••••'; delete el.dataset.aberta; t.textContent = 'Mostrar'; return; }
    try {
      const r = await postar('acessos-senha.php', { id: idSenha, acao: t.dataset.copiarSenha ? 'copiar' : 'ver' });
      if (t.dataset.copiarSenha) return copiarTexto(r.senha);
      el.textContent = r.senha; el.dataset.aberta = '1'; t.textContent = 'Ocultar';
      setTimeout(() => { if (el.isConnected && el.dataset.aberta) { el.textContent = '••••••••'; delete el.dataset.aberta; t.textContent = 'Mostrar'; } }, 30000);
    } catch (e) { alerta(msg, e.message); }
    return;
  }
  if (t.dataset.excluir) {
    const a = dadosEmp.acessos.find(x => String(x.id) === t.dataset.excluir);
    if (!confirm(`Excluir o acesso "${a.titulo}"? Não há como desfazer.`)) return;
    try { await postar('acessos-excluir.php', { id: a.id }); alerta(msg, 'Acesso excluído.', 'verde'); await Promise.all([carregarAcessos(), carregarEmpresas()]); }
    catch (e) { alerta(msg, e.message); }
    return;
  }
  if (t.closest('[data-log]')) {
    const box = document.getElementById('areaLog');
    if (box.innerHTML) { box.innerHTML = ''; return; }
    try {
      const { log } = await getJson('acessos-log.php?empresa_id=' + empresaId);
      const nomes = { ver_senha: 'Viu a senha', copiar_senha: 'Copiou a senha', incluir: 'Incluiu', alterar: 'Alterou', excluir: 'Excluiu' };
      box.innerHTML = `<div class="cartao"><h3 style="margin-top:0">Registro de uso</h3>${log.length ? `<table class="t"><thead><tr><th scope="col">Quando</th><th scope="col">Quem</th><th scope="col">O quê</th><th scope="col">Acesso</th><th scope="col">IP</th></tr></thead><tbody>${log.map(l => `<tr><td class="suave">${dataHora(l.criado_em)}</td><td>${esc(l.usuario)}</td><td>${nomes[l.acao] || esc(l.acao)}</td><td>${esc(l.descricao || '')}</td><td class="suave">${esc(l.ip || '')}</td></tr>`).join('')}</tbody></table>` : '<div class="suave">Nada registrado ainda.</div>'}</div>`;
    } catch (e) { alerta(msg, e.message); }
  }
});

document.getElementById('painelAcessos').addEventListener('submit', async ev => {
  // getAttribute: o formulário tem um campo chamado "id", que esconde a propriedade form.id
  if (ev.target.getAttribute('id') !== 'formAcesso') return;
  ev.preventDefault();
  const btn = ev.target.querySelector('button[type=submit]');
  btn.disabled = true;
  try {
    const dados = Object.fromEntries(new FormData(ev.target).entries());
    dados.empresa_id = empresaId;
    await postar('acessos-salvar.php', dados);
    editando = null;
    alerta(msg, 'Acesso salvo.', 'verde');
    await Promise.all([carregarAcessos(), carregarEmpresas()]);
  } catch (e) { erroNoFormAcesso(ev.target, e.message); btn.disabled = false; }
});
function erroNoFormAcesso(form, texto) {
  let el = form.querySelector(':scope > .form-erro');
  if (!el) { el = document.createElement('div'); el.className = 'form-erro'; el.setAttribute('role', 'alert'); form.appendChild(el); }
  el.textContent = texto;
}

carregarEmpresas().catch(e => alerta(msg, e.message));
carregarAcessos();
</script>
<?php rodape(); ?>
