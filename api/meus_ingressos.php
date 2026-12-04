<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/qr_code.php';

api_cors();
api_method('GET');
$user = api_require_user();
$pdo = api_db();

try {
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

    $limit = api_int($_GET['limite'] ?? 50, 1, 100, 'Limite');
    $includeQr = $_GET['qrs'] ?? '1';
    if (!in_array($includeQr, ['0', '1'], true)) {
        api_respond(422, ['erro' => 'O parâmetro qrs deve ser 0 ou 1.']);
    }
    $statement = $pdo->prepare(
        "SELECT i.id, i.codigo, i.qr_token, i.status, i.usado_em,
                p.codigo AS pedido_codigo, p.status AS pedido_status, p.criado_em,
                e.id AS evento_id, e.titulo, e.imagem_url, e.local, e.cidade, e.inicio,
                l.nome AS lote, l.setor
         FROM ingressos i
         JOIN pedidos p ON p.id = i.pedido_id
         JOIN itens_pedido ip ON ip.id = i.item_pedido_id
         JOIN lotes l ON l.id = ip.lote_id
         JOIN eventos e ON e.id = l.evento_id
         WHERE p.usuario_id = :usuario_id AND p.status IN ('pendente','pago')
         ORDER BY p.criado_em DESC, i.id ASC
         LIMIT :limite"
    );
    $statement->bindValue(':usuario_id', (int) $user['id'], PDO::PARAM_INT);
    $statement->bindValue(':limite', $limit, PDO::PARAM_INT);
    $statement->execute();
    $tickets = $statement->fetchAll();
    foreach ($tickets as &$ticket) {
        $ticket['qr_url'] = $includeQr === '1' && $ticket['status'] === 'valido'
            ? api_qr_data_uri('VH1:' . $ticket['codigo'] . ':' . $ticket['qr_token'])
            : null;
        unset($ticket['qr_token']);
    }
    unset($ticket);
    api_respond(200, ['ingressos' => $tickets]);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_handle_error($error, 'ticket listing');
}
