<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login('equipe');

topo('Atendimento', 'tickets');
?>
<a href="equipe-tickets.php">← Voltar aos tickets</a>

<div id="msg" class="oculto"></div>
<div id="conteudo"><div class="vazio">Carregando…</div></div>

<script>
const id = Number(parametroUrl('id'));
const ehAdmin = <?= eh_admin() ? 'true' : 'false' ?>;
let dados = null, op = null;
let detalhes = true, interna = false;

function htmlAcao(a) {
  const cls = !Number(a.publica) ? ' interna' : (a.da_equipe ? ' equipe' : '');
  const tipo = !Number(a.publica) ? ' · ação interna (o cliente não vê)' : (a.da_equipe ? ' · ação pública' : '');
  const via = { email: ' · respondido por e-mail', portal: ' · portal', movidesk: ' · Movidesk' }[a.origem] || '';
  return `<article class="acao${cls}">
    <div class="cab"><strong>${esc(a.autor || 'Sistema')}${tipo}</strong><span>${dataHora(a.criado_em)}${via}</span></div>
    <div class="texto">${a.texto_html}</div>${htmlAnexos(a.anexos)}</article>`;
}

function htmlEvento(h) {
  const nomes = { status: 'Status', responsavel: 'Responsável', servico: 'Serviço', categoria: 'Categoria', urgencia: 'Urgência', cobrar_cliente: 'Cobrar do cliente' };
  const de = h.valor_anterior ? ` alterado de ${esc(h.valor_anterior)} para` : '';
  return `<div class="evento"><strong>${esc(h.autor)}</strong> · ${dataHora(h.criado_em, true)} · <strong>${nomes[h.campo] || h.campo}:</strong>${de} ${esc(h.valor_novo ?? '—')}${h.motivo ? ' · <strong>' + esc(h.motivo) + '</strong>' : ''}</div>`;
}

function linhaDoTempo() {
  const itens = dados.acoes.map(a => ({ t: a.criado_em, html: htmlAcao(a) }));
  if (detalhes) dados.historico.forEach(h => itens.push({ t: h.criado_em, html: htmlEvento(h) }));
  return itens.sort((a, b) => a.t < b.t ? -1 : a.t > b.t ? 1 : 0).map(i => i.html).join('');
}

function consultoresDaEquipe(equipeId) {
  if (!equipeId) return op.consultores;
  return op.consultores.filter(c => String(c.equipes || '').split(',').includes(String(equipeId)));
}

function render() {
  const c = dados.chamado;
  const encerrado = ['resolvido', 'fechado', 'cancelado'].includes(c.status);
  const totalMin = (dados.apontamentos || []).reduce((s, a) => s + Number(a.minutos), 0);
  document.getElementById('conteudo').innerHTML = `
    <div class="linha-topo" style="align-items:center">
      <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center"><h1>#${c.id} · ${esc(c.assunto)}</h1>${chipStatus(c.status, c.status_rotulo)}</div>
      <button type="button" class="btn sec" id="btnDetalhes">${detalhes ? 'Ocultar histórico' : 'Mostrar histórico'}</button>
    </div>
    <div class="duas-colunas" style="margin-top:16px">
      <div class="principal">
        ${linhaDoTempo()}
        <form class="cartao" id="formAcao" style="display:flex;flex-direction:column;gap:12px">
          <div class="abas" style="padding:0;border:0" role="group" aria-label="Tipo de ação">
            <button type="button" data-tipo="publica" class="${interna ? '' : 'ativa'}">Pública (o cliente vê e recebe)</button>
            <button type="button" data-tipo="interna" class="${interna ? 'ativa' : ''}">Interna</button>
          </div>
          <label class="campo">${interna ? 'Nova ação interna (só a equipe vê)' : 'Nova ação pública'}
            <textarea name="texto" rows="5" required style="${interna ? 'background:var(--interna-bg)' : ''}"></textarea></label>
          <div class="suave">Apontamento de horas na ação: fase 2.</div>
          <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:12px;align-items:center">
            <input type="file" id="arquivos" multiple>
            <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
              <label class="suave" style="display:flex;align-items:center;gap:8px">Status depois
                <select name="novo_status" style="font:inherit;padding:9px;border:1px solid #C5D0D6;border-radius:8px;min-height:44px">
                  <option value="">Manter (${esc(c.status_rotulo)})</option>
                  <option value="em_atendimento">Em atendimento</option>
                  ${interna ? '' : '<option value="aguardando">Aguardando » Retorno do cliente</option><option value="resolvido">Resolvido</option>'}
                </select>
              </label>
              <button type="submit" class="btn">Enviar</button>
            </div>
          </div>
        </form>
      </div>
      <aside class="lateral">
        <form class="cartao" id="formClass" style="display:flex;flex-direction:column;gap:12px">
          <dl class="info" style="margin:0">
            <dt>Cliente</dt><dd>${esc(c.empresa)}${c.departamento ? ' » ' + esc(c.departamento) : ''}</dd>
            <dt>Solicitante</dt><dd>${esc(c.solicitante)}<br><span class="suave">${esc(c.solicitante_email)}</span></dd>
            <dt>Em cópia</dt><dd>${dados.copias.length ? dados.copias.map(esc).join('<br>') : '—'}</dd>
          </dl>
          <label class="campo">Serviço<select name="servico_id">${opcoes(op.servicos, c.servico_id, '—')}</select></label>
          <label class="campo">Categoria<select name="categoria_id">${opcoes(op.categorias, c.categoria_id, '—')}</select></label>
          <label class="campo">Urgência<select name="urgencia">${opcoesMapa(URGENCIAS, c.urgencia, 'Não informada')}</select></label>
          <label class="campo">Equipe<select name="equipe_id" id="selEquipe">${opcoes(op.equipes, c.equipe_id, '—')}</select></label>
          <label class="campo">Responsável<select name="responsavel_id" id="selResp">${opcoes(consultoresDaEquipe(c.equipe_id), c.responsavel_id, 'Não atribuído')}</select></label>
          ${ehAdmin ? `<label class="check"><input type="checkbox" name="cobrar_cliente" value="1" ${Number(c.cobrar_cliente) ? 'checked' : ''}>
              <span>Cobrar do cliente<br><span class="suave" style="font-size:12px">Desmarcado: horas fora da fatura; o consultor recebe.</span></span></label>` : ''}
          <label class="campo">Status<select name="status" id="selStatus">
            ${opcoesMapa({ novo: 'Novo', em_atendimento: 'Em atendimento', aguardando: 'Aguardando » Retorno do cliente', resolvido: 'Resolvido', cancelado: 'Cancelado' }, c.status)}
            ${c.status === 'fechado' ? '<option value="" selected>Fechado</option>' : ''}
          </select></label>
          <button type="submit" class="btn">Salvar</button>
        </form>
        <div class="cartao"><dl class="info" style="margin:0">
          <dt>Aberto em</dt><dd>${dataHora(c.criado_em)}</dd>
          <dt>Horas apontadas</dt><dd>${(totalMin / 60).toFixed(2).replace('.', ',')} h</dd>
        </dl></div>
      </aside>
    </div>`;
}

