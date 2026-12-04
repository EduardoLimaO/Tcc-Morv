<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

api_cors();
api_method('POST');
$body = api_json_body();
$company = api_text($body['empresa'] ?? null, 'Empresa', 180);
$cnpj = preg_replace('/\D/', '', api_text($body['cnpj'] ?? null, 'CNPJ', 20)) ?? '';
$contact = api_text($body['contato'] ?? null, 'Contato', 150);
$email = strtolower(api_text($body['email'] ?? null, 'E-mail', 254));
$phone = api_text($body['telefone'] ?? null, 'Telefone', 30);
$eventType = api_text($body['tipo_evento'] ?? null, 'Tipo de evento', 30);
$people = api_int($body['quantidade_pessoas'] ?? null, 1, 20000, 'Quantidade de pessoas');
$date = api_text($body['data_evento'] ?? null, 'Data do evento', 10);
$message = api_text($body['mensagem'] ?? '', 'Mensagem', 2000, false);
$types = ['corporativo', 'locacao', 'lote_ingressos', 'patrocinio', 'outro'];

if (
    !api_valid_cnpj($cnpj)
    || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || !in_array($eventType, $types, true)
    || mb_strlen($message) > 2000
) {
    api_respond(422, ['erro' => 'Confira os dados da empresa, CNPJ, contato e tipo de evento.']);
}
$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
if (!$parsed || $parsed->format('Y-m-d') !== $date || $parsed < new DateTimeImmutable('today')) {
    api_respond(422, ['erro' => 'A data do evento deve ser válida e não pode estar no passado.']);
}

try {
    $statement = api_db()->prepare(
        'INSERT INTO propostas_b2b
          (empresa, cnpj, contato, email, telefone, tipo_evento, quantidade_pessoas, data_evento, mensagem)
         VALUES
          (:empresa, :cnpj, :contato, :email, :telefone, :tipo_evento, :quantidade, :data_evento, :mensagem)'
    );
    $statement->execute([
        ':empresa' => $company,
        ':cnpj' => $cnpj,
        ':contato' => $contact,
        ':email' => $email,
        ':telefone' => $phone,
        ':tipo_evento' => $eventType,
        ':quantidade' => $people,
        ':data_evento' => $date === '' ? null : $date,
        ':mensagem' => $message === '' ? null : $message,
    ]);
    api_respond(201, [
        'ok' => true,
        'proposta_id' => (int) api_db()->lastInsertId(),
        'aviso' => 'Solicitação recebida. O envio de e-mail depende da configuração do serviço de e-mail.',
    ]);
} catch (Throwable $error) {
    api_handle_error($error, 'B2B proposal');
}
