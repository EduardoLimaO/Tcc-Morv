<?php
declare(strict_types=1);

$base = rtrim($argv[1] ?? (getenv('VH_API_BASE') ?: ''), '/') . '/';
if ($base === '/') {
    fwrite(STDERR, "Uso: php tests/api_smoke.php https://api.seu-dominio.com/api/\n");
    exit(2);
}

function request_api(string $base, string $path, string $method = 'GET', ?array $payload = null, ?string $token = null, ?string $origin = null): array
{
    $headers = ['Accept: application/json'];
    if ($origin !== null) {
        $headers[] = 'Origin: ' . $origin;
    }
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    if ($token !== null && $token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $payload === null ? '' : json_encode((object) $payload, JSON_UNESCAPED_UNICODE),
            'ignore_errors' => true,
            'timeout' => 15,
        ],
    ]);
    $body = file_get_contents($base . $path, false, $context);
    if ($body === false) {
        throw new RuntimeException("Falha de rede em {$path}.");
    }
    $status = 0;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $matches)) {
            $status = (int) $matches[1];
        }
    }
    return ['status' => $status, 'body' => $body, 'json' => json_decode($body, true)];
}

$failed = 0;
$run = static function (string $label, string $path, int $expected, string $method = 'GET', ?array $payload = null, ?string $token = null, ?string $origin = null) use ($base, &$failed): ?array {
    try {
        $response = request_api($base, $path, $method, $payload, $token, $origin);
        $ok = $response['status'] === $expected && $response['json'] !== null;
        printf(
            "%s %s — HTTP %d (esperado %d)%s\n",
            $ok ? 'OK' : 'FALHOU',
            $label,
            $response['status'],
            $expected,
            $response['json'] === null ? ' | resposta não JSON' : ''
        );
        if (!$ok) {
            $failed++;
        }
        return $response;
    } catch (Throwable $error) {
        printf("FALHOU %s — %s\n", $label, $error->getMessage());
        $failed++;
        return null;
    }
};

$categories = $run('Categorias públicas', 'categorias.php', 200);
$run('CORS bloqueia origem não autorizada', 'categorias.php', 403, 'GET', null, null, 'https://origem-nao-autorizada.example');
$events = $run('Lista de eventos', 'eventos.php?limite=12', 200);
$run('Avaliações públicas', 'avaliacoes.php?limite=3', 200);
if (!is_array($categories['json']['categorias'] ?? null)) {
    echo "FALHOU Formato de categorias — chave categorias ausente ou inválida.\n";
    $failed++;
} else {
    $slugs = array_column($categories['json']['categorias'], 'slug');
    $required = ['shows', 'festivais', 'dj-sets', 'stand-up', 'internacional'];
    if (array_diff($required, $slugs) !== []) {
        echo "FALHOU Seed de categorias — faltam categorias obrigatórias.\n";
        $failed++;
    } else {
        echo "OK Seed de categorias — 5 categorias presentes.\n";
    }
}
if (!is_array($events['json']['eventos'] ?? null)) {
    echo "FALHOU Formato de eventos — chave eventos ausente ou inválida.\n";
    $failed++;
} else {
    $eventCount = count($events['json']['eventos']);
    if ($eventCount < 12) {
        echo "FALHOU Seed de eventos — {$eventCount} eventos futuros retornados; esperado pelo menos 12.\n";
        $failed++;
    } else {
        echo "OK Seed de eventos — {$eventCount} eventos futuros retornados.\n";
    }
}
$run('Contato rejeita dados inválidos', 'contato.php', 422, 'POST', []);
$run('Proposta B2B rejeita CNPJ inválido', 'proposta_b2b.php', 422, 'POST', [
    'empresa' => 'Teste', 'cnpj' => '00000000000000', 'contato' => 'Teste',
    'email' => 'teste@example.invalid', 'telefone' => '0000000000',
    'tipo_evento' => 'corporativo', 'quantidade_pessoas' => 1,
    'data_evento' => '2099-01-01',
]);
$run('Busca rejeita data inválida', 'eventos.php?data=not-a-date', 422);
$run('Lista rejeita limite inválido', 'eventos.php?limite=999', 422);
$run('Favoritos exigem autenticação', 'favoritos.php', 401);
$run('Ingressos exigem autenticação', 'meus_ingressos.php', 401);
$run('Detalhe de ingresso exige autenticação', 'ingresso.php', 401);
$run('Pedidos exigem autenticação', 'pedidos.php', 401);
$run('Perfil exige autenticação', 'perfil.php', 401);
$run('Notificações exigem autenticação', 'notificacoes.php', 401);
$run('Reserva exige autenticação', 'reservas.php', 401, 'POST', ['evento_id' => 1, 'quantidade' => 1]);
$run('Pagamento exige autenticação', 'pagamentos_simulados.php', 401, 'POST', ['pedido_id' => 1, 'confirmar' => true]);
$run('Check-in exige autenticação', 'validar_ingresso.php', 401, 'POST', ['qr' => 'VH1:invalid']);
$run('Avaliação exige autenticação', 'avaliacoes.php', 401, 'POST', []);

