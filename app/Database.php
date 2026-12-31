<?php

require_once __DIR__ . '/seguranca.php';

class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $configPath = __DIR__ . '/../config.php';
        if (!is_file($configPath)) {
            throw new RuntimeException(
                'config.php não encontrado. Copie config.example.php para config.php.'
            );
        }
        $cfg = require $configPath;
        exigirSenhaBancoSegura((string) ($cfg['pass'] ?? ''));

        $dsn = "mysql:host={$cfg['host']};dbname={$cfg['dbname']};charset={$cfg['charset']}";
        self::$pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        return self::$pdo;
    }
}
