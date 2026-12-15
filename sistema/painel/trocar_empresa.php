<?php
/*
================================================================
 TROCAR DE EMPRESA — o admin da agência "entra" numa clínica para
 ver o CRM dela como ela vê, e depois volta para a agência.
================================================================
*/
require_once __DIR__ . '/../config.php';
exigir_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !eh_agencia() || ($_SESSION['papel'] ?? '') !== 'admin') {
    redirecionar('index.php');
}

if (($_POST['acao'] ?? '') === 'entrar') {
    $st = conectar()->prepare("SELECT id, nome FROM empresas WHERE id = ? AND tipo = 'clinica'");
    $st->execute([(int)($_POST['empresa_id'] ?? 0)]);
    if ($c = $st->fetch()) {
        $_SESSION['ctx_empresa_id']   = (int)$c['id'];
        $_SESSION['ctx_empresa_nome'] = $c['nome'];
        $destinos = ['index.php', 'dashboard.php', 'oportunidades.php', 'atividades.php'];
        $para = in_array($_POST['destino'] ?? '', $destinos, true) ? $_POST['destino'] : 'index.php';
        redirecionar('entrando.php?modo=clinica&para=' . rawurlencode($para));   // tela de carregamento
    }
    flash('Clínica não encontrada.', false);
    redirecionar('clinicas.php');
}

unset($_SESSION['ctx_empresa_id'], $_SESSION['ctx_empresa_nome']);
redirecionar('entrando.php?modo=agencia&para=clinicas.php');
