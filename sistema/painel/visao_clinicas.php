<?php
/*
================================================================
 VISÃO DAS CLÍNICAS — como está o atendimento de cada cliente
 (exclusivo da administração da agência)
================================================================
 Uma linha por clínica com, no período escolhido:
   leads, taxa de agendamento e de comparecimento (coorte),
   fechamentos e receita (data do fechamento), meta do mês;
 e o retrato de AGORA da operação:
   negócios em aberto, leads sem próximo passo, atividades
   atrasadas, leads parados há 7+ dias, último acesso, mensalidade.
 Alertas (ícone + texto) apontam quem precisa de atenção.
 "Abrir" entra no CRM da clínica direto no dashboard dela.
================================================================
*/
require_once __DIR__ . '/_dashboard.php';
exigir_super();

$pdo = conectar();
$per = periodo_dashboard($_GET);
$ini = $per['ini'];
$fimEx = date('Y-m-d', strtotime($per['fim'] . ' +1 day'));
$incluirPausadas = !empty($_GET['pausadas']);

$sql = "
SELECT e.id, e.nome, e.cidade, e.status,
  (SELECT COUNT(*) FROM oportunidades o WHERE o.empresa_id = e.id AND o.entrada_em >= :i1 AND o.entrada_em < :f1) AS leads,
  (SELECT COUNT(*) FROM oportunidades o WHERE o.empresa_id = e.id AND o.entrada_em >= :i2 AND o.entrada_em < :f2 AND o.agendou_em IS NOT NULL) AS agendaram,
  (SELECT COUNT(*) FROM oportunidades o WHERE o.empresa_id = e.id AND o.entrada_em >= :i3 AND o.entrada_em < :f3 AND o.compareceu_em IS NOT NULL) AS compareceram,
  (SELECT COUNT(*) FROM oportunidades o WHERE o.empresa_id = e.id AND o.entrada_em >= :i4 AND o.entrada_em < :f4 AND o.etapa = 'fechado') AS ganhos,
  (SELECT COUNT(*) FROM oportunidades o WHERE o.empresa_id = e.id AND o.etapa = 'fechado' AND o.fechado_em >= :i5 AND o.fechado_em < :f5) AS fechamentos,
  (SELECT COALESCE(SUM(o.valor_total), 0) FROM oportunidades o WHERE o.empresa_id = e.id AND o.etapa = 'fechado' AND o.fechado_em >= :i6 AND o.fechado_em < :f6) AS receita,
  (SELECT COUNT(*) FROM oportunidades o WHERE o.empresa_id = e.id AND o.etapa NOT IN ('fechado','perdido')) AS abertos,
  (SELECT COUNT(*) FROM oportunidades o WHERE o.empresa_id = e.id AND o.etapa NOT IN ('fechado','perdido')
      AND NOT EXISTS (SELECT 1 FROM atividades a WHERE a.oportunidade_id = o.id AND a.concluida = 0)) AS sem_proximo,
  (SELECT COUNT(*) FROM oportunidades o WHERE o.empresa_id = e.id AND o.etapa NOT IN ('fechado','perdido') AND o.atualizado_em < NOW() - INTERVAL 7 DAY) AS parados,
  (SELECT COUNT(*) FROM atividades a WHERE a.empresa_id = e.id AND a.concluida = 0 AND a.data < CURDATE()) AS atrasadas,
  (SELECT MAX(u.ultimo_login) FROM usuarios u WHERE u.empresa_id = e.id) AS ultimo_acesso,
  (SELECT COUNT(*) FROM cobrancas c WHERE c.empresa_id = e.id AND c.status = 'aberta' AND c.vencimento < CURDATE()) AS mensal_atrasadas,
  (SELECT m.meta_faturamento FROM metas m WHERE m.empresa_id = e.id AND m.mes = :mes) AS meta
FROM empresas e
WHERE e.tipo = 'clinica' AND e.status " . ($incluirPausadas ? "<> 'cancelada'" : "= 'ativa'");
$st = $pdo->prepare($sql);
$par = [':mes' => (string)$per['mes']];
for ($k = 1; $k <= 6; $k++) { $par[":i$k"] = $ini; $par[":f$k"] = $fimEx; }
$st->execute($par);
$clinicas = $st->fetchAll();

