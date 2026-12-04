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
        $notificationId = api_int($body['id'] ?? null, 1, PHP_INT_MAX, 'Notificação');
        $statement = $pdo->prepare(
            'UPDATE notificacoes SET lida_em = COALESCE(lida_em, NOW())
             WHERE id = :id AND usuario_id = :usuario_id'
        );
        $statement->execute([':id' => $notificationId, ':usuario_id' => $user['id']]);
        if ($statement->rowCount() === 0) {
            $exists = $pdo->prepare(
                'SELECT id FROM notificacoes WHERE id = :id AND usuario_id = :usuario_id'
            );
            $exists->execute([':id' => $notificationId, ':usuario_id' => $user['id']]);
            if (!$exists->fetchColumn()) {
                api_respond(404, ['erro' => 'Notificação não encontrada.']);
            }
        }
        api_respond(200, ['ok' => true, 'lida' => true]);
    }

    $limit = api_int($_GET['limite'] ?? 50, 1, 100, 'Limite');
    $statement = $pdo->prepare(
        'SELECT id, titulo, mensagem, lida_em, criado_em
         FROM notificacoes
         WHERE usuario_id = :usuario_id
         ORDER BY criado_em DESC
         LIMIT :limite'
    );
    $statement->bindValue(':usuario_id', (int) $user['id'], PDO::PARAM_INT);
    $statement->bindValue(':limite', $limit, PDO::PARAM_INT);
    $statement->execute();
    api_respond(200, ['notificacoes' => $statement->fetchAll()]);
} catch (Throwable $error) {
    api_handle_error($error, 'notifications');
}
