<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login('admin');

topo('Cadastros', 'cadastros');
?>
<h1>Cadastros</h1>
<div id="msg" class="oculto"></div>

<section class="tabela-box">
  <div class="abas" id="abas">
    <button type="button" data-aba="usuarios" class="ativa">Usuários</button>
    <button type="button" data-aba="empresas">Empresas</button>
    <button type="button" data-aba="departamentos">Departamentos</button>
    <button type="button" data-aba="equipes">Equipes</button>
    <button type="button" data-aba="servicos">Serviços</button>
    <button type="button" data-aba="categorias">Categorias</button>
    <button type="button" data-aba="tipos_hora">Tipos de hora</button>
    <button type="button" data-aba="parametros">Parâmetros</button>
  </div>
  <div style="padding:16px 20px;display:flex;flex-direction:column;gap:16px">
    <div id="formBox"></div>
    <div id="lista"></div>
  </div>
</section>

<script>
let aba = 'usuarios', cad = null, usuarios = [];
const msg = document.getElementById('msg');

const simples = {
  empresas:      { extra: c => `<label class="campo">Id do cliente no CRM<input type="number" name="crm_cliente_id" value="${esc(c.crm_cliente_id ?? '')}"></label>`, ativo: true },
  departamentos: { extra: c => `<label class="campo">Empresa<select name="empresa_id" required>${opcoes(cad.empresas, c.empresa_id, 'Selecione')}</select></label>`, ativo: false },
  equipes:       { ativo: true },
  servicos:      { extra: c => `<label class="campo">Equipe sugerida<select name="equipe_id">${opcoes(cad.equipes, c.equipe_id, '—')}</select></label>`, ativo: true },
  categorias:    { ativo: true },
  tipos_hora:    { ativo: true },
};

function formSimples(c = {}) {
  const cfg = simples[aba];
  return `<form id="form" class="grade-campos" style="align-items:end">
    <input type="hidden" name="id" value="${esc(c.id ?? '')}">
    <label class="campo">Nome<input type="text" name="nome" value="${esc(c.nome ?? '')}" required></label>
    ${cfg.extra ? cfg.extra(c) : ''}
    ${cfg.ativo ? `<label class="check"><input type="checkbox" name="ativo" value="1" ${c.id === undefined || Number(c.ativo) ? 'checked' : ''}><span>Ativo</span></label>` : ''}
    <div style="display:flex;gap:8px"><button class="btn" type="submit">${c.id ? 'Salvar' : 'Incluir'}</button>${c.id ? '<button class="btn sec" type="button" id="limpar">Novo</button><button class="btn perigo" type="button" id="excluir">Excluir</button>' : ''}</div>
  </form>`;
}

