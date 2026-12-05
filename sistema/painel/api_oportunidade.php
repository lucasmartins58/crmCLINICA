<?php
/*
================================================================
 API_OPORTUNIDADE.PHP — ações rápidas chamadas por JavaScript
 (arrastar o cartão no Kanban). Responde JSON.
================================================================
*/
require_once __DIR__ . '/_oportunidades.php';
header('Content-Type: application/json; charset=utf-8');

if (!esta_logado() || !empty($_SESSION['trocar_senha'])) { http_response_code(401); echo json_encode(['ok' => false, 'erro' => 'Sessão expirada. Recarregue a página.']); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf_token(), (string)($_POST['_csrf'] ?? ''))) {
    http_response_code(400); echo json_encode(['ok' => false, 'erro' => 'Requisição inválida. Recarregue a página.']); exit;
}

$pdo = conectar();
$acao = $_POST['acao'] ?? '';

if ($acao === 'mover') {
    $op = carregar_oportunidade($pdo, (int)($_POST['id'] ?? 0));
    $etapa = (string)($_POST['etapa'] ?? '');
    if (!$op || !isset(ETAPAS[$etapa])) { http_response_code(404); echo json_encode(['ok' => false, 'erro' => 'Oportunidade não encontrada.']); exit; }
    mover_etapa($pdo, $op, $etapa, trim((string)($_POST['motivo'] ?? '')));
    echo json_encode(['ok' => true]);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'erro' => 'Ação desconhecida.']);
