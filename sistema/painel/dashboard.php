<?php
/*
================================================================
 DASHBOARD — métricas do funil, metas e faturamento
================================================================
 Itens pedidos pelo cliente (PDF + vídeo):
   1. leads no período: volume por semana + dias que geraram mais
   2-4. taxas de agendamento, comparecimento e fechamento
   5-6. fechamentos, receita fechada e ticket médio
   7. canais: leads, agendamentos e fechamentos por canal
   8-9. novos × base, passiva × ativa
   + metas (faturamento e agendamentos), funil "em tempo real"
     com faturamento, produtos vendidos e quantidades
 Os cálculos ficam em _dashboard.php.
================================================================
*/
require_once __DIR__ . '/_dashboard.php';
exigir_login();

$pdo = conectar();

// ---- Salvar metas (admin) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'metas') {
    $volta = 'dashboard.php?' . http_build_query(array_intersect_key($_GET, array_flip(['p', 'de', 'ate', 'resp'])));
    if (!eh_admin()) { flash('Só administradores definem metas.', false); redirecionar($volta); }
    $mes = (string)($_POST['mes'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}$/', $mes)) { flash('Mês inválido.', false); redirecionar($volta); }
    $fat = trim($_POST['meta_faturamento'] ?? '') === '' ? null : valor_br($_POST['meta_faturamento']);
    $ag  = trim($_POST['meta_agendamentos'] ?? '') === '' ? null : max(0, (int)$_POST['meta_agendamentos']);
    $pdo->prepare('INSERT INTO metas (empresa_id, mes, meta_faturamento, meta_agendamentos, atualizado_por) VALUES (?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE meta_faturamento = VALUES(meta_faturamento), meta_agendamentos = VALUES(meta_agendamentos), atualizado_por = VALUES(atualizado_por)')
        ->execute([empresa_id(), $mes, $fat, $ag, $_SESSION['uid']]);
    flash('Metas de ' . MESES_PT[(int)substr($mes, 5)] . ' salvas.');
    redirecionar($volta);
}

$per   = periodo_dashboard($_GET);
$equipe = equipe_empresa($pdo);
$resp  = isset($equipe[(int)($_GET['resp'] ?? 0)]) ? (int)$_GET['resp'] : 0;
$d     = dados_dashboard($pdo, $per, $resp);
$P = $d['periodo']; $A = $d['anterior']; $F = $d['funil'];

// Meses anteriores para o seletor
$mesesOpc = [];
for ($i = 2; $i <= 12; $i++) { $t = strtotime(date('Y-m-01') . " -$i months"); $mesesOpc['m' . date('Y-m', $t)] = ucfirst(MESES_PT[(int)date('n', $t)]) . ' ' . date('Y', $t); }

/** Variação % contra o período anterior (null se não dá para comparar). */
function variacao($atual, $antes) { return $antes > 0 ? ($atual - $antes) / $antes * 100 : null; }

/** Stat tile: rótulo, valor, variação, linha de apoio. */
function tile($rotulo, $valor, $var = null, $apoio = '', $ajuda = '') { ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-4" <?= $ajuda ? 'title="' . e($ajuda) . '"' : '' ?>>
        <p class="text-xs text-slate-500"><?= e($rotulo) ?><?= $ajuda ? ' <i class="fa-regular fa-circle-question text-slate-300"></i>' : '' ?></p>
        <p class="text-2xl font-extrabold text-[#0b0b0b] mt-1 leading-tight"><?= e($valor) ?></p>
        <?php if ($var !== null): $sobe = $var >= 0; ?>
            <p class="text-xs mt-1 font-semibold" style="color:<?= $sobe ? '#006300' : '#d03b3b' ?>">
                <i class="fa-solid <?= $sobe ? 'fa-arrow-up' : 'fa-arrow-down' ?>"></i> <?= fmt_pct(abs($var)) ?>
                <span class="font-normal text-slate-500">vs período anterior</span></p>
        <?php elseif ($apoio === ''): ?>
            <p class="text-xs mt-1 text-slate-400">sem base de comparação</p>
        <?php endif; ?>
        <?php if ($apoio !== ''): ?><p class="text-xs mt-1 text-slate-500"><?= $apoio ?></p><?php endif; ?>
    </div>
<?php }

