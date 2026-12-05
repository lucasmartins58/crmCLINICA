-- ================================================================
--  CRM Clínica — Dados iniciais (rodar UMA vez, depois do schema.sql)
-- ================================================================
--  Cria a empresa da AGÊNCIA (id 1) e o primeiro administrador.
--
--  Acesso inicial (instalação local):
--     e-mail: admin@exemplo.com
--     senha : Mudar@123
--  O sistema obriga a trocar a senha no primeiro acesso.
-- ================================================================
USE `crm_clinica`;

INSERT INTO `empresas` (`id`, `tipo`, `nome`, `status`)
VALUES (1, 'agencia', 'AGÊNCIA', 'ativa')
ON DUPLICATE KEY UPDATE `nome` = `nome`;

INSERT INTO `usuarios` (`empresa_id`, `nome`, `email`, `senha`, `papel`, `deve_trocar_senha`)
VALUES (1, 'Administrador', 'admin@exemplo.com',
        '$2y$10$aU/oeFfe0g0ZhNyCCczm..A2O7ceVM2C54WGrsRcexcXzGDaOpcEm', 'admin', 1)
ON DUPLICATE KEY UPDATE `email` = `email`;

INSERT IGNORE INTO `categorias_produto` (`empresa_id`, `nome`) VALUES
  (1, 'Planos'), (1, 'Serviços avulsos');
