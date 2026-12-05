<?php
/*
================================================================
 _ATIVIDADES.PHP — regras das atividades (follow-up da secretária)
================================================================
 Usado pela tela Atividades (lista + calendário), pela ficha do
 lead e pela API do calendário.

 Ligação com o funil (automação):
   - agendar uma CONSULTA para um lead em "Entrada" pode movê-lo
     para "Agendou" (caixinha marcada por padrão);
   - concluir uma consulta como "Compareceu" move o lead para
     "Compareceu"; "Faltou" registra a falta no histórico.
================================================================
*/
require_once __DIR__ . '/_oportunidades.php';

/** tipo => [rótulo, ícone, cor hex, duração padrão em min] */
const TIPOS_ATIVIDADE = [
    'ligacao'      => ['Ligação',      'fa-solid fa-phone',          '#3B82F6', 15],
    'follow_up'    => ['Follow-up',    'fa-solid fa-reply',          '#8B5CF6', 15],
    'whatsapp'     => ['WhatsApp',     'fa-brands fa-whatsapp',      '#10B981', 15],
    'consulta'     => ['Consulta',     'fa-solid fa-user-doctor',    '#F59E0B', 60],
    'procedimento' => ['Procedimento', 'fa-solid fa-syringe',        '#EC4899', 60],
    'retorno'      => ['Retorno',      'fa-solid fa-rotate-left',    '#06B6D4', 30],
    'tarefa'       => ['Tarefa',       'fa-solid fa-list-check',     '#64748B', 30],
];