/** Meter de meta. */
function meter_meta($rotulo, $atual, $meta, $fmt, $projecao) {
    $p = $meta > 0 ? $atual / $meta * 100 : 0;
    $cor = $p >= 100 ? '#0ca30c' : '#2a78d6'; ?>
    <div>
        <div class="flex items-baseline justify-between gap-2">
            <p class="text-sm font-semibold text-[#0b0b0b]"><?= e($rotulo) ?></p>
            <p class="text-sm text-slate-500"><strong class="text-[#0b0b0b] text-base"><?= $fmt($atual) ?></strong> de <?= $fmt($meta) ?> · <strong class="text-[#0b0b0b]"><?= fmt_pct($p) ?></strong></p>
        </div>
        <div class="mt-2 h-3 rounded-full bg-[#e1e0d9] overflow-hidden" role="meter" aria-valuenow="<?= round($p) ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= e($rotulo) ?>">
            <div class="h-full rounded-full" style="width:<?= min(100, $p) ?>%;background:<?= $cor ?>"></div>
        </div>
        <p class="text-xs text-slate-500 mt-1.5">
            <?php if ($p >= 100): ?><i class="fa-solid fa-circle-check" style="color:#0ca30c"></i> Meta batida!
            <?php elseif ($projecao !== null): ?><i class="fa-solid fa-chart-line"></i> No ritmo atual, fecha o mês em <strong><?= $fmt($projecao) ?></strong> (<?= fmt_pct($meta > 0 ? $projecao / $meta * 100 : null) ?> da meta) · faltam <?= $fmt(max(0, $meta - $atual)) ?>
            <?php else: ?>Faltaram <?= $fmt(max(0, $meta - $atual)) ?> para a meta.<?php endif; ?>
        </p>
    </div>
<?php }

