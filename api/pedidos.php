<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

api_cors();
api_method('GET', 'POST');
$user = api_require_user();
$pdo = api_db();

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $body = api_json_body();
        if (($body['acao'] ?? '') !== 'cancelar') {
            api_respond(422, ['erro' => 'Ação de pedido inválida.']);
        }
        $orderId = api_int($body['pedido_id'] ?? null, 1, PHP_INT_MAX, 'Pedido');
        $pdo->beginTransaction();
        $query = $pdo->prepare(
            'SELECT id, status FROM pedidos WHERE id = :id AND usuario_id = :usuario_id FOR UPDATE'
        );
        $query->execute([':id' => $orderId, ':usuario_id' => $user['id']]);
        if (!$query->fetch()) {
            $pdo->rollBack();
            api_respond(404, ['erro' => 'Pedido não encontrado.']);
        }

        $status = api_expire_order_if_needed($pdo, $orderId);
        if ($status === 'expirado') {
            $pdo->commit();
            api_respond(409, ['erro' => 'A reserva já expirou.']);
        }
        if ($status !== 'pendente') {
            $pdo->commit();
            api_respond(409, ['erro' => 'Somente pedidos pendentes podem ser cancelados.']);
        }

        api_release_order($pdo, $orderId);
        $pdo->prepare(
            "UPDATE pedidos SET status = 'cancelado'
             WHERE id = :id AND usuario_id = :usuario_id AND status = 'pendente'"
        )->execute([':id' => $orderId, ':usuario_id' => $user['id']]);
        $pdo->commit();
        api_respond(200, ['ok' => true, 'pedido_id' => $orderId, 'status' => 'cancelado']);
    }

    $pdo->beginTransaction();
    $expired = $pdo->prepare(
        "SELECT id FROM pedidos
         WHERE usuario_id = :usuario_id AND status = 'pendente' AND expira_em <= NOW()
         ORDER BY id FOR UPDATE"
    );
    $expired->execute([':usuario_id' => $user['id']]);
    foreach ($expired->fetchAll(PDO::FETCH_COLUMN) as $orderId) {
        api_expire_order_if_needed($pdo, (int) $orderId);
    }
    $pdo->commit();

    $statement = $pdo->prepare(
        "SELECT p.id, p.codigo, p.total, p.status, p.meio_pagamento, p.expira_em, p.criado_em,
                COUNT(i.id) AS quantidade_ingressos
         FROM pedidos p
         LEFT JOIN ingressos i ON i.pedido_id = p.id
         WHERE p.usuario_id = :usuario_id
         GROUP BY p.id
         ORDER BY p.criado_em DESC
         LIMIT 50"
    );
    $statement->execute([':usuario_id' => $user['id']]);
    api_respond(200, ['pedidos' => $statement->fetchAll()]);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_handle_error($error, 'orders');
}
