<?php
require_once __DIR__ . '/auth.php';
require_login();
require_once __DIR__ . '/layout.php';
topo('Parâmetros', 'parametros');
?>
<div class="page-head">
  <div>
    <div class="eyebrow">valores usados nas previsões</div>
    <h1>Parâmetros</h1>
  </div>
</div>

<p class="sub-linha" style="margin-bottom:16px">Valem para todas as casas, exceto quando a casa ou a negociação tem valor próprio.</p>
<form id="form-param" class="panel" style="padding:20px; max-width:620px" onsubmit="salvar(event)">
  <div id="campos" class="vazio">Carregando...</div>
  <button type="submit" class="btn" style="margin-top:6px">Salvar parâmetros</button>
</form>

<script>
const EM_REAIS = ['preco_venda', 'valor_terreno', 'orcamento_construcao', 'comissao_paulinho_rocha'];
const f = document.getElementById('form-param');

async function carregar() {
  try {
    const d = await getJson('listar-parametros.php');
    const box = document.getElementById('campos');
    box.className = '';
    box.innerHTML = d.parametros.map(p => {
      const moeda = EM_REAIS.includes(p.chave);
      return `<div class="field"><label>${esc(p.descricao)}</label>
        <input type="text" name="${esc(p.chave)}" class="${moeda ? 'moeda' : ''}" inputmode="decimal" value="${esc(moeda ? num(p.valor) : num(p.valor).replace(/,00$/, ''))}"></div>`;
    }).join('');
    box.querySelectorAll('.moeda').forEach(aplicarMascaraMoeda);
  } catch (e) { document.getElementById('campos').innerHTML = `<div class="erro">${esc(e.message)}</div>`; }
}

async function salvar(ev) {
  ev.preventDefault();
  const dados = lerForm(f);
  for (const k of Object.keys(dados)) {
    if (!EM_REAIS.includes(k)) dados[k] = String(dados[k]).replace(/\./g, '').replace(',', '.');
  }
  try { await postar('salvar-parametros.php', dados); toast('Parâmetros salvos.'); }
  catch (e) { alert(e.message); }
}

carregar();
</script>
<?php rodape(); ?>
