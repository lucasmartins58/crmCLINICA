<?php
/*
================================================================
 OPORTUNIDADES — caixa de entrada dos leads (funil de vendas)
================================================================
 Duas visões com os mesmos filtros:
   - KANBAN: colunas = etapas, cartões arrastáveis, valor total
     por coluna no topo
   - LISTA:  a lista completa pedida pelo cliente (responsável,
     base×novo, abordagem, nome+número, canal, etapa, status
     comercial, tratamento, observação)
 "Nova oportunidade" abre o cadastro rápido e leva à ficha do lead.
================================================================
*/
require_once __DIR__ . '/_oportunidades.php';
exigir_login();

$pdo = conectar();
$emp = empresa_id();
$canais = canais_empresa($pdo);
$equipe = equipe_empresa($pdo);

// ---------------------------------------------------------------
// CRIAR (cadastro rápido)
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'criar') {
    $nome = trim($_POST['nome'] ?? '');
    $tel  = trim($_POST['telefone'] ?? '');
    if (mb_strlen($nome) < 2 || strlen(preg_replace('/\D/', '', $tel)) < 8) {
        flash('Informe o nome e um telefone válido do lead.', false);
        redirecionar('oportunidades.php');
    }
    $tipo  = isset(TIPOS_LEAD[$_POST['tipo_lead'] ?? '']) ? $_POST['tipo_lead'] : 'novo';
    $abord = isset(ABORDAGENS[$_POST['abordagem'] ?? '']) ? $_POST['abordagem'] : 'passiva';
    $canal = id_da_empresa($pdo, 'canais', (int)($_POST['canal_id'] ?? 0));
    $resp  = id_da_empresa($pdo, 'usuarios', (int)($_POST['responsavel_id'] ?? 0));
    $etapa = isset(ETAPAS[$_POST['etapa'] ?? '']) && $_POST['etapa'] !== 'perdido' ? $_POST['etapa'] : 'entrada';

    // Mesmo telefone já cadastrado? Cria do mesmo jeito (cliente da base pode voltar), mas avisa.
    $dig = preg_replace('/\D/', '', $tel);
    $dup = $pdo->prepare("SELECT id, nome FROM oportunidades WHERE empresa_id = ? AND REGEXP_REPLACE(telefone, '[^0-9]', '') = ? ORDER BY id DESC LIMIT 1");
    $dup->execute([$emp, $dig]);
    $existente = $dup->fetch();

    $pdo->prepare('INSERT INTO oportunidades (empresa_id, nome, telefone, organizacao, tipo_lead, abordagem, canal_id, responsavel_id, interesse, observacao, criado_por)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$emp, $nome, $tel, trim($_POST['organizacao'] ?? '') ?: null, $tipo, $abord, $canal, $resp,
                   trim($_POST['interesse'] ?? '') ?: null, trim($_POST['observacao'] ?? '') ?: null, $_SESSION['uid']]);
    $id = (int)$pdo->lastInsertId();
    registrar_evento($pdo, $id, 'sistema', 'Oportunidade criada');
    if ($etapa !== 'entrada') mover_etapa($pdo, carregar_oportunidade($pdo, $id), $etapa);

    flash($existente
        ? "Oportunidade criada. Atenção: esse telefone já estava cadastrado (\"{$existente['nome']}\", nº {$existente['id']}) — se for cliente que voltou, marque como Base."
        : 'Oportunidade criada!', !$existente);
    redirecionar('oportunidade.php?id=' . $id);
}

// ---------------------------------------------------------------
// FILTROS (valem para as duas visões)
// ---------------------------------------------------------------
if (isset($_GET['v'])) $_SESSION['op_visao'] = $_GET['v'] === 'lista' ? 'lista' : 'kanban';
$visao = $_SESSION['op_visao'] ?? 'kanban';

