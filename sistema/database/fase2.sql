-- ================================================================
--  CRM Clínica — Fase 2: OPORTUNIDADES
-- ================================================================
--  Rodar uma vez em bancos criados na fase 1 (instalação nova:
--  o schema.sql já inclui tudo isto).
-- ================================================================
USE `crm_clinica`;

-- ----------------------------------------------------------------
-- CANAIS DE AQUISIÇÃO (lista configurável por empresa)
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `canais` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empresa_id` INT UNSIGNED NOT NULL,
  `nome`       VARCHAR(60) NOT NULL,
  `ativo`      TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_empresa_nome` (`empresa_id`, `nome`),
  CONSTRAINT `fk_canal_empresa` FOREIGN KEY (`empresa_id`) REFERENCES `empresas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------
-- OPORTUNIDADES (o lead / negócio)
--   etapa: entrada -> agendou -> compareceu -> orcamento_tirado
--          -> orcamento_aberto -> fechado   (+ perdido)
--   *_em: quando o lead CHEGOU a cada etapa (alimenta as taxas do
--         dashboard: agendamento, comparecimento, fechamento)
--   valor_total: soma dos produtos vendidos (recalculada pelo sistema)
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `oportunidades` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empresa_id`       INT UNSIGNED NOT NULL,
  `nome`             VARCHAR(150) NOT NULL,
  `telefone`         VARCHAR(30)  NOT NULL,
  `email`            VARCHAR(150) DEFAULT NULL,
  `organizacao`      VARCHAR(150) DEFAULT NULL,
  `tipo_lead`        ENUM('novo','base') NOT NULL DEFAULT 'novo',
  `abordagem`        ENUM('passiva','ativa') NOT NULL DEFAULT 'passiva',
  `canal_id`         INT UNSIGNED DEFAULT NULL,
  `responsavel_id`   INT UNSIGNED DEFAULT NULL,
  `etapa`            ENUM('entrada','agendou','compareceu','orcamento_tirado','orcamento_aberto','fechado','perdido') NOT NULL DEFAULT 'entrada',
  `status_comercial` VARCHAR(60)  DEFAULT NULL,
  `interesse`        VARCHAR(150) DEFAULT NULL COMMENT 'Tratamento de interesse antes de fechar',
  `observacao`       TEXT DEFAULT NULL,
  `valor_total`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `motivo_perda`     VARCHAR(255) DEFAULT NULL,
  `entrada_em`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `agendou_em`       DATETIME DEFAULT NULL,
  `compareceu_em`    DATETIME DEFAULT NULL,
  `orcamento_em`     DATETIME DEFAULT NULL,
  `fechado_em`       DATETIME DEFAULT NULL,
  `perdido_em`       DATETIME DEFAULT NULL,
  `criado_por`       INT UNSIGNED DEFAULT NULL,
  `criado_em`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_empresa_etapa` (`empresa_id`, `etapa`),
  KEY `idx_empresa_entrada` (`empresa_id`, `entrada_em`),
  KEY `idx_empresa_telefone` (`empresa_id`, `telefone`),
  CONSTRAINT `fk_op_empresa`     FOREIGN KEY (`empresa_id`)     REFERENCES `empresas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_op_canal`       FOREIGN KEY (`canal_id`)       REFERENCES `canais` (`id`)   ON DELETE SET NULL,
  CONSTRAINT `fk_op_responsavel` FOREIGN KEY (`responsavel_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------
-- PRODUTOS VENDIDOS em cada oportunidade
-- (descricao guarda o nome do produto no momento da venda)
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `oportunidade_produtos` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `oportunidade_id` INT UNSIGNED NOT NULL,
  `produto_id`      INT UNSIGNED DEFAULT NULL,
  `descricao`       VARCHAR(150) NOT NULL,
  `quantidade`      DECIMAL(10,2) NOT NULL DEFAULT 1.00,
  `preco_unit`      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `criado_em`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_op` (`oportunidade_id`),
  KEY `idx_produto` (`produto_id`),
  CONSTRAINT `fk_opp_op`      FOREIGN KEY (`oportunidade_id`) REFERENCES `oportunidades` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_opp_produto` FOREIGN KEY (`produto_id`)      REFERENCES `produtos` (`id`)      ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------
-- HISTÓRICO da oportunidade: anotações, ligações, e-mails,
-- WhatsApp e alterações automáticas do sistema
-- ----------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `oportunidade_eventos` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `oportunidade_id` INT UNSIGNED NOT NULL,
  `usuario_id`      INT UNSIGNED DEFAULT NULL,
  `tipo`            ENUM('nota','ligacao','email','whatsapp','sistema') NOT NULL DEFAULT 'nota',
  `texto`           TEXT NOT NULL,
  `criado_em`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_op_data` (`oportunidade_id`, `criado_em`),
  CONSTRAINT `fk_ev_op`      FOREIGN KEY (`oportunidade_id`) REFERENCES `oportunidades` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ev_usuario` FOREIGN KEY (`usuario_id`)      REFERENCES `usuarios` (`id`)      ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Canais padrão para as empresas que ainda não têm nenhum
INSERT IGNORE INTO `canais` (`empresa_id`, `nome`)
SELECT e.id, c.nome
  FROM empresas e
  JOIN (SELECT 'WhatsApp' AS nome UNION ALL SELECT 'Instagram' UNION ALL SELECT 'Indicação'
        UNION ALL SELECT 'Tráfego pago' UNION ALL SELECT 'Ligação' UNION ALL SELECT 'Presencial'
        UNION ALL SELECT 'Google' UNION ALL SELECT 'Outro') c
 WHERE NOT EXISTS (SELECT 1 FROM canais x WHERE x.empresa_id = e.id);
