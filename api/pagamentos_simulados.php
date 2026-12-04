<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

api_cors();
api_method('POST');
$user = api_require_user();
$body = api_json_body();
$orderId = api_int($body['pedido_id'] ?? null, 1, PHP_INT_MAX, 'Pedido');
if (($body['confirmar'] ?? false) !== true) {
    api_respond(422, ['erro' => 'Confirme explicitamente a etapa de pagamento simulado.']);
}

$pdo = api_db();
try {
    $pdo->beginTransaction();
    $query = $pdo->prepare(
        'SELECT id, codigo, total, status FROM pedidos
         WHERE id = :id AND usuario_id = :usuario_id FOR UPDATE'
    );
    $query->execute([':id' => $orderId, ':usuario_id' => $user['id']]);
    $order = $query->fetch();
    if (!$order) {
        $pdo->rollBack();
        api_respond(404, ['erro' => 'Pedido não encontrado.']);
    }

    $status = api_expire_order_if_needed($pdo, $orderId);
    if ($status === 'expirado') {
        $pdo->commit();
        api_respond(409, ['erro' => 'A reserva expirou. Crie um novo pedido.']);
    }
    if ($status === 'cancelado') {
        $pdo->commit();
        api_respond(409, ['erro' => 'O pedido foi cancelado.']);
    }
    if ($status === 'pago') {
        $pdo->commit();
        api_respond(200, [
            'pedido' => ['id' => $orderId, 'codigo' => $order['codigo'], 'status' => 'pago'],
            'pagamento_simulado' => true,
            'aviso' => 'Pagamento simulado (ambiente de demonstração); nenhuma cobrança real foi feita.',
        ]);
    }

    $pdo->prepare(
        "UPDATE pedidos SET status = 'pago' WHERE id = :id AND usuario_id = :usuario_id AND status = 'pendente'"
    )->execute([':id' => $orderId, ':usuario_id' => $user['id']]);
    $pdo->prepare(
        "UPDATE ingressos SET status = 'valido' WHERE pedido_id = :pedido_id AND status = 'pendente'"
    )->execute([':pedido_id' => $orderId]);
    $notice = $pdo->prepare(
        'INSERT INTO notificacoes (usuario_id, titulo, mensagem)
         VALUES (:usuario_id, :titulo, :mensagem)'
    );
    $notice->execute([
        ':usuario_id' => $user['id'],
        ':titulo' => 'Pedido de demonstração concluído',
        ':mensagem' => 'O fluxo de pagamento simulado foi concluído. Não houve cobrança real.',
    ]);

    $pdo->commit();
    api_respond(200, [
        'pedido' => [
            'id' => $orderId,
            'codigo' => $order['codigo'],
            'total' => $order['total'],
            'status' => 'pago',
        ],
        'pagamento_simulado' => true,
        'aviso' => 'Pagamento simulado (ambiente de demonstração); nenhuma cobrança real foi feita.',
    ]);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_handle_error($error, 'simulated payment');
}
