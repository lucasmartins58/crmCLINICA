<?php
/*
================================================================
 ATIVIDADES — área da secretária (follow-up dos leads)
================================================================
 Duas visões:
   - LISTA: pendências agrupadas (atrasadas, hoje, amanhã, próximos
     dias) com o lead e o telefone à mão; ou as concluídas
   - CALENDÁRIO: agenda de consultas e ligações (mês/semana/dia),
     arrastar para reagendar, clicar num dia para criar
 Também recebe os formulários de atividade vindos da ficha do lead.
================================================================
*/
require_once __DIR__ . '/_atividades.php';
exigir_login();

$pdo = conectar();
$equipe = equipe_empresa($pdo);

// ---------------------------------------------------------------
// AÇÕES (de qualquer tela; "volta" diz para onde retornar)
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao  = $_POST['acao'] ?? '';
    $volta = destino_seguro($_POST['volta'] ?? '');

    if ($acao === 'salvar') {
        list($ok, $msg) = salvar_atividade($pdo, $_POST, (int)($_POST['id'] ?? 0));
        flash($msg, $ok);
        redirecionar($volta);
    }
    $a = carregar_atividade($pdo, (int)($_POST['id'] ?? 0));
    if (!$a) { flash('Atividade não encontrada.', false); redirecionar($volta); }

    if ($acao === 'concluir') flash(concluir_atividade($pdo, $a, $_POST['resultado'] ?? 'feita'));
    if ($acao === 'reabrir')  { reabrir_atividade($pdo, $a); flash('Atividade reaberta.'); }
    if ($acao === 'excluir')  {
        $pdo->prepare('DELETE FROM atividades WHERE id = ? AND empresa_id = ?')->execute([$a['id'], empresa_id()]);
        if ($a['oportunidade_id']) registrar_evento($pdo, $a['oportunidade_id'], 'sistema', TIPOS_ATIVIDADE[$a['tipo']][0] . ' de ' . quando_atividade($a) . ' excluída: ' . $a['titulo']);
        flash('Atividade excluída.');
    }
    redirecionar($volta);
}

// ---------------------------------------------------------------
// FILTROS
// ---------------------------------------------------------------
if (isset($_GET['v'])) $_SESSION['at_visao'] = $_GET['v'] === 'calendario' ? 'calendario' : 'lista';
$visao  = $_SESSION['at_visao'] ?? 'lista';
$resp   = isset($_GET['resp']) ? (int)$_GET['resp'] : -1;          // -1 = minhas (+ sem responsável), 0 = todos
$tipo   = isset(TIPOS_ATIVIDADE[$_GET['tipo'] ?? '']) ? $_GET['tipo'] : '';
$status = ($_GET['status'] ?? '') === 'feitas' ? 'feitas' : 'pendentes';
$qs = function ($extra = []) use ($resp, $tipo, $status) {
    return http_build_query(array_merge(['resp' => $resp, 'tipo' => $tipo, 'status' => $status], $extra));
};
$voltaAqui = 'atividades.php?' . $qs();

pagina_inicio('Atividades', 'atividades');
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <div class="inline-flex bg-white border border-slate-200 rounded-xl p-1 text-sm">
        <a href="?<?= $qs(['v' => 'lista']) ?>" class="px-3 py-1.5 rounded-lg <?= $visao === 'lista' ? 'bg-marca-navy text-white font-semibold' : 'text-slate-600 hover:bg-slate-100' ?>"><i class="fa-solid fa-list-check mr-1"></i> Lista</a>
        <a href="?<?= $qs(['v' => 'calendario']) ?>" class="px-3 py-1.5 rounded-lg <?= $visao === 'calendario' ? 'bg-marca-navy text-white font-semibold' : 'text-slate-600 hover:bg-slate-100' ?>"><i class="fa-regular fa-calendar mr-1"></i> Calendário</a>
    </div>
    <button onclick="abrirAtividade(null)" class="<?= cls_btn() ?>"><i class="fa-solid fa-plus"></i> Nova atividade</button>
</div>

