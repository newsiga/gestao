<?php
/** Novo chamado. Cliente abre para si; a equipe abre em nome de um cliente (?equipe=1 mostra o seletor). */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login();

topo('Novo chamado', eh_equipe() ? 'tickets' : 'novo');
?>
<div><a class="btn sec btn-voltar" href="<?= eh_equipe() ? 'equipe-tickets.php' : 'cliente-painel.php' ?>"><span aria-hidden="true">←</span> Voltar aos chamados</a></div>
<h1>Novo chamado</h1>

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
  <label class="campo">Anexos <span class="ajuda">Prints, XML, PDF, planilhas. Até 10 arquivos de até 20 MB cada.</span>
    <input type="file" id="arquivos" multiple>
  </label>
  <label class="campo">Em cópia <span class="ajuda">Opcional. E-mails de quem também acompanha o chamado, separados por vírgula.</span>
    <input type="text" name="copias" placeholder="nome@empresa.com.br">
  </label>
  <div style="display:flex;justify-content:flex-end;gap:12px">
    <button type="submit" class="btn" id="enviar">Enviar chamado</button>
  </div>
</form>

<script>
const ehEquipe = <?= eh_equipe() ? 'true' : 'false' ?>;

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
      s.innerHTML = opcoes(u.usuarios, '', 'Selecione');
    });
  }
}

document.getElementById('form').addEventListener('submit', async ev => {
  ev.preventDefault();
  const btn = document.getElementById('enviar');
  const dados = Object.fromEntries(new FormData(ev.target).entries());
  dados.arquivos = [...document.getElementById('arquivos').files, ...printsParaEnviar(ev.target.mensagem)];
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
