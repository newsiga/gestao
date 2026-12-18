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
    <button type="button" data-aba="usuarios" class="ativa">Usuários clientes</button>
    <button type="button" data-aba="consultores">Equipe Newsiga</button>
    <button type="button" data-aba="empresas">Empresas</button>
    <button type="button" data-aba="departamentos">Departamentos</button>
    <button type="button" data-aba="servicos">Serviços</button>
    <button type="button" data-aba="categorias">Categorias</button>
    <button type="button" data-aba="tipos_hora">Tipos de hora</button>
    <button type="button" data-aba="avisos">Avisos aos clientes</button>
    <button type="button" data-aba="parametros">Parâmetros</button>
  </div>
  <div style="padding:16px 20px;display:flex;flex-direction:column;gap:16px">
    <div id="formBox"></div>
    <div id="lista"></div>
  </div>
</section>

<script>
let aba = 'usuarios', cad = null, usuarios = [];
/* Usuários em duas abas: clientes e equipe Newsiga (Felipe, 12/12/2026) */
const ehAbaUsuarios = () => aba === 'usuarios' || aba === 'consultores';
const daAba = u => (aba === 'usuarios') === (u.tipo === 'cliente');
const msg = document.getElementById('msg');

const DIAS_SEMANA = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
/* "12345", 07:00, 23:59 -> "Seg a Sex, 07:00 às 23:59" */
function textoGrade(c) {
  if (Number(c.padrao)) return 'Padrão: horário fora das grades';
  if (!c.hora_inicio || !c.dias) return 'Sem grade';
  const d = String(c.dias).split('').map(Number).sort();
  const seq = d.length > 2 && d.every((x, i) => i === 0 || x === d[i - 1] + 1);
  const nomes = seq ? DIAS_SEMANA[d[0] - 1] + ' a ' + DIAS_SEMANA[d[d.length - 1] - 1] : d.map(x => DIAS_SEMANA[x - 1]).join(', ');
  return `${nomes}, ${c.hora_inicio} às ${c.hora_fim}`;
}
const simples = {
  empresas:      { extra: c => `<label class="campo">Id do cliente no CRM<input type="number" name="crm_cliente_id" value="${esc(c.crm_cliente_id ?? '')}"></label>
    <label class="campo" style="grid-column:1/-1">Sempre em cópia <span class="ajuda">Opcional. Entram em cópia em todo ticket novo da empresa, como o TI do cliente. Digite cada e-mail e tecle Enter.</span>
      <input type="text" name="emails_copia" data-emails="10" value="${esc(c.emails_copia ?? '')}" placeholder="ti@empresa.com.br"></label>`, ativo: true },
  departamentos: { ajuda: 'Setor do usuário dentro da empresa cliente. Permite mostrar ao cliente quais departamentos abrem tickets.', extra: c => `<label class="campo">Empresa<select name="empresa_id" required>${opcoes(cad.empresas, c.empresa_id, 'Selecione')}</select></label>`, ativo: false },
  servicos:      { ativo: true },
  categorias:    { ativo: true },
  tipos_hora:    { ativo: true, ajuda: 'O tipo de hora do apontamento é automático, pela grade: o consultor não escolhe. Apontamento que cruza o limite de uma faixa é dividido. O horário fora de todas as grades fica com o tipo padrão. O fim da faixa não entra: 08:00 às 18:00 vale até 17:59.', extra: c => {
    const dias = String(c.dias || '');
    return `<fieldset class="campo" style="border:0;padding:0;margin:0"><legend>Dias da grade</legend><div style="display:flex;gap:10px;flex-wrap:wrap">${DIAS_SEMANA.map((n, i) => `<label class="check"><input type="checkbox" name="dia${i + 1}" value="1" ${dias.includes(String(i + 1)) ? 'checked' : ''}><span>${n}</span></label>`).join('')}</div></fieldset>
      <label class="campo">Das<input type="time" name="hora_inicio" value="${esc(c.hora_inicio ?? '')}"></label>
      <label class="campo">Às<input type="time" name="hora_fim" value="${esc(c.hora_fim ?? '')}"></label>
      <label class="check"><input type="checkbox" name="padrao" value="1" ${Number(c.padrao) ? 'checked' : ''}><span>Padrão (horário fora das grades)</span></label>`;
  } },
};