$f = [
    'q'     => trim($_GET['q'] ?? ''),
    'resp'  => (int)($_GET['resp'] ?? 0),
    'canal' => (int)($_GET['canal'] ?? 0),
    'tipo'  => isset(TIPOS_LEAD[$_GET['tipo'] ?? '']) ? $_GET['tipo'] : '',
    'abord' => isset(ABORDAGENS[$_GET['abord'] ?? '']) ? $_GET['abord'] : '',
    'mes'   => preg_match('/^\d{4}-\d{2}$/', $_GET['mes'] ?? '') ? $_GET['mes'] : '',
    'etapa' => isset(ETAPAS[$_GET['etapa'] ?? '']) ? $_GET['etapa'] : '',
];
$where = ['o.empresa_id = ?'];
$par   = [$emp];
if ($f['q'] !== '') {
    $where[] = '(o.nome LIKE ? OR o.telefone LIKE ? OR o.organizacao LIKE ? OR REGEXP_REPLACE(o.telefone, \'[^0-9]\', \'\') LIKE ?)';
    array_push($par, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%", '%' . (preg_replace('/\D/', '', $f['q']) ?: '#') . '%');
}
if ($f['resp'] === -1) $where[] = 'o.responsavel_id IS NULL';
elseif ($f['resp'])    { $where[] = 'o.responsavel_id = ?'; $par[] = $f['resp']; }
if ($f['canal'])       { $where[] = 'o.canal_id = ?';       $par[] = $f['canal']; }
if ($f['tipo'])        { $where[] = 'o.tipo_lead = ?';      $par[] = $f['tipo']; }
if ($f['abord'])       { $where[] = 'o.abordagem = ?';      $par[] = $f['abord']; }
if ($f['mes'])         { $where[] = "DATE_FORMAT(o.entrada_em, '%Y-%m') = ?"; $par[] = $f['mes']; }
if ($f['etapa'] && $visao === 'lista') { $where[] = 'o.etapa = ?'; $par[] = $f['etapa']; }

$sql = "SELECT o.*, c.nome AS canal, u.nome AS responsavel,
               (SELECT GROUP_CONCAT(op.descricao ORDER BY op.id SEPARATOR ', ') FROM oportunidade_produtos op WHERE op.oportunidade_id = o.id) AS tratamentos,
               (SELECT MIN(a.data) FROM atividades a WHERE a.oportunidade_id = o.id AND a.concluida = 0) AS proxima_atividade
          FROM oportunidades o
          LEFT JOIN canais c   ON c.id = o.canal_id
          LEFT JOIN usuarios u ON u.id = o.responsavel_id
         WHERE " . implode(' AND ', $where) . "
         ORDER BY o.atualizado_em DESC";
$st = $pdo->prepare($sql);
$st->execute($par);
$ops = $st->fetchAll();

$temFiltro = $f['q'] || $f['resp'] || $f['canal'] || $f['tipo'] || $f['abord'] || $f['mes'] || $f['etapa'];
$qs = function ($extra = []) use ($f) { return http_build_query(array_filter(array_merge($f, $extra), function ($v) { return $v !== '' && $v !== 0; })); };

// Meses para o filtro (os que têm leads + o atual)
$st = $pdo->prepare("SELECT DISTINCT DATE_FORMAT(entrada_em, '%Y-%m') FROM oportunidades WHERE empresa_id = ? ORDER BY 1 DESC");
$st->execute([$emp]);
$meses = array_unique(array_merge([date('Y-m')], $st->fetchAll(PDO::FETCH_COLUMN)));
rsort($meses);
$NOMES_MES = ['01'=>'jan','02'=>'fev','03'=>'mar','04'=>'abr','05'=>'mai','06'=>'jun','07'=>'jul','08'=>'ago','09'=>'set','10'=>'out','11'=>'nov','12'=>'dez'];

pagina_inicio('Oportunidades', 'oportunidades');
?>
<!-- Barra: visões + nova -->
<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <div class="inline-flex bg-white border border-slate-200 rounded-xl p-1 text-sm">
        <a href="?<?= $qs(['v' => 'kanban']) ?>" class="px-3 py-1.5 rounded-lg <?= $visao === 'kanban' ? 'bg-marca-navy text-white font-semibold' : 'text-slate-600 hover:bg-slate-100' ?>"><i class="fa-solid fa-table-columns mr-1"></i> Funil</a>
        <a href="?<?= $qs(['v' => 'lista']) ?>" class="px-3 py-1.5 rounded-lg <?= $visao === 'lista' ? 'bg-marca-navy text-white font-semibold' : 'text-slate-600 hover:bg-slate-100' ?>"><i class="fa-solid fa-list mr-1"></i> Lista</a>
    </div>
    <button data-abrir="modal-nova" class="<?= cls_btn() ?>"><i class="fa-solid fa-plus"></i> Nova oportunidade</button>
</div>

<!-- Filtros -->
<form method="GET" class="bg-white border border-slate-200 rounded-2xl p-3 mb-4 grid grid-cols-2 md:grid-cols-4 lg:grid-cols-8 gap-2 items-end text-sm">
    <div class="col-span-2"><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Nome, telefone ou organização..." class="<?= cls_input() ?>"></div>
    <select name="resp" class="<?= cls_input() ?>" onchange="this.form.submit()">
        <option value="0">Responsável: todos</option>
        <?php foreach ($equipe as $id => $n): ?><option value="<?= $id ?>" <?= $f['resp'] === $id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
        <option value="-1" <?= $f['resp'] === -1 ? 'selected' : '' ?>>Sem responsável</option>
    </select>
    <select name="canal" class="<?= cls_input() ?>" onchange="this.form.submit()">
        <option value="0">Canal: todos</option>
        <?php foreach (canais_empresa($pdo, true) as $id => $n): ?><option value="<?= $id ?>" <?= $f['canal'] === $id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
    </select>
    <select name="tipo" class="<?= cls_input() ?>" onchange="this.form.submit()">
        <option value="">Base e novo</option>
        <?php foreach (TIPOS_LEAD as $k => $v): ?><option value="<?= $k ?>" <?= $f['tipo'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
    </select>
    <select name="abord" class="<?= cls_input() ?>" onchange="this.form.submit()">
        <option value="">Passiva e ativa</option>
        <?php foreach (ABORDAGENS as $k => $v): ?><option value="<?= $k ?>" <?= $f['abord'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
    </select>
    <select name="mes" class="<?= cls_input() ?>" onchange="this.form.submit()">
        <option value="">Entrada: todo período</option>
        <?php foreach ($meses as $m): ?><option value="<?= $m ?>" <?= $f['mes'] === $m ? 'selected' : '' ?>><?= $NOMES_MES[substr($m, 5)] . '/' . substr($m, 0, 4) ?></option><?php endforeach; ?>
    </select>
    <?php if ($visao === 'lista'): ?>
        <select name="etapa" class="<?= cls_input() ?>" onchange="this.form.submit()">
            <option value="">Etapa: todas</option>
            <?php foreach (ETAPAS as $k => $v): ?><option value="<?= $k ?>" <?= $f['etapa'] === $k ? 'selected' : '' ?>><?= $v[0] ?></option><?php endforeach; ?>
        </select>
    <?php endif; ?>
    <div class="flex gap-2 <?= $visao === 'lista' ? '' : 'lg:col-span-1' ?>">
        <button class="px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200" title="Filtrar"><i class="fa-solid fa-magnifying-glass"></i></button>
        <?php if ($temFiltro): ?><a href="oportunidades.php" class="px-3 py-2 rounded-lg text-slate-500 hover:bg-slate-100" title="Limpar filtros"><i class="fa-solid fa-xmark"></i></a><?php endif; ?>
    </div>
</form>

<?php if ($visao === 'kanban'):
    $colunas = array_fill_keys(array_keys(ETAPAS), []);
    foreach ($ops as $o) $colunas[$o['etapa']][] = $o;
?>
<!-- ======================= KANBAN ======================= -->
<div class="flex gap-3 overflow-x-auto pb-4 -mx-4 px-4 md:mx-0 md:px-0" style="min-height:60vh">
    <?php foreach (ETAPAS as $chave => $et):
        $lista = $colunas[$chave];
        $total = array_sum(array_column($lista, 'valor_total')); ?>
        <section class="flex-shrink-0 w-72 bg-slate-100/70 rounded-2xl flex flex-col <?= $chave === 'perdido' ? 'opacity-80' : '' ?>">
            <header class="px-3 pt-3 pb-2 border-t-4 rounded-t-2xl" style="border-color:<?= $et[1] ?>">
                <div class="flex items-center justify-between">
                    <h2 class="font-bold text-sm text-marca-navy"><?= e($et[0]) ?></h2>
                    <span class="text-xs font-semibold bg-white rounded-full px-2 py-0.5 text-slate-600" data-contagem="<?= $chave ?>"><?= count($lista) ?></span>
                </div>
                <p class="text-xs text-slate-500 mt-0.5" data-total="<?= $chave ?>"><?= brl($total) ?></p>
            </header>
            <div class="coluna flex-1 px-2 pb-3 space-y-2 min-h-[4rem]" data-etapa="<?= $chave ?>">
                <?php foreach ($lista as $o):
                    $dias = (int)floor((time() - strtotime($o['entrada_em'])) / 86400); ?>
                    <a href="oportunidade.php?id=<?= (int)$o['id'] ?>" data-id="<?= (int)$o['id'] ?>" data-valor="<?= (float)$o['valor_total'] ?>"
                       class="cartao block bg-white rounded-xl border border-slate-200 p-3 shadow-sm hover:border-marca-gold cursor-grab active:cursor-grabbing">
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-semibold text-sm leading-tight"><?= e($o['nome']) ?></p>
                            <?php if ($o['responsavel']): ?>
                                <span title="<?= e($o['responsavel']) ?>" class="flex-shrink-0 w-6 h-6 rounded-full bg-marca-navy text-white text-[0.6rem] font-bold flex items-center justify-center"><?= e(iniciais($o['responsavel'])) ?></span>
                            <?php endif; ?>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5"><?= e($o['telefone']) ?></p>
                        <?php $trat = $o['tratamentos'] ?: $o['interesse']; if ($trat): ?>
                            <p class="text-xs text-slate-600 mt-1 truncate" title="<?= e($trat) ?>"><i class="fa-solid fa-syringe text-marca-gold mr-1"></i><?= e($trat) ?></p>
                        <?php endif; ?>
                        <div class="flex flex-wrap items-center gap-1 mt-2">
                            <?= etiqueta_tipo($o['tipo_lead']) ?>
                            <?php if ($o['canal']): ?><?= etiqueta($o['canal'], 'bg-slate-100 text-slate-600') ?><?php endif; ?>
                            <?php if ($o['abordagem'] === 'ativa'): ?><?= etiqueta_abordagem('ativa') ?><?php endif; ?>
                        </div>
                        <div class="flex items-center justify-between mt-2 text-xs">
                            <span class="flex items-center gap-2">
                                <span class="text-slate-400" title="Dias desde a entrada"><i class="fa-regular fa-clock"></i> <?= $dias ?>d</span>
                                <?php if ($o['proxima_atividade']):
                                    $atr = $o['proxima_atividade'] < date('Y-m-d'); ?>
                                    <span class="<?= $atr ? 'text-red-600 font-semibold' : 'text-slate-500' ?>" title="<?= $atr ? 'Atividade atrasada' : 'Próxima atividade' ?>"><i class="fa-regular fa-calendar-check"></i> <?= date('d/m', strtotime($o['proxima_atividade'])) ?></span>
                                <?php elseif (!in_array($chave, ['fechado', 'perdido'], true)): ?>
                                    <span class="text-amber-500" title="Sem próximo passo agendado"><i class="fa-solid fa-triangle-exclamation"></i></span>
                                <?php endif; ?>
                            </span>
                            <?php if ($o['valor_total'] > 0): ?><span class="font-bold text-emerald-600"><?= brl($o['valor_total']) ?></span><?php endif; ?>
                        </div>
                        <?php if ($chave === 'perdido' && $o['motivo_perda']): ?>
                            <p class="text-[0.7rem] text-slate-500 mt-1 italic truncate" title="<?= e($o['motivo_perda']) ?>">Motivo: <?= e($o['motivo_perda']) ?></p>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>
<p class="text-xs text-slate-400 mt-1"><i class="fa-solid fa-hand-pointer"></i> Arraste os cartões entre as colunas para mudar a etapa. Clique para abrir a ficha.</p>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
(function(){
    var CSRF = <?= json_encode(csrf_token()) ?>;
    function brl(v){ return v.toLocaleString('pt-BR', {style:'currency', currency:'BRL'}); }
    function atualizarTopo(col){
        var et = col.dataset.etapa, cards = col.querySelectorAll('.cartao'), soma = 0;
        cards.forEach(function(c){ soma += parseFloat(c.dataset.valor || 0); });
        document.querySelector('[data-contagem="'+et+'"]').textContent = cards.length;
        document.querySelector('[data-total="'+et+'"]').textContent = brl(soma);
    }
    document.querySelectorAll('.coluna').forEach(function(col){
        new Sortable(col, {
            group: 'funil', animation: 150, ghostClass: 'opacity-40',
            onAdd: function(ev){
                var destino = ev.to.dataset.etapa, motivo = '';
                if (destino === 'perdido') {
                    motivo = prompt('Motivo da perda (opcional):', '');
                    if (motivo === null) { ev.from.insertBefore(ev.item, ev.from.children[ev.oldIndex] || null); return; }
                }
                var dados = new URLSearchParams({_csrf: CSRF, acao: 'mover', id: ev.item.dataset.id, etapa: destino, motivo: motivo});
                fetch('api_oportunidade.php', {method: 'POST', body: dados, credentials: 'same-origin'})
                    .then(function(r){ return r.json(); })
                    .then(function(j){
                        if (!j.ok) throw new Error(j.erro || 'Erro');
                        atualizarTopo(ev.from); atualizarTopo(ev.to);
                    })
                    .catch(function(err){
                        alert('Não foi possível mover: ' + err.message);
                        ev.from.insertBefore(ev.item, ev.from.children[ev.oldIndex] || null);
                    });
            }
        });
    });
})();
</script>

<?php else:
    // ======================= LISTA =======================
    $porPagina = 50;
    $pag = max(1, (int)($_GET['p'] ?? 1));
    $totalRegs = count($ops);
    $paginas = max(1, (int)ceil($totalRegs / $porPagina));
    $pag = min($pag, $paginas);
    $pagina = array_slice($ops, ($pag - 1) * $porPagina, $porPagina);
?>
<p class="text-sm text-slate-500 mb-2"><?= $totalRegs ?> oportunidade(s) · soma <?= brl(array_sum(array_column($ops, 'valor_total'))) ?></p>
<?php if (!$ops): ?>
    <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-10 text-center text-slate-500">
        <i class="fa-solid fa-filter-circle-dollar text-3xl text-slate-300"></i>
        <p class="mt-3"><?= $temFiltro ? 'Nenhuma oportunidade com esses filtros.' : 'Nenhuma oportunidade ainda. Clique em Nova oportunidade.' ?></p>
    </div>
<?php else: ?>
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-slate-500 text-[0.68rem] uppercase tracking-wide">
            <tr>
                <th class="text-left px-3 py-3">Responsável</th>
                <th class="text-left px-3 py-3">Tipo</th>
                <th class="text-left px-3 py-3">Abordagem</th>
                <th class="text-left px-3 py-3">Nome / número</th>
                <th class="text-left px-3 py-3">Canal</th>
                <th class="text-left px-3 py-3">Status</th>
                <th class="text-left px-3 py-3">Status comercial</th>
                <th class="text-left px-3 py-3">Tratamento</th>
                <th class="text-right px-3 py-3">Valor</th>
                <th class="text-left px-3 py-3">Observação</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($pagina as $o): ?>
            <tr class="hover:bg-marca-light cursor-pointer" onclick="location.href='oportunidade.php?id=<?= (int)$o['id'] ?>'">
                <td class="px-3 py-2.5 whitespace-nowrap"><?= $o['responsavel'] ? e($o['responsavel']) : '<span class="text-slate-400">—</span>' ?></td>
                <td class="px-3 py-2.5"><?= etiqueta_tipo($o['tipo_lead']) ?></td>
                <td class="px-3 py-2.5"><?= etiqueta_abordagem($o['abordagem']) ?></td>
                <td class="px-3 py-2.5">
                    <a href="oportunidade.php?id=<?= (int)$o['id'] ?>" class="font-semibold hover:underline"><?= e($o['nome']) ?></a>
                    <p class="text-xs text-slate-500 whitespace-nowrap"><?= e($o['telefone']) ?></p>
                </td>
                <td class="px-3 py-2.5 text-xs"><?= e($o['canal'] ?: '—') ?></td>
                <td class="px-3 py-2.5 whitespace-nowrap"><?= etiqueta_etapa($o['etapa']) ?></td>
                <td class="px-3 py-2.5 text-xs"><?= e($o['status_comercial'] ?: '—') ?></td>
                <td class="px-3 py-2.5 text-xs max-w-[12rem]">
                    <?php if ($o['tratamentos']): ?><span class="font-semibold"><?= e($o['tratamentos']) ?></span>
                    <?php elseif ($o['interesse']): ?><span class="text-slate-500" title="Interesse (ainda não vendido)"><?= e($o['interesse']) ?></span>
                    <?php else: ?>—<?php endif; ?>
                </td>
                <td class="px-3 py-2.5 text-right whitespace-nowrap font-semibold"><?= $o['valor_total'] > 0 ? brl($o['valor_total']) : '<span class="text-slate-300">—</span>' ?></td>
                <td class="px-3 py-2.5 text-xs text-slate-500 max-w-[14rem] truncate" title="<?= e($o['observacao']) ?>"><?= e($o['observacao'] ?: '') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php if ($paginas > 1): ?>
    <div class="flex justify-center gap-1 mt-4 text-sm">
        <?php for ($i = 1; $i <= $paginas; $i++): ?>
            <a href="?<?= $qs(['p' => $i]) ?>" class="w-9 h-9 flex items-center justify-center rounded-lg <?= $i === $pag ? 'bg-marca-navy text-white' : 'bg-white border border-slate-200 hover:bg-slate-50' ?>"><?= $i ?></a>
        <?php endfor; ?>
    </div>
<?php endif; ?>
<?php endif; ?>
<?php endif; ?>

<!-- ======================= MODAL NOVA ======================= -->
<div id="modal-nova" class="modal hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4 overflow-y-auto">
    <form method="POST" class="bg-white rounded-2xl shadow-xl w-full max-w-2xl p-6 my-8">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="criar">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-display text-lg font-extrabold text-marca-navy">Nova oportunidade</h2>
            <button type="button" data-fechar class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <div class="grid sm:grid-cols-2 gap-3">
            <div><label class="block text-sm font-semibold mb-1" for="n-nome">Nome *</label><input id="n-nome" name="nome" required class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1" for="n-tel">Telefone / WhatsApp *</label><input id="n-tel" name="telefone" required inputmode="tel" placeholder="(64) 99999-9999" class="<?= cls_input() ?>"></div>
            <div>
                <span class="block text-sm font-semibold mb-1">Tipo de lead *</span>
                <div class="flex gap-2">
                    <?php foreach (TIPOS_LEAD as $k => $v): ?>
                        <label class="flex-1 flex items-center justify-center gap-2 border border-slate-300 rounded-lg py-2 text-sm cursor-pointer has-[:checked]:border-marca-gold has-[:checked]:bg-marca-gold/10 has-[:checked]:font-semibold">
                            <input type="radio" name="tipo_lead" value="<?= $k ?>" <?= $k === 'novo' ? 'checked' : '' ?> class="accent-marca-navy"> <?= $v ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <span class="block text-sm font-semibold mb-1">Abordagem *</span>
                <div class="flex gap-2">
                    <?php foreach (ABORDAGENS as $k => $v): ?>
                        <label class="flex-1 flex items-center justify-center gap-2 border border-slate-300 rounded-lg py-2 text-sm cursor-pointer has-[:checked]:border-marca-gold has-[:checked]:bg-marca-gold/10 has-[:checked]:font-semibold">
                            <input type="radio" name="abordagem" value="<?= $k ?>" <?= $k === 'passiva' ? 'checked' : '' ?> class="accent-marca-navy"> <?= $v ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div><label class="block text-sm font-semibold mb-1" for="n-canal">Canal de aquisição</label>
                <select id="n-canal" name="canal_id" class="<?= cls_input() ?>"><option value="0">—</option><?php foreach ($canais as $id => $n): ?><option value="<?= $id ?>"><?= e($n) ?></option><?php endforeach; ?></select>
            </div>
            <div><label class="block text-sm font-semibold mb-1" for="n-resp">Responsável pelo atendimento</label>
                <select id="n-resp" name="responsavel_id" class="<?= cls_input() ?>"><option value="0">—</option><?php foreach ($equipe as $id => $n): ?><option value="<?= $id ?>" <?= $id === (int)$_SESSION['uid'] ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
            </div>
            <div><label class="block text-sm font-semibold mb-1" for="n-int">Tratamento de interesse</label><input id="n-int" name="interesse" list="lista-produtos" class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1" for="n-etapa">Começa na etapa</label>
                <select id="n-etapa" name="etapa" class="<?= cls_input() ?>"><?php foreach (ETAPAS as $k => $v): if ($k === 'perdido') continue; ?><option value="<?= $k ?>"><?= $v[0] ?></option><?php endforeach; ?></select>
            </div>
            <?php if (contexto_eh_agencia()): ?>
                <div class="sm:col-span-2"><label class="block text-sm font-semibold mb-1" for="n-org">Clínica / organização</label><input id="n-org" name="organizacao" class="<?= cls_input() ?>"></div>
            <?php endif; ?>
            <div class="sm:col-span-2"><label class="block text-sm font-semibold mb-1" for="n-obs">Observação</label><textarea id="n-obs" name="observacao" rows="2" class="<?= cls_input() ?>"></textarea></div>
        </div>
        <div class="flex justify-end gap-2 pt-4">
            <button type="button" data-fechar class="px-4 py-2 text-sm rounded-lg hover:bg-slate-100">Cancelar</button>
            <button class="<?= cls_btn() ?>"><i class="fa-solid fa-check"></i> Criar e abrir ficha</button>
        </div>
    </form>
</div>
<datalist id="lista-produtos">
    <?php $st = $pdo->prepare('SELECT nome FROM produtos WHERE empresa_id = ? AND ativo = 1 ORDER BY nome'); $st->execute([$emp]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $p): ?><option value="<?= e($p) ?>"><?php endforeach; ?>
</datalist>
<?php pagina_fim();
