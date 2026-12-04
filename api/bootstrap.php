<?php
declare(strict_types=1);

function api_respond(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function api_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $path = __DIR__ . '/config.php';
    if (!is_file($path)) {
        api_respond(500, ['erro' => 'Configure api/config.php no servidor.']);
    }

    $loaded = require $path;
    if (!is_array($loaded)) {
        api_respond(500, ['erro' => 'A configuração da API está inválida.']);
    }
    foreach (['db_host', 'db_name', 'db_user', 'db_password', 'firebase_project_id'] as $key) {
        if (!isset($loaded[$key]) || !is_string($loaded[$key]) || $loaded[$key] === '') {
            api_respond(500, ['erro' => "Configure {$key} em api/config.php."]);
        }
    }

    $config = $loaded;
    return $config;
}

function api_cors(): void
{
    header('Vary: Origin');
    $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    $allowed = api_config()['site_origins'] ?? ['https://vervehall.web.app'];
    if (!is_array($allowed)) {
        api_respond(500, ['erro' => 'site_origins deve ser uma lista de origens HTTPS.']);
    }
    foreach ($allowed as $allowedOrigin) {
        $parts = is_string($allowedOrigin) ? parse_url($allowedOrigin) : false;
        $localHttp = is_array($parts)
            && ($parts['scheme'] ?? '') === 'http'
            && in_array($parts['host'] ?? '', ['localhost', '127.0.0.1'], true);
        if (
            !is_array($parts)
            || !isset($parts['host'])
            || (!in_array($parts['scheme'] ?? '', ['https'], true) && !$localHttp)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['path'])
            || isset($parts['query']) || isset($parts['fragment'])
            || $allowedOrigin === '*'
        ) {
            api_respond(500, ['erro' => 'Cada site_origin deve ser uma origem HTTPS exata (ou localhost apenas no ambiente local).']);
        }
    }

    if ($origin !== '' && !in_array($origin, $allowed, true)) {
        api_respond(403, ['erro' => 'Origem não autorizada.']);
    }
    if ($origin !== '') {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type');
        header('Access-Control-Max-Age: 600');
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function api_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = api_config();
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
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        return $pdo;
    } catch (PDOException $error) {
        error_log('Verve Hall database connection error: ' . $error->getMessage());
        api_respond(503, ['erro' => 'Banco de dados indisponível. Tente novamente mais tarde.']);
    }
}

function api_method(string ...$methods): void
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($method, $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        api_respond(405, ['erro' => 'Método não permitido.']);
    }
}

function api_json_body(): array
{
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || strlen($raw) > 65536) {
        api_respond(413, ['erro' => 'O corpo da requisição é grande demais.']);
    }
    $body = json_decode($raw ?: '');
    if (!($body instanceof stdClass) || json_last_error() !== JSON_ERROR_NONE) {
        api_respond(400, ['erro' => 'Corpo JSON ausente ou inválido.']);
    }
    return get_object_vars($body);
}

function api_base64url_decode(string $value): string|false
{
    $value = strtr($value, '-_', '+/');
    $value .= str_repeat('=', (4 - strlen($value) % 4) % 4);
    return base64_decode($value, true);
}

