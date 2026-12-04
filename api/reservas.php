<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

api_cors();
api_method('POST');
$user = api_require_user();
$body = api_json_body();
$eventId = api_int($body['evento_id'] ?? null, 1, PHP_INT_MAX, 'Evento');
$quantity = api_int($body['quantidade'] ?? 1, 1, 10, 'Quantidade');
$lotId = isset($body['lote_id'])
    ? api_int($body['lote_id'], 1, PHP_INT_MAX, 'Lote')
    : null;
$pdo = api_db();

try {
    $pdo->beginTransaction();
    api_expire_pending_orders($pdo);

    $event = $pdo->prepare(
        "SELECT id, capacidade FROM eventos
         WHERE id = :id AND status = 'publicado' AND inicio > NOW()
         FOR UPDATE"
    );
    $event->execute([':id' => $eventId]);
    $eventData = $event->fetch();
    if (!$eventData) {
        $pdo->rollBack();
        api_respond(404, ['erro' => 'Evento não encontrado ou não disponível para reserva.']);
    }

    if ($eventData['capacidade'] !== null) {
        $reserved = $pdo->prepare(
            "SELECT COALESCE(SUM(ip.quantidade), 0)
             FROM itens_pedido ip
             JOIN lotes l ON l.id = ip.lote_id
             JOIN pedidos p ON p.id = ip.pedido_id
             WHERE l.evento_id = :evento_id AND p.status IN ('pendente', 'pago')"
        );
        $reserved->execute([':evento_id' => $eventId]);
        if ((int) $reserved->fetchColumn() + $quantity > (int) $eventData['capacidade']) {
            $pdo->rollBack();
            api_respond(409, ['erro' => 'A capacidade total do evento foi atingida.']);
        }
    }

    $lotQuery = "SELECT id, preco FROM lotes
                 WHERE evento_id = :evento_id AND status = 'aberto'
                   AND estoque_disponivel >= :quantidade
                   AND (inicia_em IS NULL OR inicia_em <= NOW())
                   AND (termina_em IS NULL OR termina_em >= NOW())";
    $lotParams = [':evento_id' => $eventId, ':quantidade' => $quantity];
    if ($lotId !== null) {
        $lotQuery .= ' AND id = :lote_id';
        $lotParams[':lote_id'] = $lotId;
    }
    $lotQuery .= ' ORDER BY preco ASC, id ASC LIMIT 1 FOR UPDATE';
    $lot = $pdo->prepare($lotQuery);
    $lot->execute($lotParams);
    $selectedLot = $lot->fetch();
    if (!$selectedLot) {
        $pdo->rollBack();
        api_respond(409, ['erro' => 'Não há estoque suficiente para essa quantidade e lote.']);
    }

    $stock = $pdo->prepare(
        'UPDATE lotes SET estoque_disponivel = estoque_disponivel - :quantidade
         WHERE id = :id AND estoque_disponivel >= :minimo'
    );
    $stock->execute([':quantidade' => $quantity, ':minimo' => $quantity, ':id' => $selectedLot['id']]);
    if ($stock->rowCount() !== 1) {
        $pdo->rollBack();
        api_respond(409, ['erro' => 'O estoque mudou durante a reserva. Tente novamente.']);
    }

    $total = (float) $selectedLot['preco'] * $quantity;
    $orderCode = strtoupper(bin2hex(random_bytes(13)));
    $order = $pdo->prepare(
        "INSERT INTO pedidos (codigo, usuario_id, total, status, meio_pagamento, expira_em)
         VALUES (:codigo, :usuario_id, :total, 'pendente', 'simulado', DATE_ADD(NOW(), INTERVAL 15 MINUTE))"
    );
    $order->execute([
        ':codigo' => $orderCode,
        ':usuario_id' => $user['id'],
        ':total' => number_format($total, 2, '.', ''),
    ]);
    $orderId = (int) $pdo->lastInsertId();
    $expiration = $pdo->prepare('SELECT expira_em FROM pedidos WHERE id = :id');
    $expiration->execute([':id' => $orderId]);
    $expires = $expiration->fetchColumn();

    $item = $pdo->prepare(
        'INSERT INTO itens_pedido (pedido_id, lote_id, quantidade, preco_unitario, subtotal)
         VALUES (:pedido_id, :lote_id, :quantidade, :preco, :subtotal)'
    );
    $item->execute([
        ':pedido_id' => $orderId,
        ':lote_id' => $selectedLot['id'],
        ':quantidade' => $quantity,
        ':preco' => $selectedLot['preco'],
        ':subtotal' => number_format($total, 2, '.', ''),
    ]);
    $itemId = (int) $pdo->lastInsertId();

    $ticket = $pdo->prepare(
        "INSERT INTO ingressos (pedido_id, item_pedido_id, codigo, qr_token, status)
         VALUES (:pedido_id, :item_id, :codigo, :qr_token, 'pendente')"
    );
    for ($index = 0; $index < $quantity; $index++) {
        $ticket->execute([
            ':pedido_id' => $orderId,
            ':item_id' => $itemId,
            ':codigo' => strtoupper(bin2hex(random_bytes(13))),
            ':qr_token' => bin2hex(random_bytes(32)),
        ]);
    }

    $pdo->commit();
    api_respond(201, [
        'pedido' => [
            'id' => $orderId,
            'codigo' => $orderCode,
            'total' => number_format($total, 2, '.', ''),
            'status' => 'pendente',
            'expira_em' => $expires,
        ],
        'pagamento_simulado' => true,
        'aviso' => 'Pagamento simulado (ambiente de demonstração). O pedido só será pago após a etapa de demonstração.',
    ]);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_handle_error($error, 'ticket reservation');
}