function formSimples(c = {}) {
  const cfg = simples[aba];
  return `${cfg.ajuda ? `<p class="suave" style="margin:0 0 10px">${esc(cfg.ajuda)}</p>` : ''}<form id="form" class="grade-campos" style="align-items:end">
    <input type="hidden" name="id" value="${esc(c.id ?? '')}">
    <label class="campo">Nome<input type="text" name="nome" value="${esc(c.nome ?? '')}" required></label>
    ${cfg.extra ? cfg.extra(c) : ''}
    ${cfg.ativo ? `<label class="check"><input type="checkbox" name="ativo" value="1" ${c.id === undefined || Number(c.ativo) ? 'checked' : ''}><span>Ativo</span></label>` : ''}
    <div style="display:flex;gap:8px"><button class="btn" type="submit">${c.id ? 'Salvar' : 'Incluir'}</button>${c.id ? '<button class="btn sec" type="button" id="limpar">Novo</button><button class="btn perigo" type="button" id="excluir">Excluir</button>' : ''}</div>
  </form>`;
}

function formUsuario(u = {}) {
  const tipo = u.tipo || (aba === 'consultores' ? 'consultor' : 'cliente');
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
      <label class="check"><input type="checkbox" name="ve_chamados_empresa" value="1" ${Number(u.ve_chamados_empresa) ? 'checked' : ''}><span>Vê todos os tickets da empresa</span></label>
    </div>
    <div class="${tipo === 'cliente' ? 'oculto' : ''}" id="uEquipe">
      <div class="campo">Assinatura <span class="ajuda">Cole aqui a assinatura do e-mail ("Copiar assinatura" ou o código HTML). Vai no fim de cada resposta pública ao cliente, como no Movidesk.</span>
        <div class="assinatura-editor assinatura-email" id="uAssinatura" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Assinatura">${u.assinatura_html ?? ''}</div>
        <input type="hidden" name="assinatura_b64" id="uAssinaturaValor">
        <button type="button" class="btn sec btn-mini" id="uAssinaturaLimpar">Limpar assinatura</button>
      </div>
    </div>
    <div class="grade-campos" style="align-items:end">
      <label class="campo">Senha <span class="ajuda">${u.id ? 'Em branco mantém a atual. ' : 'Opcional: pode deixar em branco e enviar o link de acesso. '}Mínimo 10 caracteres.</span><input type="password" name="senha" autocomplete="new-password"></label>
      <div style="display:flex;gap:8px"><button class="btn" type="submit">${u.id ? 'Salvar' : 'Incluir'}</button>${u.id ? '<button class="btn sec" type="button" id="limpar">Novo</button><button class="btn perigo" type="button" id="excluir">Excluir</button>' : ''}</div>
    </div>
    ${u.id && u.status === 'ativo' ? `<div class="enviar-acesso">
      <button class="btn sec" type="button" id="enviarAcesso">✉ Enviar link de acesso</button>
      <span class="suave mini">${Number(u.tem_senha) ? 'O usuário cria uma nova senha pelo link (vale 72 h).' : 'Usuário ainda sem senha: o link permite criar a senha (vale 72 h).'}</span>
    </div>` : ''}
  </form>`;
}

/* Mural de avisos aos clientes (12/12/2026): título, texto, link e um arquivo; para todos ou uma empresa. */
function formAviso(a = {}) {
  return `<form id="form" style="display:flex;flex-direction:column;gap:12px">
    <p class="suave" style="margin:0">Aparece no painel do cliente: boas-vindas, manual do portal, orientações de uso.</p>
    <input type="hidden" name="id" value="${esc(a.id ?? '')}">
    <div class="grade-campos">
      <label class="campo">Título<input type="text" name="nome" value="${esc(a.titulo ?? '')}" required maxlength="150"></label>
      <label class="campo">Para<select name="empresa_id">${opcoes(cad.empresas, a.empresa_id, 'Todos os clientes')}</select></label>
      <label class="campo">Link <span class="ajuda">opcional</span><input type="url" name="link" value="${esc(a.link ?? '')}" placeholder="https://"></label>
    </div>
    <label class="campo">Texto<textarea name="texto" rows="4" maxlength="5000">${esc(a.texto ?? '')}</textarea></label>
    <div class="grade-campos" style="align-items:end">
      <label class="campo">Arquivo <span class="ajuda">${a.arquivo_nome ? 'Atual: ' + esc(a.arquivo_nome) + '. Escolha outro para trocar.' : 'opcional (PDF do manual, por exemplo)'}</span><input type="file" name="arquivo" id="avArquivo"></label>
      ${a.arquivo_nome ? '<label class="check"><input type="checkbox" name="remover_arquivo" value="1"><span>Tirar o arquivo</span></label>' : ''}
      <label class="check"><input type="checkbox" name="ativo" value="1" ${a.id === undefined || Number(a.ativo) ? 'checked' : ''}><span>Ativo (visível)</span></label>
    </div>
    <div style="display:flex;gap:8px"><button class="btn" type="submit">${a.id ? 'Salvar' : 'Incluir'}</button>${a.id ? '<button class="btn sec" type="button" id="limpar">Novo</button><button class="btn perigo" type="button" id="excluir">Excluir</button>' : ''}</div>
  </form>`;
}
const formDaAba = item => ehAbaUsuarios() ? formUsuario(item) : aba === 'avisos' ? formAviso(item) : formSimples(item);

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
  if (ehAbaUsuarios()) {
    form.innerHTML = formUsuario();
    const tipos = { cliente: 'Cliente', consultor: 'Consultor', admin: 'Admin' };
    const clientes = aba === 'usuarios';
    const linhasU = usuarios.map((u, i) => [u, i]).filter(([u]) => daAba(u));
    if (!linhasU.length) { lista.innerHTML = '<div class="vazio">Nenhum cadastro.</div>'; return; }
    if (clientes) { lista.innerHTML = htmlUsuariosClientes(linhasU); return; }
    lista.innerHTML = `<table class="t"><thead><tr><th scope="col">Nome</th><th scope="col">E-mail</th>${clientes ? '<th scope="col">Empresa » Departamento</th>' : '<th scope="col">Tipo</th>'}<th scope="col">Situação</th><th scope="col">Último acesso</th></tr></thead><tbody>` +
      linhasU.map(([u, i]) => `<tr><td><a href="#" data-editar="${i}" class="assunto">${esc(u.nome)}</a></td><td>${esc(u.email)}</td>
        <td>${clientes ? esc(u.empresa || '—') + (u.departamento ? ' » ' + esc(u.departamento) : '') : tipos[u.tipo]}</td>
        <td>${u.status === 'ativo' ? (Number(u.tem_senha) ? 'Ativo' : 'Ativo, sem senha') : 'Bloqueado'}</td><td class="suave">${dataHora(u.ultimo_login_em, true)}</td></tr>`).join('') + '</tbody></table>';
    return;
  }
  if (aba === 'avisos') {
    form.innerHTML = formAviso();
    lista.innerHTML = cad.avisos.length ? `<table class="t"><thead><tr><th scope="col">Título</th><th scope="col">Para</th><th scope="col">Anexo / link</th><th scope="col">Situação</th><th scope="col">Criado em</th></tr></thead><tbody>` +
      cad.avisos.map((a, i) => `<tr><td><a href="#" data-editar="${i}" class="assunto">${esc(a.titulo)}</a></td><td>${esc(a.empresa || 'Todos os clientes')}</td>
        <td class="suave">${[a.arquivo_nome ? '📎 ' + esc(a.arquivo_nome) : '', a.link ? '🔗 link' : ''].filter(Boolean).join(' · ') || '—'}</td>
        <td>${Number(a.ativo) ? 'Ativo' : 'Inativo'}</td><td class="suave">${dataHora(a.criado_em, true)}</td></tr>`).join('') + '</tbody></table>' : '<div class="vazio">Nenhum aviso.</div>';
    return;
  }
  form.innerHTML = formSimples();
  if (aba === 'departamentos') { lista.innerHTML = htmlDepartamentos(); return; }
  const linhas = cad[aba];
  lista.innerHTML = linhas.length ? `<table class="t"><thead><tr><th scope="col">Nome</th><th scope="col">Detalhe</th><th scope="col">Situação</th></tr></thead><tbody>` +
    linhas.map((c, i) => `<tr><td><a href="#" data-editar="${i}" class="assunto">${esc(c.nome)}</a></td>
      <td class="suave">${esc(aba === 'tipos_hora' ? textoGrade(c) : c.empresa || (c.crm_cliente_id ? 'CRM #' + c.crm_cliente_id : ''))}</td>
      <td>${c.ativo === undefined || Number(c.ativo) ? 'Ativo' : 'Inativo'}</td></tr>`).join('') + '</tbody></table>' : '<div class="vazio">Nenhum cadastro.</div>';
}

/* Usuários clientes agrupados por empresa, como os departamentos (Felipe, 16/12/2026): um bloco
   recolhido por empresa, com a tabela dentro, e busca por nome, e-mail, empresa ou departamento. */
let buscaUsuario = '';
let soRecentes = false; // só quem abriu ticket nos últimos 6 meses (HD-06)
const SEIS_MESES = new Date(Date.now() - 183 * 864e5).toISOString().slice(0, 10);
function recente(u) { return u.ultimo_chamado && u.ultimo_chamado > '1900-01-01' && u.ultimo_chamado >= SEIS_MESES; }
function dataCurta(d) { return d && d > '1900-01-01' ? d.slice(8, 10) + '/' + d.slice(5, 7) + '/' + d.slice(0, 4) : '—'; }
/* Acesso: um clique por pessoa (Felipe, 16/12/2026: sem envio em massa; serve para revisar quem tem acesso). */
function celulaAcesso(u) {
  if (u.status !== 'ativo') return '<span class="suave">—</span>';
  // Quem já tem senha também pode receber de novo (o link cria uma senha nova): serve para testar e para quem pedir
  if (Number(u.tem_senha)) return '<span class="suave mini">já tem senha</span> ' + `<button type="button" class="btn-mini" data-enviar-acesso="${u.id}">Reenviar</button>`;
  const enviado = u.acesso_enviado_em ? `<span class="suave mini">enviado ${dataCurta(u.acesso_enviado_em.slice(0, 10))}</span> ` : '';
  return enviado + `<button type="button" class="btn-mini" data-enviar-acesso="${u.id}">${u.acesso_enviado_em ? 'Reenviar' : 'Enviar acesso'}</button>`;
}
function situacaoUsuario(u) { return u.status === 'ativo' ? (Number(u.tem_senha) ? 'Ativo' : 'Ativo, sem senha') : 'Bloqueado'; }
function htmlUsuariosClientes(linhasU) {
  const q = buscaUsuario.trim().toLowerCase();
  const grupos = new Map();
  linhasU.forEach(([u, i]) => {
    const chave = u.empresa || '—';
    if (!grupos.has(chave)) grupos.set(chave, []);
    grupos.get(chave).push([u, i]);
  });
  const nomes = [...grupos.keys()].sort((a, b) => a.localeCompare(b, 'pt-BR'));
  const blocos = nomes.map(nome => {
    const todos = grupos.get(nome);
    let itens = !q || nome.toLowerCase().includes(q) ? todos
      : todos.filter(([u]) => [u.nome, u.email, u.departamento].some(v => String(v || '').toLowerCase().includes(q)));
    if (soRecentes) itens = itens.filter(([u]) => recente(u));
    if (!itens.length) return '';
    itens.sort(([a], [b]) => a.nome.localeCompare(b.nome, 'pt-BR'));
    const semSenha = todos.filter(([u]) => u.status === 'ativo' && !Number(u.tem_senha)).length;
    const bloqueados = todos.filter(([u]) => u.status !== 'ativo').length;
    const recentes = todos.filter(([u]) => recente(u)).length;
    const resumo = [`${todos.length} usuário${todos.length > 1 ? 's' : ''}`, recentes ? `${recentes} com ticket em 6 meses` : '', semSenha ? `${semSenha} sem senha` : '', bloqueados ? `${bloqueados} bloqueado${bloqueados > 1 ? 's' : ''}` : ''].filter(Boolean).join(' · ');
    return `<details class="grupo-depto"${q || soRecentes ? ' open' : ''}>
      <summary><strong>${esc(nome)}</strong> <span class="suave">· ${resumo}</span></summary>
      <table class="t"><thead><tr><th scope="col">Nome</th><th scope="col">E-mail</th><th scope="col">Departamento</th><th scope="col">Situação</th><th scope="col">Último ticket</th><th scope="col">Último acesso</th><th scope="col">Acesso</th></tr></thead><tbody>
      ${itens.map(([u, i]) => `<tr><td><a href="#" data-editar="${i}" class="assunto">${esc(u.nome)}</a>${Number(u.ve_chamados_empresa) ? ' <span class="suave mini" title="Vê todos os tickets da empresa">· gestor</span>' : ''}</td><td>${esc(u.email)}</td>
        <td>${esc(u.departamento || '—')}</td><td>${situacaoUsuario(u)}</td><td class="suave">${dataCurta(u.ultimo_chamado)}</td><td class="suave">${dataHora(u.ultimo_login_em, true)}</td><td>${celulaAcesso(u)}</td></tr>`).join('')}
      </tbody></table>
    </details>`;
  }).join('');
  return `<input type="search" id="buscaUsuario" class="busca-mini" placeholder="Buscar nome, e-mail, empresa ou departamento…" aria-label="Buscar usuário" value="${esc(buscaUsuario)}">`
    + `<label class="chk-recentes"><input type="checkbox" id="soRecentes"${soRecentes ? ' checked' : ''}> Só quem abriu ticket nos últimos 6 meses</label>`
    + (blocos || '<div class="vazio">Nada encontrado.</div>');
}

/* Departamentos agrupados por cliente (Felipe, 13/12/2026): um bloco recolhido por empresa,
   com busca por cliente ou departamento. Clicar no departamento abre para editar. */
let buscaDepto = '';
function htmlDepartamentos() {
  const q = buscaDepto.trim().toLowerCase();
  const grupos = new Map();
  cad.departamentos.forEach((d, i) => {
    const chave = d.empresa || '—';
    if (!grupos.has(chave)) grupos.set(chave, { empresa_id: d.empresa_id, itens: [] });
    grupos.get(chave).itens.push([d, i]);
  });
  const nomes = [...grupos.keys()].sort((a, b) => a.localeCompare(b, 'pt-BR'));
  const blocos = nomes.map(nome => {
    const g = grupos.get(nome);
    const casaEmpresa = !q || nome.toLowerCase().includes(q);
    const itens = casaEmpresa ? g.itens : g.itens.filter(([d]) => d.nome.toLowerCase().includes(q));
    if (!itens.length) return '';
    itens.sort(([a], [b]) => a.nome.localeCompare(b.nome, 'pt-BR'));
    return `<details class="grupo-depto"${q ? ' open' : ''}>
      <summary><strong>${esc(nome)}</strong> <span class="suave">· ${g.itens.length} departamento${g.itens.length > 1 ? 's' : ''}</span></summary>
      <div class="deptos">${itens.map(([d, i]) => `<a href="#" data-editar="${i}" class="depto${d.ativo === undefined || Number(d.ativo) ? '' : ' inativo'}">${esc(d.nome)}</a>`).join('')}
        <button type="button" class="btn-mini" data-novo-depto="${esc(g.empresa_id)}">+ Incluir</button></div>
    </details>`;
  }).join('');
  return `<input type="search" id="buscaDepto" class="busca-mini" placeholder="Buscar cliente ou departamento…" aria-label="Buscar cliente ou departamento" value="${esc(buscaDepto)}">`
    + (blocos || `<div class="vazio">${cad.departamentos.length ? 'Nada encontrado.' : 'Nenhum departamento.'}</div>`);
}
document.getElementById('lista').addEventListener('input', ev => {
  if (ev.target.id === 'buscaUsuario') {
    buscaUsuario = ev.target.value;
    const pos = ev.target.selectionStart;
    render();
    const campo = document.getElementById('buscaUsuario');
    campo.focus(); campo.setSelectionRange(pos, pos);
    return;
  }
  if (ev.target.id !== 'buscaDepto') return;
  buscaDepto = ev.target.value;
  const pos = ev.target.selectionStart;
  document.getElementById('lista').innerHTML = htmlDepartamentos();
  const campo = document.getElementById('buscaDepto');
  campo.focus(); campo.setSelectionRange(pos, pos);
});
document.getElementById('lista').addEventListener('click', ev => {
  const b = ev.target.closest('[data-novo-depto]');
  if (!b) return;
  document.getElementById('formBox').innerHTML = formSimples({ empresa_id: b.dataset.novoDepto });
  document.querySelector('#form [name="nome"]').focus();
  window.scrollTo(0, 0);
});

document.getElementById('lista').addEventListener('change', ev => {
  if (ev.target.id !== 'soRecentes') return;
  soRecentes = ev.target.checked; render();
});
// Enviar o acesso pela própria lista, sem recarregar (os blocos abertos continuam abertos)
document.getElementById('lista').addEventListener('click', async ev => {
  const b = ev.target.closest('[data-enviar-acesso]');
  if (!b) return;
  const u = usuarios.find(x => String(x.id) === b.dataset.enviarAcesso);
  if (!u || !confirm('Enviar o link de acesso para ' + u.email + '?')) return;
  b.disabled = true;
  try {
    const r = await postar('enviar-acesso.php', { usuario_id: u.id });
    u.acesso_enviado_em = new Date().toISOString().slice(0, 10) + ' 00:00:00';
    b.parentElement.innerHTML = celulaAcesso(u);
    alerta(msg, r.mensagem, r.modo === 'desligado' ? 'info' : 'verde');
  } catch (e) { b.disabled = false; alerta(msg, e.message); }
});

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
    document.getElementById('formBox').innerHTML = formDaAba(ehAbaUsuarios() ? usuarios[i] : cad[aba][i]);
    window.scrollTo(0, 0);
  }
  const chave = ev.target.dataset?.salvarParam;
  if (chave) {
    const valor = document.querySelector(`input[data-chave="${chave}"]`).value;
    try { await postar('salvar-cadastro.php', { tabela: 'parametros', chave, valor }); alerta(msg, 'Parâmetro salvo.', 'verde'); await carregar(); }
    catch (e) { alerta(msg, e.message); }
  }
});

document.getElementById('formBox').addEventListener('click', async ev => {
  if (ev.target.id === 'limpar') document.getElementById('formBox').innerHTML = formDaAba();
  if (ev.target.id === 'enviarAcesso') {
    const form = document.getElementById('form');
    if (!confirm('Enviar o link de acesso para ' + form.querySelector('[name=email]').value + '?')) return;
    ev.target.disabled = true;
    try { const r = await postar('enviar-acesso.php', { usuario_id: form.querySelector('[name=id]').value }); alerta(msg, r.mensagem, r.modo === 'desligado' ? 'info' : 'verde'); }
    catch (e) { alerta(msg, e.message); }
    ev.target.disabled = false;
  }
});

/* Colou o "código HTML" da assinatura como texto: vira a assinatura formatada. */
document.getElementById('formBox').addEventListener('paste', ev => {
  if (ev.target.closest?.('#uAssinatura') === null) return;
  const dt = ev.clipboardData;
  if (!dt || dt.types.includes('text/html')) return;
  const txt = dt.getData('text/plain').trim();
  if (!/^<[a-z!][\s\S]*>$/i.test(txt)) return;
  ev.preventDefault();
  // Sem scripts e sem eventos (on...): o servidor limpa de novo ao salvar
  const doc = new DOMParser().parseFromString(txt, 'text/html');
  doc.querySelectorAll('script,style,iframe,object,embed,link,meta').forEach(e => e.remove());
  doc.querySelectorAll('*').forEach(e => [...e.attributes].forEach(at => { if (/^on/i.test(at.name) || /javascript:/i.test(at.value)) e.removeAttribute(at.name); }));
  document.getElementById('uAssinatura').innerHTML = doc.body.innerHTML;
});
document.getElementById('formBox').addEventListener('click', ev => {
  if (ev.target.id === 'uAssinaturaLimpar') document.getElementById('uAssinatura').innerHTML = '';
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
  const edAss = document.getElementById('uAssinatura');
  // Vai em base64: o firewall da hospedagem recusa (406) formulário com código HTML
  if (edAss) {
    const html = edAss.innerText.trim() || edAss.querySelector('img') ? edAss.innerHTML : '';
    const bytes = new TextEncoder().encode(html);
    let bin = '';
    bytes.forEach(b => bin += String.fromCharCode(b));
    document.getElementById('uAssinaturaValor').value = btoa(bin);
  }
  const fd = new FormData(ev.target);
  const dados = {};
  for (const [k, v] of fd.entries()) dados[k] = v;
  // Trava o formulário enquanto salva, para um segundo clique não criar cadastro repetido
  const botoes = ev.target.querySelectorAll('button');
  const btn = ev.submitter || ev.target.querySelector('button[type=submit]');
  const rotulo = btn.textContent;
  botoes.forEach(b => b.disabled = true);
  btn.textContent = 'Salvando…';
  try {
    if (aba === 'avisos') {
      const arq = document.getElementById('avArquivo').files;
      delete dados.arquivo;
      await postar('salvar-aviso.php', { ...dados, titulo: dados.nome, acao: 'salvar', ativo: dados.ativo ? 1 : 0, arquivos: [...arq] });
    } else if (ehAbaUsuarios()) {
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
    if (aba === 'avisos') await postar('salvar-aviso.php', { acao: 'excluir', id: form.elements['id'].value });
    else await postar('excluir-cadastro.php', { tabela: aba, id: form.elements['id'].value });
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
