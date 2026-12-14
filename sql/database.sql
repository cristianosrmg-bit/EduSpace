-- =============================================================================
-- EduSpace - Projeto 3: Sistema de Reserva de Salas e Equipamentos
-- Esquema MySQL / MariaDB (InnoDB, utf8mb4)
-- =============================================================================

SET NAMES utf8mb4;

DROP TABLE IF EXISTS `reservas`;
DROP TABLE IF EXISTS `recursos`;
DROP TABLE IF EXISTS `tentativas_login`;
DROP TABLE IF EXISTS `utilizadores`;

-- -----------------------------------------------------------------------------
-- 1. Tabela de Utilizadores
-- -----------------------------------------------------------------------------
CREATE TABLE `utilizadores` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome` VARCHAR(120) NOT NULL,
    `email` VARCHAR(255) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `perfil` ENUM('utilizador', 'responsavel', 'administrador') NOT NULL DEFAULT 'utilizador',
    `email_verificado` TINYINT(1) NOT NULL DEFAULT 0,
    `token_verificacao` VARCHAR(255) NULL DEFAULT NULL,
    `token_expira_em` DATETIME NULL DEFAULT NULL,
    `criado_em` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_utilizadores_email` (`email`),
    KEY `idx_utilizadores_token_verificacao` (`token_verificacao`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. Tabela de Tentativas de Login e Recuperação (Rate Limiting por email e IP)
-- -----------------------------------------------------------------------------
CREATE TABLE `tentativas_login` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(255) NOT NULL,
    `ip` VARCHAR(45) NOT NULL,
    `tentativas` INT NOT NULL DEFAULT 1,
    `bloqueado_ate` DATETIME NULL DEFAULT NULL,
    `ultima_tentativa` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_tentativas_email_ip` (`email`, `ip`),
    KEY `idx_tentativas_ip` (`ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. Tabela de Recursos (Salas e Equipamentos)
-- -----------------------------------------------------------------------------
CREATE TABLE `recursos` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome` VARCHAR(150) NOT NULL,
    `tipo` ENUM('sala', 'equipamento') NOT NULL,
    `descricao` TEXT NULL,
    `responsavel_id` INT UNSIGNED NULL DEFAULT NULL,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `criado_em` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_recursos_tipo_ativo` (`tipo`, `ativo`),
    KEY `idx_recursos_responsavel` (`responsavel_id`),
    CONSTRAINT `fk_recursos_responsavel`
        FOREIGN KEY (`responsavel_id`) REFERENCES `utilizadores` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. Tabela de Reservas
-- -----------------------------------------------------------------------------
CREATE TABLE `reservas` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `recurso_id` INT UNSIGNED NOT NULL,
    `utilizador_id` INT UNSIGNED NOT NULL,
    `inicio` DATETIME NOT NULL,
    `fim` DATETIME NOT NULL,
    `motivo` TEXT NOT NULL,
    `estado` ENUM('pendente', 'aprovado', 'recusado', 'cancelado') NOT NULL DEFAULT 'pendente',
    `token_aprovacao` VARCHAR(255) NULL DEFAULT NULL,
    `criado_em` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_reservas_sobreposicao` (`recurso_id`, `estado`, `inicio`, `fim`),
    KEY `idx_reservas_utilizador` (`utilizador_id`),
    KEY `idx_reservas_token_aprovacao` (`token_aprovacao`),
    CONSTRAINT `fk_reservas_recurso`
        FOREIGN KEY (`recurso_id`) REFERENCES `recursos` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_reservas_utilizador`
        FOREIGN KEY (`utilizador_id`) REFERENCES `utilizadores` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- Dados de Exemplo (Password de teste para todos os utilizadores: Teste123!)
-- =============================================================================

INSERT INTO `utilizadores` (`id`, `nome`, `email`, `password_hash`, `perfil`, `email_verificado`) VALUES
(1, 'Administrador EduSpace', 'admin@eduspace.local', '$2y$10$IH84d7O/ti.XDoQjlCfvgeuV5R5x6lT.BUP1RX0rycC1AOLbYWcFS', 'administrador', 1),
(2, 'Responsável Recursos', 'responsavel@eduspace.local', '$2y$10$IH84d7O/ti.XDoQjlCfvgeuV5R5x6lT.BUP1RX0rycC1AOLbYWcFS', 'responsavel', 1),
(3, 'Utilizador Teste', 'utilizador@eduspace.local', '$2y$10$IH84d7O/ti.XDoQjlCfvgeuV5R5x6lT.BUP1RX0rycC1AOLbYWcFS', 'utilizador', 1);

INSERT INTO `recursos` (`id`, `nome`, `tipo`, `descricao`, `responsavel_id`, `ativo`) VALUES
(1, 'Laboratório de Informática B204', 'sala', 'Sala equipada com 28 postos de trabalho, projetor 4K e quadro interativo.', 2, 1),
(2, 'Auditório Principal', 'sala', 'Espaço para apresentações e seminários com capacidade para 120 lugares e sistema de som.', 2, 1),
(3, 'Kit Câmara Sony Alpha A7 IV', 'equipamento', 'Câmara mirrorless com objetiva 24-70mm, tripé em fibra de carbono e 2 baterias.', 2, 1),
(4, 'Projetor Portátil Epson Full HD', 'equipamento', 'Projetor portátil de 3600 lúmens com cabos HDMI/USB-C e mala de transporte.', 2, 1);
