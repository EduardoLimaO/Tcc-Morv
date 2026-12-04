<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

api_cors();
api_method('GET', 'POST', 'DELETE');
$user = api_require_user();
$pdo = api_db();
$method = strtoupper((string) $_SERVER['REQUEST_METHOD']);

try {
    if ($method === 'GET') {
        $limit = api_int($_GET['limite'] ?? 50, 1, 100, 'Limite');
        $statement = $pdo->prepare(
            "SELECT e.id, e.slug, e.titulo, e.descricao, e.imagem_url, e.local, e.cidade,
                    e.inicio, e.termino, e.status, e.is_demo, c.slug AS categoria,
                    (SELECT MIN(l.preco) FROM lotes l
                     WHERE l.evento_id = e.id AND l.status = 'aberto' AND l.estoque_disponivel > 0
                       AND (l.inicia_em IS NULL OR l.inicia_em <= NOW())
                       AND (l.termina_em IS NULL OR l.termina_em >= NOW())) AS preco_inicial,
                    1 AS favorito
             FROM favoritos f
             JOIN eventos e ON e.id = f.evento_id
             LEFT JOIN categorias c ON c.id = e.categoria_id
             WHERE f.usuario_id = :usuario_id AND e.status = 'publicado'
             ORDER BY f.criado_em DESC
             LIMIT :limite"
        );
        $statement->bindValue(':usuario_id', (int) $user['id'], PDO::PARAM_INT);
        $statement->bindValue(':limite', $limit, PDO::PARAM_INT);
        $statement->execute();
        $events = $statement->fetchAll();
        foreach ($events as &$event) {
            $event['is_demo'] = (bool) $event['is_demo'];
            $event['favorito'] = true;
        }
        unset($event);
        api_respond(200, ['favoritos' => $events]);
    }

    $body = $method === 'POST' ? api_json_body() : [];
    if (array_key_exists('favorito', $body) && !is_bool($body['favorito'])) {
        api_respond(422, ['erro' => 'O campo favorito deve ser verdadeiro ou falso.']);
    }
    $eventId = api_int(
        $body['evento_id'] ?? $_GET['evento_id'] ?? null,
        1,
        PHP_INT_MAX,
        'Evento'
    );
    if ($method === 'DELETE' || ($body['favorito'] ?? true) === false) {
        $delete = $pdo->prepare(
            'DELETE FROM favoritos WHERE usuario_id = :usuario_id AND evento_id = :evento_id'
        );
        $delete->execute([':usuario_id' => $user['id'], ':evento_id' => $eventId]);
        api_respond(200, ['ok' => true, 'favorito' => false]);
    }

    $exists = $pdo->prepare("SELECT id FROM eventos WHERE id = :id AND status = 'publicado'");
    $exists->execute([':id' => $eventId]);
    if (!$exists->fetchColumn()) {
        api_respond(404, ['erro' => 'Evento não encontrado ou indisponível.']);
    }
    $insert = $pdo->prepare(
        'INSERT INTO favoritos (usuario_id, evento_id) VALUES (:usuario_id, :evento_id)
         ON DUPLICATE KEY UPDATE evento_id = VALUES(evento_id)'
    );
    $insert->execute([':usuario_id' => $user['id'], ':evento_id' => $eventId]);
    api_respond(200, ['ok' => true, 'favorito' => true]);
} catch (Throwable $error) {
    api_handle_error($error, 'favorites');
}
