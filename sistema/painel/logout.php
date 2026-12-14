<?php
/*
 LOGOUT — encerra a sessão e volta para a tela de login de onde a pessoa é:
 equipe de clínica -> login personalizado da clínica; agência -> login da agência.
*/
require_once __DIR__ . '/../config.php';

$destino = 'login.php';
$slug = $_SESSION['login_slug'] ?? null;
if (!$slug && ($_SESSION['empresa_tipo'] ?? '') === 'clinica' && !empty($_SESSION['empresa_id'])) {
    $st = conectar()->prepare("SELECT slug FROM empresas WHERE id = ? AND tipo = 'clinica'");
    $st->execute([(int)$_SESSION['empresa_id']]);
    $slug = $st->fetchColumn() ?: null;
}
if ($slug && preg_match('/^[a-z0-9-]{2,60}$/', $slug)) $destino = 'login.php?c=' . rawurlencode($slug);

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
header('Location: ' . $destino);
exit;
