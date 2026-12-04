<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

api_cors();
api_method('GET', 'POST', 'PUT');
$user = api_require_user();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    api_respond(200, [
        'perfil' => [
            'nome' => $user['nome'],
            'email' => $user['email'],
            'cpf' => $user['cpf'],
            'papel' => $user['perfil'],
        ],
    ]);
}

$body = api_json_body();
$name = api_text($body['nome'] ?? null, 'Nome', 150);
$email = strtolower(api_text($body['email'] ?? $user['email'], 'E-mail', 254));
$cpf = array_key_exists('cpf', $body)
    ? (preg_replace('/\D/', '', api_text($body['cpf'], 'CPF', 20, false)) ?? '')
    : (string) ($user['cpf'] ?? '');

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    api_respond(422, ['erro' => 'Informe um nome e um e-mail válidos.']);
}
if ($email !== strtolower($user['email'])) {
    api_respond(422, ['erro' => 'O e-mail deve corresponder à conta autenticada.']);
}
if ($cpf !== '' && !api_valid_cpf($cpf)) {
    api_respond(422, ['erro' => 'CPF inválido.']);
}

try {
    $statement = api_db()->prepare(
        'UPDATE usuarios SET nome = :nome, cpf = :cpf WHERE firebase_uid = :uid'
    );
    $statement->execute([
        ':nome' => $name,
        ':cpf' => $cpf === '' ? null : $cpf,
        ':uid' => $user['firebase_uid'],
    ]);
    api_respond(200, ['ok' => true, 'mensagem' => 'Perfil atualizado.']);
} catch (PDOException $error) {
    if ((string) $error->getCode() === '23000') {
        api_respond(409, ['erro' => 'Este CPF já está associado a outro perfil.']);
    }
    api_handle_error($error, 'profile update');
}
