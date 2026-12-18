<?php
/** Cabeçalho e menu comuns. Uso: topo('Título', 'painel'); ... rodape(); */

function topo(string $titulo, string $ativo): void
{
    $u = usuario();
    if (eh_equipe()) {
        $links = [
            'painel'   => ['equipe-painel.php', 'Painel'],
            'tickets'  => ['equipe-tickets.php', 'Tickets'],
            'acessos'  => ['equipe-acessos.php', 'Acessos'],
            'horas'    => ['equipe-horas.php', 'Horas'],
        ];
        if (eh_admin()) {
            $links['emails'] = ['admin-emails.php', 'E-mails'];
            $links['cadastros'] = ['admin-cadastros.php', 'Cadastros'];
        }
    } else {
        $links = [
            'painel' => ['cliente-painel.php', 'Chamados'],
            'novo'   => ['cliente-novo.php', 'Novo chamado'],
            'ajuda'  => ['como-usar.php', 'Como usar'],
        ];
    }
    $v = fn(string $arq) => filemtime(__DIR__ . '/' . $arq);
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf" content="<?= htmlspecialchars(csrf_token()) ?>">
<meta name="eu" content="<?= (int) ($u['id'] ?? 0) ?>">
<meta name="anexo-max-mb" content="<?= (int) parametro('anexo_max_mb', '20') ?>">
<title>Newsiga Helpdesk — <?= htmlspecialchars($titulo) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="helpdesk.css?v=<?= $v('helpdesk.css') ?>">
<link rel="icon" href="favicon.svg?v=1" type="image/svg+xml">
<script src="helpdesk.js?v=<?= $v('helpdesk.js') ?>"></script>
</head>
<body>
<header class="topo">
  <a class="logo" href="<?= pagina_inicial() ?>">newsiga<span><?= eh_equipe() ? 'Helpdesk' : 'Suporte' ?></span></a>
  <nav>
    <?php foreach ($links as $chave => [$url, $rotulo]): ?>
      <a href="<?= $url ?>"<?= $chave === $ativo ? ' class="ativo"' : '' ?>><?= $rotulo ?></a>
    <?php endforeach; ?>
    <span class="usuario"><?= htmlspecialchars($u['nome'] ?? '') ?> · <a href="logout.php">sair</a></span>
  </nav>
</header>
<?php if (eh_equipe()): ?><nav class="abas-tickets oculto" id="abasTickets" aria-label="Tickets abertos"></nav><?php endif; ?>
<main class="wrap">
<?php
}

/** Esqueleto de carregamento, igual ao esqueleto() do helpdesk.js, para o HTML inicial da página. */
function esqueleto_html(int $linhas = 6): string
{
    $larguras = [[46, 14, 12, 16], [38, 14, 10, 18], [52, 12, 14, 12], [41, 16, 12, 14]];
    $h = '<div class="esqueleto" aria-busy="true"><span class="sr">Carregando…</span>';
    for ($i = 0; $i < $linhas; $i++) {
        $h .= '<div class="esq-linha">' . implode('', array_map(fn($w) => '<span class="esq-barra" style="width:' . $w . '%"></span>', $larguras[$i % 4])) . '</div>';
    }
    return $h . '</div>';
}

function rodape(): void
{
    echo "</main>\n</body>\n</html>\n";
}