<form method="GET" class="bg-white border border-slate-200 rounded-2xl p-3 mb-4 flex flex-wrap gap-2 items-center text-sm">
    <select name="resp" onchange="this.form.submit()" class="<?= cls_input() ?> !w-auto">
        <option value="-1" <?= $resp === -1 ? 'selected' : '' ?>>Minhas atividades</option>
        <option value="0" <?= $resp === 0 ? 'selected' : '' ?>>Toda a equipe</option>
        <?php foreach ($equipe as $uid => $n): if ($uid === (int)$_SESSION['uid']) continue; ?><option value="<?= $uid ?>" <?= $resp === $uid ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
    </select>
    <select name="tipo" onchange="this.form.submit()" class="<?= cls_input() ?> !w-auto">
        <option value="">Todos os tipos</option>
        <?php foreach (TIPOS_ATIVIDADE as $k => $t): ?><option value="<?= $k ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= e($t[0]) ?></option><?php endforeach; ?>
    </select>
    <?php if ($visao === 'lista'): ?>
        <select name="status" onchange="this.form.submit()" class="<?= cls_input() ?> !w-auto">
            <option value="pendentes">Pendentes</option>
            <option value="feitas" <?= $status === 'feitas' ? 'selected' : '' ?>>Concluídas</option>
        </select>
    <?php endif; ?>
</form>

