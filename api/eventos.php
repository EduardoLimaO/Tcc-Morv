<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

api_cors();
api_method('GET');

try {
    $pdo = api_db();
    $userId = null;
    $authorization = api_authorization_header();
    if ($authorization !== '') {
        $userId = api_require_user()['id'];
    }

    $baseSelect = "
      SELECT e.id, e.slug, e.titulo, e.descricao, e.imagem_url, e.local, e.cidade,
             e.inicio, e.termino, e.capacidade, e.status, e.is_demo,
             c.slug AS categoria,
             (SELECT MIN(l.preco) FROM lotes l
              WHERE l.evento_id = e.id AND l.status = 'aberto' AND l.estoque_disponivel > 0
                AND (l.inicia_em IS NULL OR l.inicia_em <= NOW())
                AND (l.termina_em IS NULL OR l.termina_em >= NOW())) AS preco_inicial,
             (SELECT COALESCE(SUM(l.estoque_disponivel), 0) FROM lotes l
              WHERE l.evento_id = e.id AND l.status = 'aberto'
                AND (l.inicia_em IS NULL OR l.inicia_em <= NOW())
                AND (l.termina_em IS NULL OR l.termina_em >= NOW())) AS ingressos_disponiveis,
             EXISTS(SELECT 1 FROM favoritos f
                    WHERE f.evento_id = e.id AND f.usuario_id = :usuario_id) AS favorito
      FROM eventos e
      LEFT JOIN categorias c ON c.id = e.categoria_id
    ";

    if (isset($_GET['id'])) {
        $id = api_int($_GET['id'], 1, PHP_INT_MAX, 'Evento');
        $statement = $pdo->prepare(
            $baseSelect . " WHERE e.id = :id AND e.status = 'publicado' LIMIT 1"
        );
        $statement->execute([':usuario_id' => $userId, ':id' => $id]);
        $event = $statement->fetch();
        if (!$event) {
            api_respond(404, ['erro' => 'Evento não encontrado ou indisponível.']);
        }

        $lots = $pdo->prepare(
            "SELECT id, nome, setor, preco, estoque_disponivel
             FROM lotes
             WHERE evento_id = :evento_id AND status = 'aberto'
               AND estoque_disponivel > 0
               AND (inicia_em IS NULL OR inicia_em <= NOW())
               AND (termina_em IS NULL OR termina_em >= NOW())
             ORDER BY preco, id"
        );
        $lots->execute([':evento_id' => $id]);
        $event['is_demo'] = (bool) $event['is_demo'];
        $event['favorito'] = (bool) $event['favorito'];
        $event['lotes'] = $lots->fetchAll();
        api_respond(200, ['evento' => $event]);
    }

    $filters = ["e.status = 'publicado'", 'e.inicio >= NOW()'];
    $params = [':usuario_id' => $userId];
    $query = api_text($_GET['q'] ?? '', 'Busca', 80, false);
    if ($query !== '') {
        $filters[] = '(e.titulo LIKE :q_titulo OR e.descricao LIKE :q_descricao OR e.local LIKE :q_local)';
        $params[':q_titulo'] = '%' . $query . '%';
        $params[':q_descricao'] = '%' . $query . '%';
        $params[':q_local'] = '%' . $query . '%';
    }
    $date = api_text($_GET['data'] ?? '', 'Data', 10, false);
    if ($date !== '') {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            api_respond(422, ['erro' => 'Data inválida; use o formato AAAA-MM-DD.']);
        }
        $filters[] = 'DATE(e.inicio) = :data';
        $params[':data'] = $date;
    }
    $category = api_text($_GET['categoria'] ?? '', 'Categoria', 60, false);
    if ($category !== '') {
        if (!preg_match('/^[a-z0-9-]{1,60}$/', $category)) {
            api_respond(422, ['erro' => 'Categoria inválida.']);
        }
        $filters[] = 'c.slug = :categoria';
        $params[':categoria'] = $category;
    }

    $limit = api_int($_GET['limite'] ?? 12, 1, 50, 'Limite');
    $page = api_int($_GET['pagina'] ?? 1, 1, 100000, 'Página');
    $offset = ($page - 1) * $limit;
    $where = implode(' AND ', $filters);

    $count = $pdo->prepare(
        "SELECT COUNT(*) FROM eventos e LEFT JOIN categorias c ON c.id = e.categoria_id WHERE {$where}"
    );
    $countParams = $params;
    unset($countParams[':usuario_id']);
    $count->execute($countParams);
    $total = (int) $count->fetchColumn();

    $statement = $pdo->prepare(
        $baseSelect . " WHERE {$where} ORDER BY e.inicio ASC LIMIT :limite OFFSET :offset"
    );
    foreach ($params as $key => $value) {
        $statement->bindValue($key, $value);
    }
    $statement->bindValue(':limite', $limit, PDO::PARAM_INT);
    $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $statement->execute();
    $events = $statement->fetchAll();
    foreach ($events as &$event) {
        $event['is_demo'] = (bool) $event['is_demo'];
        $event['favorito'] = (bool) $event['favorito'];
    }
    unset($event);

    api_respond(200, [
        'eventos' => $events,
        'paginacao' => ['pagina' => $page, 'limite' => $limit, 'total' => $total],
    ]);
} catch (Throwable $error) {
    api_handle_error($error, 'event listing');
}
