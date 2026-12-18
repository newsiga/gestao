<?php
/** Novo chamado. Cliente abre para si; a equipe abre em nome de um cliente (?equipe=1 mostra o seletor). */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login();

topo('Novo ticket', eh_equipe() ? 'tickets' : 'novo');
?>
<div><a class="btn sec btn-voltar" href="<?= eh_equipe() ? 'equipe-tickets.php' : 'cliente-painel.php' ?>"><span aria-hidden="true">←</span> Voltar aos tickets</a></div>
<h1>Novo ticket</h1>

<div id="msg" class="oculto"></div>

<form id="form" class="cartao" style="display:flex;flex-direction:column;gap:18px;max-width:880px">
  <?php if (eh_equipe()): ?>
  <div class="grade-campos">
    <label class="campo">Empresa<select id="empresa"></select></label>
    <label class="campo">Solicitante<select name="solicitante_id" id="solicitante" required></select></label>
  </div>
  <?php endif; ?>
  <div class="grade-campos">
    <label class="campo">Serviço<select name="servico_id" id="servico" required></select></label>
    <label class="campo">Categoria<select name="categoria_id" id="categoria" required></select></label>
  </div>
  <label class="campo">Assunto<input type="text" name="assunto" maxlength="255" required placeholder="Título breve e descritivo"></label>
  <label class="campo">Mensagem
    <textarea name="mensagem" rows="8" required data-colar-prints placeholder="Descreva o problema com o máximo de detalhes: rotina, passos, mensagem de erro. Você pode colar prints aqui (Ctrl+V)."></textarea>
  </label>
  <label class="campo">Anexos <span class="ajuda">Prints, XML, PDF, planilhas. Até 10 arquivos de até <span data-anexo-max>20</span> MB cada.</span>
    <input type="file" id="arquivos" multiple>
  </label>
  <label class="campo">Em cópia <span class="ajuda">Opcional. E-mails de quem também acompanha o ticket: digite cada um e tecle Enter.</span>
    <input type="text" name="copias" id="copias" data-emails="10" placeholder="nome@empresa.com.br">
  </label>
  <?php if (eh_equipe()): ?>
  <label class="campo" style="margin-top:-8px">Incluir em cópia uma pessoa da empresa
    <select id="addCopia" disabled><option value="">Escolha a empresa primeiro</option></select>
  </label>
  <?php endif; ?>
  <div style="display:flex;justify-content:flex-end;gap:12px">
    <button type="submit" class="btn" id="enviar">Enviar ticket</button>
  </div>
</form>

<script>
const ehEquipe = <?= eh_equipe() ? 'true' : 'false' ?>;
let pessoas = [];

/* Lista "Incluir em cópia": pessoas da empresa, menos o solicitante e quem já está no campo. */
function montarCopias() {
  const sel = document.getElementById('addCopia');
  if (!sel) return;
  const solicitante = document.getElementById('solicitante').value;
  const ja = document.getElementById('copias').value.toLowerCase();
  const livres = pessoas.filter(p => String(p.id) !== solicitante && !ja.includes(String(p.email).toLowerCase()));
  sel.disabled = !pessoas.length;
  sel.innerHTML = !pessoas.length ? '<option value="">Escolha a empresa primeiro</option>'
    : '<option value="">' + (livres.length ? 'Escolha para incluir…' : 'Todas as pessoas já estão incluídas') + '</option>'
      + livres.map(p => `<option value="${esc(p.email)}">${esc(p.nome)} · ${esc(p.email)}</option>`).join('');
}

async function iniciar() {
  const d = await getJson('listar-opcoes.php');
  document.getElementById('servico').innerHTML = opcoes(d.servicos, '', 'Selecione');
  document.getElementById('categoria').innerHTML = opcoes(d.categorias, '', 'Selecione');
  if (ehEquipe) {
    const emp = document.getElementById('empresa');
    emp.innerHTML = opcoes(d.empresas, '', 'Selecione');
    emp.addEventListener('change', async () => {
      const s = document.getElementById('solicitante');
      s.innerHTML = '<option value="">Carregando…</option>';
      const u = emp.value ? await getJson('listar-usuarios.php?tipo=cliente&empresa_id=' + emp.value) : { usuarios: [] };
      pessoas = u.usuarios.filter(p => p.status === 'ativo');
      s.innerHTML = opcoes(pessoas, '', 'Selecione');
      // Etiqueta de quem é cadastrado mostra "Nome <e-mail>", como no Movidesk
      const campoCopias = document.getElementById('copias');
      if (campoCopias._emails) campoCopias._emails.nomes(Object.fromEntries(pessoas.map(p => [String(p.email).toLowerCase(), p.nome])));
      montarCopias();
    });
    document.getElementById('solicitante').addEventListener('change', montarCopias);
    /* Em cópia com as pessoas cadastradas da empresa, como o Solicitante (Fernando, 16/12/2026).
       Escolher alguém acrescenta o e-mail ao campo, que continua aceitando e-mails digitados. */
    document.getElementById('addCopia').addEventListener('change', ev => {
      const email = ev.target.value;
      if (!email) return;
      const campo = document.getElementById('copias');
      if (campo._emails) campo._emails.adicionar(email);
      else {
        const lista = campo.value.split(/[,;\s]+/).filter(Boolean);
        if (!lista.some(e => e.toLowerCase() === email.toLowerCase())) lista.push(email);
        campo.value = lista.join(', ');
      }
      montarCopias();
    });
    /* Retirar uma etiqueta devolve a pessoa à lista "Incluir em cópia". */
    document.getElementById('copias').addEventListener('input', montarCopias);
  }
}

document.getElementById('form').addEventListener('submit', async ev => {
  ev.preventDefault();
  const btn = document.getElementById('enviar');
  const dados = Object.fromEntries(new FormData(ev.target).entries());
  dados.arquivos = [...arquivosEscolhidos(document.getElementById('arquivos')), ...printsParaEnviar(ev.target.mensagem)];
  btn.disabled = true;
  try {
    const r = await postar('salvar-chamado.php', dados);
    location.href = (ehEquipe ? 'equipe-tickets.php' : 'cliente-painel.php') + '?aberto=' + r.id;
  } catch (e) {
    alerta(document.getElementById('msg'), e.message);
    window.scrollTo(0, 0);
    btn.disabled = false;
  }
});

iniciar().catch(e => alerta(document.getElementById('msg'), e.message));
</script>
<?php rodape(); ?>