pagina_inicio('Dashboard', 'dashboard');
?>
<style>
    .viz-root { --surface-1:#fcfcfb; --text-primary:#0b0b0b; --text-secondary:#52514e; --muted:#898781; --grid:#e1e0d9; --axis:#c3c2b7;
                --series-1:#2a78d6; --series-2:#eb6834; --ramp-1:#86b6ef; --ramp-2:#5598e7; --ramp-3:#2a78d6; --ramp-4:#1c5cab; }
    .viz-card { background:var(--surface-1); border:1px solid rgba(11,11,11,.10); border-radius:1rem; padding:1.25rem; }
    .viz-title { font-weight:700; color:var(--text-primary); font-size:.95rem; }
    .viz-sub { color:var(--muted); font-size:.75rem; }
    details.viz-tabela summary { cursor:pointer; color:var(--text-secondary); font-size:.75rem; margin-top:.5rem; }
    details.viz-tabela table { width:100%; font-size:.75rem; margin-top:.5rem; font-variant-numeric:tabular-nums; }
    details.viz-tabela td, details.viz-tabela th { padding:.2rem .4rem; border-bottom:1px solid var(--grid); text-align:left; }
</style>

<div class="viz-root">
<!-- ===== Filtros (uma linha, acima de tudo) ===== -->
<form method="GET" id="filtros" class="flex flex-wrap items-end gap-2 mb-5 text-sm">
    <div>
        <label class="block text-xs font-semibold text-slate-500 mb-1" for="f-p">Período</label>
        <select id="f-p" name="p" class="<?= cls_input() ?> !w-auto" onchange="periodo(this)">
            <?php foreach (['mes' => 'Este mês', 'mes_passado' => 'Mês passado', '7d' => 'Últimos 7 dias', '30d' => 'Últimos 30 dias', '90d' => 'Últimos 90 dias', 'ano' => 'Este ano'] as $k => $v): ?>
                <option value="<?= $k ?>" <?= $per['chave'] === $k ? 'selected' : '' ?>><?= $v ?></option>
            <?php endforeach; ?>
            <optgroup label="Meses anteriores">
                <?php foreach ($mesesOpc as $k => $v): ?><option value="<?= $k ?>" <?= $per['chave'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
            </optgroup>
            <option value="custom" <?= $per['chave'] === 'custom' ? 'selected' : '' ?>>Personalizado...</option>
        </select>
    </div>
    <div id="f-custom" class="<?= $per['chave'] === 'custom' ? 'flex' : 'hidden' ?> items-end gap-2">
        <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-de">De</label><input id="f-de" type="date" name="de" value="<?= e($per['ini']) ?>" class="<?= cls_input() ?>"></div>
        <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-ate">Até</label><input id="f-ate" type="date" name="ate" value="<?= e($per['fim']) ?>" class="<?= cls_input() ?>"></div>
        <button class="px-3 py-2 rounded-lg bg-marca-navy text-white font-semibold">Aplicar</button>
    </div>
    <div>
        <label class="block text-xs font-semibold text-slate-500 mb-1" for="f-resp">Responsável</label>
        <select id="f-resp" name="resp" class="<?= cls_input() ?> !w-auto" onchange="this.form.submit()">
            <option value="0">Toda a equipe</option>
            <?php foreach ($equipe as $uid => $n): ?><option value="<?= $uid ?>" <?= $resp === $uid ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
        </select>
    </div>
    <p class="text-xs text-slate-500 pb-2 ml-auto"><?= e($per['rotulo']) ?> · <?= date('d/m', strtotime($per['ini'])) ?>–<?= date('d/m/Y', strtotime($per['fim'])) ?>
        · comparado com <?= date('d/m', strtotime($per['ant_ini'])) ?>–<?= date('d/m/Y', strtotime($per['ant_fim'])) ?></p>
</form>

<?php if ($F['leads'] == 0 && $P['fechamentos'] == 0 && $P['agendamentos'] == 0): ?>
    <div class="mb-5 rounded-xl px-4 py-3 text-sm bg-sky-50 text-sky-900 border border-sky-200"><i class="fa-solid fa-circle-info"></i>
        Nenhum movimento neste período ainda. Os números aparecem conforme as oportunidades entram e avançam no funil.</div>
<?php endif; ?>

<!-- ===== Metas do mês ===== -->
<?php if ($per['mes']):
    $m = $d['meta'];
    $mesAtual = $per['mes'] === date('Y-m');
    $diasMes = (int)date('t', strtotime($per['mes'] . '-01'));
    $fator = $mesAtual ? $diasMes / max(1, (int)date('j')) : null;
    $temMeta = $m['meta_faturamento'] > 0 || $m['meta_agendamentos'] > 0; ?>
    <section class="viz-card mb-5">
        <div class="flex items-center justify-between gap-3 mb-4">
            <div><h2 class="viz-title"><i class="fa-solid fa-bullseye text-marca-gold mr-1"></i> Metas de <?= MESES_PT[(int)substr($per['mes'], 5)] ?></h2>
                <p class="viz-sub">Faturamento = negócios fechados no mês · agendamentos = leads que passaram para "Agendou" no mês</p></div>
            <?php if (eh_admin()): ?><button data-abrir="modal-metas" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200"><i class="fa-solid fa-pen"></i> <?= $temMeta ? 'Editar metas' : 'Definir metas' ?></button><?php endif; ?>
        </div>
        <?php if (!$temMeta): ?>
            <p class="text-sm text-slate-500">Nenhuma meta definida para este mês.<?= eh_admin() ? ' Defina a meta de faturamento e de agendamentos para acompanhar o ritmo aqui.' : ' Peça a um administrador para definir.' ?></p>
        <?php else: ?>
            <div class="grid md:grid-cols-2 gap-6">
                <?php if ($m['meta_faturamento'] > 0) meter_meta('Faturamento', $P['receita'], (float)$m['meta_faturamento'], 'brl', $fator ? $P['receita'] * $fator : null); ?>
                <?php if ($m['meta_agendamentos'] > 0) meter_meta('Agendamentos de consulta', $P['agendamentos'], (int)$m['meta_agendamentos'], 'fmt_num', $fator ? $P['agendamentos'] * $fator : null); ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<!-- ===== KPIs do período ===== -->
<div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3 mb-5">
    <?php
    tile('Receita fechada', brl($P['receita']), variacao($P['receita'], $A['receita']), '', 'Soma dos negócios marcados como ganhos (Fechado) dentro do período.');
    tile('Fechamentos', fmt_num($P['fechamentos']), variacao($P['fechamentos'], $A['fechamentos']), '', 'Negócios que foram para Fechado dentro do período.');
    tile('Ticket médio', brl($P['ticket']), variacao($P['ticket'], $A['ticket']), '', 'Receita fechada ÷ número de fechamentos.');
    tile('Leads gerados', fmt_num($P['leads']), variacao($P['leads'], $A['leads']), '', 'Oportunidades que entraram no período.');
    tile('Agendamentos', fmt_num($P['agendamentos']), variacao($P['agendamentos'], $A['agendamentos']), '', 'Leads que passaram para Agendou dentro do período.');
    tile('Comparecimentos', fmt_num($P['comparecimentos']), variacao($P['comparecimentos'], $A['comparecimentos']), '', 'Leads que passaram para Compareceu dentro do período.');
    ?>
</div>

<div class="grid lg:grid-cols-5 gap-5 mb-5">
    <!-- ===== Funil (coorte) ===== -->
    <section class="viz-card lg:col-span-3">
        <h2 class="viz-title">Funil de conversão</h2>
        <p class="viz-sub mb-4">Dos <?= fmt_num($F['leads']) ?> leads que entraram no período, até onde cada um chegou (perdidos contam até a etapa que alcançaram)</p>
        <?php
        $etapasFunil = [
            ['Entrada',    $F['leads'],        null,                                    'var(--ramp-1)'],
            ['Agendou',    $F['agendaram'],    ['Taxa de agendamento', pct($F['agendaram'], $F['leads'])],        'var(--ramp-2)'],
            ['Compareceu', $F['compareceram'], ['Taxa de comparecimento', pct($F['compareceram'], $F['agendaram'])], 'var(--ramp-3)'],
            ['Ganho',      $F['fecharam'],     ['Taxa de fechamento', pct($F['fecharam'], $F['compareceram'])],    'var(--ramp-4)'],
        ];
        $base = max(1, $F['leads']); ?>
        <div class="space-y-1">
            <?php foreach ($etapasFunil as $i => $et): ?>
                <?php if ($et[2]): ?>
                    <p class="text-xs text-slate-500 pl-28 py-0.5"><i class="fa-solid fa-arrow-down text-[0.65rem]"></i> <strong class="text-[#0b0b0b]"><?= fmt_pct($et[2][1]) ?></strong> <?= mb_strtolower($et[2][0]) ?></p>
                <?php endif; ?>
                <div class="flex items-center gap-3" title="<?= e($et[0]) ?>: <?= fmt_num($et[1]) ?> (<?= fmt_pct(pct($et[1], $F['leads'])) ?> dos leads)">
                    <span class="w-24 text-sm font-semibold text-right text-[#0b0b0b]"><?= e($et[0]) ?></span>
                    <div class="flex-1 h-9 flex items-center">
                        <div class="h-full rounded-r" style="width:<?= max(0.5, $et[1] / $base * 100) ?>%;background:<?= $et[3] ?>"></div>
                        <span class="ml-2 text-sm font-bold text-[#0b0b0b] tabular-nums"><?= fmt_num($et[1]) ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="grid grid-cols-3 gap-3 mt-5 pt-4 border-t border-[#e1e0d9]">
            <div><p class="viz-sub">Taxa de ganho</p><p class="text-xl font-extrabold text-[#0b0b0b]"><?= fmt_pct(pct($F['fecharam'], $F['leads'])) ?></p></div>
            <div><p class="viz-sub">Faturamento do funil</p><p class="text-xl font-extrabold text-[#0b0b0b]"><?= brl($F['receita']) ?></p></div>
            <div><p class="viz-sub">Perdidos</p><p class="text-xl font-extrabold text-[#0b0b0b]"><?= fmt_num($F['perdidos']) ?> <span class="text-sm font-normal text-slate-500"><?= fmt_pct(pct($F['perdidos'], $F['leads'])) ?></span></p></div>
        </div>
    </section>

    <!-- ===== Agora no funil (retrato atual) ===== -->
    <section class="viz-card lg:col-span-2">
        <h2 class="viz-title">Agora no funil</h2>
        <p class="viz-sub mb-4">Negócios em aberto neste momento (não depende do período)</p>
        <?php $maxN = max(1, max(array_map(function ($r) { return (int)$r['n']; }, $d['agora'] ?: [['n' => 1]])));
        $totalAberto = 0; ?>
        <ul class="space-y-3">
            <?php foreach (ETAPAS as $k => $et): if (in_array($k, ['fechado', 'perdido'], true)) continue;
                $n = (int)($d['agora'][$k]['n'] ?? 0); $v = (float)($d['agora'][$k]['valor'] ?? 0); $totalAberto += $v;
                $prior = in_array($k, ['orcamento_tirado', 'orcamento_aberto'], true); ?>
                <li>
                    <div class="flex items-baseline justify-between text-sm">
                        <a href="oportunidades.php?v=lista&etapa=<?= $k ?>" class="font-semibold text-[#0b0b0b] hover:underline"><?= e($et[0]) ?><?= $prior ? ' <i class="fa-solid fa-star text-marca-gold text-[0.6rem]" title="Etapa prioritária de acompanhamento"></i>' : '' ?></a>
                        <span class="tabular-nums text-slate-600"><strong class="text-[#0b0b0b]"><?= $n ?></strong><?= $v > 0 ? ' · ' . brl($v) : '' ?></span>
                    </div>
                    <div class="mt-1 h-2 rounded-full bg-[#e1e0d9] overflow-hidden"><div class="h-full rounded-full" style="width:<?= $n / $maxN * 100 ?>%;background:var(--series-1)"></div></div>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="text-sm mt-4 pt-3 border-t border-[#e1e0d9] text-slate-600">Valor em negociação: <strong class="text-[#0b0b0b]"><?= brl($totalAberto) ?></strong></p>
    </section>
</div>

<div class="grid lg:grid-cols-5 gap-5 mb-5">
    <!-- ===== Leads por semana ===== -->
    <section class="viz-card lg:col-span-3">
        <h2 class="viz-title">Leads por semana</h2>
        <p class="viz-sub mb-3">Semanas de segunda a domingo · <?= fmt_num($F['leads']) ?> leads no período</p>
        <div class="h-56"><canvas id="g-semanas" aria-label="Gráfico de leads por semana"></canvas></div>
        <details class="viz-tabela"><summary>Ver em tabela</summary>
            <table><tr><th>Semana de</th><th>Leads</th></tr>
                <?php foreach ($d['semanas'] as $s => $n): ?><tr><td><?= date('d/m/Y', strtotime(max($s, $per['ini']))) ?></td><td><?= $n ?></td></tr><?php endforeach; ?></table>
        </details>
    </section>

    <!-- ===== Dias que mais geram leads ===== -->
    <section class="viz-card lg:col-span-2">
        <h2 class="viz-title">Dias que mais geraram leads</h2>
        <p class="viz-sub mb-3">Por dia da semana · o dia mais forte em destaque</p>
        <div class="h-40"><canvas id="g-dias" aria-label="Gráfico de leads por dia da semana"></canvas></div>
        <?php if ($d['top_dias']): ?>
            <p class="text-xs font-semibold text-slate-500 mt-3 mb-1">Datas campeãs</p>
            <ol class="text-sm space-y-0.5">
                <?php foreach ($d['top_dias'] as $i => $t): ?>
                    <li class="flex justify-between"><span><?= $i + 1 ?>º · <?= DIAS_SEMANA[(int)date('N', strtotime($t['dia'])) - 1] ?>, <?= date('d/m', strtotime($t['dia'])) ?></span><strong class="tabular-nums"><?= (int)$t['n'] ?> leads</strong></li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
</div>

<!-- ===== Canais ===== -->
<section class="viz-card mb-5">
    <h2 class="viz-title">Canais de aquisição</h2>
    <p class="viz-sub mb-3">Leads que entraram no período por canal, e quantos deles agendaram e fecharam</p>
    <?php if (!$d['canais']): ?>
        <p class="text-sm text-slate-500">Sem leads no período.</p>
    <?php else: $maxL = max(array_column($d['canais'], 'leads')); ?>
    <div class="overflow-x-auto">
        <table class="w-full text-sm tabular-nums">
            <thead class="text-xs text-slate-500"><tr class="border-b border-[#e1e0d9]">
                <th class="text-left py-2 pr-3 font-semibold">Canal</th><th class="text-left py-2 pr-3 font-semibold w-1/3">Leads</th>
                <th class="text-right py-2 px-3 font-semibold">Agendaram</th><th class="text-right py-2 px-3 font-semibold">Fecharam</th>
                <th class="text-right py-2 px-3 font-semibold">Taxa de ganho</th><th class="text-right py-2 pl-3 font-semibold">Receita</th></tr></thead>
            <tbody>
            <?php foreach ($d['canais'] as $c): ?>
                <tr class="border-b border-[#e1e0d9]/60">
                    <td class="py-2 pr-3 font-semibold text-[#0b0b0b]"><?= e($c['canal']) ?></td>
                    <td class="py-2 pr-3"><div class="flex items-center gap-2"><div class="h-2.5 rounded-r" style="width:<?= $c['leads'] / $maxL * 100 ?>%;background:var(--series-1);min-width:2px"></div><span class="font-semibold text-[#0b0b0b]"><?= (int)$c['leads'] ?></span></div></td>
                    <td class="py-2 px-3 text-right"><?= (int)$c['agendaram'] ?> <span class="text-xs text-slate-400"><?= fmt_pct(pct($c['agendaram'], $c['leads'])) ?></span></td>
                    <td class="py-2 px-3 text-right"><?= (int)$c['fecharam'] ?></td>
                    <td class="py-2 px-3 text-right font-semibold text-[#0b0b0b]"><?= fmt_pct(pct($c['fecharam'], $c['leads'])) ?></td>
                    <td class="py-2 pl-3 text-right"><?= brl($c['receita']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<!-- ===== Novos × base / passiva × ativa ===== -->
<div class="grid md:grid-cols-2 gap-5 mb-5">
    <?php foreach ([['Tipos de lead', 'Novos × base (clientes que já eram da clínica)', $d['tipos'], TIPOS_LEAD],
                    ['Tipos de abordagem', 'Passiva (o lead procurou) × ativa (a clínica procurou)', $d['abordagens'], ABORDAGENS]] as $bloco):
        list($titulo, $sub, $dados, $nomes) = $bloco;
        $total = array_sum(array_map(function ($r) { return (int)$r['leads']; }, $dados));
        $cores = ['var(--series-1)', 'var(--series-2)']; ?>
        <section class="viz-card">
            <h2 class="viz-title"><?= e($titulo) ?></h2>
            <p class="viz-sub mb-3"><?= e($sub) ?></p>
            <?php if (!$total): ?>
                <p class="text-sm text-slate-500">Sem leads no período.</p>
            <?php else: ?>
                <div class="flex h-10 rounded overflow-hidden gap-[2px] bg-[#fcfcfb]" role="img" aria-label="<?= e($titulo) ?>">
                    <?php $i = 0; foreach ($nomes as $k => $rot): $n = (int)($dados[$k]['leads'] ?? 0); $p = $n / $total * 100; ?>
                        <?php if ($n): ?><div class="h-full flex items-center justify-center text-xs font-bold text-white" style="width:<?= $p ?>%;background:<?= $cores[$i] ?>" title="<?= e($rot) ?>: <?= $n ?> leads (<?= fmt_pct($p) ?>)"><?= $p >= 12 ? fmt_pct($p) : '' ?></div><?php endif; ?>
                    <?php $i++; endforeach; ?>
                </div>
                <ul class="mt-3 space-y-1.5 text-sm">
                    <?php $i = 0; foreach ($nomes as $k => $rot): $r = $dados[$k] ?? ['leads' => 0, 'fecharam' => 0, 'receita' => 0]; ?>
                        <li class="flex items-center gap-2">
                            <span class="w-3 h-3 rounded-sm flex-shrink-0" style="background:<?= $cores[$i] ?>"></span>
                            <span class="font-semibold text-[#0b0b0b] w-16"><?= e($rot) ?></span>
                            <span class="tabular-nums text-slate-600"><?= (int)$r['leads'] ?> leads · <?= (int)$r['fecharam'] ?> fecharam (<?= fmt_pct(pct($r['fecharam'], $r['leads'])) ?>) · <?= brl($r['receita']) ?></span>
                        </li>
                    <?php $i++; endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>

<!-- ===== Produtos vendidos ===== -->
<section class="viz-card mb-5">
    <h2 class="viz-title">Produtos vendidos</h2>
    <p class="viz-sub mb-3">Quantidade vendida em negócios fechados no período (passe o mouse para ver a receita)</p>
    <?php if (!$d['produtos']): ?>
        <p class="text-sm text-slate-500">Nenhum produto vendido no período.</p>
    <?php else: ?>
        <div style="height:<?= 40 + count($d['produtos']) * 34 ?>px"><canvas id="g-produtos" aria-label="Gráfico de produtos vendidos"></canvas></div>
        <details class="viz-tabela"><summary>Ver em tabela</summary>
            <table><tr><th>Produto</th><th>Quantidade</th><th>Receita</th></tr>
                <?php foreach ($d['produtos'] as $p): ?><tr><td><?= e($p['produto']) ?></td><td><?= rtrim(rtrim(number_format($p['qtd'], 2, ',', '.'), '0'), ',') ?></td><td><?= brl($p['receita']) ?></td></tr><?php endforeach; ?></table>
        </details>
    <?php endif; ?>
</section>
</div><!-- /viz-root -->

<?php if ($per['mes'] && eh_admin()): $m = $d['meta']; ?>
<!-- Modal metas -->
<div id="modal-metas" class="modal hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
    <form method="POST" class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-4">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="metas"><input type="hidden" name="mes" value="<?= e($per['mes']) ?>">
        <div class="flex items-center justify-between">
            <h2 class="font-display text-lg font-extrabold text-marca-navy">Metas de <?= MESES_PT[(int)substr($per['mes'], 5)] ?>/<?= substr($per['mes'], 0, 4) ?></h2>
            <button type="button" data-fechar class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <div><label class="block text-sm font-semibold mb-1" for="m-fat">Meta de faturamento (R$)</label>
            <input id="m-fat" name="meta_faturamento" inputmode="decimal" placeholder="Ex.: 170.000,00" value="<?= $m['meta_faturamento'] !== null ? number_format($m['meta_faturamento'], 2, ',', '.') : '' ?>" class="<?= cls_input() ?>"></div>
        <div><label class="block text-sm font-semibold mb-1" for="m-ag">Meta de agendamentos de consulta</label>
            <input id="m-ag" name="meta_agendamentos" type="number" min="0" placeholder="Ex.: 60" value="<?= e($m['meta_agendamentos']) ?>" class="<?= cls_input() ?>"></div>
        <p class="text-xs text-slate-500">Deixe em branco a meta que não quiser acompanhar.</p>
        <div class="flex justify-end gap-2">
            <button type="button" data-fechar class="px-4 py-2 text-sm rounded-lg hover:bg-slate-100">Cancelar</button>
            <button class="<?= cls_btn() ?>"><i class="fa-solid fa-check"></i> Salvar metas</button>
        </div>
    </form>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
function periodo(sel){
    var c = document.getElementById('f-custom');
    if (sel.value === 'custom') { c.classList.remove('hidden'); c.classList.add('flex'); }
    else sel.form.submit();
}
(function(){
    if (!window.Chart) return;
    var css = getComputedStyle(document.querySelector('.viz-root'));
    var cor = function(n){ return css.getPropertyValue(n).trim(); };
    Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
    Chart.defaults.font.size = 11;
    Chart.defaults.color = cor('--muted');
    var tooltip = { backgroundColor: '#0b0b0b', titleColor: '#fff', bodyColor: '#fff', padding: 10, cornerRadius: 8, displayColors: false };
    var eixoY = { beginAtZero: true, ticks: { precision: 0 }, grid: { color: cor('--grid') }, border: { display: false } };
    var eixoX = { grid: { display: false }, border: { color: cor('--axis') } };
    var barra = { borderRadius: { topLeft: 4, topRight: 4 }, borderSkipped: 'start', maxBarThickness: 36, categoryPercentage: .8, barPercentage: .9 };
    var brl = function(v){ return v.toLocaleString('pt-BR', {style:'currency', currency:'BRL'}); };

    // Leads por semana
    var sem = <?= json_encode(array_values($d['semanas'])) ?>, semRot = <?= json_encode(array_map(function ($s) use ($per) { return date('d/m', strtotime(max($s, $per['ini']))); }, array_keys($d['semanas']))) ?>;   // semana parcial começa no início do período
    new Chart(document.getElementById('g-semanas'), {
        type: 'bar',
        data: { labels: semRot, datasets: [Object.assign({ data: sem, backgroundColor: cor('--series-1'), hoverBackgroundColor: cor('--ramp-4') }, barra)] },
        options: { maintainAspectRatio: false, plugins: { legend: { display: false },
            tooltip: Object.assign({}, tooltip, { callbacks: { title: function(i){ return 'Semana de ' + i[0].label; }, label: function(i){ return i.raw + (i.raw === 1 ? ' lead' : ' leads'); } } }) },
            scales: { y: eixoY, x: eixoX } }
    });

    // Dias da semana — ênfase no dia mais forte
    var dias = <?= json_encode($d['dias_semana']) ?>, maxD = Math.max.apply(null, dias);
    new Chart(document.getElementById('g-dias'), {
        type: 'bar',
        data: { labels: <?= json_encode(DIAS_SEMANA) ?>, datasets: [Object.assign({ data: dias,
            backgroundColor: dias.map(function(v){ return v === maxD && v > 0 ? cor('--series-1') : cor('--axis'); }) }, barra)] },
        options: { maintainAspectRatio: false, plugins: { legend: { display: false },
            tooltip: Object.assign({}, tooltip, { callbacks: { label: function(i){ return i.raw + (i.raw === 1 ? ' lead' : ' leads'); } } }) },
            scales: { y: Object.assign({}, eixoY, { ticks: { precision: 0, maxTicksLimit: 4 } }), x: eixoX } }
    });

    // Produtos vendidos (barras horizontais, maior primeiro)
    var prod = <?= json_encode(array_map(function ($p) { return ['n' => $p['produto'], 'q' => (float)$p['qtd'], 'r' => (float)$p['receita']]; }, $d['produtos'])) ?>;
    if (prod.length) new Chart(document.getElementById('g-produtos'), {
        type: 'bar',
        data: { labels: prod.map(function(p){ return p.n; }), datasets: [{ data: prod.map(function(p){ return p.q; }),
            backgroundColor: cor('--series-1'), hoverBackgroundColor: cor('--ramp-4'),
            borderRadius: { topRight: 4, bottomRight: 4 }, borderSkipped: 'start', maxBarThickness: 22 }] },
        options: { indexAxis: 'y', maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: Object.assign({}, tooltip, { callbacks: {
                label: function(i){ var p = prod[i.dataIndex]; return p.q.toLocaleString('pt-BR') + ' vendido(s) · ' + brl(p.r); } } }) },
            scales: { x: Object.assign({}, eixoY, { ticks: { precision: 0 } }), y: { grid: { display: false }, border: { color: cor('--axis') }, ticks: { color: cor('--text-primary') } } } }
    });
})();
</script>
<?php pagina_fim();
