<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/comum.php';
require_login('equipe');

// Assinatura de quem está respondendo (migração 008). Sem a coluna, segue sem assinatura.
try {
    $st = getDb()->prepare('SELECT assinatura FROM usuarios WHERE id = ?');
    $st->execute([(int) usuario()['id']]);
    $minhaAssinatura = assinatura_html($st->fetchColumn() ?: '');
} catch (Throwable $e) {
    $minhaAssinatura = '';
}

topo('Atendimento', 'tickets');
?>
<div id="msg" class="oculto"></div>
<div id="avisoSalvo" class="sr" aria-live="polite"></div>
<div id="conteudo"><?= esqueleto_html() ?></div>

<script>
const id = Number(parametroUrl('id'));
window.ticketAtual = id;   // aba ativa (helpdesk.js)
const CHAVE_RASCUNHO = 'hd_rascunho_' + id;   // o texto da resposta sobrevive à troca de aba
const ehAdmin = <?= eh_admin() ? 'true' : 'false' ?>;
const euId = <?= (int) usuario()['id'] ?>;
/* Assinatura do consultor (HTML copiado do e-mail, já limpo no servidor) no fim da resposta pública (Felipe, 16/12/2026). */
const ASSINATURA_HTML = <?= json_encode($minhaAssinatura, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
let incluirAssinatura = true;
let dados = null, op = null;
let interna = false;
let formApAberto = null;    // id da ação com o formulário de mais um apontamento aberto
const ver = { publicas: true, internas: true, historico: false };

/* ---------- Apontamento de horas ---------- */
const dois = n => String(n).padStart(2, '0');
function hojeIso() { const d = new Date(); return `${d.getFullYear()}-${dois(d.getMonth() + 1)}-${dois(d.getDate())}`; }
function agoraHm() { const d = new Date(); return `${dois(d.getHours())}:${dois(d.getMinutes())}`; }
function fmtMin(m) { m = Number(m) || 0; return Math.floor(m / 60) + 'h' + dois(m % 60); }
function duracao(ini, fim) {
  if (!/^\d\d:\d\d$/.test(ini || '') || !/^\d\d:\d\d$/.test(fim || '')) return null;
  const [h1, m1] = ini.split(':').map(Number), [h2, m2] = fim.split(':').map(Number);
  return (h2 * 60 + m2) - (h1 * 60 + m1);
}

/* Relógio ao lado da hora: um clique grava a hora atual, sem abrir o seletor (Felipe, 15/12/2026). */
const BOTAO_AGORA = '<button type="button" class="ap-agora" data-agora title="Usar a hora atual" aria-label="Usar a hora atual">🕒</button>';

function camposAp(pref, inicio = '') {
  if (!op.tipos_hora.length) {
    return `<div class="aviso erro">Nenhum tipo de hora cadastrado. ${ehAdmin ? 'Cadastre em <a href="admin-cadastros.php">Cadastros › Tipos de hora</a>.' : 'Peça ao administrador para cadastrar.'}</div>`;
  }
  return `<div class="ap-campos">
    <label>Data<input type="date" name="${pref}data" value="${hojeIso()}" max="${hojeIso()}" required></label>
    <label>Início<span class="ap-hora"><input type="time" name="${pref}inicio" value="${inicio}" required>${BOTAO_AGORA}</span></label>
    <label>Fim<span class="ap-hora"><input type="time" name="${pref}fim" required>${BOTAO_AGORA}</span></label>
    <output class="ap-dur" aria-live="polite"></output>
  </div>`;
}

function htmlListaAp(lista) {
  if (!lista.length) return '';
  return '<ul class="ap-lista">' + lista.map(ap => `<li>
      <span class="ap-ic" aria-hidden="true">⏱</span>
      <strong>${fmtMin(ap.minutos)}</strong>
      <span>${dataHora(ap.data)} · ${String(ap.inicio || '').slice(0, 5)}–${String(ap.fim || '').slice(0, 5)}</span>
      <span class="suave">${esc(ap.tipo_hora)} · ${esc(ap.consultor)}</span>
      ${dados.editavel && (ehAdmin || Number(ap.consultor_id) === euId) ? `<button type="button" class="link perigo" data-ap-excluir="${ap.id}">Excluir</button>` : ''}
    </li>`).join('') + '</ul>';
}

function htmlFormAp(acaoId) {
  return `<form class="ap-form" data-acao="${acaoId}">
    <div class="ap-form-tit">Mais um apontamento nesta ação</div>
    ${camposAp('')}
    ${op.tipos_hora.length ? `<div class="ap-form-bot"><button type="button" class="btn sec" data-ap-cancelar>Cancelar</button><button type="submit" class="btn">Salvar apontamento</button></div>` : ''}
  </form>`;
}

/* Tipo de hora automático (HD-05): prévia da divisão pela grade, a mesma regra de
   dividir_por_tipo_hora() em apontamentos.php, que é quem decide ao gravar. */
function partesTipoHora(data, ini, fim) {
  const hm = v => Number(String(v).slice(0, 2)) * 60 + Number(String(v).slice(3, 5));
  const d = new Date(data + 'T12:00:00');
  if (isNaN(d)) return [];
  const dia = String(d.getDay() || 7);
  const a = hm(ini), b = hm(fim);
  const faixas = op.tipos_hora.filter(t => t.hora_inicio && t.hora_fim && String(t.dias || '').includes(dia)).map(t => [hm(t.hora_inicio), hm(t.hora_fim), t]);
  const padrao = op.tipos_hora.find(t => Number(t.padrao)) || null;
  const cortes = [...new Set([a, b, ...faixas.flatMap(([i, f]) => [i, f]).filter(c => c > a && c < b)])].sort((x, y) => x - y);
  const partes = [];
  for (let i = 0; i < cortes.length - 1; i++) {
    const t = (faixas.find(([fi, ff]) => fi <= cortes[i] && cortes[i] < ff) || [, , padrao])[2];
    const m = cortes[i + 1] - cortes[i], ult = partes[partes.length - 1];
    if (ult && t && ult.tipo === t) ult.min += m; else partes.push({ tipo: t, min: m });
  }
  return partes;
}

function atualizarDuracao(caixa) {
  const ini = caixa.querySelector('input[name$="inicio"]')?.value, fim = caixa.querySelector('input[name$="fim"]')?.value;
  const data = caixa.querySelector('input[name$="data"]')?.value;
  const out = caixa.querySelector('.ap-dur');
  if (!out) return;
  const m = duracao(ini, fim);
  let txt = m === null ? '' : m > 0 ? '= ' + fmtMin(m) : 'Fim antes do início';
  if (m > 0 && data) {
    const p = partesTipoHora(data, ini, fim);
    if (p.some(x => !x.tipo)) txt += ' · sem tipo de hora para parte do horário';
    else if (p.length === 1) txt += ' · ' + p[0].tipo.nome;
    else if (p.length > 1) txt += ' · ' + p.map(x => fmtMin(x.min) + ' ' + x.tipo.nome).join(' + ');
  }
  out.textContent = txt;
  out.classList.toggle('erro', m !== null && m <= 0);
}

/* "Status depois" sem repetir o status atual, que já é o "Manter" (Felipe, 15/12/2026). */
function opcoesStatusDepois(atual, interna) {
  return [['em_atendimento', 'Em atendimento'], ['aguardando', 'Aguardando » Retorno do cliente', true], ['aguardando_totvs', 'Aguardando » Chamado TOTVS'], ['resolvido', 'Resolvido', true]]
    .filter(([v, , soPublica]) => v !== atual && !(interna && soPublica))
    .map(([v, r]) => `<option value="${v}">${r}</option>`).join('');
}

const STATUS_EQUIPE = { novo: 'Novo', em_atendimento: 'Em atendimento', aguardando: 'Aguardando » Retorno do cliente', aguardando_totvs: 'Aguardando » Chamado TOTVS', resolvido: 'Resolvido', cancelado: 'Cancelado' };
const NOMES_CAMPO = { status: 'Status', responsavel: 'Responsável', servico: 'Serviço', categoria: 'Categoria', urgencia: 'Urgência', cobrar_cliente: 'Cobrar do cliente', apontamento: 'Apontamento', email: 'E-mail' };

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
        <div class="tl-dir">
          ${a.da_equipe && dados.editavel && !faltaClassificar(dados.chamado).length ? `<button type="button" class="tl-relogio" data-ap-acao="${a.id}" title="Apontar horas nesta ação" aria-label="Apontar horas na ação ${n}">⏱</button>` : ''}
          <span class="tl-num" title="Ação nº ${n}">${n}</span>
        </div>
      </header>
      <div class="tl-corpo">${corpoComPrints(a.texto_html, a.anexos)}</div>
      ${(() => { const aps = (dados.apontamentos || []).filter(ap => Number(ap.acao_id) === Number(a.id));
                 return aps.length || formApAberto === a.id ? `<div class="tl-horas">${htmlListaAp(aps)}${formApAberto === a.id ? htmlFormAp(a.id) : ''}</div>` : ''; })()}
    </article>
  </div>`;
}

/* Classificação obrigatória antes de qualquer ação da equipe (decisão do Felipe, 12/12/2026) */
const CAMPOS_CLASS = { servico_id: 'Serviço', categoria_id: 'Categoria', urgencia: 'Urgência', responsavel_id: 'Responsável' };
function faltaClassificar(c) { return Object.keys(CAMPOS_CLASS).filter(k => !c[k]); }

/* Hora em que o consultor abriu o ticket: vira o início sugerido do apontamento (Felipe, 12/12/2026). */
let inicioAtendimento = agoraHm();

/* Valores atuais da lateral (mesmo sem salvar), para irem junto com o Enviar. */
function camposClassificacao() {
  const form = document.getElementById('formClass');
  if (!form) return {};
  // Lê direto dos campos: FormData ignora campo desabilitado (ticket resolvido), e isso
  // apagava a classificação da tela ao reabrir.
  const r = {};
  Object.keys(CAMPOS_CLASS).forEach(k => { r[k] = form.elements[k]?.value || ''; });
  return r;
}

/* Destaca na lateral os campos de classificação vazios. */
function marcarFaltando(falta) {
  const form = document.getElementById('formClass');
  if (!form) return;
  Object.keys(CAMPOS_CLASS).forEach(k => form.elements[k]?.closest('.campo')?.classList.toggle('falta', falta.includes(k)));
}

/* Triagem sem botão: cada campo da classificação é salvo assim que muda (Felipe, 12/12/2026).
   As gravações vão em fila, para não se atropelarem. */
let filaClass = Promise.resolve();
function salvarClassificacao(nomes, el) {
  const form = document.getElementById('formClass');
  const todos = camposClassificacao();
  const campos = {};
  nomes.forEach(k => { campos[k] = todos[k]; });
  filaClass = filaClass.then(async () => {
    form.querySelector(':scope > .form-erro')?.remove();
    try {
      await postar('atualizar-chamado.php', { chamado_id: id, ...campos });
      Object.entries(campos).forEach(([k, v]) => { dados.chamado[k] = v === '' ? null : v; });
      atualizarAvisosClassificacao();
      const caixa = el?.closest('.campo, .check');
      if (caixa) { caixa.classList.remove('salvo'); void caixa.offsetWidth; caixa.classList.add('salvo'); setTimeout(() => caixa.classList.remove('salvo'), 1700); }
      document.getElementById('avisoSalvo').textContent = nomes.map(k => CAMPOS_CLASS[k] || 'Cobrança').join(' e ') + ' salvo.';
    } catch (e) {
      erroNoForm(form, e.message);
    }
  });
}

/* Atualiza destaques e avisos de "não classificado" sem redesenhar a tela (preserva texto e anexos da resposta). */
function atualizarAvisosClassificacao() {
  const falta = faltaClassificar(dados.chamado);
  marcarFaltando(falta);
  if (!falta.length) { document.getElementById('alertaClass')?.remove(); document.getElementById('bloqueioClass')?.remove(); return; }
  const b = document.getElementById('bloqueioClass');
  if (b) b.querySelector('strong').textContent = falta.map(k => CAMPOS_CLASS[k]).join(', ');
}

/* Depois de redesenhar a tela, devolve à lateral o que o consultor já tinha escolhido sem salvar. */
function restaurarClassificacao(antes) {
  if (!antes) return;
  const form = document.getElementById('formClass');
  ['servico_id', 'categoria_id', 'urgencia', 'responsavel_id'].forEach(k => { if (form.elements[k]) form.elements[k].value = antes[k]; });
  marcarFaltando(Object.keys(CAMPOS_CLASS).filter(k => !form.elements[k]?.value));
}

/* Mensagem de erro dentro do próprio formulário, perto de onde a pessoa está mexendo. */
function erroNoForm(form, texto) {
  let el = form.querySelector(':scope > .form-erro');
  if (!el) { el = document.createElement('div'); el.className = 'form-erro'; el.setAttribute('role', 'alert'); form.appendChild(el); }
  el.classList.remove('form-info');
  el.textContent = texto;
  el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
}

function htmlEvento(h) {
  if (h.campo === 'apontamento') {
    const excluido = !h.valor_novo;
    return `<div class="tl-item tl-evento ${excluido ? 'ap-excluido' : 'ap-incluido'}">
      <div class="tl-ponto" aria-hidden="true"></div>
      <div><strong>${esc(h.motivo || 'Apontamento')}:</strong> ${esc(h.valor_novo || h.valor_anterior || '')}
        <span class="suave"> · ${esc(h.autor)}, ${dataHora(h.criado_em)}</span></div>
    </div>`;
  }
  if (h.campo === 'email') {
    const falhou = /^FALHOU/.test(h.motivo || '');
    return `<div class="tl-item tl-evento ev-email${falhou ? ' falhou' : ''}">
      <div class="tl-ponto" aria-hidden="true"></div>
      <div><strong>✉ E-mail «${esc(h.valor_novo || '')}»</strong>${h.motivo ? ' · ' + esc(h.motivo) : ''}
        <span class="suave"> · ${dataHora(h.criado_em)}</span>
        ${/^fila:\d+$/.test(h.valor_anterior || '') ? `<div><button type="button" class="link-btn" data-ver-email="${h.valor_anterior.slice(5)}">Visualizar e-mail</button></div>` : ''}</div>
    </div>`;
  }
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

function subtitulo(c) {
  const primeira = dados.acoes[0];
  if (c.origem === 'equipe' && primeira && primeira.autor) {
    return `Ticket aberto pela equipe (<strong>${esc(primeira.autor)}</strong>) em nome de <strong>${esc(c.solicitante)}</strong> em ${dataHora(c.criado_em)}`;
  }
  const via = { portal: 'pelo portal', movidesk: 'no Movidesk' }[c.origem] || '';
  return `Ticket aberto ${via} por <strong>${esc(c.solicitante)}</strong> em ${dataHora(c.criado_em)}`;
}

/* Toda vez que a tela é redesenhada, os prints colados voltam para baixo do campo de texto. */
function render() { renderTela(); desenharPrints(document.getElementById('txtAcao')); }

function renderTela() {
  const c = dados.chamado;
  const totalMin = (dados.apontamentos || []).reduce((s, a) => s + Number(a.minutos), 0);
  const nInternas = dados.acoes.filter(a => !Number(a.publica)).length;
  const somas = {};
  (dados.apontamentos || []).forEach(ap => { somas[ap.consultor] = (somas[ap.consultor] || 0) + Number(ap.minutos); });
  const porConsultor = Object.entries(somas).sort((a, b) => b[1] - a[1]);
  const avulsos = (dados.apontamentos || []).filter(ap => !ap.acao_id);
  const txtAntes = document.getElementById('txtAcao');
  const rascunho = txtAntes ? txtAntes.value : (localStorage.getItem(CHAVE_RASCUNHO) || '');
  const apAntes = [...document.querySelectorAll("#apCampos [name]")].map(e => [e.name, e.value]);
  const fsClass = document.querySelector('#formClass .tk-campos');
  const classAntes = fsClass && !fsClass.disabled && dados.editavel ? camposClassificacao() : null;
  const fechado = c.status === 'fechado';
  const editavel = !!dados.editavel;   // só Novo, Em atendimento e Aguardando (Felipe, 12/12/2026)
  const falta = faltaClassificar(c);
  const bloqueado = falta.length > 0;
  const nomesFalta = falta.map(k => CAMPOS_CLASS[k]).join(', ');
  const cls = k => falta.includes(k) ? ' falta' : '';
  document.getElementById('conteudo').innerHTML = `
    <header class="tk-cab">
      <a class="tk-voltar" href="equipe-tickets.php">← Tickets</a>
      <div class="tk-sobre">Ticket #${c.id}${c.servico ? ' · ' + esc(c.servico) : ''}${c.categoria ? ' · ' + esc(c.categoria) : ''} · ${esc(c.empresa)}</div>
      <h1>${esc(c.assunto)}</h1>
      <div class="tk-meta">${chipStatus(c.status, c.status_rotulo)}
        ${c.urgencia ? `<span class="urg ${c.urgencia}">${URGENCIAS[c.urgencia]}</span>` : ''}
        <span class="suave">${subtitulo(c)}</span>
        ${['novo', 'em_atendimento'].includes(c.status) ? alertaIdade(diasDesde(c.criado_em)) : ''}</div>
    </header>

    <div class="tk-grade">
      <section class="tk-principal">
        ${editavel ? `<form class="cartao tk-compor ${interna ? 'interna' : ''}" id="formAcao">
          <div class="tk-abas" role="tablist" aria-label="Tipo de ação">
            <button type="button" role="tab" data-tipo="publica" aria-selected="${!interna}" class="${interna ? '' : 'ativa'}">Pública</button>
            <button type="button" role="tab" data-tipo="interna" aria-selected="${interna}" class="${interna ? 'ativa' : ''}">Interna</button>
            <span class="suave tk-dica">${interna ? 'Só a equipe vê. O cliente não recebe nada.' : 'O cliente vê no portal e recebe por e-mail.'}</span>
          </div>
          ${bloqueado ? `<div class="tk-bloqueio" id="bloqueioClass" role="status">Ticket ainda não classificado. Preencha na lateral: <strong>${esc(nomesFalta)}</strong>.</div>` : ''}
          <label class="sr" for="txtAcao">Texto da ação</label>
          <textarea id="txtAcao" name="texto" rows="5" required data-colar-prints placeholder="${interna ? 'Anotação interna…' : 'Escreva a resposta ao cliente…'}">${esc(rascunho)}</textarea>
          <div class="barra-texto"><button type="button" class="btn-codigo" data-codigo title="Selecione o trecho (SQL, código, log) e clique para mostrar em bloco de código">{ } Código</button></div>
          ${!interna && ASSINATURA_HTML ? `<div class="tk-assinatura">
            <label class="check"><input type="checkbox" id="chkAssinatura" ${incluirAssinatura ? 'checked' : ''}><span>Incluir assinatura</span></label>
            <div class="assinatura-email ${incluirAssinatura ? '' : 'apagada'}" id="previaAssinatura">${ASSINATURA_HTML}</div>
          </div>` : ''}
          <div class="tk-apontar">
            <fieldset id="apCampos"><legend class="tk-rot">Horas desta ação</legend>${camposAp('ap_', inicioAtendimento)}</fieldset>
          </div>
          <div class="tk-rodape">
            <label class="tk-anexar"><input type="file" id="arquivos" multiple aria-label="Anexar arquivos"><span aria-hidden="true">📎</span> <span id="nArquivos">Anexar arquivos</span> <span class="suave mini">até ${anexoMaxMb()} MB cada</span></label>
            <div class="tk-enviar">
              <label class="suave">Status depois
                <select name="novo_status">
                  <option value="">Manter (${esc(c.status_rotulo)})</option>
                  ${opcoesStatusDepois(chaveStatus(c), interna)}
                </select>
              </label>
              <button type="submit" class="btn">Enviar</button>
            </div>
          </div>
        </form>` : `<div class="cartao tk-travado"><strong>Ticket ${esc(c.status_rotulo.toLowerCase())}.</strong> Não aceita mais ações, apontamentos nem alterações.${c.status === 'resolvido' ? ' Para continuar o atendimento, reabra pelo campo Status, na lateral. Se o cliente responder ou não concordar com a resolução, o ticket também volta para Em atendimento.' : c.status === 'fechado' ? ' Ticket fechado não pode ser reaberto: o cliente deve abrir um novo chamado.' : ''}</div>`}

        <div class="tk-visualizar" role="group" aria-label="Visualizar">
          <span>Visualizar:</span>
          <label><input type="checkbox" data-ver="publicas" ${ver.publicas ? 'checked' : ''}> Ações públicas</label>
          <label><input type="checkbox" data-ver="internas" ${ver.internas ? 'checked' : ''}> Ações internas</label>
          <label><input type="checkbox" data-ver="historico" ${ver.historico ? 'checked' : ''}> Histórico de alterações</label>
        </div>

        <div class="tl">${linhaDoTempo()}</div>
      </section>

      <aside class="tk-lateral">
        <form class="cartao tk-form" id="formClass">
          <div class="tk-bloco tk-bloco-status">
        <label class="tk-status ${esc(c.status)}${chaveStatus(c) === 'aguardando_totvs' ? ' totvs' : ''}"><span class="tk-rot">Status</span>
          <select id="selStatusTopo" ${editavel || c.status === 'resolvido' ? '' : 'disabled'}>
            ${editavel ? opcoesMapa(STATUS_EQUIPE, chaveStatus(c))
              : c.status === 'resolvido' ? '<option value="resolvido" selected>Resolvido</option><option value="em_atendimento">Reabrir (Em atendimento)</option>'
              : `<option selected>${esc(c.status_rotulo)}</option>`}
          </select>
        </label>
          </div>
          <fieldset class="tk-campos" ${editavel ? '' : 'disabled'}><legend class="sr">Classificação</legend>
          ${editavel && bloqueado ? `<div class="tk-alerta" id="alertaClass" role="status"><strong>Ticket não classificado.</strong> Preencha os campos em destaque. Cada campo é salvo assim que você escolhe.</div>` : ''}
          <label class="campo${cls('servico_id')}">Serviço<select name="servico_id">${opcoes(op.servicos, c.servico_id, '—')}</select></label>
          <div class="tk-par">
            <label class="campo${cls('categoria_id')}">Categoria<select name="categoria_id">${opcoes(op.categorias, c.categoria_id, '—')}</select></label>
            <label class="campo${cls('urgencia')}">Urgência<select name="urgencia">${opcoesMapa(URGENCIAS, c.urgencia, 'Não informada')}</select></label>
          </div>
          <div class="campo${cls('responsavel_id')}">
            <span class="tk-rot-linha"><label for="selResp">Responsável</label><button type="button" class="link" id="btnParaMim">Atribuir para mim</button></span>
            <select name="responsavel_id" id="selResp">${opcoes(op.consultores, c.responsavel_id, 'Não atribuído')}</select>
          </div>
          </fieldset>
        </form>
        <div class="cartao tk-form">
          <div class="tk-bloco">
            <div class="tk-rot">Solicitante</div>
            <div class="tk-solic">
              <strong>${esc(c.solicitante)}</strong>
              <span>${esc(c.solicitante_email)}</span>
              <span>${esc(c.empresa)}${c.departamento ? ' » ' + esc(c.departamento) : ''}</span>
            </div>
            <a class="tk-link-acessos" href="equipe-acessos.php?empresa_id=${c.empresa_id}" target="_blank" rel="noopener">🔑 Acessos da ${esc(c.empresa)}</a>
          </div>
          ${dados.copias.length || dados.editavel ? `<div class="tk-bloco"><div class="tk-rot">Em cópia</div>${htmlCopias(c.id, dados.copias, dados.editavel)}</div>` : ''}
        </div>
        <div class="cartao tk-horas">
          <h2>Horas</h2>
          ${porConsultor.length ? `<ul class="tk-porcons">${porConsultor.map(([nome, m]) => `<li><span>${esc(nome)}</span><strong>${fmtMin(m)}</strong></li>`).join('')}
             <li class="total"><span>Total</span><strong>${fmtMin(totalMin)}</strong></li></ul>`
             : '<div class="suave">Nenhuma hora apontada.</div>'}
          ${avulsos.length ? `<div class="tk-rot" style="margin-top:12px">Sem ação vinculada (testes antigos)</div>${htmlListaAp(avulsos)}` : ''}
        </div>
        <div class="cartao"><dl class="tk-fatos">
          <div><dt>Aberto em</dt><dd>${dataHora(c.criado_em)}</dd></div>
          <div><dt>Última ação</dt><dd>${dataHora(c.ultima_acao_em || c.criado_em)}</dd></div>
          <div><dt>Ações</dt><dd>${dados.acoes.length}${nInternas ? ` (${nInternas} interna${nInternas > 1 ? 's' : ''})` : ''}</dd></div>
        </dl></div>
      </aside>
    </div>`;
  const fsAp = document.getElementById("apCampos");
  if (fsAp) { apAntes.forEach(([n, v]) => { const el = fsAp.querySelector(`[name="${n}"]`); if (el) el.value = v; }); atualizarDuracao(fsAp); }
  raiz.querySelectorAll(".ap-form").forEach(atualizarDuracao);
  restaurarClassificacao(classAntes);
}

async function carregar() {
  try {
    [dados, op] = await Promise.all([getJson('chamado-dados.php?id=' + id), op ? Promise.resolve(op) : getJson('listar-opcoes.php')]);
    render();
    registrarAbaTicket(id, dados.chamado.assunto);
  } catch (e) {
    document.getElementById('conteudo').innerHTML = `<div class="vazio">${esc(e.message)}</div>`;
  }
}

const raiz = document.getElementById('conteudo');
const msg = document.getElementById('msg');

raiz.addEventListener('click', ev => {
  const t = ev.target;
  if (t.dataset.tipo) { interna = t.dataset.tipo === 'interna'; render(); return; }
  const abrirAp = t.closest('[data-ap-acao]');
  if (abrirAp) {
    const alvo = Number(abrirAp.dataset.apAcao);
    formApAberto = formApAberto === alvo ? null : alvo;
    render();
    raiz.querySelector('.ap-form input[name="inicio"]')?.focus();
    return;
  }
  if (t.closest('[data-ap-cancelar]')) { formApAberto = null; render(); return; }
  const excluir = t.closest('[data-ap-excluir]');
  if (excluir) {
    if (!confirm('Excluir este apontamento? A exclusão fica registrada no histórico do chamado.')) return;
    excluir.disabled = true;
    postar('excluir-apontamento.php', { id: excluir.dataset.apExcluir })
      .then(() => { msg.classList.add('oculto'); return carregar(); })
      .catch(e => { alerta(msg, e.message); excluir.disabled = false; });
    return;
  }
  if (t.id === 'btnParaMim') {
    const eu = op.consultores.find(c => Number(c.id) === euId);
    if (!eu) { alerta(msg, 'Seu usuário não está na lista de consultores ativos.'); return; }
    const resp = document.getElementById('selResp');
    resp.value = String(euId);
    salvarClassificacao(['responsavel_id'], resp);
  }
});

raiz.addEventListener('change', async ev => {
  const t = ev.target;
  if (t.form?.id === 'formClass' && CAMPOS_CLASS[t.name]) {
    salvarClassificacao([t.name], t);
  } else if (t.dataset.ver) {
    ver[t.dataset.ver] = t.checked;
    document.querySelector('.tl').innerHTML = linhaDoTempo();
  } else if (t.id === 'arquivos') {
    const n = t.files.length;
    document.getElementById('nArquivos').textContent = n ? `${n} arquivo${n > 1 ? 's' : ''} selecionado${n > 1 ? 's' : ''}` : 'Anexar arquivos';
  } else if (t.id === 'selStatusTopo') {
    const novo = t.value;
    if (dados.chamado.status === 'resolvido') {
      if (!confirm('Reabrir este ticket? Ele volta para Em atendimento.')) { t.value = 'resolvido'; return; }
      t.disabled = true;
      try { await postar('atualizar-chamado.php', { chamado_id: id, status: 'em_atendimento' }); msg.classList.add('oculto'); await carregar(); }
      catch (e) { alerta(msg, e.message); t.value = 'resolvido'; t.disabled = false; }
      return;
    }
    if (novo === 'cancelado' && !confirm('Cancelar este chamado?')) { t.value = chaveStatus(dados.chamado); return; }
    // Já há texto na resposta: o status escolhido no topo vai para o "Status depois" e sai junto com a ação (Felipe, 12/12/2026)
    const fa = document.getElementById('formAcao');
    const opDepois = fa?.elements['novo_status']?.querySelector(`option[value="${novo}"]`);
    if (fa && fa.elements['texto'].value.trim() && opDepois) {
      fa.elements['novo_status'].value = novo;
      t.value = chaveStatus(dados.chamado);
      erroNoForm(fa, `O status "${STATUS_EQUIPE[novo]}" será aplicado quando você clicar em Enviar.`);
      fa.querySelector(':scope > .form-erro').classList.add('form-info');
      fa.querySelector('button[type=submit]').focus();
      return;
    }
    if (['aguardando', 'resolvido'].includes(novo) && !confirm(`Mudar para "${STATUS_EQUIPE[novo]}" sem escrever ao cliente?\n\nPara avisar o cliente, escreva uma ação pública e escolha o status em "Status depois".`)) {
      t.value = chaveStatus(dados.chamado); return;
    }
    t.disabled = true;
    try { await postar('atualizar-chamado.php', { chamado_id: id, ...(novo === 'cancelado' ? {} : camposClassificacao()), status: novo }); msg.classList.add('oculto'); await carregar(); }
    catch (e) { alerta(msg, e.message); t.value = chaveStatus(dados.chamado); t.disabled = false; }
  }
});

/* Clicou num campo de hora vazio: preenche com a hora atual (Felipe, 12/12/2026). */
function horaAgora(ev) {
  const b = ev.target.closest('[data-agora]');
  if (!b) return;
  ev.preventDefault();
  const campo = b.parentElement.querySelector('input[type="time"]');
  campo.value = agoraHm();
  atualizarDuracao(b.closest('.ap-campos'));
}
raiz.addEventListener('click', horaAgora);

function horaAtualSeVazio(ev) {
  const t = ev.target;
  if (t.type !== 'time' || t.value || !t.closest('.ap-campos')) return;
  t.value = agoraHm();
  atualizarDuracao(t.closest('.ap-campos'));
}
raiz.addEventListener('focusin', horaAtualSeVazio);

raiz.addEventListener('change', ev => {
  if (ev.target.id !== 'chkAssinatura') return;
  incluirAssinatura = ev.target.checked;
  document.getElementById('previaAssinatura')?.classList.toggle('apagada', !incluirAssinatura);
});

/* Enviar com o Fim em branco grava a hora atual e envia num clique só, como no Movidesk (Felipe, 16/12/2026).
   Roda antes da validação do navegador, que antes parava no Fim vazio e pedia um segundo clique. */
raiz.addEventListener('click', ev => {
  const b = ev.target.closest('#formAcao button[type=submit]');
  if (!b) return;
  const fs = document.getElementById('apCampos');
  const ini = fs?.querySelector('input[name="ap_inicio"]'), fim = fs?.querySelector('input[name="ap_fim"]');
  if (!ini || !fim || fim.value) return;
  let hm = agoraHm();
  if (ini.value && hm <= ini.value) {            // mesmo minuto do início: conta 1 minuto
    const m = Math.min(Number(ini.value.slice(0, 2)) * 60 + Number(ini.value.slice(3, 5)) + 1, 23 * 60 + 59);
    hm = `${dois(Math.floor(m / 60))}:${dois(m % 60)}`;
  }
  fim.value = hm;
  atualizarDuracao(fs.querySelector('.ap-campos'));
}, true);
raiz.addEventListener('click', horaAtualSeVazio);

raiz.addEventListener('input', ev => {
  if (ev.target.id === 'txtAcao') {
    if (ev.target.value) localStorage.setItem(CHAVE_RASCUNHO, ev.target.value); else localStorage.removeItem(CHAVE_RASCUNHO);
  }
  const caixa = ev.target.closest('.ap-campos');
  if (caixa) atualizarDuracao(caixa);
});

raiz.addEventListener('submit', async ev => {
  ev.preventDefault();
  const form = ev.target;
  const botao = ev.submitter;
  if (botao) { botao.disabled = true; botao.dataset.txt = botao.textContent; botao.textContent = 'Salvando…'; }
  form.querySelector(':scope > .form-erro')?.remove();
  try {
    if (form.id === 'formAcao') {
      // A classificação da lateral vai junto com o Enviar (Felipe, 12/12/2026)
      const classif = camposClassificacao();
      const falta = Object.keys(CAMPOS_CLASS).filter(k => !classif[k]);
      marcarFaltando(falta);
      if (falta.length) throw new Error('Antes de enviar, classifique o ticket na lateral. Falta preencher: ' + falta.map(k => CAMPOS_CLASS[k]).join(', ') + '.');
      const f = new FormData(form);
      await postar('salvar-acao.php', {
        ...classif,
        chamado_id: id, texto: form.texto.value, publica: interna ? 0 : 1,
        incluir_assinatura: !interna && ASSINATURA_HTML && incluirAssinatura ? 1 : 0,
        novo_status: form.novo_status.value, arquivos: [...document.getElementById('arquivos').files, ...printsParaEnviar(form.texto)],
        ap_data: f.get('ap_data'), ap_inicio: f.get('ap_inicio'), ap_fim: f.get('ap_fim'),
      });
      form.texto.value = '';
      limparPrints();
      localStorage.removeItem(CHAVE_RASCUNHO);
      inicioAtendimento = agoraHm();                  // a próxima ação começa agora
      document.getElementById('apCampos')?.remove();   // e com os campos de hora limpos
    } else if (form.classList.contains('ap-form')) {
      const f = new FormData(form);
      await postar('salvar-apontamento.php', {
        chamado_id: id, acao_id: form.dataset.acao,
        data: f.get('data'), inicio: f.get('inicio'), fim: f.get('fim'),
      });
      formApAberto = null;
    } else if (form.id === 'formClass') {
      await postar('atualizar-chamado.php', { chamado_id: id, ...camposClassificacao() });
    }
    msg.classList.add('oculto');
    await carregar();
  } catch (e) {
    erroNoForm(form, e.message);
    if (botao) { botao.disabled = false; botao.textContent = botao.dataset.txt; }
  }
});

if (parametroUrl('novo')) alerta(msg, 'Chamado aberto em nome do cliente.', 'verde');
carregar();
</script>
<dialog id="dlgEmail" class="dlg-email">
  <div class="dlg-cab"><strong>Visualizar e-mail</strong><button type="button" class="btn sec btn-mini" id="dlgEmailFechar">Fechar</button></div>
  <div id="dlgEmailCorpo"></div>
</dialog>
<script>
/* "Visualizar e-mail" no histórico, como no Movidesk */
const SIT_EMAIL = { pendente: 'Na fila', enviado: 'Enviado', erro: 'Erro no envio', suspenso: 'Não enviado (envio desligado)', cancelado: 'Cancelado' };
document.addEventListener('click', async ev => {
  const dlg = document.getElementById('dlgEmail');
  if (ev.target.id === 'dlgEmailFechar') { dlg.close(); return; }
  const b = ev.target.closest('[data-ver-email]');
  if (!b) return;
  try {
    const { email: e } = await getJson('email-ver.php?id=' + b.dataset.verEmail);
    document.getElementById('dlgEmailCorpo').innerHTML = `<div class="email-meta">
        <div><strong>De:</strong> ${esc(e.de)}</div>
        <div><strong>Data:</strong> ${dataHora(e.enviado_em || e.criado_em)}</div>
        <div><strong>Para:</strong> ${esc(e.para)}${e.cc ? ' · <strong>Cc:</strong> ' + esc(e.cc) : ''}${e.para_original ? ' <span class="suave">(' + esc(e.para_original) + ')</span>' : ''}</div>
        <div><strong>Responder para:</strong> ${e.reply_to ? esc(e.reply_to) : '<span class="suave">(sem endereço de resposta: falta EMAIL_DOMINIO_RESPOSTA no config)</span>'}</div>
        <div><strong>Assunto:</strong> ${esc(e.assunto)}</div>
        <div><strong>Situação:</strong> <span class="chip-fila ${e.status}">${SIT_EMAIL[e.status] || e.status}</span>${e.erro && e.status !== 'enviado' ? ' <span class="suave">' + esc(e.erro) + '</span>' : ''}</div>
      </div>
      <iframe class="email-previa" sandbox="" title="Prévia do e-mail"></iframe>`;
    document.querySelector('#dlgEmailCorpo .email-previa').srcdoc = e.corpo_html;
    dlg.showModal();
  } catch (err) { alert(err.message); }
});
</script>
<?php rodape(); ?>
