<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

api_cors();
api_method('GET', 'POST');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    try {
        $pdo = api_db();
        $limit = api_int($_GET['limite'] ?? 3, 1, 50, 'Limite');
        $statement = $pdo->prepare(
            "SELECT a.nota, a.comentario, a.criado_em,
                    u.nome AS nome, e.titulo AS evento
             FROM avaliacoes a
             JOIN usuarios u ON u.id = a.usuario_id
             JOIN ingressos i ON i.id = a.ingresso_id
             JOIN itens_pedido ip ON ip.id = i.item_pedido_id
             JOIN lotes l ON l.id = ip.lote_id
             JOIN eventos e ON e.id = l.evento_id
             WHERE a.visivel = 1
             ORDER BY a.criado_em DESC
             LIMIT :limite"
        );
        $statement->bindValue(':limite', $limit, PDO::PARAM_INT);
        $statement->execute();
        api_respond(200, ['avaliacoes' => $statement->fetchAll()]);
    } catch (Throwable $error) {
        api_handle_error($error, 'reviews listing');
    }
}

$user = api_require_user();
$pdo = api_db();
$body = api_json_body();
$rating = api_int($body['nota'] ?? null, 1, 5, 'Nota');
$comment = api_text($body['comentario'] ?? null, 'Comentário', 1000);
$ticketId = api_int($body['ingresso_id'] ?? null, 1, PHP_INT_MAX, 'Ingresso');
if (mb_strlen($comment) < 10 || mb_strlen($comment) > 1000) {
    api_respond(422, ['erro' => 'A avaliação deve ter entre 10 e 1000 caracteres.']);
}

try {
    $pdo->beginTransaction();
    $ticket = $pdo->prepare(
        "SELECT i.id, p.id AS pedido_id
         FROM ingressos i
         JOIN pedidos p ON p.id = i.pedido_id
         WHERE i.id = :ingresso_id AND p.usuario_id = :usuario_id AND p.status = 'pago'
         LIMIT 1 FOR UPDATE"
    );
    $ticket->execute([':ingresso_id' => $ticketId, ':usuario_id' => $user['id']]);
    $purchase = $ticket->fetch();
    if (!$purchase) {
        $pdo->rollBack();
        api_respond(403, ['erro' => 'A avaliação exige um ingresso de uma compra concluída por esta conta.']);
    }

    $insert = $pdo->prepare(
        'INSERT INTO avaliacoes (usuario_id, pedido_id, ingresso_id, nota, comentario)
         VALUES (:usuario_id, :pedido_id, :ingresso_id, :nota, :comentario)'
    );
    $insert->execute([
        ':usuario_id' => $user['id'],
        ':pedido_id' => $purchase['pedido_id'],
        ':ingresso_id' => $ticketId,
        ':nota' => $rating,
        ':comentario' => $comment,
    ]);
    $reviewId = (int) $pdo->lastInsertId();
    $pdo->commit();
    api_respond(201, ['ok' => true, 'avaliacao_id' => $reviewId]);
} catch (PDOException $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ((string) $error->getCode() === '23000') {
        api_respond(409, ['erro' => 'Já existe uma avaliação vinculada a esta compra.']);
    }
    api_handle_error($error, 'review creation');
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_handle_error($error, 'review creation');
}