<?php if ($visao === 'lista'):
    // ======================= LISTA =======================
    $sql = 'SELECT a.*, o.nome AS lead_nome, o.telefone AS lead_telefone, o.etapa AS lead_etapa, u.nome AS responsavel
              FROM atividades a
              LEFT JOIN oportunidades o ON o.id = a.oportunidade_id
              LEFT JOIN usuarios u      ON u.id = a.responsavel_id
             WHERE a.empresa_id = ? AND a.concluida = ?';
    $par = [empresa_id(), $status === 'feitas' ? 1 : 0];
    if ($resp === -1)  { $sql .= ' AND (a.responsavel_id = ? OR a.responsavel_id IS NULL)'; $par[] = $_SESSION['uid']; }
    elseif ($resp > 0) { $sql .= ' AND a.responsavel_id = ?'; $par[] = $resp; }
    if ($tipo)         { $sql .= ' AND a.tipo = ?'; $par[] = $tipo; }
    $sql .= $status === 'feitas' ? ' ORDER BY a.concluida_em DESC LIMIT 100' : ' ORDER BY a.data, a.hora IS NULL, a.hora';
    $st = $pdo->prepare($sql);
    $st->execute($par);
    $todas = $st->fetchAll();

    if ($status === 'feitas') {
        $grupos = ['Concluídas recentemente' => $todas];
    } else {
        $hoje = date('Y-m-d'); $amanha = date('Y-m-d', strtotime('+1 day')); $semana = date('Y-m-d', strtotime('+7 days'));
        $grupos = ['Atrasadas' => [], 'Hoje' => [], 'Amanhã' => [], 'Próximos 7 dias' => [], 'Mais adiante' => []];
        foreach ($todas as $a) {
            $sit = situacao_atividade($a);
            if ($sit === 'atrasada')           $grupos['Atrasadas'][] = $a;
            elseif ($a['data'] === $hoje)      $grupos['Hoje'][] = $a;
            elseif ($a['data'] === $amanha)    $grupos['Amanhã'][] = $a;
            elseif ($a['data'] <= $semana)     $grupos['Próximos 7 dias'][] = $a;
            else                               $grupos['Mais adiante'][] = $a;
        }
    }
    $DIAS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];

    if (!$todas): ?>
        <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-10 text-center text-slate-500">
            <i class="fa-solid fa-mug-hot text-3xl text-slate-300"></i>
            <p class="mt-3"><?= $status === 'feitas' ? 'Nenhuma atividade concluída com esses filtros.' : 'Tudo em dia! Nenhuma atividade pendente.' ?></p>
        </div>
    <?php endif;

    foreach ($grupos as $titulo => $lista): if (!$lista) continue;
        $corTit = $titulo === 'Atrasadas' ? 'text-red-600' : ($titulo === 'Hoje' ? 'text-marca-navy' : 'text-slate-500'); ?>
        <h2 class="font-display font-extrabold text-sm uppercase tracking-wider <?= $corTit ?> mt-5 mb-2"><?= e($titulo) ?> <span class="font-sans font-semibold text-slate-400">(<?= count($lista) ?>)</span></h2>
        <ul class="bg-white rounded-2xl border border-slate-200 divide-y divide-slate-100">
        <?php foreach ($lista as $a):
            $t = TIPOS_ATIVIDADE[$a['tipo']];
            $sit = situacao_atividade($a);
            $wa = link_whatsapp($a['lead_telefone']); ?>
            <li class="p-3 sm:p-4 flex flex-wrap sm:flex-nowrap items-center gap-3 <?= $a['concluida'] ? 'opacity-60' : '' ?>">
                <div class="w-10 h-10 rounded-xl flex items-center justify-center text-white flex-shrink-0" style="background:<?= $t[2] ?>" title="<?= e($t[0]) ?>"><i class="<?= $t[1] ?>"></i></div>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold <?= $a['concluida'] ? 'line-through' : '' ?>"><?= e($a['titulo']) ?></p>
                    <p class="text-xs text-slate-500 mt-0.5">
                        <span class="<?= $sit === 'atrasada' ? 'text-red-600 font-semibold' : '' ?>"><i class="fa-regular fa-clock"></i>
                            <?= $DIAS[(int)date('w', strtotime($a['data']))] ?>, <?= quando_atividade($a) ?></span>
                        · <?= e($t[0]) ?>
                        <?php if ($a['responsavel']): ?> · <i class="fa-solid fa-user"></i> <?= e($a['responsavel']) ?><?php endif; ?>
                        <?php if ($a['concluida'] && $a['resultado'] !== 'feita'): ?> · <strong><?= $a['resultado'] === 'compareceu' ? 'Compareceu' : 'Faltou' ?></strong><?php endif; ?>
                    </p>
                    <?php if ($a['observacao']): ?><p class="text-xs text-slate-500 mt-1 truncate" title="<?= e($a['observacao']) ?>"><?= e($a['observacao']) ?></p><?php endif; ?>
                </div>
                <?php if ($a['oportunidade_id']): ?>
                    <div class="text-sm lg:w-56 flex-shrink-0">
                        <a href="oportunidade.php?id=<?= (int)$a['oportunidade_id'] ?>" class="font-semibold hover:underline"><?= e($a['lead_nome']) ?></a>
                        <p class="text-xs text-slate-500 flex items-center gap-2">
                            <a href="tel:<?= e(preg_replace('/\D/', '', $a['lead_telefone'])) ?>" class="hover:underline"><?= e($a['lead_telefone']) ?></a>
                            <?php if ($wa): ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="text-emerald-600" title="WhatsApp"><i class="fa-brands fa-whatsapp text-base"></i></a><?php endif; ?>
                        </p>
                    </div>
                <?php endif; ?>
                <div class="flex items-center justify-end gap-1 flex-shrink-0 ml-auto lg:w-72">
                    <form method="POST" class="flex gap-1">
                        <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="volta" value="<?= e($voltaAqui) ?>">
                        <?php if ($a['concluida']): ?>
                            <button name="acao" value="reabrir" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200"><i class="fa-solid fa-rotate-left"></i> Reabrir</button>
                        <?php elseif ($a['tipo'] === 'consulta' || $a['tipo'] === 'procedimento'): ?>
                            <input type="hidden" name="acao" value="concluir">
                            <button name="resultado" value="compareceu" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100"><i class="fa-solid fa-check"></i> Compareceu</button>
                            <button name="resultado" value="faltou" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-red-50 text-red-700 hover:bg-red-100"><i class="fa-solid fa-user-xmark"></i> Faltou</button>
                        <?php else: ?>
                            <input type="hidden" name="acao" value="concluir"><input type="hidden" name="resultado" value="feita">
                            <button class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100"><i class="fa-solid fa-check"></i> Concluir</button>
                        <?php endif; ?>
                    </form>
                    <button title="Editar" onclick='abrirAtividade(<?= e(json_encode($a)) ?>)' class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-600"><i class="fa-solid fa-pen"></i></button>
                    <form method="POST"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="volta" value="<?= e($voltaAqui) ?>">
                        <button name="acao" value="excluir" title="Excluir" data-confirmar="Excluir esta atividade?" class="w-8 h-8 rounded-lg hover:bg-red-50 text-red-500"><i class="fa-solid fa-trash"></i></button></form>
                </div>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>

