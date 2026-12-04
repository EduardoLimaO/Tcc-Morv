<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/qr_code.php';

api_cors();
api_method('GET');
$user = api_require_user();
$ticketId = api_int($_GET['id'] ?? null, 1, PHP_INT_MAX, 'Ingresso');

try {
    $statement = api_db()->prepare(
        "SELECT i.id, i.codigo, i.qr_token, i.status, i.usado_em,
                p.codigo AS pedido_codigo, p.status AS pedido_status,
                e.id AS evento_id, e.titulo, e.imagem_url, e.local, e.cidade, e.inicio,
                l.nome AS lote, l.setor
         FROM ingressos i
         JOIN pedidos p ON p.id = i.pedido_id
         JOIN itens_pedido ip ON ip.id = i.item_pedido_id
         JOIN lotes l ON l.id = ip.lote_id
         JOIN eventos e ON e.id = l.evento_id
         WHERE i.id = :id AND p.usuario_id = :usuario_id
         LIMIT 1"
    );
    $statement->execute([':id' => $ticketId, ':usuario_id' => $user['id']]);
    $ticket = $statement->fetch();
    if (!$ticket) {
        api_respond(404, ['erro' => 'Ingresso não encontrado.']);
    }
    $ticket['qr_url'] = $ticket['status'] === 'valido'
        ? api_qr_data_uri('VH1:' . $ticket['codigo'] . ':' . $ticket['qr_token'])
        : null;
    unset($ticket['qr_token']);
    api_respond(200, ['ingresso' => $ticket]);
} catch (Throwable $error) {
    api_handle_error($error, 'ticket details');
}
