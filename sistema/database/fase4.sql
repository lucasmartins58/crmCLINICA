-- ================================================================
--  CRM Clínica — Fase 4: DASHBOARD (metas mensais)
-- ================================================================
--  Metas configuráveis por empresa e por mês (ex.: faturamento de
--  R$ 170.000 e X agendamentos de consulta). Rodar depois do fase3.sql.
-- ================================================================
USE `crm_clinica`;

CREATE TABLE IF NOT EXISTS `metas` (
  `id`                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empresa_id`         INT UNSIGNED NOT NULL,
  `mes`                CHAR(7) NOT NULL COMMENT 'AAAA-MM',
  `meta_faturamento`   DECIMAL(12,2) DEFAULT NULL,
  `meta_agendamentos`  INT UNSIGNED DEFAULT NULL,
  `atualizado_por`     INT UNSIGNED DEFAULT NULL,
  `atualizado_em`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_empresa_mes` (`empresa_id`, `mes`),
  CONSTRAINT `fk_meta_empresa` FOREIGN KEY (`empresa_id`) REFERENCES `empresas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