<?php else: ?>
<!-- ======================= CALENDÁRIO ======================= -->
<style>
    #calendario { --fc-border-color:#e2e8f0; --fc-today-bg-color:rgba(201,164,92,.12); --fc-button-bg-color:#221E3D; --fc-button-border-color:#221E3D; --fc-button-active-bg-color:#16132A; --fc-button-hover-bg-color:#16132A; font-size:.85rem; }
    #calendario .fc-toolbar-title { font-family:'Plus Jakarta Sans',sans-serif; font-weight:800; color:#221E3D; font-size:1.15rem; }
    #calendario .at-feita { opacity:.45; text-decoration:line-through; }
    #calendario .fc-event { cursor:pointer; }
    #calendario .fc-daygrid-day, #calendario .fc-timegrid-slot { cursor:copy; }
</style>
<div class="bg-white rounded-2xl border border-slate-200 p-3 sm:p-4">
    <div id="calendario"></div>
</div>
<p class="text-xs text-slate-400 mt-2"><i class="fa-solid fa-hand-pointer"></i> Clique num dia/horário vazio para agendar · arraste para reagendar · clique na atividade para ver detalhes.</p>

<!-- Detalhe da atividade (clique no calendário) -->
<div id="modal-detalhe" class="modal hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6">
        <div class="flex items-start justify-between gap-3 mb-3">
            <div><p id="dt-tipo" class="text-xs font-bold uppercase tracking-wider"></p><h2 id="dt-titulo" class="font-display text-lg font-extrabold text-marca-navy"></h2></div>
            <button type="button" data-fechar class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <p class="text-sm text-slate-600"><i class="fa-regular fa-clock w-5"></i> <span id="dt-quando"></span></p>
        <p class="text-sm text-slate-600"><i class="fa-solid fa-user w-5"></i> <span id="dt-resp"></span></p>
        <div id="dt-lead" class="mt-3 p-3 rounded-xl bg-marca-light text-sm hidden">
            <a id="dt-lead-link" class="font-semibold hover:underline"></a>
            <p class="flex items-center gap-2 text-slate-600"><span id="dt-lead-tel"></span> <a id="dt-wa" target="_blank" rel="noopener" class="text-emerald-600"><i class="fa-brands fa-whatsapp text-base"></i></a></p>
        </div>
        <p id="dt-obs" class="text-sm text-slate-500 mt-3 whitespace-pre-line"></p>
        <form method="POST" class="flex flex-wrap gap-2 mt-5" id="dt-form">
            <?= csrf_campo() ?><input type="hidden" name="id"><input type="hidden" name="volta" value="atividades.php?v=calendario">
            <input type="hidden" name="acao" value="concluir">
            <span id="dt-botoes" class="flex flex-wrap gap-2"></span>
            <button type="button" id="dt-editar" class="text-sm font-semibold px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200"><i class="fa-solid fa-pen"></i> Editar</button>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/@fullcalendar/core@6.1.15/locales/pt-br.global.min.js"></script>
