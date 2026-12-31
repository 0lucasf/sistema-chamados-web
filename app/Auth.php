<?php

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/helpers.php';

/**
 * Autenticação com papéis (solicitante, tecnico, admin).
 *
 * A senha nunca fica em texto puro: o banco guarda o hash de
 * password_hash() e a conferência é com password_verify().
 * Quem pode ver e mexer em cada chamado é regra do
 * ChamadoRepository; aqui só entra e sai da sessão.
 */
class Auth
{
    // Hash de uma senha qualquer, só para o login de e-mail que não
    // existe gastar o mesmo tempo do login com senha errada — assim o
    // tempo de resposta não entrega quais e-mails têm conta.
    private const HASH_DUMMY =
        '$2y$10$0fX1FVOOYa/sGKO/7xL.8uKa1Chc62Pp/QsMAF.wmTniZX8hPYaFK';

    /**
     * Confere e-mail e senha. Devolve o usuário (sem o hash) ou null.
     * Usuário desativado (ativo = 0) não entra.
     */
    public static function tentarLogin(PDO $db, string $email, string $senha): ?array
    {
        $stmt = $db->prepare(
            'SELECT id, nome, email, senha_hash, papel, ativo
               FROM usuarios WHERE email = :email'
        );
        $stmt->execute(['email' => mb_strtolower(trim($email))]);
        $usuario = $stmt->fetch();

        $hash = $usuario ? $usuario['senha_hash'] : self::HASH_DUMMY;
        if (!password_verify($senha, $hash) || !$usuario || !(int) $usuario['ativo']) {
            return null;
        }

        return [
            'id'    => (int) $usuario['id'],
            'nome'  => $usuario['nome'],
            'email' => $usuario['email'],
            'papel' => $usuario['papel'],
        ];
    }

    /** Abre a sessão do usuário, com ID novo e token CSRF novo. */
    public static function login(array $usuario): void
    {
        iniciarSessao();
        // Novo ID de sessão após o login evita fixação de sessão.
        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        $_SESSION['usuario'] = $usuario;
    }

    public static function usuario(): ?array
    {
        iniciarSessao();
        $usuario = $_SESSION['usuario'] ?? null;
        return is_array($usuario) && isset($usuario['id'], $usuario['papel'])
            ? $usuario
            : null;
    }

    /** Devolve o usuário logado ou manda para a tela de login. */
    public static function exigirLogin(): array
    {
        $usuario = self::usuario();
        if ($usuario === null) {
            header('Location: login.php');
            exit;
        }
        return $usuario;
    }

    public static function sair(): void
    {
        iniciarSessao();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
    }
}