function api_firebase_certificates(string $projectId): array
{
    static $certificates = null;
    if (is_array($certificates)) {
        return $certificates;
    }

    $cachePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR
        . 'verve-firebase-certs-' . hash('sha256', $projectId) . '.json';
    if (is_file($cachePath) && filemtime($cachePath) > time() - 1800) {
        $cached = json_decode((string) file_get_contents($cachePath), true);
        if (is_array($cached)) {
            $certificates = $cached;
            return $certificates;
        }
    }

    $url = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';
    $context = stream_context_create([
        'http' => ['timeout' => 5, 'ignore_errors' => false],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $raw = @file_get_contents($url, false, $context);
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($decoded) || $decoded === []) {
        error_log('Verve Hall could not retrieve Firebase public certificates.');
        api_respond(503, ['erro' => 'Não foi possível validar o Firebase no momento.']);
    }

    $temporaryPath = $cachePath . '.' . bin2hex(random_bytes(6));
    if (file_put_contents($temporaryPath, json_encode($decoded), LOCK_EX) !== false) {
        @rename($temporaryPath, $cachePath);
    }
    $certificates = $decoded;
    return $certificates;
}

function api_verify_firebase_token(): array
{
    $authorization = api_authorization_header();
    if (!preg_match('/^Bearer\s+([A-Za-z0-9._~-]+)$/i', $authorization, $matches)) {
        api_respond(401, ['erro' => 'Token de acesso ausente ou inválido.']);
    }

    $parts = explode('.', $matches[1]);
    if (count($parts) !== 3) {
        api_respond(401, ['erro' => 'Token Firebase inválido.']);
    }
    $header = json_decode(api_base64url_decode($parts[0]) ?: '', true);
    $claims = json_decode(api_base64url_decode($parts[1]) ?: '', true);
    $signature = api_base64url_decode($parts[2]);
    if (
        !is_array($header)
        || !is_array($claims)
        || ($header['alg'] ?? '') !== 'RS256'
        || !is_string($header['kid'] ?? null)
        || $signature === false
    ) {
        api_respond(401, ['erro' => 'Formato do token Firebase inválido.']);
    }

    $projectId = api_config()['firebase_project_id'];
    $now = time();
    if (
        ($claims['iss'] ?? '') !== "https://securetoken.google.com/{$projectId}"
        || ($claims['aud'] ?? '') !== $projectId
        || !is_string($claims['sub'] ?? null)
        || $claims['sub'] === ''
        || strlen($claims['sub']) > 128
        || !is_numeric($claims['exp'] ?? null)
        || (int) $claims['exp'] <= $now
        || !is_numeric($claims['iat'] ?? null)
        || (int) $claims['iat'] > $now + 60
        || (isset($claims['nbf']) && (!is_numeric($claims['nbf']) || (int) $claims['nbf'] > $now))
    ) {
        api_respond(401, ['erro' => 'Token expirado ou pertencente a outro projeto Firebase.']);
    }

    $certificates = api_firebase_certificates($projectId);
    $certificate = $certificates[$header['kid']] ?? null;
    $publicKey = is_string($certificate) ? openssl_pkey_get_public($certificate) : false;
    if (
        $publicKey === false
        || openssl_verify($parts[0] . '.' . $parts[1], $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1
    ) {
        api_respond(401, ['erro' => 'Assinatura do token Firebase inválida.']);
    }
    return $claims;
}

function api_require_user(array $roles = []): array
{
    $claims = api_verify_firebase_token();
    $uid = $claims['sub'];
    $tokenEmail = $claims['email'] ?? null;
    if (!is_string($tokenEmail)) {
        api_respond(401, ['erro' => 'A conta autenticada não possui um e-mail válido.']);
    }
    $email = strtolower(trim($tokenEmail));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        api_respond(401, ['erro' => 'A conta autenticada não possui um e-mail válido.']);
    }

    try {
        $pdo = api_db();
        $query = $pdo->prepare('SELECT id, firebase_uid, nome, email, cpf, perfil FROM usuarios WHERE firebase_uid = :uid LIMIT 1');
        $query->execute([':uid' => $uid]);
        $user = $query->fetch();
        if (!$user) {
            $nameClaim = $claims['name'] ?? '';
            $name = is_string($nameClaim) ? trim($nameClaim) : '';
            if ($name === '') {
                $name = strstr($email, '@', true) ?: 'Usuário';
            }
            try {
                $insert = $pdo->prepare(
                    "INSERT INTO usuarios (firebase_uid, nome, email, perfil) VALUES (:uid, :nome, :email, 'usuario')"
                );
                $insert->execute([':uid' => $uid, ':nome' => mb_substr($name, 0, 150), ':email' => $email]);
                $query->execute([':uid' => $uid]);
                $user = $query->fetch();
            } catch (PDOException $error) {
                if ((string) $error->getCode() !== '23000') {
                    throw $error;
                }
                api_respond(409, ['erro' => 'Não foi possível associar esta conta ao perfil existente.']);
            }
        }

        if (!$user) {
            api_respond(500, ['erro' => 'Não foi possível carregar o perfil autenticado.']);
        }
        if ($user['email'] !== $email) {
            try {
                $updateEmail = $pdo->prepare('UPDATE usuarios SET email = :email WHERE firebase_uid = :uid');
                $updateEmail->execute([':email' => $email, ':uid' => $uid]);
                $user['email'] = $email;
            } catch (PDOException $error) {
                if ((string) $error->getCode() !== '23000') {
                    throw $error;
                }
                api_respond(409, ['erro' => 'Este e-mail já está associado a outro perfil.']);
            }
        }
        if ($roles !== [] && !in_array($user['perfil'], $roles, true)) {
            api_respond(403, ['erro' => 'Seu perfil não tem permissão para esta operação.']);
        }
        return $user;
    } catch (Throwable $error) {
        api_handle_error($error, 'user lookup');
    }
}

function api_valid_cpf(string $cpf): bool
{
    $cpf = preg_replace('/\D/', '', $cpf) ?? '';
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }
    for ($length = 9; $length <= 10; $length++) {
        $sum = 0;
        for ($index = 0; $index < $length; $index++) {
            $sum += (int) $cpf[$index] * (($length + 1) - $index);
        }
        $digit = ($sum * 10) % 11;
        $digit = $digit === 10 ? 0 : $digit;
        if ($digit !== (int) $cpf[$length]) {
            return false;
        }
    }
    return true;
}