<script>
(function(){
    var CSRF = <?= json_encode(csrf_token()) ?>, FILTRO = <?= json_encode(['resp' => $resp, 'tipo' => $tipo]) ?>;
    function pad(n){ return (n < 10 ? '0' : '') + n; }
    function dataLocal(d){ return d.getFullYear() + '-' + pad(d.getMonth()+1) + '-' + pad(d.getDate()); }
    function horaLocal(d){ return pad(d.getHours()) + ':' + pad(d.getMinutes()); }

    var cal = new FullCalendar.Calendar(document.getElementById('calendario'), {
        locale: 'pt-br',
        initialView: window.innerWidth < 768 ? 'listWeek' : 'timeGridWeek',
        headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek' },
        buttonText: { listWeek: 'lista' },
        slotMinTime: '07:00:00', slotMaxTime: '21:00:00', scrollTime: '08:00:00',
        allDaySlot: true, allDayText: 'dia', nowIndicator: true, height: 'auto',
        editable: true, eventDurationEditable: true,
        events: function(info, ok, erro){
            var p = new URLSearchParams({acao:'eventos', start: info.startStr, end: info.endStr, resp: FILTRO.resp, tipo: FILTRO.tipo});
            fetch('api_atividades.php?' + p, {credentials:'same-origin'}).then(function(r){ return r.json(); }).then(ok).catch(erro);
        },
        dateClick: function(info){
            abrirAtividade(null, { data: dataLocal(info.date), hora: info.allDay ? '' : horaLocal(info.date) });
        },
        eventClick: function(info){ info.jsEvent.preventDefault(); detalhe(info.event); },
        eventDrop: reagendar, eventResize: reagendar
    });
    cal.render();

    function reagendar(info){
        var ev = info.event, dur = ev.end ? Math.round((ev.end - ev.start) / 60000) : ev.extendedProps.duracao_min;
        var p = new URLSearchParams({_csrf: CSRF, acao: 'reagendar', id: ev.id, data: dataLocal(ev.start), hora: ev.allDay ? '' : horaLocal(ev.start), duracao_min: dur});
        fetch('api_atividades.php', {method:'POST', body:p, credentials:'same-origin'})
            .then(function(r){ return r.json(); })
            .then(function(j){ if (!j.ok) throw new Error(j.erro || 'Erro'); cal.refetchEvents(); })
            .catch(function(e){ alert('Não foi possível reagendar: ' + e.message); info.revert(); });
    }

    function detalhe(ev){
        var a = ev.extendedProps, f = document.getElementById('dt-form');
        document.getElementById('dt-tipo').textContent = a.tipo_rotulo + (a.concluida == 1 ? ' · concluída' : (a.situacao === 'atrasada' ? ' · atrasada' : ''));
        document.getElementById('dt-tipo').style.color = ev.backgroundColor;
        document.getElementById('dt-titulo').textContent = a.titulo;
        document.getElementById('dt-quando').textContent = ev.start.toLocaleDateString('pt-BR', {weekday:'long', day:'2-digit', month:'2-digit'}) + (ev.allDay ? '' : ' às ' + horaLocal(ev.start));
        document.getElementById('dt-resp').textContent = a.responsavel || 'Qualquer pessoa da equipe';
        document.getElementById('dt-obs').textContent = a.observacao || '';
        var bl = document.getElementById('dt-lead');
        if (a.oportunidade_id) {
            bl.classList.remove('hidden');
            var l = document.getElementById('dt-lead-link'); l.textContent = a.lead_nome; l.href = 'oportunidade.php?id=' + a.oportunidade_id;
            document.getElementById('dt-lead-tel').textContent = a.lead_telefone;
            var w = document.getElementById('dt-wa'); w.style.display = a.wa ? '' : 'none'; if (a.wa) w.href = a.wa;
        } else bl.classList.add('hidden');
        f.id.value = a.id;
        var b = document.getElementById('dt-botoes'); b.innerHTML = '';
        function botao(txt, cls, acao, res){
            var x = document.createElement('button'); x.className = 'text-sm font-semibold px-3 py-2 rounded-lg ' + cls; x.innerHTML = txt;
            x.onclick = function(){ f.acao.value = acao; if (res) { var h = document.createElement('input'); h.type = 'hidden'; h.name = 'resultado'; h.value = res; f.appendChild(h); } };
            b.appendChild(x);
        }
        if (a.concluida == 1) botao('<i class="fa-solid fa-rotate-left"></i> Reabrir', 'bg-slate-100 hover:bg-slate-200', 'reabrir');
        else if (a.tipo === 'consulta' || a.tipo === 'procedimento') {
            botao('<i class="fa-solid fa-check"></i> Compareceu', 'bg-emerald-600 hover:bg-emerald-700 text-white', 'concluir', 'compareceu');
            botao('<i class="fa-solid fa-user-xmark"></i> Faltou', 'bg-red-50 hover:bg-red-100 text-red-700', 'concluir', 'faltou');
        } else botao('<i class="fa-solid fa-check"></i> Concluir', 'bg-emerald-600 hover:bg-emerald-700 text-white', 'concluir', 'feita');
        document.getElementById('dt-editar').onclick = function(){
            document.getElementById('modal-detalhe').classList.add('hidden');
            abrirAtividade(a);
        };
        document.getElementById('modal-detalhe').classList.remove('hidden');
    }
})();
</script>
<?php endif; ?>

<?php modal_atividade($pdo, $visao === 'calendario' ? 'atividades.php?v=calendario' : $voltaAqui); ?>
<?php pagina_fim();
