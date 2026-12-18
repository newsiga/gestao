<?php
/**
 * "Como usar o portal" (13/12/2026): substitui o POP em PDF do Movidesk. Página aberta,
 * sem login, para o link do e-mail de onboarding funcionar antes de o cliente criar a senha.
 * Os prazos vêm de Cadastros › Parâmetros, os mesmos que o cron-status.php usa.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/comum.php';

$prazoAguardando = (int) parametro('prazo_aguardando_dias', '5');
$prazoFechamento = (int) parametro('prazo_fechamento_dias', '5');
$logado = esta_logado();
$dias = fn(int $n) => $n === 1 ? '1 dia corrido' : "$n dias corridos";
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Newsiga Suporte — Como usar o portal</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="helpdesk.css?v=<?= filemtime(__DIR__ . '/helpdesk.css') ?>">
<link rel="icon" href="favicon.svg?v=1" type="image/svg+xml">
</head>
<body>
<header class="topo">
  <a class="logo" href="<?= $logado ? pagina_inicial() : 'login.php' ?>">newsiga<span>Suporte</span></a>
  <nav><a href="<?= $logado ? pagina_inicial() : 'login.php' ?>"><?= $logado ? 'Voltar ao portal' : 'Entrar no portal' ?></a></nav>
</header>
<main class="wrap como-usar">
  <div>
    <h1>Como usar o portal de suporte</h1>
    <p class="suave">O portal é o canal oficial para abrir e acompanhar os seus atendimentos com a Newsiga.</p>
  </div>

  <section class="cartao">
    <h2>1. Acesso</h2>
    <ul>
      <li>Endereço: <strong><?= htmlspecialchars(preg_replace('#^https?://#', '', rtrim(defined('BASE_URL') ? BASE_URL : 'https://helpdesk.newsiga.com.br', '/'))) ?></strong></li>
      <li>Login: o seu <strong>e-mail</strong>.</li>
      <li>Senha: você cria pelo link do e-mail de boas-vindas. Se esquecer, use <strong>Esqueci a senha</strong> na tela de entrada.</li>
    </ul>
  </section>

  <section class="cartao">
    <h2>2. Abrir um chamado</h2>
    <ol>
      <li>No menu, clique em <strong>Novo chamado</strong>.</li>
      <li>Escolha o <strong>Serviço</strong> e a <strong>Categoria</strong> do assunto.</li>
      <li>Em <strong>Assunto</strong>, escreva um título curto e claro.</li>
      <li>Em <strong>Mensagem</strong>, descreva o problema: rotina, passos e a mensagem de erro. Você pode colar prints direto no texto com <strong>Ctrl+V</strong>.</li>
      <li>Se precisar, inclua <strong>anexos</strong> (XML, PDF, planilhas: até 10 arquivos de 20 MB) e, em <strong>Em cópia</strong>, o e-mail de quem também acompanha.</li>
      <li>Clique em <strong>Enviar chamado</strong>. Você recebe um e-mail com o número do chamado.</li>
    </ol>
    <p class="suave">Um assunto por chamado. Se surgir outro assunto, abra outro chamado: assim cada um tem o seu histórico e nada se perde.</p>
  </section>

  <section class="cartao">
    <h2>3. Acompanhar e responder</h2>
    <ul>
      <li>No <strong>painel</strong> ficam os seus chamados: <strong>Pendentes</strong>, <strong>Aguardando minha aprovação</strong> e <strong>Encerrados</strong>.</li>
      <li>A cada resposta do consultor você recebe um e-mail. Responda pelo portal ou <strong>respondendo o próprio e-mail</strong>: a resposta entra no chamado.</li>
      <li>Chamados são abertos <strong>só pelo portal</strong>. E-mail novo enviado para endereços da Newsiga não abre chamado.</li>
    </ul>
  </section>

  <section class="cartao">
    <h2>4. Status do chamado</h2>
    <table class="t status-ajuda">
      <thead><tr><th scope="col">Status</th><th scope="col">O que significa</th></tr></thead>
      <tbody>
        <tr><td><span class="chip novo">Novo</span></td><td>Chamado recebido, aguardando o início do atendimento.</td></tr>
        <tr><td><span class="chip em_atendimento">Em atendimento</span></td><td>Um consultor está trabalhando no chamado.</td></tr>
        <tr><td><span class="chip aguardando">Aguardando » Retorno do cliente</span></td><td>O consultor respondeu e aguarda o seu retorno: um teste, uma informação ou a confirmação da solução.
          <strong>Sem resposta em <?= $dias($prazoAguardando) ?>, o chamado passa para Resolvido.</strong></td></tr>
        <tr><td><span class="chip aguardando totvs">Aguardando » Chamado TOTVS</span></td><td>Depende de um retorno da TOTVS. O prazo acima não vale enquanto isso.</td></tr>
        <tr><td><span class="chip resolvido">Resolvido</span></td><td>Solução apresentada. Você pode <strong>concordar ou não</strong> com ela pelo portal ou pelos botões do e-mail.
          Se responder ou não concordar, o chamado <strong>volta para Em atendimento</strong>.
          <strong>Sem interação em <?= $dias($prazoFechamento) ?>, o chamado é Fechado.</strong></td></tr>
        <tr><td><span class="chip fechado">Fechado</span></td><td>Encerrado em definitivo: não recebe mais respostas, nem pelo portal nem por e-mail.
          Para continuar o assunto, <strong>abra um novo chamado</strong> e cite o número do anterior.</td></tr>
      </tbody>
    </table>
  </section>

  <section class="cartao">
    <h2>Por que usar o portal</h2>
    <ul>
      <li>Organiza e prioriza as demandas.</li>
      <li>Mantém o histórico de cada atendimento.</li>
      <li>Dá mais agilidade ao suporte.</li>
      <li>Evita que solicitações se percam no WhatsApp ou no e-mail.</li>
    </ul>
    <p class="suave">Dúvidas no acesso ou na abertura de chamados? Fale com o seu consultor.</p>
  </section>
</main>
</body>
</html>
