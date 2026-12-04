<?php
$config = require __DIR__ . '/config.php';

try {
    $pdo = new PDO(
        "mysql:host={$config['db_host']};dbname={$config['db_name']};charset=utf8mb4",
        $config['db_user'],
        $config['db_password']
    );

    echo "Conexão com o banco verve_hall realizada!";
} catch (PDOException $e) {
    http_response_code(500);
    echo "Não foi possível conectar ao banco. Verifique as configurações do MySQL.";
}