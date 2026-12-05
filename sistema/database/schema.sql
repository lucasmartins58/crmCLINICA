-- ================================================================
--  CRM Clínica — Estrutura do banco (Fase 1)
-- ================================================================
--  Um único sistema atende a agência e todas as clínicas
--  clientes. Cada registro pertence a uma EMPRESA (empresa_id):
--    - tipo 'agencia'  -> a própria agência (empresa id 1)
--    - tipo 'clinica'  -> cada clínica cliente
--  Cada clínica só enxerga os próprios dados; a agência enxerga tudo.
--
--  Instalação: phpMyAdmin -> Importar -> este arquivo, depois seed.sql
-- ================================================================

CREATE DATABASE IF NOT EXISTS `crm_clinica`
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `crm_clinica`;

-- ----------------------------------------------------------------
-- EMPRESAS: a agência + as clínicas clientes
-- (mensalidade / vencimento / início do contrato = o que a clínica
--  paga para a agência; usado no controle de mensalidades da agência)
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `empresas` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tipo`            ENUM('agencia','clinica') NOT NULL DEFAULT 'clinica',
  `nome`            VARCHAR(150) NOT NULL,
  `responsavel`     VARCHAR(120) DEFAULT NULL,
  `telefone`        VARCHAR(30)  DEFAULT NULL,
  `email`           VARCHAR(150) DEFAULT NULL,
  `cidade`          VARCHAR(100) DEFAULT NULL,
  `documento`       VARCHAR(30)  DEFAULT NULL COMMENT 'CNPJ ou CPF',
  `mensalidade`     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `dia_vencimento`  TINYINT UNSIGNED DEFAULT NULL,
  `inicio_contrato` DATE DEFAULT NULL,
  `status`          ENUM('ativa','pausada','cancelada') NOT NULL DEFAULT 'ativa',
  `observacao`      TEXT DEFAULT NULL,
  `criado_em`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em`   DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tipo_status` (`tipo`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------
-- USUÁRIOS: cada um pertence a uma empresa
--   papel 'admin'     -> gerencia usuários e cadastros da empresa
--   papel 'atendente' -> operação do dia a dia (secretária / comercial)
--   admin da agência    -> também gerencia as clínicas e entra em qualquer uma
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empresa_id`        INT UNSIGNED NOT NULL,
  `nome`              VARCHAR(120) NOT NULL,
  `email`             VARCHAR(150) NOT NULL,
  `senha`             VARCHAR(255) NOT NULL,
  `papel`             ENUM('admin','atendente') NOT NULL DEFAULT 'atendente',
  `ativo`             TINYINT(1) NOT NULL DEFAULT 1,
  `deve_trocar_senha` TINYINT(1) NOT NULL DEFAULT 1,
  `ultimo_login`      DATETIME DEFAULT NULL,
  `criado_em`         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email` (`email`),
  KEY `idx_empresa` (`empresa_id`),
  CONSTRAINT `fk_usuario_empresa` FOREIGN KEY (`empresa_id`) REFERENCES `empresas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------
-- PRODUTOS (procedimentos vendidos) e suas CATEGORIAS — por empresa
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categorias_produto` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empresa_id` INT UNSIGNED NOT NULL,
  `nome`       VARCHAR(80) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_empresa_nome` (`empresa_id`, `nome`),
  CONSTRAINT `fk_categoria_empresa` FOREIGN KEY (`empresa_id`) REFERENCES `empresas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `produtos` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empresa_id`        INT UNSIGNED NOT NULL,
  `categoria_id`      INT UNSIGNED DEFAULT NULL,
  `nome`              VARCHAR(150) NOT NULL,
  `codigo`            VARCHAR(40)  DEFAULT NULL,
  `vende_em_unidades` TINYINT(1) NOT NULL DEFAULT 1,
  `preco`             DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Preço da unidade (ou do procedimento)',
  `ativo`             TINYINT(1) NOT NULL DEFAULT 1,
  `criado_em`         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em`     DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_empresa_ativo` (`empresa_id`, `ativo`),
  CONSTRAINT `fk_produto_empresa`   FOREIGN KEY (`empresa_id`)   REFERENCES `empresas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_produto_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `categorias_produto` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