/** Carrega a atividade SÓ se for da empresa atual (com dados do lead). */
function carregar_atividade($pdo, $id) {
    $st = $pdo->prepare('SELECT a.*, o.nome AS lead_nome, o.telefone AS lead_telefone, o.etapa AS lead_etapa, u.nome AS responsavel
                           FROM atividades a
                           LEFT JOIN oportunidades o ON o.id = a.oportunidade_id
                           LEFT JOIN usuarios u      ON u.id = a.responsavel_id
                          WHERE a.id = ? AND a.empresa_id = ?');
    $st->execute([(int)$id, empresa_id()]);
    return $st->fetch();
}

/** "03/12 14:30" ou "03/12" (sem hora). */
function quando_atividade($a) {
    return date('d/m', strtotime($a['data'])) . ($a['hora'] ? ' ' . substr($a['hora'], 0, 5) : '');
}

/** Situação da atividade pendente: 'atrasada' | 'hoje' | 'futura' | 'feita'. */
function situacao_atividade($a) {
    if ($a['concluida']) return 'feita';
    $hoje = date('Y-m-d');
    if ($a['data'] < $hoje) return 'atrasada';
    if ($a['data'] > $hoje) return 'futura';
    if ($a['hora'] && $a['hora'] < date('H:i:s', time() - 3600)) return 'atrasada';   // hoje, passou da hora (folga de 1h)
    return 'hoje';
}

/**
 * Valida e grava (cria ou edita) uma atividade a partir do POST.
 * Devolve [ok(bool), mensagem, id].
 */
function salvar_atividade($pdo, $post, $id = 0) {
    $tipo   = isset(TIPOS_ATIVIDADE[$post['tipo'] ?? '']) ? $post['tipo'] : 'follow_up';
    $titulo = trim($post['titulo'] ?? '');
    $data   = trim($post['data'] ?? '');
    $hora   = trim($post['hora'] ?? '');
    $dur    = max(5, min(600, (int)($post['duracao_min'] ?? TIPOS_ATIVIDADE[$tipo][3])));
    $resp   = id_da_empresa($pdo, 'usuarios', (int)($post['responsavel_id'] ?? 0));
    $obs    = trim($post['observacao'] ?? '') ?: null;

    $op = null;
    if (!empty($post['oportunidade_id'])) {
        $op = carregar_oportunidade($pdo, (int)$post['oportunidade_id']);
        if (!$op) return [false, 'Lead não encontrado.', 0];
    }
    if ($titulo === '') $titulo = TIPOS_ATIVIDADE[$tipo][0] . ($op ? ' — ' . $op['nome'] : '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) || !strtotime($data)) return [false, 'Informe uma data válida.', 0];
    if ($hora !== '' && !preg_match('/^\d{2}:\d{2}$/', $hora)) return [false, 'Hora inválida.', 0];
    $hora = $hora !== '' ? $hora . ':00' : null;

    $campos = [
        'oportunidade_id' => $op ? (int)$op['id'] : null,
        'tipo' => $tipo, 'titulo' => mb_substr($titulo, 0, 150), 'data' => $data, 'hora' => $hora,
        'duracao_min' => $dur, 'responsavel_id' => $resp, 'observacao' => $obs,
    ];

    if ($id) {
        $antes = carregar_atividade($pdo, $id);
        if (!$antes) return [false, 'Atividade não encontrada.', 0];
        $sets = implode(', ', array_map(function ($c) { return "$c = ?"; }, array_keys($campos)));
        $pdo->prepare("UPDATE atividades SET $sets WHERE id = ? AND empresa_id = ?")
            ->execute(array_merge(array_values($campos), [$id, empresa_id()]));
        if ($op && ($antes['data'] !== $data || $antes['hora'] !== $hora)) {
            registrar_evento($pdo, $op['id'], 'sistema', TIPOS_ATIVIDADE[$tipo][0] . ' reagendada: ' . quando_atividade($antes) . ' → ' . quando_atividade(['data' => $data, 'hora' => $hora]));
        }
        return [true, 'Atividade atualizada.', $id];
    }

    $pdo->prepare('INSERT INTO atividades (empresa_id, ' . implode(', ', array_keys($campos)) . ', criado_por) VALUES (?, ' . rtrim(str_repeat('?, ', count($campos)), ', ') . ', ?)')
        ->execute(array_merge([empresa_id()], array_values($campos), [$_SESSION['uid']]));
    $novoId = (int)$pdo->lastInsertId();

    $msg = 'Atividade agendada.';
    if ($op) {
        registrar_evento($pdo, $op['id'], 'sistema', TIPOS_ATIVIDADE[$tipo][0] . ' agendada para ' . quando_atividade($campos) . ': ' . $campos['titulo']);
        // Automação: consulta marcada para quem ainda está em "Entrada" -> "Agendou"
        if ($tipo === 'consulta' && $op['etapa'] === 'entrada' && !empty($post['mover_agendou'])) {
            mover_etapa($pdo, $op, 'agendou');
            $msg = 'Consulta agendada e o lead foi movido para "Agendou".';
        }
    }
    return [true, $msg, $novoId];
}

/**
 * Conclui a atividade. $resultado: 'feita' | 'compareceu' | 'faltou'.
 * Compareceu numa consulta move o lead para "Compareceu" (se ainda não passou dessa etapa).
 */
function concluir_atividade($pdo, $a, $resultado = 'feita') {
    if (!in_array($resultado, ['feita', 'compareceu', 'faltou'], true)) $resultado = 'feita';
    $pdo->prepare('UPDATE atividades SET concluida = 1, resultado = ?, concluida_em = NOW(), concluida_por = ? WHERE id = ? AND empresa_id = ?')
        ->execute([$resultado, $_SESSION['uid'], $a['id'], empresa_id()]);

    $msg = 'Atividade concluída.';
    if ($a['oportunidade_id']) {
        $rot = TIPOS_ATIVIDADE[$a['tipo']][0];
        $txt = ['feita' => "$rot concluída", 'compareceu' => "Compareceu à $rot", 'faltou' => "NÃO compareceu à $rot"][$resultado];
        registrar_evento($pdo, $a['oportunidade_id'], 'sistema', $txt . ' (' . quando_atividade($a) . '): ' . $a['titulo']);
        if ($resultado === 'compareceu') {
            $op = carregar_oportunidade($pdo, $a['oportunidade_id']);
            if ($op && $op['etapa'] !== 'perdido' && ETAPAS[$op['etapa']][2] < ETAPAS['compareceu'][2]) {
                mover_etapa($pdo, $op, 'compareceu');
                $msg = 'Comparecimento registrado e o lead foi movido para "Compareceu".';
            } else {
                $msg = 'Comparecimento registrado.';
            }
        } elseif ($resultado === 'faltou') {
            $msg = 'Falta registrada no histórico do lead. Que tal agendar uma nova data?';
        }
    }
    return $msg;
}

/** Reabre uma atividade concluída. */
function reabrir_atividade($pdo, $a) {
    $pdo->prepare('UPDATE atividades SET concluida = 0, resultado = NULL, concluida_em = NULL, concluida_por = NULL WHERE id = ? AND empresa_id = ?')
        ->execute([$a['id'], empresa_id()]);
}

/** Só aceita voltar para telas internas conhecidas (evita redirecionamento aberto). */
function destino_seguro($url, $padrao = 'atividades.php') {
    $url = (string)$url;
    return preg_match('/^(atividades|oportunidade|oportunidades|index)\.php(\?[A-Za-z0-9_=&%.-]*)?(#[A-Za-z0-9_-]+)?$/', $url) ? $url : $padrao;
}

/** Etiqueta do tipo. */
function etiqueta_atividade($tipo) {
    $t = TIPOS_ATIVIDADE[$tipo];
    return '<span class="inline-flex items-center gap-1 text-[0.68rem] font-semibold px-2 py-0.5 rounded-full text-white" style="background:' . $t[2] . '"><i class="' . $t[1] . '"></i> ' . e($t[0]) . '</span>';
}

/**
 * Modal único de criar/editar atividade (usado na tela Atividades e na ficha do lead).
 * $op: oportunidade fixa (na ficha) ou null (escolhe o lead pela busca).
 * Abrir com: abrirAtividade(null | objetoAtividade, {data:'2026-12-01', hora:'14:00'})
 */
function modal_atividade($pdo, $volta, $op = null) {
    $equipe = equipe_empresa($pdo);
    ?>
<div id="modal-atividade" class="modal hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4 overflow-y-auto">
    <form method="POST" action="atividades.php" class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6 my-8 space-y-3" autocomplete="off">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="salvar"><input type="hidden" name="id" value="0">
        <input type="hidden" name="volta" value="<?= e($volta) ?>">
        <div class="flex items-center justify-between">
            <h2 class="font-display text-lg font-extrabold text-marca-navy" id="tit-atividade">Nova atividade</h2>
            <button type="button" data-fechar class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>

        <div>
            <span class="block text-sm font-semibold mb-1">Tipo</span>
            <div class="grid grid-cols-4 gap-1.5">
                <?php foreach (TIPOS_ATIVIDADE as $k => $t): ?>
                    <label class="flex flex-col items-center gap-1 text-[0.7rem] font-semibold border border-slate-200 rounded-lg py-2 cursor-pointer has-[:checked]:border-marca-gold has-[:checked]:bg-marca-gold/10">
                        <input type="radio" name="tipo" value="<?= $k ?>" class="sr-only" data-dur="<?= $t[3] ?>" onchange="tipoAtividade(this)">
                        <i class="<?= $t[1] ?> text-base" style="color:<?= $t[2] ?>"></i> <?= e($t[0]) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="relative">
            <label class="block text-sm font-semibold mb-1" for="at-lead">Lead</label>
            <?php if ($op): ?>
                <input type="hidden" name="oportunidade_id" value="<?= (int)$op['id'] ?>">
                <p class="text-sm px-3 py-2 rounded-lg bg-marca-light"><strong><?= e($op['nome']) ?></strong> · <?= e($op['telefone']) ?></p>
            <?php else: ?>
                <input type="hidden" name="oportunidade_id" id="at-lead-id" value="">
                <input id="at-lead" placeholder="Buscar por nome ou telefone..." class="<?= cls_input() ?>" oninput="buscarLead(this.value)">
                <ul id="at-lead-res" class="hidden absolute z-10 left-0 right-0 mt-1 bg-white border border-slate-200 rounded-lg shadow-lg max-h-56 overflow-y-auto text-sm"></ul>
                <p class="text-xs text-slate-400 mt-1">Opcional — sem lead vira uma tarefa interna.</p>
            <?php endif; ?>
        </div>

        <div><label class="block text-sm font-semibold mb-1" for="at-titulo">Título</label>
            <input id="at-titulo" name="titulo" placeholder="Ex.: Confirmar consulta, enviar orçamento..." class="<?= cls_input() ?>"></div>

        <div class="grid grid-cols-3 gap-2">
            <div><label class="block text-sm font-semibold mb-1" for="at-data">Data *</label><input id="at-data" type="date" name="data" required class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1" for="at-hora">Hora</label><input id="at-hora" type="time" name="hora" class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1" for="at-dur">Duração</label>
                <select id="at-dur" name="duracao_min" class="<?= cls_input() ?>">
                    <?php foreach ([15 => '15 min', 30 => '30 min', 45 => '45 min', 60 => '1 h', 90 => '1h30', 120 => '2 h', 180 => '3 h'] as $m => $r): ?><option value="<?= $m ?>"><?= $r ?></option><?php endforeach; ?>
                </select></div>
        </div>

        <div><label class="block text-sm font-semibold mb-1" for="at-resp">Responsável</label>
            <select id="at-resp" name="responsavel_id" class="<?= cls_input() ?>"><option value="0">— Qualquer pessoa da equipe —</option>
                <?php foreach ($equipe as $uid => $n): ?><option value="<?= $uid ?>"><?= e($n) ?></option><?php endforeach; ?></select></div>

        <div><label class="block text-sm font-semibold mb-1" for="at-obs">Observação</label><textarea id="at-obs" name="observacao" rows="2" class="<?= cls_input() ?>"></textarea></div>

        <label id="at-mover" class="hidden items-center gap-2 text-sm bg-amber-50 text-amber-900 rounded-lg px-3 py-2">
            <input type="checkbox" name="mover_agendou" value="1" checked class="w-4 h-4 flex-shrink-0"> <span>Mover o lead para a etapa <strong>Agendou</strong> (se ainda estiver em Entrada)</span>
        </label>

        <div class="flex justify-end gap-2 pt-2">
            <button type="button" data-fechar class="px-4 py-2 text-sm rounded-lg hover:bg-slate-100">Cancelar</button>
            <button class="<?= cls_btn() ?>"><i class="fa-solid fa-check"></i> Salvar</button>
        </div>
    </form>
</div>
<script>
var AT_UID = <?= (int)$_SESSION['uid'] ?>, AT_LEAD_FIXO = <?= $op ? 'true' : 'false' ?>, AT_HOJE = '<?= date('Y-m-d') ?>';
function atForm(){ return document.querySelector('#modal-atividade form'); }
function tipoAtividade(r, manterDuracao){
    var f = atForm();
    if (!manterDuracao) f.duracao_min.value = r.dataset.dur;
    var novo = f.id.value == 0;
    document.getElementById('at-mover').style.display = (novo && r.value === 'consulta') ? 'flex' : 'none';
}
/* a: atividade existente (objeto) ou null; pre: {data, hora} para nova */
function abrirAtividade(a, pre){
    var f = atForm(); pre = pre || {};
    f.id.value = a ? a.id : 0;
    var tipo = a ? a.tipo : (pre.tipo || 'follow_up');
    f.querySelector('input[name=tipo][value="'+tipo+'"]').checked = true;
    f.titulo.value = a ? a.titulo : '';
    f.data.value = a ? a.data : (pre.data || AT_HOJE);
    f.hora.value = a && a.hora ? a.hora.slice(0,5) : (pre.hora || '');
    f.responsavel_id.value = a ? (a.responsavel_id || 0) : AT_UID;
    f.observacao.value = a && a.observacao ? a.observacao : '';
    if (!AT_LEAD_FIXO) {
        document.getElementById('at-lead-id').value = a && a.oportunidade_id ? a.oportunidade_id : '';
        document.getElementById('at-lead').value = a && a.lead_nome ? a.lead_nome + ' · ' + (a.lead_telefone || '') : '';
    }
    f.duracao_min.value = a ? a.duracao_min : f.querySelector('input[name=tipo]:checked').dataset.dur;
    tipoAtividade(f.querySelector('input[name=tipo]:checked'), true);
    document.getElementById('tit-atividade').textContent = a ? 'Editar atividade' : 'Nova atividade';
    document.getElementById('modal-atividade').classList.remove('hidden');
}
var buscaTimer;
function buscarLead(q){
    document.getElementById('at-lead-id').value = '';
    clearTimeout(buscaTimer);
    var ul = document.getElementById('at-lead-res');
    if (q.trim().length < 2) { ul.classList.add('hidden'); return; }
    buscaTimer = setTimeout(function(){
        fetch('api_atividades.php?acao=leads&q=' + encodeURIComponent(q), {credentials:'same-origin'})
            .then(function(r){ return r.json(); })
            .then(function(lista){
                ul.innerHTML = '';
                if (!lista.length) { ul.innerHTML = '<li class="px-3 py-2 text-slate-400">Nenhum lead encontrado</li>'; }
                lista.forEach(function(l){
                    var li = document.createElement('li');
                    li.className = 'px-3 py-2 hover:bg-marca-light cursor-pointer';
                    li.textContent = l.nome + ' · ' + l.telefone + ' · ' + l.etapa;
                    li.onclick = function(){
                        document.getElementById('at-lead-id').value = l.id;
                        document.getElementById('at-lead').value = l.nome + ' · ' + l.telefone;
                        ul.classList.add('hidden');
                    };
                    ul.appendChild(li);
                });
                ul.classList.remove('hidden');
            });
    }, 250);
}
</script>
    <?php
}