async function carregar() {
  try {
    [dados, op] = await Promise.all([getJson('chamado-dados.php?id=' + id), op ? Promise.resolve(op) : getJson('listar-opcoes.php')]);
    render();
  } catch (e) {
    document.getElementById('conteudo').innerHTML = `<div class="vazio">${esc(e.message)}</div>`;
  }
}

const raiz = document.getElementById('conteudo');
const msg = document.getElementById('msg');

raiz.addEventListener('click', async ev => {
  const t = ev.target;
  if (t.id === 'btnDetalhes') { detalhes = !detalhes; render(); return; }
  if (t.dataset.tipo) { interna = t.dataset.tipo === 'interna'; render(); return; }
  if (t.dataset.status) {
    if (t.dataset.status === 'cancelado' && !confirm('Cancelar este chamado?')) return;
    t.disabled = true;
    try { await postar('atualizar-chamado.php', { chamado_id: id, status: t.dataset.status }); msg.classList.add('oculto'); await carregar(); }
    catch (e) { alerta(msg, e.message); t.disabled = false; }
  }
});

raiz.addEventListener('change', ev => {
  if (ev.target.id === 'selEquipe') {
    const resp = document.getElementById('selResp');
    resp.innerHTML = opcoes(consultoresDaEquipe(ev.target.value), resp.value, 'Não atribuído');
  }
});

raiz.addEventListener('submit', async ev => {
  ev.preventDefault();
  const form = ev.target;
  const botao = ev.submitter;
  if (botao) botao.disabled = true;
  try {
    if (form.id === 'formAcao') {
      await postar('salvar-acao.php', {
        chamado_id: id, texto: form.texto.value, publica: interna ? 0 : 1,
        novo_status: form.novo_status.value, arquivos: [...document.getElementById('arquivos').files],
      });
    } else if (form.id === 'formClass') {
      const f = new FormData(form);
      const campos = { chamado_id: id, servico_id: f.get('servico_id'), categoria_id: f.get('categoria_id'), urgencia: f.get('urgencia'),
                       equipe_id: f.get('equipe_id'), responsavel_id: f.get('responsavel_id') };
      if (ehAdmin) campos.cobrar_cliente = f.get('cobrar_cliente') ? 1 : 0;
      const st = f.get('status');
      if (st && st !== dados.chamado.status) {
        if (st === 'cancelado' && !confirm('Cancelar este chamado?')) { if (botao) botao.disabled = false; return; }
        campos.status = st;
      }
      await postar('atualizar-chamado.php', campos);
    }
    msg.classList.add('oculto');
    await carregar();
  } catch (e) {
    alerta(msg, e.message);
    if (botao) botao.disabled = false;
  }
});

if (parametroUrl('novo')) alerta(msg, 'Chamado aberto em nome do cliente.', 'verde');
carregar();
</script>
<?php rodape(); ?>
