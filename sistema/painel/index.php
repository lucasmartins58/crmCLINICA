<?php
/*
================================================================
 INÍCIO — resumo da empresa em que se está trabalhando.
 (O Dashboard completo do funil chega na fase 4.)
================================================================
*/
require_once __DIR__ . '/_atividades.php';
exigir_login();

$pdo = conectar();
$emp = empresa_id();

// Agenda do dia: atrasadas + hoje, do usuário (ou sem responsável)
$st = $pdo->prepare('SELECT a.*, o.nome AS lead_nome, o.telefone AS lead_telefone
                       FROM atividades a LEFT JOIN oportunidades o ON o.id = a.oportunidade_id
                      WHERE a.empresa_id = ? AND a.concluida = 0 AND a.data <= CURDATE()
                        AND (a.responsavel_id = ? OR a.responsavel_id IS NULL)
                      ORDER BY a.data, a.hora IS NULL, a.hora LIMIT 8');
$st->execute([$emp, $_SESSION['uid']]);
$agenda = $st->fetchAll();

$q = function ($sql, $par = []) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($par); return $st->fetchColumn(); };
$qtdProdutos = (int)$q('SELECT COUNT(*) FROM produtos WHERE empresa_id = ? AND ativo = 1', [$emp]);
$qtdEquipe   = (int)$q('SELECT COUNT(*) FROM usuarios WHERE empresa_id = ? AND ativo = 1', [$emp]);
$emAberto    = (int)$q("SELECT COUNT(*) FROM oportunidades WHERE empresa_id = ? AND etapa NOT IN ('fechado','perdido')", [$emp]);
$leadsMes    = (int)$q("SELECT COUNT(*) FROM oportunidades WHERE empresa_id = ? AND entrada_em >= ?", [$emp, date('Y-m-01')]);
$receitaMes  = (float)$q("SELECT COALESCE(SUM(valor_total),0) FROM oportunidades WHERE empresa_id = ? AND etapa = 'fechado' AND fechado_em >= ?", [$emp, date('Y-m-01')]);

