<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login();
if (eh_equipe()) { header('Location: /equipe-chamado.php?id=' . (int) ($_GET['id'] ?? 0)); exit; }

topo('Chamado', 'painel');
?>
<div><a class="btn sec btn-voltar" href="cliente-painel.php"><span aria-hidden="true">←</span> Voltar aos chamados</a></div>

<div id="msg" class="oculto"></div>
<div id="conteudo"><?= esqueleto_html() ?></div>

<script>
const id = Number(parametroUrl('id'));
let dados = null;

function linhaDoTempo() {
  return dados.acoes.map(htmlAcao).join('');
}

function htmlAcao(a) {
  const autor = a.da_equipe ? `${esc(a.autor)} · Newsiga` : (a.autor_id ? esc(a.autor) : 'Sistema');
  const via = a.origem === 'email' ? ' · respondido por e-mail' : '';
  return `<article class="acao${a.da_equipe ? ' equipe' : ''}">
    <div class="cab"><strong>${autor}</strong><span>${dataHora(a.criado_em)}${via}</span></div>
    <div class="texto">${corpoComPrints(a.texto_html, a.anexos)}</div></article>`;
}

/* Resolvido automaticamente por falta de retorno: avisa o cliente (o botão Detalhes saiu, Felipe 12/12/2026). */
function avisoEncerramento(c) {
  if (!['resolvido', 'fechado'].includes(c.status)) return '';
  const auto = [...dados.historico].reverse().find(h => h.campo === 'status' && h.motivo === 'Encerrado por falta de interação');
  return auto ? `<div class="aviso info">Este chamado foi encerrado automaticamente em ${dataHora(auto.criado_em)} por falta de retorno.</div>` : '';
}

function render() {
  const c = dados.chamado;
  const rotulo = rotuloCliente(c);
  const primeiraMsg = !dados.acoes.some(a => a.da_equipe);
  document.getElementById('conteudo').innerHTML = `
    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
      <h1>#${c.id} · ${esc(c.assunto)}</h1>${chipStatus(c.status, rotulo)}
    </div>
    ${dados.aguardando_aprovacao ? `<div class="aviso verde" style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:12px;align-items:center">
        <div><strong>O consultor marcou este chamado como resolvido.</strong><br>Você concorda com a solução?</div>
        <div style="display:flex;gap:10px"><button class="btn verde" data-resp="concordo">Concordo</button><button class="btn perigo" data-resp="nao_concordo">Não concordo</button></div>
      </div>` : ''}
    ${avisoEncerramento(c)}
    <div class="duas-colunas" style="margin-top:4px">
      <div class="principal">
        ${linhaDoTempo()}
        ${dados.pode_responder ? `<form class="cartao" id="formResp" style="display:flex;flex-direction:column;gap:12px">
            <label class="campo">Mensagem<textarea name="texto" rows="4" required data-colar-prints placeholder="${primeiraMsg ? 'Acrescente informações ao seu chamado.' : 'Escreva sua mensagem.'}"></textarea></label>
            <div class="barra-texto"><button type="button" class="btn-codigo" data-codigo title="Selecione o trecho (SQL, código, log) e clique para mostrar em bloco de código">{ } Código</button></div>
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:12px;align-items:center">
              <label class="tk-anexar"><input type="file" id="arquivos" multiple aria-label="Anexar arquivos"><span aria-hidden="true">📎</span> <span id="nArquivos">Anexar arquivos</span> <span class="suave mini">até ${anexoMaxMb()} MB cada</span></label>
              <button type="submit" class="btn">Enviar mensagem</button>
            </div>
          </form>` : '<div class="aviso erro">Este chamado foi encerrado. Para continuar o atendimento, <a href="cliente-novo.php">abra um novo chamado</a>.</div>'}
      </div>
      <aside class="lateral"><div class="cartao ficha">
        <div><span>Serviço</span><strong>${esc(c.servico || '—')}</strong></div>
        <div><span>Categoria</span><strong>${esc(c.categoria || '—')}</strong></div>
        <div><span>Responsável</span><strong>${esc(c.responsavel || 'A definir')}</strong></div>
        <div><span>Solicitante</span><strong>${esc(c.solicitante)}</strong></div>
        <div><span>Aberto em</span><strong>${dataHora(c.criado_em)}</strong></div>
        <div><span>Em cópia</span>${htmlCopias(c.id, dados.copias, dados.pode_responder)}</div>
      </div></aside>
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
  const resp = ev.target.dataset?.resp;
  if (resp) {
    ev.target.disabled = true;
    try {
      await postar('responder-resolucao.php', { chamado_id: id, resposta: resp });
      alerta(document.getElementById('msg'), resp === 'concordo' ? 'Obrigado! O chamado continua resolvido.' : 'Chamado reaberto: voltou para o consultor. Conte na mensagem o que ainda não funcionou.', 'verde');
      await carregar();
    } catch (e) { alerta(document.getElementById('msg'), e.message); ev.target.disabled = false; }
  }
});

document.getElementById('conteudo').addEventListener('change', ev => {
  if (ev.target.id !== 'arquivos') return;
  const n = ev.target.files.length;
  document.getElementById('nArquivos').textContent = n ? `${n} arquivo${n > 1 ? 's' : ''} selecionado${n > 1 ? 's' : ''}` : 'Anexar arquivos';
});

document.getElementById('conteudo').addEventListener('submit', async ev => {
  if (ev.target.id !== 'formResp') return;
  ev.preventDefault();
  const btn = ev.target.querySelector('button[type=submit]');
  btn.disabled = true;
  try {
    await postar('salvar-acao.php', { chamado_id: id, texto: ev.target.texto.value, arquivos: [...document.getElementById('arquivos').files, ...printsParaEnviar(ev.target.texto)] });
    limparPrints();
    document.getElementById('msg').classList.add('oculto');
    await carregar();
  } catch (e) { alerta(document.getElementById('msg'), e.message); btn.disabled = false; }
});

carregar();
</script>
<?php rodape(); ?>