// ---- Alertas por clínica: [nível, ícone, texto]; nível 2 = crítico, 1 = atenção ----
foreach ($clinicas as &$c) {
    $al = [];
    $diasSemAcesso = $c['ultimo_acesso'] ? (int)floor((time() - strtotime($c['ultimo_acesso'])) / 86400) : null;
    if ($diasSemAcesso === null)      $al[] = [2, 'fa-user-slash', 'Nunca acessou o CRM'];
    elseif ($diasSemAcesso >= 7)      $al[] = [2, 'fa-user-slash', "Sem acesso há $diasSemAcesso dias"];
    if ($c['mensal_atrasadas'] > 0)   $al[] = [2, 'fa-file-invoice-dollar', $c['mensal_atrasadas'] . ' mensalidade(s) atrasada(s)'];
    if ($c['atrasadas'] >= 5)         $al[] = [1, 'fa-calendar-xmark', $c['atrasadas'] . ' atividades atrasadas'];
    if ($c['sem_proximo'] >= 5)       $al[] = [1, 'fa-triangle-exclamation', $c['sem_proximo'] . ' leads sem próximo passo'];
    if ($c['leads'] == 0)             $al[] = [1, 'fa-inbox', 'Nenhum lead no período'];
    $c['alertas'] = $al;
    $c['gravidade'] = array_sum(array_map(function ($a) { return $a[0] * 10; }, $al)) + count($al);
    $c['taxa_ag']  = pct($c['agendaram'], $c['leads']);
    $c['taxa_cp']  = pct($c['compareceram'], $c['agendaram']);
    $c['taxa_gn']  = pct($c['ganhos'], $c['leads']);
    $c['meta_pct'] = $c['meta'] > 0 ? $c['receita'] / $c['meta'] * 100 : null;
}
unset($c);

// ---- Ordenação ----
$ORDENS = ['alertas' => 'Precisam de atenção', 'receita' => 'Maior receita', 'leads' => 'Mais leads', 'ganho' => 'Maior taxa de ganho', 'nome' => 'Nome'];
$ordem = isset($ORDENS[$_GET['ordem'] ?? '']) ? $_GET['ordem'] : 'alertas';
usort($clinicas, function ($a, $b) use ($ordem) {
    switch ($ordem) {
        case 'receita': return $b['receita'] <=> $a['receita'];
        case 'leads':   return $b['leads'] <=> $a['leads'];
        case 'ganho':   return ($b['taxa_gn'] ?? -1) <=> ($a['taxa_gn'] ?? -1);
        case 'nome':    return strcoll($a['nome'], $b['nome']);
        default:        return [$b['gravidade'], $b['receita']] <=> [$a['gravidade'], $a['receita']];
    }
});

$tot = ['leads' => 0, 'agendaram' => 0, 'compareceram' => 0, 'ganhos' => 0, 'fechamentos' => 0, 'receita' => 0, 'atencao' => 0];
foreach ($clinicas as $c) {
    foreach (['leads', 'agendaram', 'compareceram', 'ganhos', 'fechamentos', 'receita'] as $k) $tot[$k] += $c[$k];
    if (array_filter($c['alertas'], function ($a) { return $a[0] === 2; })) $tot['atencao']++;
}

$mesesOpc = [];
for ($i = 2; $i <= 12; $i++) { $t = strtotime(date('Y-m-01') . " -$i months"); $mesesOpc['m' . date('Y-m', $t)] = ucfirst(MESES_PT[(int)date('n', $t)]) . ' ' . date('Y', $t); }

