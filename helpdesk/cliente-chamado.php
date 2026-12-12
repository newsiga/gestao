<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login();
if (eh_equipe()) { header('Location: /equipe-chamado.php?id=' . (int) ($_GET['id'] ?? 0)); exit; }

topo('Chamado', 'painel');
?>
<a href="cliente-painel.php">← Voltar aos chamados</a>

<div id="msg" class="oculto"></div>
<div id="conteudo"><div class="vazio">Carregando…</div></div>

<script>
const id = Number(parametroUrl('id'));
let dados = null;
let detalhes = false;

/* Ações e (com Detalhes ligado) eventos do histórico, em ordem de data. */
function linhaDoTempo() {
  const itens = dados.acoes.map(a => ({ t: a.criado_em, html: htmlAcao(a) }));
  if (detalhes) {
    for (const h of dados.historico) {
      const de = h.valor_anterior ? ` alterado de ${esc(h.valor_anterior)} para` : '';
      const campo = h.campo === 'status' ? 'Status' : 'Responsável';
      itens.push({ t: h.criado_em, html: `<div class="evento"><strong>${esc(h.autor)}</strong> · ${dataHora(h.criado_em, true)} · <strong>${campo}:</strong>${de} ${esc(h.valor_novo)}${h.motivo ? ' · <strong>' + esc(h.motivo) + '</strong>' : ''}</div>` });
    }
  }
  return itens.sort((a, b) => a.t < b.t ? -1 : a.t > b.t ? 1 : 0).map(i => i.html).join('');
}

function htmlAcao(a) {
  const autor = a.da_equipe ? `${esc(a.autor)} · Newsiga` : (a.autor_id ? esc(a.autor) : 'Sistema');
  const via = a.origem === 'email' ? ' · respondido por e-mail' : '';
  return `<article class="acao${a.da_equipe ? ' equipe' : ''}">
    <div class="cab"><strong>${autor}</strong><span>${dataHora(a.criado_em)}${via}</span></div>
    <div class="texto">${a.texto_html}</div>${htmlAnexos(a.anexos)}</article>`;
}

function render() {
  const c = dados.chamado;
  const rotulo = c.status === 'aguardando' ? 'Aguardando seu retorno' : STATUS[c.status];
  document.getElementById('conteudo').innerHTML = `
    <div class="linha-topo" style="align-items:center">
      <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <h1>#${c.id} · ${esc(c.assunto)}</h1>${chipStatus(c.status, rotulo)}
      </div>
      <button type="button" class="btn sec" id="btnDetalhes" aria-pressed="${detalhes}">${detalhes ? 'Ocultar detalhes' : 'Detalhes'}</button>
    </div>
    ${dados.aguardando_aprovacao ? `<div class="aviso verde" style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:12px;align-items:center">
        <div><strong>O consultor marcou este chamado como resolvido.</strong><br>Você concorda com a solução?</div>
        <div style="display:flex;gap:10px"><button class="btn verde" data-resp="concordo">Concordo</button><button class="btn perigo" data-resp="nao_concordo">Não concordo</button></div>
      </div>` : ''}
    <div class="duas-colunas" style="margin-top:16px">
      <div class="principal">
        ${linhaDoTempo()}
        ${dados.pode_responder ? `<form class="cartao" id="formResp" style="display:flex;flex-direction:column;gap:12px">
            <label class="campo">Responder<textarea name="texto" rows="4" required placeholder="Escreva sua resposta."></textarea></label>
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:12px;align-items:center">
              <input type="file" id="arquivos" multiple>
              <button type="submit" class="btn">Enviar resposta</button>
            </div>
          </form>` : '<div class="aviso erro">Este chamado foi encerrado. Para continuar o atendimento, <a href="cliente-novo.php">abra um novo chamado</a>.</div>'}
      </div>
      <aside class="lateral"><dl class="cartao info">
        <dt>Serviço · Categoria</dt><dd>${esc([c.servico, c.categoria].filter(Boolean).join(' · ') || '—')}</dd>
        <dt>Responsável</dt><dd>${esc(c.responsavel || 'A definir')}</dd>
        <dt>Solicitante</dt><dd>${esc(c.solicitante)}</dd>
        <dt>Aberto em</dt><dd>${dataHora(c.criado_em)}</dd>
        <dt>Em cópia</dt><dd>${dados.copias.length ? dados.copias.map(esc).join('<br>') : '—'}</dd>
      </dl></aside>
    </div>`;
}

async function carregar() {
  try {
    dados = await getJson('chamado-dados.php?id=' + id);
    render();
  } catch (e) {
    document.getElementById('conteudo').innerHTML = `<div class="vazio">${esc(e.message)}</div>`;
  }
}

document.getElementById('conteudo').addEventListener('click', async ev => {
  if (ev.target.id === 'btnDetalhes') { detalhes = !detalhes; render(); return; }
  const resp = ev.target.dataset?.resp;
  if (resp) {
    ev.target.disabled = true;
    try {
      await postar('responder-resolucao.php', { chamado_id: id, resposta: resp });
      alerta(document.getElementById('msg'), resp === 'concordo' ? 'Obrigado! O chamado continua resolvido.' : 'Chamado reaberto: voltou para o consultor. Conte na resposta o que ainda não funcionou.', 'verde');
      await carregar();
    } catch (e) { alerta(document.getElementById('msg'), e.message); ev.target.disabled = false; }
  }
});

document.getElementById('conteudo').addEventListener('submit', async ev => {
  if (ev.target.id !== 'formResp') return;
  ev.preventDefault();
  const btn = ev.target.querySelector('button[type=submit]');
  btn.disabled = true;
  try {
    await postar('salvar-acao.php', { chamado_id: id, texto: ev.target.texto.value, arquivos: [...document.getElementById('arquivos').files] });
    document.getElementById('msg').classList.add('oculto');
    await carregar();
  } catch (e) { alerta(document.getElementById('msg'), e.message); btn.disabled = false; }
});

if (parametroUrl('novo')) alerta(document.getElementById('msg'), 'Chamado registrado. Você será avisado quando um consultor assumir o atendimento.', 'verde');
carregar();
</script>
<?php rodape(); ?>
