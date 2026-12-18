<?php
/**
 * Telas públicas (entrada e criação de senha), redesenhadas em 17/12/2026 para o go-live:
 * painel da marca à esquerda (some em telas pequenas) e o formulário à direita.
 * Primeira tela que o cliente vê em janeiro, pelo e-mail de acesso.
 */

/** Painel da marca, com o que o portal oferece. */
function marca_publica(): void
{
    $item = fn(string $t) => '<li><span class="marca-check" aria-hidden="true">✓</span>' . $t . '</li>';
    ?>
  <aside class="login-marca">
    <div class="login-marca-topo">
      <div class="login-marca-logo">newsiga<span>Suporte</span></div>
    </div>
    <div class="login-marca-meio">
      <h1>Portal de Suporte</h1>
      <p>Abra e acompanhe os seus chamados do Protheus com a equipe da Newsiga.</p>
      <ul class="login-beneficios">
        <?= $item('Abra chamados com prints e anexos') ?>
        <?= $item('Acompanhe o andamento e todo o histórico') ?>
        <?= $item('Responda pelo portal ou pelo próprio e-mail') ?>
      </ul>
    </div>
    <div class="login-marca-rodape">Dúvidas no acesso? <a href="mailto:atendimento@newsiga.com.br">atendimento@newsiga.com.br</a></div>
  </aside>
<?php
}

/** Botão "Mostrar" em cada campo de senha da página. */
function mostrar_senha_js(): void
{
    ?>
<script>
document.querySelectorAll('input[type=password]').forEach(campo => {
  const caixa = document.createElement('span');
  caixa.className = 'senha-caixa';
  campo.parentNode.insertBefore(caixa, campo);
  caixa.appendChild(campo);
  const b = document.createElement('button');
  b.type = 'button'; b.className = 'ver-senha'; b.textContent = 'Mostrar';
  b.setAttribute('aria-label', 'Mostrar a senha');
  b.addEventListener('click', () => {
    const ver = campo.type === 'password';
    campo.type = ver ? 'text' : 'password';
    b.textContent = ver ? 'Ocultar' : 'Mostrar';
    b.setAttribute('aria-label', ver ? 'Ocultar a senha' : 'Mostrar a senha');
    campo.focus();
  });
  caixa.appendChild(b);
});
</script>
<?php
}
