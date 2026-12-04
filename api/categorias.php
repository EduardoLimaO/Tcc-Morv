<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

api_cors();
api_method('GET');

try {
    $statement = api_db()->query(
        "SELECT c.slug, c.nome,
                (SELECT COUNT(*) FROM eventos e
                 WHERE e.categoria_id = c.id AND e.status = 'publicado' AND e.inicio >= NOW()) AS eventos
         FROM categorias c
         WHERE c.ativa = 1
         ORDER BY c.nome"
    );
    api_respond(200, ['categorias' => $statement->fetchAll()]);
} catch (Throwable $error) {
    api_handle_error($error, 'category listing');
}
