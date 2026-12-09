/* Helpers comuns das telas do sistema de Obras. */

const ROTULOS = {
  categoria: { material: 'Material', mao_de_obra: 'Mão de obra', servico: 'Serviço', documentacao: 'Documentação', comissao: 'Comissão', imposto: 'Imposto', terreno: 'Terreno (abate do lote)', outros: 'Outros' },
  etapa: { fundacao: 'Fundação', alvenaria: 'Alvenaria', laje_coberta: 'Laje / coberta', instalacoes: 'Instalações', acabamento: 'Acabamento', documentacao: 'Documentação', geral: 'Geral' },
  statusCasa: { planejada: 'Planejada', em_obra: 'Em obra', pronta: 'Pronta', vendida: 'Vendida', recebida: 'Recebida' },
  estagio: { interessado: 'Interessado', documentacao: 'Documentação', credito_aprovado: 'Crédito aprovado', contrato_assinado: 'Contrato assinado', registrado: 'Registrado', recebido: 'Recebido', desistiu: 'Desistiu' },
  pagoPor: { felipe: 'Felipe', valencacosta: 'VCosta' },
  statusLanc: { a_pagar: 'A pagar', pago: 'Pago' },
};

function esc(v) {
  return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function brl(v) {
  return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function num(v, casas = 2) {
  return Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas });
}

function dataBr(iso) {
  if (!iso) return '';
  const [a, m, d] = String(iso).slice(0, 10).split('-');
  return `${d}/${m}/${a}`;
}

function hojeIso() {
  const d = new Date();
  return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
}

function opcoes(mapa, selecionado, vazio) {
  let html = vazio !== undefined ? `<option value="">${esc(vazio)}</option>` : '';
  for (const [k, v] of Object.entries(mapa)) {
    html += `<option value="${esc(k)}"${String(k) === String(selecionado ?? '') ? ' selected' : ''}>${esc(v)}</option>`;
  }
  return html;
}

/* Máscara de moeda: o campo mostra 1.234,56; moedaParaDecimal devolve "1234.56". */
function aplicarMascaraMoeda(input) {
  input.setAttribute('inputmode', 'numeric');
  input.addEventListener('input', () => {
    const digitos = input.value.replace(/\D/g, '');
    input.value = digitos ? num(Number(digitos) / 100) : '';
  });
}
function moedaParaDecimal(texto) {
  const t = String(texto || '').trim();
  if (!t) return '';
  return String(Number(t.replace(/\./g, '').replace(',', '.')).toFixed(2));
}
function decimalParaMoeda(v) {
  return v === null || v === undefined || v === '' ? '' : num(v);
}

async function getJson(url) {
  const r = await fetch(url, { credentials: 'same-origin' });
  if (r.status === 401) { location.href = '/login.php?voltar=' + encodeURIComponent(location.pathname); throw new Error('sessão'); }
  const d = await r.json();
  if (!r.ok || !d.sucesso) throw new Error(mensagemErro(d));
  return d;
}

async function postar(url, dados) {
  const fd = new FormData();
  for (const [k, v] of Object.entries(dados)) fd.append(k, v ?? '');
  const r = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' });
  if (r.status === 401) { location.href = '/login.php'; throw new Error('sessão'); }
  let d = {};
  try { d = await r.json(); } catch (e) { /* resposta não-JSON */ }
  if (!r.ok || !d.sucesso) throw new Error(mensagemErro(d));
  return d;
}

/* Envia um arquivo (multipart) junto com campos simples. */
async function enviarArquivo(url, campos, arquivo) {
  const fd = new FormData();
  for (const [k, v] of Object.entries(campos)) fd.append(k, v ?? '');
  fd.append('arquivo', arquivo, arquivo.name);
  const r = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' });
  if (r.status === 401) { location.href = '/login.php'; throw new Error('sessão'); }
  let d = {};
  try { d = await r.json(); } catch (e) { /* resposta não-JSON */ }
  if (!r.ok || !d.sucesso) throw new Error(mensagemErro(d) || 'Falha no envio.');
  return d;
}

/* Foto grande vira JPEG de até 1600 px antes de subir. PDF e formatos que o
   navegador não abre (HEIC no Chrome, por exemplo) vão como estão. */
async function comprimirImagem(arquivo) {
  if (!/^image\/(jpeg|png|webp)$/.test(arquivo.type) || arquivo.size < 600 * 1024) return arquivo;
  try {
    const img = await createImageBitmap(arquivo);
    const escala = Math.min(1, 1600 / Math.max(img.width, img.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(img.width * escala);
    canvas.height = Math.round(img.height * escala);
    canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise(ok => canvas.toBlob(ok, 'image/jpeg', 0.8));
    if (!blob || blob.size >= arquivo.size) return arquivo;
    return new File([blob], arquivo.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
  } catch (e) {
    return arquivo;
  }
}

function tamanhoLegivel(bytes) {
  return bytes >= 1048576 ? num(bytes / 1048576, 1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
}

function mensagemErro(d) {
  if (!d) return 'Falha na comunicação com o servidor.';
  return (d.erro || 'Falha no servidor.') + (d.detalhes ? ': ' + d.detalhes.join(' ') : '') + (d.detalhe ? ' (' + d.detalhe + ')' : '');
}

/* Lê os campos [name] de um formulário. Campos .moeda viram decimal. */
function lerForm(form) {
  const dados = {};
  form.querySelectorAll('[name]').forEach(el => {
    dados[el.name] = el.classList.contains('moeda') ? moedaParaDecimal(el.value) : el.value;
  });
  return dados;
}

function abrirModal(id) { document.getElementById(id).classList.add('aberto'); }
function fecharModal(id) {
  const m = document.getElementById(id);
  m.classList.remove('aberto');
  const e = m.querySelector('.erro');
  if (e) e.remove();
}
function erroNoModal(id, msg) {
  const modal = document.querySelector('#' + id + ' .modal');
  let e = modal.querySelector('.erro');
  if (!e) { e = document.createElement('div'); e.className = 'erro'; modal.insertBefore(e, modal.children[1]); }
  e.textContent = msg;
}

function toast(msg) {
  let t = document.getElementById('toast');
  if (!t) { t = document.createElement('div'); t.id = 'toast'; t.className = 'toast'; document.body.appendChild(t); }
  t.textContent = msg;
  t.style.display = 'block';
  clearTimeout(t._timer);
  t._timer = setTimeout(() => { t.style.display = 'none'; }, 2500);
}

document.addEventListener('click', e => {
  if (e.target.classList && e.target.classList.contains('modal-fundo')) fecharModal(e.target.id);
});
