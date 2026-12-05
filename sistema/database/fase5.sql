-- ================================================================
--  CRM Clínica — Fase 5: MENSALIDADES das clínicas (controle da agência)
-- ================================================================
--  Uma cobrança por clínica por mês (competência). O valor e o dia
--  de vencimento vêm do contrato da clínica (empresas.mensalidade /
--  dia_vencimento) no momento em que a cobrança é gerada.
--  Rodar depois do fase4.sql.
-- ================================================================
USE `crm_clinica`;

CREATE TABLE IF NOT EXISTS `cobrancas` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empresa_id`      INT UNSIGNED NOT NULL COMMENT 'A clínica cobrada',
  `competencia`     CHAR(7) NOT NULL COMMENT 'AAAA-MM',
  `valor`           DECIMAL(10,2) NOT NULL,
  `vencimento`      DATE NOT NULL,
  `status`          ENUM('aberta','paga','cancelada') NOT NULL DEFAULT 'aberta',
  `pago_em`         DATE DEFAULT NULL,
  `valor_pago`      DECIMAL(10,2) DEFAULT NULL,
  `forma_pagamento` VARCHAR(30) DEFAULT NULL,
  `observacao`      VARCHAR(255) DEFAULT NULL,
  `registrado_por`  INT UNSIGNED DEFAULT NULL,
  `criado_em`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_empresa_competencia` (`empresa_id`, `competencia`),
  KEY `idx_status_venc` (`status`, `vencimento`),
  CONSTRAINT `fk_cob_empresa` FOREIGN KEY (`empresa_id`) REFERENCES `empresas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
