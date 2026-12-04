-- Esquema completo do Verve Hall para instalação nova.
-- Para banco existente, execute migrations/001_eventos_pedidos_e_ingressos.sql.
-- Os eventos inseridos no final são dados demonstrativos, não uma agenda oficial.
CREATE DATABASE IF NOT EXISTS verve_hall
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE verve_hall;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS usuarios (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  firebase_uid VARCHAR(128) NOT NULL,
  nome VARCHAR(150) NOT NULL,
  email VARCHAR(254) NOT NULL,
  cpf CHAR(11) NULL,
  perfil VARCHAR(32) NOT NULL DEFAULT 'usuario',
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_firebase_uid (firebase_uid),
  UNIQUE KEY uq_usuarios_email (email),
  UNIQUE KEY uq_usuarios_cpf (cpf)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categorias (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(60) NOT NULL,
  nome VARCHAR(80) NOT NULL,
  ativa TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categorias_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO categorias (slug, nome) VALUES
  ('shows', 'Shows'), ('festivais', 'Festivais'), ('dj-sets', 'DJ sets'),
  ('stand-up', 'Stand-up'), ('internacional', 'Internacional')
ON DUPLICATE KEY UPDATE nome = VALUES(nome), ativa = 1;

CREATE TABLE IF NOT EXISTS eventos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(190) NULL,
  categoria_id BIGINT UNSIGNED NULL,
  titulo VARCHAR(180) NOT NULL,
  descricao TEXT NULL,
  imagem_url VARCHAR(500) NULL,
  local VARCHAR(180) NULL,
  cidade VARCHAR(120) NULL,
  inicio DATETIME NULL,
  termino DATETIME NULL,
  capacidade INT UNSIGNED NULL,
  status ENUM('rascunho','publicado','cancelado','encerrado') NOT NULL DEFAULT 'rascunho',
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_eventos_slug (slug),
  KEY idx_eventos_status_inicio (status, inicio),
  KEY idx_eventos_categoria_inicio (categoria_id, inicio),
  CONSTRAINT fk_eventos_categoria FOREIGN KEY (categoria_id) REFERENCES categorias(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lotes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  evento_id BIGINT UNSIGNED NOT NULL,
  nome VARCHAR(100) NOT NULL,
  setor VARCHAR(100) NOT NULL DEFAULT 'Pista',
  preco DECIMAL(10,2) NOT NULL,
  estoque_total INT UNSIGNED NOT NULL,
  estoque_disponivel INT UNSIGNED NOT NULL,
  inicia_em DATETIME NULL,
  termina_em DATETIME NULL,
  status ENUM('aberto','fechado') NOT NULL DEFAULT 'aberto',
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lotes_evento_nome (evento_id, nome),
  KEY idx_lotes_evento_status_preco (evento_id, status, preco),
  CONSTRAINT fk_lotes_evento FOREIGN KEY (evento_id) REFERENCES eventos(id),
  CONSTRAINT chk_lotes_preco CHECK (preco >= 0),
  CONSTRAINT chk_lotes_estoque CHECK (estoque_disponivel <= estoque_total)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pedidos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo CHAR(26) NOT NULL,
  usuario_id BIGINT UNSIGNED NOT NULL,
  total DECIMAL(10,2) NOT NULL DEFAULT 0,
  status ENUM('pendente','pago','cancelado','expirado') NOT NULL DEFAULT 'pendente',
  meio_pagamento ENUM('simulado') NOT NULL DEFAULT 'simulado',
  expira_em DATETIME NOT NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pedidos_codigo (codigo),
  KEY idx_pedidos_usuario_criado (usuario_id, criado_em),
  KEY idx_pedidos_status_expira (status, expira_em),
  CONSTRAINT fk_pedidos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
  CONSTRAINT chk_pedidos_total CHECK (total >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS itens_pedido (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pedido_id BIGINT UNSIGNED NOT NULL,
  lote_id BIGINT UNSIGNED NOT NULL,
  quantidade SMALLINT UNSIGNED NOT NULL,
  preco_unitario DECIMAL(10,2) NOT NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_itens_pedido_lote (pedido_id, lote_id),
  KEY idx_itens_lote (lote_id),
  CONSTRAINT fk_itens_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos(id),
  CONSTRAINT fk_itens_lote FOREIGN KEY (lote_id) REFERENCES lotes(id),
  CONSTRAINT chk_itens_quantidade CHECK (quantidade > 0),
  CONSTRAINT chk_itens_preco CHECK (preco_unitario >= 0 AND subtotal >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ingressos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pedido_id BIGINT UNSIGNED NOT NULL,
  item_pedido_id BIGINT UNSIGNED NOT NULL,
  codigo CHAR(26) NOT NULL,
  qr_token CHAR(64) NOT NULL,
  status ENUM('pendente','valido','usado','cancelado') NOT NULL DEFAULT 'pendente',
  usado_em DATETIME NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ingressos_codigo (codigo),
  UNIQUE KEY uq_ingressos_qr_token (qr_token),
  KEY idx_ingressos_pedido (pedido_id),
  KEY idx_ingressos_status (status),
  CONSTRAINT fk_ingressos_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos(id),
  CONSTRAINT fk_ingressos_item FOREIGN KEY (item_pedido_id) REFERENCES itens_pedido(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS favoritos (
  usuario_id BIGINT UNSIGNED NOT NULL,
  evento_id BIGINT UNSIGNED NOT NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, evento_id),
  KEY idx_favoritos_evento (evento_id),
  CONSTRAINT fk_favoritos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_favoritos_evento FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS avaliacoes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id BIGINT UNSIGNED NOT NULL,
  pedido_id BIGINT UNSIGNED NOT NULL,
  ingresso_id BIGINT UNSIGNED NOT NULL,
  nota TINYINT UNSIGNED NOT NULL,
  comentario VARCHAR(1000) NOT NULL,
  visivel TINYINT(1) NOT NULL DEFAULT 1,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_avaliacoes_compra (usuario_id, pedido_id),
  UNIQUE KEY uq_avaliacoes_ingresso (ingresso_id),
  KEY idx_avaliacoes_visivel_criado (visivel, criado_em),
  CONSTRAINT fk_avaliacoes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
  CONSTRAINT fk_avaliacoes_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos(id),
  CONSTRAINT fk_avaliacoes_ingresso FOREIGN KEY (ingresso_id) REFERENCES ingressos(id),
  CONSTRAINT chk_avaliacoes_nota CHECK (nota BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notificacoes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id BIGINT UNSIGNED NOT NULL,
  titulo VARCHAR(160) NOT NULL,
  mensagem VARCHAR(1000) NOT NULL,
  lida_em DATETIME NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notificacoes_usuario_criado (usuario_id, criado_em),
  CONSTRAINT fk_notificacoes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mensagens_contato (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id BIGINT UNSIGNED NULL,
  nome VARCHAR(150) NOT NULL,
  email VARCHAR(254) NOT NULL,
  assunto ENUM('duvida','evento','outro') NOT NULL,
  mensagem VARCHAR(2000) NOT NULL,
  status ENUM('nova','em_atendimento','respondida','arquivada') NOT NULL DEFAULT 'nova',
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_contato_status_criado (status, criado_em),
  KEY idx_contato_usuario (usuario_id),
  CONSTRAINT fk_contato_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS propostas_b2b (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  empresa VARCHAR(180) NOT NULL,
  cnpj CHAR(14) NOT NULL,
  contato VARCHAR(150) NOT NULL,
  email VARCHAR(254) NOT NULL,
  telefone VARCHAR(30) NOT NULL,
  tipo_evento ENUM('corporativo','locacao','lote_ingressos','patrocinio','outro') NOT NULL,
  quantidade_pessoas INT UNSIGNED NOT NULL,
  data_evento DATE NULL,
  mensagem VARCHAR(2000) NULL,
  status ENUM('nova','em_atendimento','respondida','arquivada') NOT NULL DEFAULT 'nova',
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_propostas_status_criado (status, criado_em),
  KEY idx_propostas_cnpj (cnpj),
  CONSTRAINT chk_propostas_pessoas CHECK (quantidade_pessoas > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO eventos
  (slug, categoria_id, titulo, descricao, imagem_url, local, cidade, inicio, capacidade, status, is_demo)
SELECT s.slug, c.id, s.titulo, s.descricao, s.imagem_url, 'Verve Hall', 'São Paulo',
       s.inicio, s.capacidade, 'publicado', 1
FROM (
  SELECT 'noite-pop-verve' slug, 'shows' categoria, 'Noite Pop Verve' titulo,
         'Uma noite de música pop e performances ao vivo. Evento demonstrativo.' descricao,
         '/img/events/optimized/event-show.jpg' imagem_url,
         DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 14 DAY), INTERVAL 20 HOUR) inicio, 900 capacidade
  UNION ALL SELECT 'festival-sons-da-cidade','festivais','Festival Sons da Cidade',
         'Dois palcos com artistas e projetos independentes. Evento demonstrativo.',
         '/img/events/optimized/event-live.jpg',DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 21 DAY), INTERVAL 16 HOUR),1800
  UNION ALL SELECT 'verve-dj-session-01','dj-sets','Verve DJ Session',
         'Sets de música eletrônica e convidados. Evento demonstrativo.',
         '/img/events/optimized/event-dj.jpg',DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 28 DAY), INTERVAL 22 HOUR),700
  UNION ALL SELECT 'risadas-no-hall','stand-up','Risadas no Hall',
         'Uma noite de comédia com artistas convidados. Evento demonstrativo.',
         '/img/events/optimized/event-conference.jpg',DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 35 DAY), INTERVAL 20 HOUR),500
  UNION ALL SELECT 'noite-internacional','internacional','Noite Internacional',
         'Uma celebração de música internacional ao vivo. Evento demonstrativo.',
         '/img/events/optimized/event-show.jpg',DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 42 DAY), INTERVAL 20 HOUR),1000
  UNION ALL SELECT 'verve-ao-vivo-01','shows','Verve ao Vivo: Edição de Inverno',
         'Show especial com repertório contemporâneo. Evento demonstrativo.',
         '/img/events/optimized/event-live.jpg',DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 49 DAY), INTERVAL 20 HOUR),1000
  UNION ALL SELECT 'festival-frequencias','festivais','Festival Frequências',
         'Uma experiência de música, luz e cultura. Evento demonstrativo.',
         '/img/events/optimized/event-dj.jpg',DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 56 DAY), INTERVAL 15 HOUR),2000
  UNION ALL SELECT 'dj-session-02','dj-sets','Verve DJ Session: After Hours',
         'Pista aberta e sets até tarde. Evento demonstrativo.',
         '/img/events/optimized/event-dj.jpg',DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 63 DAY), INTERVAL 22 HOUR),750
  UNION ALL SELECT 'stand-up-em-dobro','stand-up','Stand-up em Dobro',
         'Dois shows de comédia em uma mesma noite. Evento demonstrativo.',
         '/img/events/optimized/event-conference.jpg',DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 70 DAY), INTERVAL 20 HOUR),550
  UNION ALL SELECT 'noite-latino-americana','internacional','Noite Latino-Americana',
         'Ritmos latino-americanos em um show especial. Evento demonstrativo.',
         '/img/events/optimized/event-live.jpg',DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 77 DAY), INTERVAL 20 HOUR),1100
  UNION ALL SELECT 'show-acustico-verve','shows','Verve Acústico',
         'Arranjos intimistas e encontro com artistas. Evento demonstrativo.',
         '/img/events/optimized/event-show.jpg',DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 84 DAY), INTERVAL 19 HOUR),600
  UNION ALL SELECT 'festival-verve-de-rua','festivais','Festival Verve de Rua',
         'Música, arte e encontros em uma edição especial. Evento demonstrativo.',
         '/img/events/optimized/event-conference.jpg',DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 91 DAY), INTERVAL 14 HOUR),2200
) AS s
JOIN categorias c ON c.slug = s.categoria
WHERE NOT EXISTS (SELECT 1 FROM eventos e WHERE e.slug = s.slug);

INSERT INTO lotes (evento_id, nome, setor, preco, estoque_total, estoque_disponivel)
SELECT e.id, 'Lote demonstrativo', 'Pista',
       CASE c.slug WHEN 'festivais' THEN 129.00 WHEN 'internacional' THEN 119.00
                   WHEN 'dj-sets' THEN 79.00 WHEN 'stand-up' THEN 69.00 ELSE 89.00 END,
       e.capacidade, e.capacidade
FROM eventos e
JOIN categorias c ON c.id = e.categoria_id
WHERE e.is_demo = 1
  AND NOT EXISTS (SELECT 1 FROM lotes l WHERE l.evento_id = e.id);
