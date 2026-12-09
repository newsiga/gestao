<?php
/** Cabeçalho e menu comuns das telas. Uso: topo('Título', 'painel'); ... rodape(); */

function topo(string $titulo, string $ativo): void
{
    $links = [
        'painel' => ['obras-painel.php', 'Painel'],
        'lancamentos' => ['obras-lancamentos.php', 'Lançamentos'],
        'cotacoes' => ['obras-cotacoes.php', 'Cotações'],
        'casas' => ['obras-casas.php', 'Casas'],
        'fornecedores' => ['obras-fornecedores.php', 'Fornecedores'],
        'vendas' => ['obras-vendas.php', 'Vendas'],
        'relatorios' => ['obras-relatorios.php', 'Relatórios'],
        'parametros' => ['obras-parametros.php', 'Parâmetros'],
    ];
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GV Construções — <?= htmlspecialchars($titulo) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="obras.css?v=<?= filemtime(__DIR__ . '/obras.css') ?>">
<script src="obras.js?v=<?= filemtime(__DIR__ . '/obras.js') ?>"></script>
</head>
<body>
<nav>
  <div class="wrap">
    <a class="logo" href="obras-painel.php">GV Construções<span>obras</span></a>
    <div class="nav-links">
      <?php foreach ($links as $chave => [$url, $rotulo]): ?>
        <a href="<?= $url ?>"<?= $chave === $ativo ? ' class="active"' : '' ?>><?= $rotulo ?></a>
      <?php endforeach; ?>
    </div>
    <div class="nav-user"><?= htmlspecialchars(nome_usuario_atual()) ?> · <a href="logout.php">sair</a></div>
  </div>
</nav>
<div class="wrap">
<?php
}

function rodape(): void
{
    echo "</div>\n</body>\n</html>\n";
}
