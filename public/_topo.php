<?php
require_once __DIR__ . '/../app/Auth.php';

function topo(string $titulo): void
{
    $aviso = pegarAviso();
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($titulo) ?> · Chamados de Suporte</title>
    <link rel="stylesheet" href="assets/css/estilo.css">
</head>
<body>
<header class="barra">
    <a class="logo" href="index.php">Chamados de Suporte</a>
    <nav>
        <a href="index.php">Chamados</a>
        <a class="botao botao-claro" href="novo.php">Abrir chamado</a>
        <?php $logado = Auth::usuario(); if ($logado): ?>
            <span><?= e($logado['nome']) ?> (<?= e(rotuloPapel($logado['papel'])) ?>)</span>
            <form method="post" action="sair.php" style="display:inline">
                <?= csrfInput() ?>
                <button class="botao botao-claro" type="submit">Sair</button>
            </form>
        <?php endif; ?>
    </nav>
</header>
<div class="conteudo">
    <?php if ($aviso): ?>
        <p class="aviso"><?= e($aviso) ?></p>
    <?php endif; ?>
    <?php
}

function rodape(): void
{
    ?>
</div>
<footer>Feito para organizar pedidos de suporte sem depender de recado no papel.</footer>
<script src="assets/js/app.js"></script>
</body>
</html>
    <?php
}