pagina_inicio('Visão das clínicas', 'visao');
?>
<form method="GET" class="flex flex-wrap items-end gap-2 mb-5 text-sm">
    <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="v-p">Período</label>
        <select id="v-p" name="p" class="<?= cls_input() ?> !w-auto" onchange="if(this.value!=='custom')this.form.submit();else document.getElementById('v-custom').style.display='flex'">
            <?php foreach (['mes' => 'Este mês', 'mes_passado' => 'Mês passado', '7d' => 'Últimos 7 dias', '30d' => 'Últimos 30 dias', '90d' => 'Últimos 90 dias', 'ano' => 'Este ano'] as $k => $v): ?>
                <option value="<?= $k ?>" <?= $per['chave'] === $k ? 'selected' : '' ?>><?= $v ?></option>
            <?php endforeach; ?>
            <optgroup label="Meses anteriores"><?php foreach ($mesesOpc as $k => $v): ?><option value="<?= $k ?>" <?= $per['chave'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></optgroup>
            <option value="custom" <?= $per['chave'] === 'custom' ? 'selected' : '' ?>>Personalizado...</option>
        </select></div>
    <div id="v-custom" class="items-end gap-2" style="display:<?= $per['chave'] === 'custom' ? 'flex' : 'none' ?>">
        <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="v-de">De</label><input id="v-de" type="date" name="de" value="<?= e($per['ini']) ?>" class="<?= cls_input() ?>"></div>
        <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="v-ate">Até</label><input id="v-ate" type="date" name="ate" value="<?= e($per['fim']) ?>" class="<?= cls_input() ?>"></div>
        <button class="px-3 py-2 rounded-lg bg-marca-navy text-white font-semibold">Aplicar</button>
    </div>
    <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="v-ordem">Ordenar por</label>
        <select id="v-ordem" name="ordem" class="<?= cls_input() ?> !w-auto" onchange="this.form.submit()">
            <?php foreach ($ORDENS as $k => $v): ?><option value="<?= $k ?>" <?= $ordem === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
        </select></div>
    <label class="flex items-center gap-2 pb-2"><input type="checkbox" name="pausadas" value="1" <?= $incluirPausadas ? 'checked' : '' ?> onchange="this.form.submit()" class="w-4 h-4"> Incluir pausadas</label>
    <p class="text-xs text-slate-500 pb-2 ml-auto"><?= e($per['rotulo']) ?> · <?= date('d/m', strtotime($per['ini'])) ?>–<?= date('d/m/Y', strtotime($per['fim'])) ?></p>
</form>

<!-- Totais da carteira -->
<div class="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-5">
    <div class="bg-white rounded-2xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Clínicas acompanhadas</p><p class="text-2xl font-extrabold mt-1"><?= count($clinicas) ?></p>
        <p class="text-xs mt-1 font-semibold" style="<?= $tot['atencao'] ? 'color:#d03b3b' : 'color:#006300' ?>"><i class="fa-solid <?= $tot['atencao'] ? 'fa-triangle-exclamation' : 'fa-circle-check' ?>"></i> <?= $tot['atencao'] ? $tot['atencao'] . ' com alerta crítico' : 'nenhum alerta crítico' ?></p></div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Leads gerados</p><p class="text-2xl font-extrabold mt-1"><?= fmt_num($tot['leads']) ?></p><p class="text-xs text-slate-500 mt-1">somando todas as clínicas</p></div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Taxa de agendamento</p><p class="text-2xl font-extrabold mt-1"><?= fmt_pct(pct($tot['agendaram'], $tot['leads'])) ?></p><p class="text-xs text-slate-500 mt-1">comparecimento <?= fmt_pct(pct($tot['compareceram'], $tot['agendaram'])) ?></p></div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Fechamentos</p><p class="text-2xl font-extrabold mt-1"><?= fmt_num($tot['fechamentos']) ?></p><p class="text-xs text-slate-500 mt-1">taxa de ganho <?= fmt_pct(pct($tot['ganhos'], $tot['leads'])) ?></p></div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 col-span-2 lg:col-span-1"><p class="text-xs text-slate-500">Receita gerada nas clínicas</p><p class="text-2xl font-extrabold mt-1"><?= brl($tot['receita']) ?></p><p class="text-xs text-slate-500 mt-1">negócios fechados no período</p></div>
</div>

<?php if (!$clinicas): ?>
    <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-10 text-center text-slate-500">
        <i class="fa-solid fa-binoculars text-3xl text-slate-300"></i>
        <p class="mt-3">Nenhuma clínica ativa ainda. Cadastre em <a href="clinicas.php" class="font-semibold underline">Clínicas clientes</a>.</p>
    </div>
<?php else: ?>
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-x-auto">
    <table class="w-full text-sm tabular-nums">
        <thead class="bg-slate-50 text-slate-500 text-[0.68rem] uppercase tracking-wide">
            <tr>
                <th class="text-left px-4 py-3">Clínica</th>
                <th class="text-right px-3 py-3" title="Leads que entraram no período">Leads</th>
                <th class="text-right px-3 py-3" title="Dos leads do período, quantos agendaram">Agend.</th>
                <th class="text-right px-3 py-3" title="Dos que agendaram, quantos compareceram">Compar.</th>
                <th class="text-right px-3 py-3" title="Dos leads do período, quantos fecharam">Ganho</th>
                <th class="text-right px-3 py-3" title="Negócios fechados no período">Receita</th>
                <th class="text-left px-3 py-3" title="Receita do mês ÷ meta de faturamento da clínica">Meta</th>
                <th class="text-left px-3 py-3">Operação agora</th>
                <th class="px-3 py-3"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($clinicas as $c): ?>
            <tr class="align-top">
                <td class="px-4 py-3 min-w-[12rem]">
                    <p class="font-semibold text-[#0b0b0b]"><?= e($c['nome']) ?><?= $c['status'] === 'pausada' ? ' <span class="text-xs font-normal text-slate-400">(pausada)</span>' : '' ?></p>
                    <p class="text-xs text-slate-500"><?= e($c['cidade'] ?: '') ?><?= $c['cidade'] ? ' · ' : '' ?>acesso: <?= $c['ultimo_acesso'] ? date('d/m H:i', strtotime($c['ultimo_acesso'])) : 'nunca' ?></p>
                    <?php foreach ($c['alertas'] as $a): ?>
                        <p class="text-xs font-semibold mt-1" style="color:<?= $a[0] === 2 ? '#d03b3b' : '#b45309' ?>"><i class="fa-solid <?= $a[1] ?> w-4"></i> <?= e($a[2]) ?></p>
                    <?php endforeach; ?>
                </td>
                <td class="px-3 py-3 text-right font-semibold text-[#0b0b0b]"><?= fmt_num($c['leads']) ?></td>
                <td class="px-3 py-3 text-right"><?= fmt_pct($c['taxa_ag']) ?><p class="text-xs text-slate-400"><?= (int)$c['agendaram'] ?></p></td>
                <td class="px-3 py-3 text-right"><?= fmt_pct($c['taxa_cp']) ?><p class="text-xs text-slate-400"><?= (int)$c['compareceram'] ?></p></td>
                <td class="px-3 py-3 text-right font-semibold text-[#0b0b0b]"><?= fmt_pct($c['taxa_gn']) ?><p class="text-xs font-normal text-slate-400"><?= (int)$c['ganhos'] ?></p></td>
                <td class="px-3 py-3 text-right font-semibold text-[#0b0b0b] whitespace-nowrap"><?= brl($c['receita']) ?><p class="text-xs font-normal text-slate-400"><?= (int)$c['fechamentos'] ?> fech.</p></td>
                <td class="px-3 py-3 w-36">
                    <?php if (!$per['mes']): ?><span class="text-xs text-slate-400">só em mês</span>
                    <?php elseif ($c['meta_pct'] === null): ?><span class="text-xs text-slate-400">sem meta</span>
                    <?php else: ?>
                        <p class="text-xs"><strong class="text-[#0b0b0b]"><?= fmt_pct($c['meta_pct']) ?></strong> de <?= brl($c['meta']) ?></p>
                        <div class="mt-1 h-2 rounded-full bg-[#e1e0d9] overflow-hidden" role="meter" aria-valuenow="<?= round($c['meta_pct']) ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Meta de <?= e($c['nome']) ?>">
                            <div class="h-full rounded-full" style="width:<?= min(100, $c['meta_pct']) ?>%;background:<?= $c['meta_pct'] >= 100 ? '#0ca30c' : '#2a78d6' ?>"></div></div>
                    <?php endif; ?>
                </td>
                <td class="px-3 py-3 text-xs text-slate-600 whitespace-nowrap">
                    <p><?= (int)$c['abertos'] ?> em aberto</p>
                    <p class="<?= $c['sem_proximo'] ? 'text-amber-700' : '' ?>"><?= (int)$c['sem_proximo'] ?> sem próximo passo</p>
                    <p class="<?= $c['atrasadas'] ? 'text-red-700' : '' ?>"><?= (int)$c['atrasadas'] ?> atividade(s) atrasada(s)</p>
                    <p><?= (int)$c['parados'] ?> parado(s) há 7+ dias</p>
                </td>
                <td class="px-3 py-3 text-right whitespace-nowrap">
                    <form method="POST" action="trocar_empresa.php">
                        <?= csrf_campo() ?><input type="hidden" name="acao" value="entrar"><input type="hidden" name="empresa_id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="destino" value="dashboard.php">
                        <button class="inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg bg-marca-gold/20 text-marca-golddark hover:bg-marca-gold/30"><i class="fa-solid fa-chart-line"></i> Abrir</button>
                    </form>
                    <a href="mensalidades.php?clinica=<?= (int)$c['id'] ?>" class="inline-block mt-1 text-xs text-slate-500 hover:text-marca-navy">mensalidades</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<p class="text-xs text-slate-400 mt-2">Leads, agendamento, comparecimento e ganho contam os leads que <strong>entraram</strong> no período; receita e fechamentos contam o que foi <strong>fechado</strong> no período. "Operação agora" não depende do período.</p>
<?php endif; ?>
<?php pagina_fim();