function formUsuario(u = {}) {
  const tipo = u.tipo || 'cliente';
  const eqs = String(u.equipes || '').split(',');
  return `<form id="form" style="display:flex;flex-direction:column;gap:14px">
    <input type="hidden" name="id" value="${esc(u.id ?? '')}">
    <div class="grade-campos">
      <label class="campo">Tipo<select name="tipo" id="uTipo">${opcoesMapa({ cliente: 'Cliente', consultor: 'Consultor', admin: 'Administrador' }, tipo)}</select></label>
      <label class="campo">Nome<input type="text" name="nome" value="${esc(u.nome ?? '')}" required></label>
      <label class="campo">E-mail<input type="email" name="email" value="${esc(u.email ?? '')}" required></label>
      <label class="campo">Situação<select name="status">${opcoesMapa({ ativo: 'Ativo', bloqueado: 'Bloqueado' }, u.status || 'ativo')}</select></label>
    </div>
    <div class="grade-campos ${tipo === 'cliente' ? '' : 'oculto'}" id="uCliente">
      <label class="campo">Empresa<select name="empresa_id" id="uEmpresa">${opcoes(cad.empresas, u.empresa_id, 'Selecione')}</select></label>
      <label class="campo">Departamento<select name="departamento_id" id="uDepto">${opcoes(cad.departamentos.filter(d => String(d.empresa_id) === String(u.empresa_id)), u.departamento_id, '—')}</select></label>
      <label class="check"><input type="checkbox" name="ve_chamados_empresa" value="1" ${Number(u.ve_chamados_empresa) ? 'checked' : ''}><span>Vê todos os chamados da empresa</span></label>
    </div>
    <div class="${tipo === 'cliente' ? 'oculto' : ''}" id="uEquipe">
      <div class="campo">Equipes</div>
      <div style="display:flex;flex-wrap:wrap;gap:14px">${cad.equipes.map(e => `<label class="check"><input type="checkbox" name="equipes" value="${e.id}" ${eqs.includes(String(e.id)) ? 'checked' : ''}><span>${esc(e.nome)}</span></label>`).join('')}</div>
    </div>
    <div class="grade-campos" style="align-items:end">
      <label class="campo">Senha <span class="ajuda">${u.id ? 'Em branco mantém a atual. ' : ''}Mínimo 10 caracteres.</span><input type="password" name="senha" autocomplete="new-password"></label>
      <div style="display:flex;gap:8px"><button class="btn" type="submit">${u.id ? 'Salvar' : 'Incluir'}</button>${u.id ? '<button class="btn sec" type="button" id="limpar">Novo</button><button class="btn perigo" type="button" id="excluir">Excluir</button>' : ''}</div>
    </div>
  </form>`;
}

function render() {
  const form = document.getElementById('formBox');
  const lista = document.getElementById('lista');
  if (aba === 'parametros') {
    form.innerHTML = '';
    lista.innerHTML = `<table class="t"><thead><tr><th scope="col">Parâmetro</th><th scope="col">Valor</th><th scope="col"><br></th></tr></thead><tbody>` +
      cad.parametros.map(p => `<tr><td>${esc(p.descricao || p.chave)}<br><span class="suave">${esc(p.chave)}</span></td>
        <td><input type="text" value="${esc(p.valor)}" data-chave="${esc(p.chave)}" style="font:inherit;padding:8px;border:1px solid #C5D0D6;border-radius:8px;width:120px"></td>
        <td><button class="btn sec" data-salvar-param="${esc(p.chave)}">Salvar</button></td></tr>`).join('') + '</tbody></table>';
    return;
  }
  if (aba === 'usuarios') {
    form.innerHTML = formUsuario();
    const tipos = { cliente: 'Cliente', consultor: 'Consultor', admin: 'Admin' };
    lista.innerHTML = `<table class="t"><thead><tr><th scope="col">Nome</th><th scope="col">E-mail</th><th scope="col">Tipo</th><th scope="col">Empresa</th><th scope="col">Situação</th><th scope="col">Último acesso</th></tr></thead><tbody>` +
      usuarios.map((u, i) => `<tr><td><a href="#" data-editar="${i}" class="assunto">${esc(u.nome)}</a></td><td>${esc(u.email)}</td><td>${tipos[u.tipo]}</td>
        <td>${esc(u.empresa || '—')}${u.departamento ? ' » ' + esc(u.departamento) : ''}</td>
        <td>${u.status === 'ativo' ? (Number(u.tem_senha) ? 'Ativo' : 'Ativo, sem senha') : 'Bloqueado'}</td><td class="suave">${dataHora(u.ultimo_login_em, true)}</td></tr>`).join('') + '</tbody></table>';
    return;
  }
  form.innerHTML = formSimples();
  const linhas = cad[aba];
  lista.innerHTML = linhas.length ? `<table class="t"><thead><tr><th scope="col">Nome</th><th scope="col">Detalhe</th><th scope="col">Situação</th></tr></thead><tbody>` +
    linhas.map((c, i) => `<tr><td><a href="#" data-editar="${i}" class="assunto">${esc(c.nome)}</a></td>
      <td class="suave">${esc(c.equipe || c.empresa || (c.crm_cliente_id ? 'CRM #' + c.crm_cliente_id : ''))}</td>
      <td>${c.ativo === undefined || Number(c.ativo) ? 'Ativo' : 'Inativo'}</td></tr>`).join('') + '</tbody></table>' : '<div class="vazio">Nenhum cadastro.</div>';
}