$agencia = contexto_eh_agencia() && eh_super();
if ($agencia) {
    $qtdClinicas = (int)$q("SELECT COUNT(*) FROM empresas WHERE tipo = 'clinica' AND status = 'ativa'");
    $mrr         = (float)$q("SELECT COALESCE(SUM(mensalidade),0) FROM empresas WHERE tipo = 'clinica' AND status = 'ativa'");
    // Mensalidades em aberto: atrasadas primeiro, depois as que vencem nos próximos 15 dias
    $vencimentos = $pdo->query("SELECT e.nome, c.empresa_id, c.valor, c.vencimento, c.competencia FROM cobrancas c JOIN empresas e ON e.id = c.empresa_id
                                 WHERE c.status = 'aberta' AND c.vencimento <= CURDATE() + INTERVAL 15 DAY
                                 ORDER BY c.vencimento, e.nome LIMIT 8")->fetchAll();
    $qtdAtrasadas = (int)$q("SELECT COUNT(*) FROM cobrancas WHERE status = 'aberta' AND vencimento < CURDATE()");
}

$primeiroNome = explode(' ', trim($_SESSION['nome'] ?? ''))[0];
pagina_inicio('Olá, ' . $primeiroNome . '!', 'inicio');

$card = function ($rotulo, $valor, $icone, $link = null) { ?>
    <<?= $link ? 'a href="' . $link . '"' : 'div' ?> class="bg-white rounded-2xl border border-slate-200 p-5 flex items-center gap-4 <?= $link ? 'hover:border-marca-gold transition' : '' ?>">
        <div class="w-12 h-12 rounded-xl bg-marca-gold/15 text-marca-golddark flex items-center justify-center text-xl flex-shrink-0"><i class="<?= $icone ?>"></i></div>
        <div><p class="text-xs text-slate-500 uppercase tracking-wide"><?= e($rotulo) ?></p><p class="text-2xl font-extrabold text-marca-navy"><?= e($valor) ?></p></div>
    </<?= $link ? 'a' : 'div' ?>>
<?php };
?>
<p class="text-slate-500 -mt-3 mb-6">Você está em <strong class="text-marca-navy"><?= e(empresa_nome()) ?></strong>.</p>

<div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
    <?php if ($agencia): ?>
        <?php $card('Clínicas ativas', $qtdClinicas, 'fa-solid fa-hospital', 'clinicas.php'); ?>
        <?php $card('Receita mensal', brl($mrr), 'fa-solid fa-sack-dollar', 'clinicas.php'); ?>
    <?php endif; ?>
    <?php $card('Leads no mês', $leadsMes, 'fa-solid fa-user-plus', 'oportunidades.php?v=lista&mes=' . date('Y-m')); ?>
    <?php $card('Em aberto no funil', $emAberto, 'fa-solid fa-filter-circle-dollar', 'oportunidades.php?v=kanban'); ?>
    <?php $card('Fechado no mês', brl($receitaMes), 'fa-solid fa-trophy', 'oportunidades.php?v=lista&etapa=fechado'); ?>
    <?php if (!$agencia) $card('Produtos ativos', $qtdProdutos, 'fa-solid fa-syringe', 'produtos.php'); ?>
</div>

<div class="grid lg:grid-cols-2 gap-6">
    <section class="bg-white rounded-2xl border border-slate-200 p-5">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-display font-extrabold text-marca-navy"><i class="fa-solid fa-calendar-check text-marca-gold mr-1"></i> Minha agenda de hoje</h2>
            <a href="atividades.php?v=lista" class="text-xs text-slate-500 hover:text-marca-navy">ver tudo →</a>
        </div>
        <?php if (!$agenda): ?>
            <p class="text-sm text-slate-500">Nada pendente para hoje. <i class="fa-solid fa-mug-hot text-slate-300"></i></p>
        <?php else: ?>
            <ul class="divide-y divide-slate-100 text-sm">
                <?php foreach ($agenda as $a): $t = TIPOS_ATIVIDADE[$a['tipo']]; $atr = situacao_atividade($a) === 'atrasada'; ?>
                    <li class="py-2 flex items-center gap-3">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center text-white text-xs flex-shrink-0" style="background:<?= $t[2] ?>"><i class="<?= $t[1] ?>"></i></span>
                        <span class="flex-1 min-w-0">
                            <a href="<?= $a['oportunidade_id'] ? 'oportunidade.php?id=' . (int)$a['oportunidade_id'] . '#atividades' : 'atividades.php' ?>" class="font-semibold hover:underline truncate block"><?= e($a['titulo']) ?></a>
                            <span class="text-xs text-slate-500"><?= $a['lead_nome'] ? e($a['lead_nome']) . ' · ' . e($a['lead_telefone']) : 'Tarefa interna' ?></span>
                        </span>
                        <span class="text-xs whitespace-nowrap <?= $atr ? 'text-red-600 font-semibold' : 'text-slate-500' ?>"><?= $a['data'] < date('Y-m-d') ? quando_atividade($a) : ($a['hora'] ? substr($a['hora'], 0, 5) : 'hoje') ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <?php if ($agencia): ?>
    <section class="bg-white rounded-2xl border border-slate-200 p-5">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-display font-extrabold text-marca-navy"><i class="fa-solid fa-file-invoice-dollar text-marca-gold mr-1"></i> Mensalidades a receber</h2>
            <a href="mensalidades.php" class="text-xs text-slate-500 hover:text-marca-navy">ver tudo →</a>
        </div>
        <?php if ($qtdAtrasadas): ?>
            <p class="text-sm font-semibold mb-2" style="color:#d03b3b"><i class="fa-solid fa-triangle-exclamation"></i> <?= $qtdAtrasadas ?> mensalidade(s) atrasada(s)</p>
        <?php endif; ?>
        <?php if (!$vencimentos): ?>
            <p class="text-sm text-slate-500">Nenhuma mensalidade vencendo nos próximos 15 dias.</p>
        <?php else: ?>
            <ul class="divide-y divide-slate-100 text-sm">
                <?php foreach ($vencimentos as $v): $atr = $v['vencimento'] < date('Y-m-d'); ?>
                    <li class="py-2 flex justify-between gap-3">
                        <a href="mensalidades.php?clinica=<?= (int)$v['empresa_id'] ?>" class="hover:underline"><span class="tabular-nums <?= $atr ? 'font-semibold' : 'text-slate-500' ?>" style="<?= $atr ? 'color:#d03b3b' : '' ?>"><?= date('d/m', strtotime($v['vencimento'])) ?></span> · <?= e($v['nome']) ?></a>
                        <strong class="tabular-nums"><?= brl($v['valor']) ?></strong></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php
    // Funil agora: quantos negócios em aberto por etapa (e o valor em orçamento)
    $st = $pdo->prepare("SELECT etapa, COUNT(*) n, COALESCE(SUM(valor_total), 0) v FROM oportunidades
                          WHERE empresa_id = ? AND etapa NOT IN ('fechado','perdido') GROUP BY etapa");
    $st->execute([$emp]);
    $agora = []; foreach ($st->fetchAll() as $r) $agora[$r['etapa']] = $r;
    $maxN = max(1, max(array_map('intval', array_column($agora, 'n')) ?: [1])); ?>
    <section class="bg-white rounded-2xl border border-slate-200 p-5">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-display font-extrabold text-marca-navy"><i class="fa-solid fa-filter-circle-dollar text-marca-gold mr-1"></i> Funil agora</h2>
            <a href="oportunidades.php?v=kanban" class="text-xs text-slate-500 hover:text-marca-navy">abrir funil →</a>
        </div>
        <ul class="space-y-2.5 text-sm">
            <?php foreach (ETAPAS as $k => $et): if (in_array($k, ['fechado', 'perdido'], true)) continue;
                $n = (int)($agora[$k]['n'] ?? 0); $v = (float)($agora[$k]['v'] ?? 0); ?>
                <li>
                    <a href="oportunidades.php?v=lista&etapa=<?= $k ?>" class="flex justify-between hover:underline"><span><?= e($et[0]) ?></span>
                        <span class="tabular-nums"><strong><?= $n ?></strong><?= $v > 0 ? ' <span class="text-slate-500">· ' . brl($v) . '</span>' : '' ?></span></a>
                    <div class="mt-1 h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full" style="width:<?= $n / $maxN * 100 ?>%;background:<?= $et[1] ?>"></div></div>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
</div>
<?php pagina_fim();
