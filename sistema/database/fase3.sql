-- ================================================================
--  CRM Clínica — Fase 3: ATIVIDADES (área da secretária)
-- ================================================================
--  Ligações, follow-ups, consultas e tarefas — cada uma atrelada a
--  uma oportunidade (lead), com data/hora, responsável e conclusão.
--  Rodar uma vez, depois do fase2.sql.
-- ================================================================
USE `crm_clinica`;

CREATE TABLE IF NOT EXISTS `atividades` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empresa_id`      INT UNSIGNED NOT NULL,
  `oportunidade_id` INT UNSIGNED DEFAULT NULL,
  `tipo`            ENUM('ligacao','follow_up','whatsapp','consulta','procedimento','retorno','tarefa') NOT NULL DEFAULT 'follow_up',
  `titulo`          VARCHAR(150) NOT NULL,
  `data`            DATE NOT NULL,
  `hora`            TIME DEFAULT NULL COMMENT 'NULL = dia inteiro / sem horário',
  `duracao_min`     SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  `responsavel_id`  INT UNSIGNED DEFAULT NULL,
  `observacao`      TEXT DEFAULT NULL,
  `concluida`       TINYINT(1) NOT NULL DEFAULT 0,
  `resultado`       ENUM('feita','compareceu','faltou') DEFAULT NULL,
  `concluida_em`    DATETIME DEFAULT NULL,
  `concluida_por`   INT UNSIGNED DEFAULT NULL,
  `criado_por`      INT UNSIGNED DEFAULT NULL,
  `criado_em`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_empresa_data` (`empresa_id`, `concluida`, `data`),
  KEY `idx_op` (`oportunidade_id`),
  KEY `idx_resp` (`responsavel_id`, `concluida`, `data`),
  CONSTRAINT `fk_at_empresa`     FOREIGN KEY (`empresa_id`)      REFERENCES `empresas` (`id`)      ON DELETE CASCADE,
  CONSTRAINT `fk_at_op`          FOREIGN KEY (`oportunidade_id`) REFERENCES `oportunidades` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_at_responsavel` FOREIGN KEY (`responsavel_id`)  REFERENCES `usuarios` (`id`)      ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
