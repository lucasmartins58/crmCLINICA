<?php
/*
================================================================
 API_ATIVIDADES.PHP — JSON para o calendário e a busca de leads
   GET  ?acao=eventos&start=...&end=...&resp=...  -> eventos do calendário
   GET  ?acao=leads&q=...                          -> busca de leads (modal)
   POST acao=reagendar id, data, hora              -> arrastar no calendário
================================================================
*/
require_once __DIR__ . '/_atividades.php';
header('Content-Type: application/json; charset=utf-8');

function responder($dados, $codigo = 200) { http_response_code($codigo); echo json_encode($dados); exit; }

if (!esta_logado() || !empty($_SESSION['trocar_senha'])) responder(['ok' => false, 'erro' => 'Sessão expirada. Recarregue a página.'], 401);
$pdo  = conectar();
$emp  = empresa_id();
$acao = $_REQUEST['acao'] ?? '';

// ---------------------------------------------------------------
if ($acao === 'eventos') {
    $ini = substr((string)($_GET['start'] ?? ''), 0, 10);
    $fim = substr((string)($_GET['end'] ?? ''), 0, 10);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim)) responder([]);

    $sql = 'SELECT a.*, o.nome AS lead_nome, o.telefone AS lead_telefone, u.nome AS responsavel
              FROM atividades a
              LEFT JOIN oportunidades o ON o.id = a.oportunidade_id
              LEFT JOIN usuarios u      ON u.id = a.responsavel_id
             WHERE a.empresa_id = ? AND a.data >= ? AND a.data < ?';
    $par = [$emp, $ini, $fim];
    $resp = (int)($_GET['resp'] ?? 0);
    if ($resp === -1)  { $sql .= ' AND (a.responsavel_id = ? OR a.responsavel_id IS NULL)'; $par[] = $_SESSION['uid']; }
    elseif ($resp > 0) { $sql .= ' AND a.responsavel_id = ?'; $par[] = $resp; }
    $tipo = (string)($_GET['tipo'] ?? '');
    if (isset(TIPOS_ATIVIDADE[$tipo])) { $sql .= ' AND a.tipo = ?'; $par[] = $tipo; }
    $st = $pdo->prepare($sql);
    $st->execute($par);

    $eventos = [];
    foreach ($st->fetchAll() as $a) {
        $t = TIPOS_ATIVIDADE[$a['tipo']];
        $ev = [
            'id'    => $a['id'],
            'title' => ($a['lead_nome'] ? $a['lead_nome'] . ' · ' : '') . $a['titulo'],
            'color' => $t[2],
            'classNames' => $a['concluida'] ? ['at-feita'] : [],
            'extendedProps' => $a + ['tipo_rotulo' => $t[0], 'situacao' => situacao_atividade($a), 'wa' => link_whatsapp($a['lead_telefone'])],
        ];
        if ($a['hora']) {
            $ev['start'] = $a['data'] . 'T' . $a['hora'];
            $ev['end']   = date('Y-m-d\TH:i:s', strtotime($a['data'] . ' ' . $a['hora']) + $a['duracao_min'] * 60);
        } else {
            $ev['start']  = $a['data'];
            $ev['allDay'] = true;
        }
        $eventos[] = $ev;
    }
    responder($eventos);
}

// ---------------------------------------------------------------
if ($acao === 'leads') {
    $q = trim((string)($_GET['q'] ?? ''));
    if (mb_strlen($q) < 2) responder([]);
    $dig = preg_replace('/\D/', '', $q);
    $st = $pdo->prepare("SELECT id, nome, telefone, etapa FROM oportunidades
                          WHERE empresa_id = ? AND (nome LIKE ? OR (? <> '' AND REGEXP_REPLACE(telefone, '[^0-9]', '') LIKE ?))
                          ORDER BY etapa IN ('fechado','perdido'), atualizado_em DESC LIMIT 15");
    $st->execute([$emp, "%$q%", $dig, "%$dig%"]);
    $lista = array_map(function ($l) { $l['etapa'] = ETAPAS[$l['etapa']][0]; return $l; }, $st->fetchAll());
    responder($lista);
}

// ---------------------------------------------------------------
if ($acao === 'reagendar') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf_token(), (string)($_POST['_csrf'] ?? ''))) responder(['ok' => false, 'erro' => 'Requisição inválida. Recarregue a página.'], 400);
    $a = carregar_atividade($pdo, (int)($_POST['id'] ?? 0));
    if (!$a) responder(['ok' => false, 'erro' => 'Atividade não encontrada.'], 404);
    $dados = [
        'oportunidade_id' => $a['oportunidade_id'], 'tipo' => $a['tipo'], 'titulo' => $a['titulo'],
        'data' => (string)($_POST['data'] ?? ''), 'hora' => (string)($_POST['hora'] ?? ''),
        'duracao_min' => (int)($_POST['duracao_min'] ?? $a['duracao_min']),
        'responsavel_id' => $a['responsavel_id'], 'observacao' => $a['observacao'],
    ];
    list($ok, $msg) = salvar_atividade($pdo, $dados, $a['id']);
    responder(['ok' => $ok, 'erro' => $ok ? null : $msg], $ok ? 200 : 400);
}

responder(['ok' => false, 'erro' => 'Ação desconhecida.'], 400);
