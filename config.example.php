<?php
// Copie para config.php e ajuste os dados do seu MySQL.
// O config.php fica fora do Git (está no .gitignore).
return [
    'host'    => '127.0.0.1',
    'dbname'  => 'sistema_chamados',
    'user'    => 'root',
    'pass'    => '',
    'charset' => 'utf8mb4',
    // Credencial de demonstração e senha de banco padrão só são
    // aceitas em localhost. Para uma demonstração pública
    // consciente, mude para true; em uso real, troque as senhas.
    'permitir_credencial_demo' => false,
];
