<?php
require_once __DIR__ . '/../app/Auth.php';
iniciarSessao();

// Sair só por POST com token CSRF: um link de outro site não
// consegue derrubar a sessão de quem está logado.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfValidar();
    Auth::sair();
}
header('Location: login.php');
exit;