async function carregar() {
  try {
    [cad, { usuarios }] = await Promise.all([getJson('listar-cadastros.php'), getJson('listar-usuarios.php')]);
    render();
  } catch (e) { alerta(msg, e.message); }
}

document.getElementById('abas').addEventListener('click', ev => {
  const b = ev.target.closest('button[data-aba]');
  if (!b) return;
  aba = b.dataset.aba;
  document.querySelectorAll('#abas button').forEach(x => x.classList.toggle('ativa', x === b));
  msg.classList.add('oculto');
  render();
});

document.getElementById('lista').addEventListener('click', async ev => {
  const i = ev.target.dataset?.editar;
  if (i !== undefined) {
    ev.preventDefault();
    document.getElementById('formBox').innerHTML = aba === 'usuarios' ? formUsuario(usuarios[i]) : formSimples(cad[aba][i]);
    window.scrollTo(0, 0);
  }
  const chave = ev.target.dataset?.salvarParam;
  if (chave) {
    const valor = document.querySelector(`input[data-chave="${chave}"]`).value;
    try { await postar('salvar-cadastro.php', { tabela: 'parametros', chave, valor }); alerta(msg, 'Parâmetro salvo.', 'verde'); await carregar(); }
    catch (e) { alerta(msg, e.message); }
  }
});

document.getElementById('formBox').addEventListener('click', ev => {
  if (ev.target.id === 'limpar') document.getElementById('formBox').innerHTML = aba === 'usuarios' ? formUsuario() : formSimples();
});

document.getElementById('formBox').addEventListener('change', ev => {
  if (ev.target.id === 'uTipo') {
    const cliente = ev.target.value === 'cliente';
    document.getElementById('uCliente').classList.toggle('oculto', !cliente);
    document.getElementById('uEquipe').classList.toggle('oculto', cliente);
  }
  if (ev.target.id === 'uEmpresa') {
    document.getElementById('uDepto').innerHTML = opcoes(cad.departamentos.filter(d => String(d.empresa_id) === ev.target.value), '', '—');
  }
});

document.getElementById('formBox').addEventListener('submit', async ev => {
  ev.preventDefault();
  const fd = new FormData(ev.target);
  const dados = {};
  for (const [k, v] of fd.entries()) if (k !== 'equipes') dados[k] = v;
  // Trava o formulário enquanto salva, para um segundo clique não criar cadastro repetido
  const botoes = ev.target.querySelectorAll('button');
  const btn = ev.submitter || ev.target.querySelector('button[type=submit]');
  const rotulo = btn.textContent;
  botoes.forEach(b => b.disabled = true);
  btn.textContent = 'Salvando…';
  try {
    if (aba === 'usuarios') {
      dados.equipes = fd.getAll('equipes');
      await postar('salvar-usuario.php', dados);
    } else {
      dados.tabela = aba;
      await postar('salvar-cadastro.php', dados);
    }
    await carregar();
    alerta(msg, 'Salvo.', 'verde');
  } catch (e) {
    alerta(msg, e.message);
    botoes.forEach(b => b.disabled = false);
    btn.textContent = rotulo;
  }
});

document.getElementById('formBox').addEventListener('click', async ev => {
  if (ev.target.id !== 'excluir') return;
  const form = document.getElementById('form');
  const nome = form.elements['nome'].value;
  if (!confirm(`Excluir "${nome}"? Esta ação não pode ser desfeita.`)) return;
  ev.target.disabled = true;
  try {
    await postar('excluir-cadastro.php', { tabela: aba, id: form.elements['id'].value });
    await carregar();
    alerta(msg, `"${nome}" excluído.`, 'verde');
  } catch (e) {
    alerta(msg, e.message);
    ev.target.disabled = false;
  }
});

carregar();
</script>
<?php rodape(); ?>
