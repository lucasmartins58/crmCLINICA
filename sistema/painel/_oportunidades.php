<?php
/*
================================================================
 _OPORTUNIDADES.PHP — regras do funil (usado pelo Kanban, lista,
 ficha do lead e pela API de mover cartão)
================================================================
*/
require_once __DIR__ . '/_app.php';

/** Etapas do funil, na ordem. chave => [rótulo, cor hex, ordem]. */
const ETAPAS = [
    'entrada'          => ['Entrada',             '#64748B', 0],
    'agendou'          => ['Agendou',             '#3B82F6', 1],
    'compareceu'       => ['Compareceu',          '#8B5CF6', 2],
    'orcamento_tirado' => ['Orçamento tirado',    '#F59E0B', 3],
    'orcamento_aberto' => ['Orçamento em aberto', '#F97316', 4],
    'fechado'          => ['Fechado',             '#10B981', 5],
    'perdido'          => ['Perdido',             '#94A3B8', 9],
];
const TIPOS_LEAD = ['novo' => 'Novo', 'base' => 'Base'];
const ABORDAGENS = ['passiva' => 'Passiva', 'ativa' => 'Ativa'];
const TIPOS_EVENTO = [
    'nota'     => ['Anotação', 'fa-solid fa-note-sticky',   'text-amber-500'],
    'ligacao'  => ['Ligação',  'fa-solid fa-phone',         'text-blue-500'],
    'email'    => ['E-mail',   'fa-solid fa-envelope',      'text-violet-500'],
    'whatsapp' => ['WhatsApp', 'fa-brands fa-whatsapp',     'text-emerald-500'],
    'sistema'  => ['Sistema',  'fa-solid fa-clock-rotate-left', 'text-slate-400'],
];
/** Sugestões para "status comercial" (campo livre). */
const STATUS_COMERCIAIS = ['Aguardando retorno', 'Em negociação', 'Sem resposta', 'Retornar depois', 'Pensando no valor', 'Reagendar'];
const CANAIS_PADRAO = ['WhatsApp', 'Instagram', 'Indicação', 'Tráfego pago', 'Ligação', 'Presencial', 'Google', 'Outro'];

