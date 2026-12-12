<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login('equipe');

topo('Atendimento', 'tickets');
?>
<div id="msg" class="oculto"></div>
<div id="conteudo"><div class="vazio">Carregando…</div></div>

<script>
const id = Number(parametroUrl('id'));
const ehAdmin = <?= eh_admin() ? 'true' : 'false' ?>;
const euId = <?= (int) usuario()['id'] ?>;
let dados = null, op = null;
let interna = false;
const ver = { publicas: true, internas: true, historico: false };

const STATUS_EQUIPE = { novo: 'Novo', em_atendimento: 'Em atendimento', aguardando: 'Aguardando » Retorno do cliente', resolvido: 'Resolvido', cancelado: 'Cancelado' };
const NOMES_CAMPO = { status: 'Status', responsavel: 'Responsável', servico: 'Serviço', categoria: 'Categoria', urgencia: 'Urgência', cobrar_cliente: 'Cobrar do cliente' };

function iniciais(nome) {
  const p = String(nome || '?').trim().split(/\s+/);
  return esc((p[0][0] + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase());
}

function htmlAcao(a, n) {
  const ehInterna = !Number(a.publica);
  const tipo = ehInterna ? 'interna' : (a.da_equipe ? 'equipe' : 'cliente');
  const rotulo = ehInterna ? 'Ação interna · o cliente não vê' : 'Ação pública';
  const via = { email: 'respondida por e-mail', portal: 'pelo portal', movidesk: 'importada do Movidesk', sistema: 'automática' }[a.origem] || '';
  return `<div class="tl-item">
    <div class="tl-av ${tipo}" aria-hidden="true">${a.autor ? iniciais(a.autor) : 'S'}</div>
    <article class="tl-card ${tipo}">
      <header class="tl-cab">
        <div><strong>${esc(a.autor || 'Sistema')}</strong> <span class="tl-data">${dataHora(a.criado_em)}</span>
          <div class="tl-tipo">${rotulo}${via ? ' · ' + via : ''}</div></div>
        <span class="tl-num" title="Ação nº ${n}">${n}</span>
      </header>
      <div class="tl-corpo">${a.texto_html}${htmlAnexos(a.anexos)}</div>
    </article>
  </div>`;
}

function htmlEvento(h) {
  const de = h.valor_anterior ? ` alterado de <strong>${esc(h.valor_anterior)}</strong> para` : ' definido como';
  return `<div class="tl-item tl-evento">
    <div class="tl-ponto" aria-hidden="true"></div>
    <div><strong>${NOMES_CAMPO[h.campo] || esc(h.campo)}:</strong>${de} <strong>${esc(h.valor_novo ?? '—')}</strong>${h.motivo ? ' · ' + esc(h.motivo) : ''}
      <span class="suave"> · ${esc(h.autor)}, ${dataHora(h.criado_em)}</span></div>
  </div>`;
}

/* Mais recente primeiro, como no Movidesk. As ações são numeradas na ordem em que aconteceram. */
function linhaDoTempo() {
  const itens = dados.acoes.map((a, i) => ({ t: a.criado_em, o: i, a, n: i + 1 }))
    .filter(x => Number(x.a.publica) ? ver.publicas : ver.internas)
    .map(x => ({ t: x.t, o: x.o, html: htmlAcao(x.a, x.n) }));
  if (ver.historico) dados.historico.forEach((h, i) => itens.push({ t: h.criado_em, o: 10000 + i, html: htmlEvento(h) }));
  if (!itens.length) return '<div class="vazio">Nada a exibir com esses filtros.</div>';
  return itens.sort((a, b) => a.t < b.t ? 1 : a.t > b.t ? -1 : b.o - a.o).map(i => i.html).join('');
}

function consultoresDaEquipe(equipeId) {
  if (!equipeId) return op.consultores;
  return op.consultores.filter(c => String(c.equipes || '').split(',').includes(String(equipeId)));
}

function subtitulo(c) {
  const primeira = dados.acoes[0];
  if (c.origem === 'equipe' && primeira && primeira.autor) {
    return `Ticket aberto pela equipe (<strong>${esc(primeira.autor)}</strong>) em nome de <strong>${esc(c.solicitante)}</strong> em ${dataHora(c.criado_em)}`;
  }
  const via = { portal: 'pelo portal', movidesk: 'no Movidesk' }[c.origem] || '';
  return `Ticket aberto ${via} por <strong>${esc(c.solicitante)}</strong> em ${dataHora(c.criado_em)}`;
}

function render() {
  const c = dados.chamado;
  const totalMin = (dados.apontamentos || []).reduce((s, a) => s + Number(a.minutos), 0);
  const nInternas = dados.acoes.filter(a => !Number(a.publica)).length;
  const fechado = c.status === 'fechado';
  document.getElementById('conteudo').innerHTML = `
    <div class="tk-barra">
      <nav class="tk-trilha" aria-label="Localização">
        <a href="equipe-tickets.php">Tickets</a><span aria-hidden="true">›</span>
        <span>${esc(c.empresa)}</span><span aria-hidden="true">›</span>
        <span>${esc(c.solicitante)}</span><span aria-hidden="true">›</span>
        <strong>#${c.id}</strong>
      </nav>
      <label class="tk-status ${esc(c.status)}"><span class="sr">Status do ticket</span>
        <select id="selStatusTopo" ${fechado ? 'disabled' : ''}>
          ${fechado ? '<option selected>Fechado</option>' : opcoesMapa(STATUS_EQUIPE, c.status)}
        </select>
      </label>
    </div>

    <div class="tk-grade">
      <aside class="tk-lateral">
        <form class="cartao tk-form" id="formClass">
          <div class="tk-bloco">
            <div class="tk-rot">Solicitante</div>
            <div class="tk-solic">
              <strong>${esc(c.solicitante)}</strong>
              <span>${esc(c.solicitante_email)}</span>
              <span>${esc(c.empresa)}${c.departamento ? ' » ' + esc(c.departamento) : ''}</span>
            </div>
          </div>
          ${dados.copias.length ? `<div class="tk-bloco"><div class="tk-rot">Em cópia</div><div class="tk-copias">${dados.copias.map(esc).join('<br>')}</div></div>` : ''}
          <label class="campo">Serviço<select name="servico_id">${opcoes(op.servicos, c.servico_id, '—')}</select></label>
          <div class="tk-par">
            <label class="campo">Categoria<select name="categoria_id">${opcoes(op.categorias, c.categoria_id, '—')}</select></label>
            <label class="campo">Urgência<select name="urgencia">${opcoesMapa(URGENCIAS, c.urgencia, 'Não informada')}</select></label>
          </div>
          <label class="campo">Equipe<select name="equipe_id" id="selEquipe">${opcoes(op.equipes, c.equipe_id, '—')}</select></label>
          <div class="campo">
            <span class="tk-rot-linha"><label for="selResp">Responsável</label><button type="button" class="link" id="btnParaMim">Atribuir para mim</button></span>
            <select name="responsavel_id" id="selResp">${opcoes(consultoresDaEquipe(c.equipe_id), c.responsavel_id, 'Não atribuído')}</select>
          </div>
          ${ehAdmin ? `<label class="check"><input type="checkbox" name="cobrar_cliente" value="1" ${Number(c.cobrar_cliente) ? 'checked' : ''}>
              <span>Cobrar do cliente<br><span class="suave" style="font-size:12px">Desmarcado: horas fora da fatura; o consultor recebe.</span></span></label>` : ''}
          <button type="submit" class="btn">Salvar classificação</button>
        </form>
        <div class="cartao"><dl class="tk-fatos">
          <div><dt>Aberto em</dt><dd>${dataHora(c.criado_em)}</dd></div>
          <div><dt>Última ação</dt><dd>${dataHora(c.ultima_acao_em || c.criado_em)}</dd></div>
          <div><dt>Ações</dt><dd>${dados.acoes.length}${nInternas ? ` (${nInternas} interna${nInternas > 1 ? 's' : ''})` : ''}</dd></div>
          <div><dt>Horas apontadas</dt><dd>${(totalMin / 60).toFixed(2).replace('.', ',')} h</dd></div>
        </dl></div>
      </aside>

      <section class="tk-principal">
        <div class="tk-titulo">
          <h1>${esc(c.assunto)}</h1>
          <div class="suave">${subtitulo(c)}</div>
        </div>

        ${dados.pode_responder ? `<form class="cartao tk-compor ${interna ? 'interna' : ''}" id="formAcao">
          <div class="tk-abas" role="tablist" aria-label="Tipo de ação">
            <button type="button" role="tab" data-tipo="publica" aria-selected="${!interna}" class="${interna ? '' : 'ativa'}">Pública</button>
            <button type="button" role="tab" data-tipo="interna" aria-selected="${interna}" class="${interna ? 'ativa' : ''}">Interna</button>
            <span class="suave tk-dica">${interna ? 'Só a equipe vê. O cliente não recebe nada.' : 'O cliente vê no portal e recebe por e-mail.'}</span>
          </div>
          <label class="sr" for="txtAcao">Texto da ação</label>
          <textarea id="txtAcao" name="texto" rows="5" required placeholder="${interna ? 'Anotação interna…' : 'Escreva a resposta ao cliente…'}"></textarea>
          <div class="tk-rodape">
            <label class="tk-anexar"><input type="file" id="arquivos" multiple aria-label="Anexar arquivos"><span aria-hidden="true">📎</span> <span id="nArquivos">Anexar arquivos</span></label>
            <div class="tk-enviar">
              <label class="suave">Status depois
                <select name="novo_status">
                  <option value="">Manter (${esc(c.status_rotulo)})</option>
                  <option value="em_atendimento">Em atendimento</option>
                  ${interna ? '' : '<option value="aguardando">Aguardando » Retorno do cliente</option><option value="resolvido">Resolvido</option>'}
                </select>
              </label>
              <button type="submit" class="btn">Enviar</button>
            </div>
          </div>
        </form>` : `<div class="cartao suave">Ticket ${esc(c.status_rotulo.toLowerCase())}: não recebe novas ações.</div>`}

        <div class="tk-visualizar" role="group" aria-label="Visualizar">
          <span>Visualizar:</span>
          <label><input type="checkbox" data-ver="publicas" ${ver.publicas ? 'checked' : ''}> Ações públicas</label>
          <label><input type="checkbox" data-ver="internas" ${ver.internas ? 'checked' : ''}> Ações internas</label>
          <label><input type="checkbox" data-ver="historico" ${ver.historico ? 'checked' : ''}> Histórico de alterações</label>
        </div>

        <div class="tl">${linhaDoTempo()}</div>
      </section>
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

raiz.addEventListener('click', ev => {
  const t = ev.target;
  if (t.dataset.tipo) {
    const texto = document.getElementById('txtAcao')?.value || '';
    interna = t.dataset.tipo === 'interna';
    render();
    document.getElementById('txtAcao').value = texto;
    return;
  }
  if (t.id === 'btnParaMim') {
    const eu = op.consultores.find(c => Number(c.id) === euId);
    if (!eu) { alerta(msg, 'Seu usuário não está na lista de consultores ativos.'); return; }
    const selEquipe = document.getElementById('selEquipe');
    const minhas = String(eu.equipes || '').split(',').filter(Boolean);
    if (selEquipe.value && !minhas.includes(selEquipe.value) && minhas.length) selEquipe.value = minhas[0];
    const resp = document.getElementById('selResp');
    resp.innerHTML = opcoes(consultoresDaEquipe(selEquipe.value), euId, 'Não atribuído');
    resp.value = String(euId);
  }
});

raiz.addEventListener('change', async ev => {
  const t = ev.target;
  if (t.id === 'selEquipe') {
    const resp = document.getElementById('selResp');
    resp.innerHTML = opcoes(consultoresDaEquipe(t.value), resp.value, 'Não atribuído');
  } else if (t.dataset.ver) {
    ver[t.dataset.ver] = t.checked;
    document.querySelector('.tl').innerHTML = linhaDoTempo();
  } else if (t.id === 'arquivos') {
    const n = t.files.length;
    document.getElementById('nArquivos').textContent = n ? `${n} arquivo${n > 1 ? 's' : ''} selecionado${n > 1 ? 's' : ''}` : 'Anexar arquivos';
  } else if (t.id === 'selStatusTopo') {
    const novo = t.value;
    if (novo === 'cancelado' && !confirm('Cancelar este chamado?')) { t.value = dados.chamado.status; return; }
    if (['aguardando', 'resolvido'].includes(novo) && !confirm(`Mudar para "${STATUS_EQUIPE[novo]}" sem escrever ao cliente?\n\nPara avisar o cliente, escreva uma ação pública e escolha o status em "Status depois".`)) {
      t.value = dados.chamado.status; return;
    }
    t.disabled = true;
    try { await postar('atualizar-chamado.php', { chamado_id: id, status: novo }); msg.classList.add('oculto'); await carregar(); }
    catch (e) { alerta(msg, e.message); t.value = dados.chamado.status; t.disabled = false; }
  }
});

raiz.addEventListener('submit', async ev => {
  ev.preventDefault();
  const form = ev.target;
  const botao = ev.submitter;
  if (botao) { botao.disabled = true; botao.dataset.txt = botao.textContent; botao.textContent = 'Salvando…'; }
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
      await postar('atualizar-chamado.php', campos);
    }
    msg.classList.add('oculto');
    await carregar();
  } catch (e) {
    alerta(msg, e.message);
    if (botao) { botao.disabled = false; botao.textContent = botao.dataset.txt; }
  }
});

if (parametroUrl('novo')) alerta(msg, 'Chamado aberto em nome do cliente.', 'verde');
carregar();
</script>
<?php rodape(); ?>
