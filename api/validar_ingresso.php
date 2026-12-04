<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

api_cors();
api_method('POST');
api_require_user(['admin', 'portaria']);
$body = api_json_body();
$code = api_text($body['codigo'] ?? '', 'Código', 26, false);
$token = api_text($body['qr_token'] ?? '', 'Token QR', 64, false);

if (array_key_exists('qr', $body)) {
    $qr = api_text($body['qr'], 'QR Code', 100);
    if (!preg_match('/^VH1:([A-F0-9]{26}):([a-f0-9]{64})$/', $qr, $matches)) {
        api_respond(422, ['erro' => 'QR Code inválido.']);
    }
    $code = $matches[1];
    $token = $matches[2];
}
if (!preg_match('/^[A-F0-9]{26}$/', $code) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
    api_respond(422, ['erro' => 'Informe o QR Code completo do ingresso.']);
}

$pdo = api_db();
try {
    $pdo->beginTransaction();
    $query = $pdo->prepare(
        'SELECT i.id, i.status AS ingresso_status, p.status AS pedido_status,
                e.titulo, e.inicio, e.local
         FROM ingressos i
         JOIN pedidos p ON p.id = i.pedido_id
         JOIN itens_pedido ip ON ip.id = i.item_pedido_id
         JOIN lotes l ON l.id = ip.lote_id
         JOIN eventos e ON e.id = l.evento_id
         WHERE i.codigo = :codigo AND i.qr_token = :qr_token
         LIMIT 1 FOR UPDATE'
    );
    $query->execute([':codigo' => $code, ':qr_token' => $token]);
    $ticket = $query->fetch();
    if (!$ticket) {
        $pdo->rollBack();
        api_respond(404, ['erro' => 'Ingresso inválido ou inexistente.']);
    }
    if ($ticket['ingresso_status'] === 'usado') {
        $pdo->rollBack();
        api_respond(409, ['erro' => 'Este ingresso já foi utilizado.']);
    }
    if ($ticket['ingresso_status'] !== 'valido' || $ticket['pedido_status'] !== 'pago') {
        $pdo->rollBack();
        api_respond(409, ['erro' => 'Ingresso ainda não está pago e válido para entrada.']);
    }

    $update = $pdo->prepare(
        "UPDATE ingressos SET status = 'usado', usado_em = NOW()
         WHERE id = :id AND status = 'valido'"
    );
    $update->execute([':id' => $ticket['id']]);
    if ($update->rowCount() !== 1) {
        $pdo->rollBack();
        api_respond(409, ['erro' => 'O ingresso foi validado por outra operação.']);
    }
    $pdo->commit();
    api_respond(200, [
        'ok' => true,
        'status' => 'usado',
        'evento' => $ticket['titulo'],
        'inicio' => $ticket['inicio'],
        'local' => $ticket['local'],
    ]);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_handle_error($error, 'ticket validation');
}
