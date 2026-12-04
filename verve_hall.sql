-- Verve Hall - estrutura inicial MySQL
-- Execute este arquivo no MySQL Workbench (conecte ao servidor e abra uma SQL tab).
-- O Firebase Authentication continua responsável por login/senha.
-- Não armazene senhas do Firebase nesta base.

CREATE DATABASE IF NOT EXISTS verve_hall
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE verve_hall;

CREATE TABLE IF NOT EXISTS usuarios (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  firebase_uid VARCHAR(128) NOT NULL,
  nome VARCHAR(150) NOT NULL,
  email VARCHAR(254) NOT NULL,
  cpf CHAR(11) NULL,
  perfil ENUM('cliente','equipe','administrador') NOT NULL DEFAULT 'cliente',
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_firebase_uid (firebase_uid),
  UNIQUE KEY uq_usuarios_email (email),
  UNIQUE KEY uq_usuarios_cpf (cpf)
) ENGINE=InnoDB;

-- Opcional, para quando o site passar a cadastrar eventos:
CREATE TABLE IF NOT EXISTS eventos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  titulo VARCHAR(180) NOT NULL,
  descricao TEXT NULL,
  local VARCHAR(180) NULL,
  inicio DATETIME NULL,
  capacidade INT UNSIGNED NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB;

-- Opcional, para registrar reservas/ingressos futuramente:
CREATE TABLE IF NOT EXISTS reservas (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id BIGINT UNSIGNED NOT NULL,
  evento_id BIGINT UNSIGNED NOT NULL,
  quantidade SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  status ENUM('pendente','confirmada','cancelada') NOT NULL DEFAULT 'pendente',
  criada_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reservas_usuario (usuario_id),
  KEY idx_reservas_evento (evento_id),
  CONSTRAINT fk_reservas_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id),
  CONSTRAINT fk_reservas_evento FOREIGN KEY (evento_id)
    REFERENCES eventos(id),
  CONSTRAINT chk_reservas_quantidade CHECK (quantidade > 0)
) ENGINE=InnoDB;