/** Canais da empresa atual: [id => nome]. $todos inclui os desativados. */
function canais_empresa($pdo, $todos = false) {
    $st = $pdo->prepare('SELECT id, nome FROM canais WHERE empresa_id = ?' . ($todos ? '' : ' AND ativo = 1') . ' ORDER BY nome');
    $st->execute([empresa_id()]);
    return $st->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Equipe ativa da empresa atual: [id => nome]. */
function equipe_empresa($pdo) {
    $st = $pdo->prepare('SELECT id, nome FROM usuarios WHERE empresa_id = ? AND ativo = 1 ORDER BY nome');
    $st->execute([empresa_id()]);
    return $st->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Carrega a oportunidade SÓ se for da empresa atual. */
function carregar_oportunidade($pdo, $id) {
    $st = $pdo->prepare('SELECT o.*, c.nome AS canal, u.nome AS responsavel
                           FROM oportunidades o
                           LEFT JOIN canais c   ON c.id = o.canal_id
                           LEFT JOIN usuarios u ON u.id = o.responsavel_id
                          WHERE o.id = ? AND o.empresa_id = ?');
    $st->execute([(int)$id, empresa_id()]);
    return $st->fetch();
}

/** Confere se um id pertence à empresa atual na tabela dada; devolve o id ou null. */
function id_da_empresa($pdo, $tabela, $id) {
    if (!$id) return null;
    $permitidas = ['canais', 'usuarios', 'produtos'];
    if (!in_array($tabela, $permitidas, true)) return null;
    $st = $pdo->prepare("SELECT id FROM $tabela WHERE id = ? AND empresa_id = ?");
    $st->execute([(int)$id, empresa_id()]);
    return $st->fetchColumn() ? (int)$id : null;
}

/** Registra um item no histórico. */
function registrar_evento($pdo, $op_id, $tipo, $texto) {
    $pdo->prepare('INSERT INTO oportunidade_eventos (oportunidade_id, usuario_id, tipo, texto) VALUES (?,?,?,?)')
        ->execute([$op_id, $_SESSION['uid'] ?? null, $tipo, $texto]);
}

/** Recalcula valor_total = soma dos produtos vendidos. */
function recalcular_total($pdo, $op_id) {
    $pdo->prepare('UPDATE oportunidades SET valor_total =
                     (SELECT COALESCE(SUM(quantidade * preco_unit), 0) FROM oportunidade_produtos WHERE oportunidade_id = ?)
                   WHERE id = ?')->execute([$op_id, $op_id]);
}

/**
 * Move a oportunidade de etapa, mantendo as datas de "chegou à etapa":
 *  - avançar preenche a data da nova etapa e das anteriores que faltarem
 *    (pular de Entrada direto para Compareceu conta como agendou também);
 *  - voltar limpa as datas das etapas que ficaram À FRENTE;
 *  - Perdido guarda data e motivo; sair de Perdido limpa os dois.
 * $op precisa ser a linha carregada por carregar_oportunidade().
 */
function mover_etapa($pdo, $op, $nova, $motivo = null) {
    if (!isset(ETAPAS[$nova]) || $op['etapa'] === $nova) return false;
    $set = ['etapa' => $nova];
    $agora = date('Y-m-d H:i:s');

    if ($nova === 'perdido') {
        $set['perdido_em']   = $agora;
        $set['motivo_perda'] = $motivo !== null && $motivo !== '' ? mb_substr($motivo, 0, 255) : null;
    } else {
        $set['perdido_em'] = null;
        $set['motivo_perda'] = null;
        $ordem = ETAPAS[$nova][2];
        $datas = ['agendou_em' => 1, 'compareceu_em' => 2, 'orcamento_em' => 3, 'fechado_em' => 5];
        foreach ($datas as $campo => $o) {
            if ($o <= $ordem) { if (empty($op[$campo])) $set[$campo] = $agora; }
            else              { $set[$campo] = null; }
        }
    }
    $sql = implode(', ', array_map(function ($c) { return "$c = ?"; }, array_keys($set)));
    $pdo->prepare("UPDATE oportunidades SET $sql WHERE id = ? AND empresa_id = ?")
        ->execute(array_merge(array_values($set), [$op['id'], empresa_id()]));

    $txt = 'Etapa: ' . ETAPAS[$op['etapa']][0] . ' → ' . ETAPAS[$nova][0];
    if ($nova === 'perdido' && !empty($set['motivo_perda'])) $txt .= ' (motivo: ' . $set['motivo_perda'] . ')';
    registrar_evento($pdo, $op['id'], 'sistema', $txt);
    return true;
}

/** Link de WhatsApp para o telefone (assume Brasil quando vier sem DDI). */
function link_whatsapp($tel) {
    $n = preg_replace('/\D/', '', (string)$tel);
    if ($n === '') return null;
    if (strlen($n) <= 11) $n = '55' . $n;
    return 'https://wa.me/' . $n;
}

/** Iniciais para o "avatar" do responsável. */
function iniciais($nome) {
    $p = preg_split('/\s+/', trim((string)$nome));
    $i = mb_substr($p[0] ?? '', 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : '');
    return mb_strtoupper($i);
}

/** Etiqueta colorida padrão. */
function etiqueta($txt, $cls) { return '<span class="inline-block text-[0.68rem] font-semibold px-2 py-0.5 rounded-full ' . $cls . '">' . e($txt) . '</span>'; }
function etiqueta_tipo($t)      { return etiqueta(TIPOS_LEAD[$t] ?? $t, $t === 'novo' ? 'bg-sky-100 text-sky-700' : 'bg-indigo-100 text-indigo-700'); }
function etiqueta_abordagem($a) { return etiqueta(ABORDAGENS[$a] ?? $a, $a === 'ativa' ? 'bg-rose-100 text-rose-700' : 'bg-teal-100 text-teal-700'); }
function etiqueta_etapa($e)     { return '<span class="inline-block text-[0.68rem] font-semibold px-2 py-0.5 rounded-full text-white" style="background:' . ETAPAS[$e][1] . '">' . e(ETAPAS[$e][0]) . '</span>'; }
