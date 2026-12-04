<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

/**
 * Verve Hall — API para salvar o perfil no MySQL.
 * O Firebase Authentication continua responsável pelo login.
 * O token Firebase é validado antes de inserir/atualizar o perfil.
 */

function responder(int $status, array $dados): never
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

/* Aceita somente POST */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    responder(405, ['erro' => 'Método não permitido.']);
}

/* Carrega a configuração privada do banco */
$configPath = __DIR__ . '/config.php';

if (!is_file($configPath)) {
    responder(500, ['erro' => 'Configure api/config.php no servidor.']);
}

$config = require $configPath;

if (!is_array($config)) {
    responder(500, ['erro' => 'A configuração do servidor está inválida.']);
}

/* Lê o corpo JSON */
$raw = file_get_contents('php://input');
$body = json_decode($raw ?: '', true);

if (!is_array($body)) {
    responder(400, ['erro' => 'Corpo JSON ausente ou inválido.']);
}

/* Lê o cabeçalho Authorization */
$authHeader = $_SERVER['HTTP_AUTHORIZATION']
    ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
    ?? '';

/* Alternativa para ambientes Apache que não disponibilizam HTTP_AUTHORIZATION */
if ($authHeader === '' && function_exists('getallheaders')) {
    $headers = getallheaders();

    foreach ($headers as $key => $value) {
        if (strtolower((string) $key) === 'authorization') {
            $authHeader = (string) $value;
            break;
        }
    }
}

if (!preg_match('/^Bearer\s+(.+)$/i', trim($authHeader), $matches)) {
    responder(401, ['erro' => 'Cabeçalho Authorization ausente ou inválido.']);
}

$idToken = trim($matches[1]);

/* Divide o token JWT */
$partes = explode('.', $idToken);

if (count($partes) !== 3) {
    responder(401, ['erro' => 'Token Firebase inválido.']);
}

/* Decodifica segmentos Base64URL */
function base64url_decode_str(string $valor): string|false
{
    $valor = strtr($valor, '-_', '+/');
    $valor .= str_repeat('=', (4 - strlen($valor) % 4) % 4);

    return base64_decode($valor, true);
}

$header = json_decode(base64url_decode_str($partes[0]) ?: '', true);
$claims = json_decode(base64url_decode_str($partes[1]) ?: '', true);
$assinatura = base64url_decode_str($partes[2]);

if (
    !is_array($header)
    || !is_array($claims)
    || ($header['alg'] ?? '') !== 'RS256'
    || $assinatura === false
) {
    responder(401, ['erro' => 'Formato do token Firebase inválido.']);
}

/* Confere projeto e dados básicos do token */
$projectId = (string) ($config['firebase_project_id'] ?? '');

if ($projectId === '') {
    responder(500, ['erro' => 'Configure firebase_project_id em api/config.php.']);
}

$agora = time();

if (
    ($claims['iss'] ?? '') !== "https://securetoken.google.com/$projectId"
    || ($claims['aud'] ?? '') !== $projectId
    || !isset($claims['sub'], $claims['exp'])
    || !is_string($claims['sub'])
    || $claims['sub'] === ''
    || (int) $claims['exp'] <= $agora
    || (isset($claims['iat']) && (int) $claims['iat'] > $agora + 60)
) {
    responder(401, ['erro' => 'Token expirado ou pertencente a outro projeto Firebase.']);
}

/* Obtém certificados públicos do Firebase para verificar a assinatura */
$certUrl = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';
$certJson = @file_get_contents($certUrl);
$certificados = $certJson ? json_decode($certJson, true) : null;

$keyId = (string) ($header['kid'] ?? '');

if (!is_array($certificados) || !isset($certificados[$keyId])) {
    responder(503, ['erro' => 'Não foi possível obter os certificados de validação do Firebase.']);
}

$chavePublica = openssl_pkey_get_public($certificados[$keyId]);

if (
    !$chavePublica
    || openssl_verify(
        $partes[0] . '.' . $partes[1],
        $assinatura,
        $chavePublica,
        OPENSSL_ALGO_SHA256
    ) !== 1
) {
    responder(401, ['erro' => 'Assinatura do token Firebase inválida.']);
}

/* Valida os dados recebidos */
$uid = $claims['sub'];
$emailToken = strtolower(trim((string) ($claims['email'] ?? '')));

$nome = trim((string) ($body['nome'] ?? ''));
$emailBody = strtolower(trim((string) ($body['email'] ?? '')));
$cpf = preg_replace('/\D/', '', (string) ($body['cpf'] ?? ''));

if (
    $nome === ''
    || mb_strlen($nome) > 150
    || $emailToken === ''
    || $emailBody !== $emailToken
) {
    responder(422, [
        'erro' => 'Nome ou email inválido; o email deve corresponder à conta autenticada.'
    ]);
}

if ($cpf !== '' && strlen($cpf) !== 11) {
    responder(422, ['erro' => 'CPF deve conter 11 dígitos.']);
}

/* Grava ou atualiza o perfil */
try {
    $pdo = new PDO(
        'mysql:host=' . $config['db_host']
        . ';dbname=' . $config['db_name']
        . ';charset=utf8mb4',
        $config['db_user'],
        $config['db_password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    $sql = '
        INSERT INTO usuarios (firebase_uid, nome, email, cpf)
        VALUES (:uid, :nome, :email, :cpf)
        ON DUPLICATE KEY UPDATE
            nome = VALUES(nome),
            email = VALUES(email),
            cpf = VALUES(cpf)
    ';

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':uid' => $uid,
        ':nome' => $nome,
        ':email' => $emailToken,
        ':cpf' => ($cpf !== '' ? $cpf : null),
    ]);

    responder(200, [
        'ok' => true,
        'mensagem' => 'Perfil salvo no MySQL.'
    ]);
} catch (PDOException $e) {
    /* Detalhes ficam no log do servidor, não são enviados ao navegador */
    error_log('Verve Hall DB error: ' . $e->getMessage());

    responder(500, [
        'erro' => 'Erro ao salvar no banco. Verifique a configuração e a tabela usuarios.'
    ]);
}