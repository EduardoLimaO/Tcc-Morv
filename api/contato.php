<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

api_cors();
api_method('POST');
$body = api_json_body();
$honeypot = api_text($body['site'] ?? '', 'Campo anti-spam', 100, false);
if ($honeypot !== '') {
    api_respond(422, ['erro' => 'Não foi possível validar a mensagem.']);
}

$name = api_text($body['nome'] ?? null, 'Nome', 150);
$email = strtolower(api_text($body['email'] ?? null, 'E-mail', 254));
$subject = api_text($body['assunto'] ?? null, 'Assunto', 20);
$message = api_text($body['mensagem'] ?? null, 'Mensagem', 2000);
if (
    !filter_var($email, FILTER_VALIDATE_EMAIL)
    || !in_array($subject, ['duvida', 'evento', 'outro'], true)
    || mb_strlen($message) < 10 || mb_strlen($message) > 2000
) {
    api_respond(422, ['erro' => 'Confira nome, e-mail, assunto e mensagem (10 a 2000 caracteres).']);
}

$userId = null;
$authorization = api_authorization_header();
if ($authorization !== '') {
    $userId = api_require_user()['id'];
}

try {
    $statement = api_db()->prepare(
        'INSERT INTO mensagens_contato (usuario_id, nome, email, assunto, mensagem)
         VALUES (:usuario_id, :nome, :email, :assunto, :mensagem)'
    );
    $statement->execute([
        ':usuario_id' => $userId,
        ':nome' => $name,
        ':email' => $email,
        ':assunto' => $subject,
        ':mensagem' => $message,
    ]);
    api_respond(201, ['ok' => true, 'mensagem_id' => (int) api_db()->lastInsertId()]);
} catch (Throwable $error) {
    api_handle_error($error, 'contact submission');
}