$eventId = $events['json']['eventos'][0]['id'] ?? null;
if ($eventId !== null) {
    $run('Detalhe de evento', 'eventos.php?id=' . rawurlencode((string) $eventId), 200);
} else {
    echo "AVISO Detalhe de evento — nenhum evento publicado retornado para testar.\n";
}

$userToken = getenv('VH_TEST_USER_ID_TOKEN') ?: '';
if ($userToken !== '') {
    $run('Perfil autenticado', 'perfil.php', 200, 'GET', null, $userToken);
    $run('Perfil rejeita atualização inválida', 'perfil.php', 422, 'PUT', ['nome' => ''], $userToken);
    $run('Favoritos autenticados', 'favoritos.php', 200, 'GET', null, $userToken);
    $run('Favoritos rejeitam evento inválido', 'favoritos.php', 422, 'POST', ['evento_id' => 0], $userToken);
    $run('Histórico de pedidos autenticado', 'pedidos.php', 200, 'GET', null, $userToken);
    $run('Cancelamento rejeita pedido inválido', 'pedidos.php', 422, 'POST', ['pedido_id' => 0, 'acao' => 'cancelar'], $userToken);
    $run('Ingressos autenticados', 'meus_ingressos.php', 200, 'GET', null, $userToken);
    $run('Detalhe rejeita ingresso inválido', 'ingresso.php?id=0', 422, 'GET', null, $userToken);
    $run('Notificações autenticadas', 'notificacoes.php', 200, 'GET', null, $userToken);
    $run('Notificações rejeitam ID inválido', 'notificacoes.php', 422, 'POST', ['id' => 0], $userToken);
    $run('Reserva rejeita evento inválido', 'reservas.php', 422, 'POST', ['evento_id' => 0], $userToken);
    $run('Pagamento rejeita pedido inválido', 'pagamentos_simulados.php', 422, 'POST', ['pedido_id' => 0, 'confirmar' => true], $userToken);
    $run('Avaliação rejeita nota inválida', 'avaliacoes.php', 422, 'POST', ['nota' => 0], $userToken);
} else {
    echo "AVISO Testes autenticados — defina VH_TEST_USER_ID_TOKEN para executá-los.\n";
}

$adminToken = getenv('VH_TEST_ADMIN_ID_TOKEN') ?: '';
if ($adminToken !== '') {
    $run('Check-in permite papel autorizado', 'validar_ingresso.php', 422, 'POST', ['qr' => 'inválido'], $adminToken);
} else {
    echo "AVISO Teste de papel admin/portaria — defina VH_TEST_ADMIN_ID_TOKEN.\n";
}

exit($failed === 0 ? 0 : 1);
