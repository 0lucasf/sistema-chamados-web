<?php
require_once __DIR__ . '/../app/Auth.php';
iniciarSessao();

if (Auth::usuario() !== null) {
    header('Location: index.php');
    exit;
}

$erro = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfValidar();
    $email = trim(texto($_POST['email'] ?? ''));
    $senha = texto($_POST['senha'] ?? '');

    $espera = loginBloqueadoSegundos($email);
    if ($espera > 0) {
        http_response_code(429);
        header('Retry-After: ' . $espera);
        $erro = 'Muitas tentativas de login. Aguarde ' . (int) ceil($espera / 60)
            . ' minuto(s) e tente de novo.';
    } elseif (credencialDemoBloqueada($email, $senha)) {
        $erro = 'Esta é a credencial de demonstração e ela só funciona '
            . 'em localhost. Troque a senha no banco para publicar.';
    } else {
        $usuario = Auth::tentarLogin(Database::connection(), $email, $senha);
        if ($usuario !== null) {
            registrarSucessoLogin($email);
            Auth::login($usuario);
            header('Location: index.php');
            exit;
        }
        registrarFalhaLogin($email);
        // Mesma mensagem para e-mail inexistente e senha errada.
        $erro = 'E-mail ou senha não conferem.';
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Entrar · Chamados de Suporte</title>
    <link rel="stylesheet" href="assets/css/estilo.css">
</head>
<body>
<div class="conteudo">
    <h1>Chamados de Suporte</h1>
    <p>Entre com a sua conta para abrir e acompanhar chamados.</p>

    <?php if ($erro): ?>
        <p class="erro"><?= e($erro) ?></p>
    <?php endif; ?>

    <form class="formulario" method="post">
        <?= csrfInput() ?>
        <label>
            E-mail
            <input type="email" name="email" required autofocus
                   value="<?= e($email) ?>">
        </label>
        <label>
            Senha
            <input type="password" name="senha" required>
        </label>
        <button class="botao botao-principal" type="submit">Entrar</button>
    </form>
</div>
</body>
</html>
