-- ================================================================
--  CRM Clínica — Fase 6: IDENTIDADE VISUAL POR CLÍNICA
-- ================================================================
--  Cada clínica ganha a própria tela de login (endereço /crm-clinica/<slug>)
--  e o próprio visual no painel: cores, tipografia, frase e logo.
--  Sem logo enviado, o sistema desenha um monograma com as iniciais.
--  Rodar uma vez, depois do fase5.sql.
-- ================================================================
USE `crm_clinica`;

ALTER TABLE `empresas`
  ADD COLUMN `slug`         VARCHAR(60)  DEFAULT NULL COMMENT 'Endereço do login: /crm-clinica/<slug>' AFTER `nome`,
  ADD COLUMN `cor_primaria` CHAR(7)      DEFAULT NULL COMMENT '#RRGGBB — fundo do login, menu e botões' AFTER `observacao`,
  ADD COLUMN `cor_destaque` CHAR(7)      DEFAULT NULL COMMENT '#RRGGBB — detalhes e realces' AFTER `cor_primaria`,
  ADD COLUMN `fonte`        VARCHAR(40)  DEFAULT NULL COMMENT 'Fonte do nome da clínica (Google Fonts)' AFTER `cor_destaque`,
  ADD COLUMN `frase`        VARCHAR(150) DEFAULT NULL COMMENT 'Frase sob o nome na tela de login' AFTER `fonte`,
  ADD UNIQUE KEY `uq_slug` (`slug`);