function api_valid_cnpj(string $cnpj): bool
{
    $cnpj = preg_replace('/\D/', '', $cnpj) ?? '';
    if (strlen($cnpj) !== 14 || preg_match('/^(\d)\1{13}$/', $cnpj)) {
        return false;
    }
    $weights = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    for ($length = 12; $length <= 13; $length++) {
        $sum = 0;
        for ($index = 0; $index < $length; $index++) {
            $weight = $length === 12 ? $weights[$index] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2][$index];
            $sum += (int) $cnpj[$index] * $weight;
        }
        $remainder = $sum % 11;
        $digit = $remainder < 2 ? 0 : 11 - $remainder;
        if ($digit !== (int) $cnpj[$length]) {
            return false;
        }
    }
    return true;
}

function api_release_order(PDO $pdo, int $orderId): void
{
    $items = $pdo->prepare('SELECT lote_id, quantidade FROM itens_pedido WHERE pedido_id = :pedido_id');
    $items->execute([':pedido_id' => $orderId]);
    $restore = $pdo->prepare(
        'UPDATE lotes
         SET estoque_disponivel = LEAST(estoque_total, estoque_disponivel + :quantidade)
         WHERE id = :lote_id'
    );
    foreach ($items->fetchAll() as $item) {
        $restore->execute([
            ':quantidade' => (int) $item['quantidade'],
            ':lote_id' => (int) $item['lote_id'],
        ]);
    }
    $pdo->prepare(
        "UPDATE ingressos SET status = 'cancelado' WHERE pedido_id = :pedido_id AND status = 'pendente'"
    )->execute([':pedido_id' => $orderId]);
}

function api_expire_order_if_needed(PDO $pdo, int $orderId): string
{
    $statement = $pdo->prepare(
        'SELECT status, expira_em <= NOW() AS expirado FROM pedidos WHERE id = :id FOR UPDATE'
    );
    $statement->execute([':id' => $orderId]);
    $order = $statement->fetch();
    if (!$order) {
        return 'nao_encontrado';
    }
    if ($order['status'] !== 'pendente' || !(bool) $order['expirado']) {
        return (string) $order['status'];
    }

    api_release_order($pdo, $orderId);
    $pdo->prepare("UPDATE pedidos SET status = 'expirado' WHERE id = :id")->execute([':id' => $orderId]);
    return 'expirado';
}

function api_expire_pending_orders(PDO $pdo): void
{
    do {
        $statement = $pdo->query(
            "SELECT id FROM pedidos WHERE status = 'pendente' AND expira_em <= NOW()
             ORDER BY id LIMIT 100 FOR UPDATE"
        );
        $orderIds = $statement->fetchAll(PDO::FETCH_COLUMN);
        foreach ($orderIds as $orderId) {
            api_expire_order_if_needed($pdo, (int) $orderId);
        }
    } while (count($orderIds) === 100);
}

function api_authorization_header(): string
{
    $authorization = trim((string) (
        $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''
    ));
    if ($authorization === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strtolower((string) $name) === 'authorization') {
                return trim((string) $value);
            }
        }
    }
    return $authorization;
}

function api_int(mixed $value, int $min, int $max, string $label): int
{
    $parsed = filter_var($value, FILTER_VALIDATE_INT);
    if ($parsed === false || $parsed < $min || $parsed > $max) {
        api_respond(422, ['erro' => "{$label} inválido."]);
    }
    return $parsed;
}

function api_text(mixed $value, string $label, int $maxLength, bool $required = true): string
{
    if (!is_string($value)) {
        api_respond(422, ['erro' => "{$label} inválido."]);
    }
    $text = trim($value);
    if (($required && $text === '') || mb_strlen($text) > $maxLength) {
        api_respond(422, ['erro' => "{$label} inválido."]);
    }
    return $text;
}

function api_handle_error(Throwable $error, string $operation): never
{
    error_log("Verve Hall {$operation}: " . $error->getMessage());
    api_respond(500, ['erro' => 'O servidor não conseguiu concluir a operação. Tente novamente.']);
}
