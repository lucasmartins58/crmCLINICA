<?php
/*
================================================================
 MENSALIDADES — controle do que cada clínica paga à agência
 (exclusivo da administração da agência)
================================================================
 - Uma cobrança por clínica por mês (competência), gerada a partir
   do contrato (valor e dia de vencimento em "Clínicas clientes")
 - Marcar como paga (data, valor, forma), desfazer, editar, cancelar
 - Atrasadas de qualquer mês aparecem em destaque
 - Lembrete por WhatsApp com a mensagem pronta
 - ?clinica=ID mostra o histórico de uma clínica
================================================================
*/
require_once __DIR__ . '/_dashboard.php';   // MESES_PT, fmt_num
exigir_super();

$pdo = conectar();
$FORMAS = ['Pix', 'Boleto', 'Cartão', 'Transferência', 'Dinheiro'];
$hoje = date('Y-m-d');

/** Situação da cobrança: [chave, rótulo, classes, ícone]. */
function situacao_cobranca($c) {
    if ($c['status'] === 'paga')      return ['paga', 'Paga', 'bg-emerald-100 text-emerald-800', 'fa-circle-check'];
    if ($c['status'] === 'cancelada') return ['cancelada', 'Cancelada', 'bg-slate-200 text-slate-600', 'fa-ban'];
    $dias = (int)floor((strtotime(date('Y-m-d')) - strtotime($c['vencimento'])) / 86400);
    if ($dias > 0)  return ['atrasada', "Atrasada há $dias dia" . ($dias > 1 ? 's' : ''), 'bg-red-100 text-red-800', 'fa-triangle-exclamation'];
    if ($dias === 0) return ['hoje', 'Vence hoje', 'bg-amber-100 text-amber-800', 'fa-clock'];
    return ['aberta', 'Em aberto', 'bg-sky-100 text-sky-800', 'fa-hourglass-half'];
}
function rotulo_competencia($comp) { return mb_substr(MESES_PT[(int)substr($comp, 5)], 0, 3) . '/' . substr($comp, 0, 4); }

/** Mensagem de WhatsApp pronta para a clínica. */
function link_cobranca($c) {
    $tel = preg_replace('/\D/', '', (string)$c['telefone']);
    if ($tel === '') return null;
    if (strlen($tel) <= 11) $tel = '55' . $tel;
    // Primeiro nome, mantendo o título junto ("Dr. João", "Dra. Amanda")
    $partes = preg_split('/\s+/', trim((string)$c['responsavel']));
    $nome = $partes[0] === '' ? 'tudo bem'
          : (preg_match('/^(dr|dra|sr|sra)\.?$/i', $partes[0]) && isset($partes[1]) ? $partes[0] . ' ' . $partes[1] : $partes[0]);
    $atrasada = $c['status'] === 'aberta' && $c['vencimento'] < date('Y-m-d');
    $msg = "Olá, $nome! Aqui é da agência. " . ($atrasada
        ? 'Notamos que a mensalidade de ' . rotulo_competencia($c['competencia']) . ' (' . brl($c['valor']) . ', vencida em ' . date('d/m', strtotime($c['vencimento'])) . ') ainda consta em aberto. Se já pagou, pode nos enviar o comprovante?'
        : 'Passando para lembrar da mensalidade de ' . rotulo_competencia($c['competencia']) . ', no valor de ' . brl($c['valor']) . ', com vencimento em ' . date('d/m', strtotime($c['vencimento'])) . '.')
        . ' Qualquer dúvida, estamos à disposição!';
    return 'https://wa.me/' . $tel . '?text=' . rawurlencode($msg);
}

/** Cria as cobranças da competência para clínicas ATIVAS com mensalidade > 0 que ainda não têm. Devolve quantas criou. */
function gerar_cobrancas($pdo, $comp) {
    $st = $pdo->prepare("SELECT e.id, e.mensalidade, e.dia_vencimento FROM empresas e
                          WHERE e.tipo = 'clinica' AND e.status = 'ativa' AND e.mensalidade > 0
                            AND (e.inicio_contrato IS NULL OR e.inicio_contrato <= LAST_DAY(?))
                            AND NOT EXISTS (SELECT 1 FROM cobrancas c WHERE c.empresa_id = e.id AND c.competencia = ?)");
    $st->execute([$comp . '-01', $comp]);
    $ins = $pdo->prepare('INSERT INTO cobrancas (empresa_id, competencia, valor, vencimento, registrado_por) VALUES (?,?,?,?,?)');
    $n = 0;
    foreach ($st->fetchAll() as $e) {
        $dia = min((int)($e['dia_vencimento'] ?: 10), (int)date('t', strtotime($comp . '-01')));
        $ins->execute([$e['id'], $comp, $e['mensalidade'], $comp . '-' . str_pad($dia, 2, '0', STR_PAD_LEFT), $_SESSION['uid']]);
        $n++;
    }
    return $n;
}

// ---------------------------------------------------------------
// FILTROS
// ---------------------------------------------------------------
$comp = preg_match('/^\d{4}-\d{2}$/', $_GET['mes'] ?? '') ? $_GET['mes'] : date('Y-m');
$clinicaId = (int)($_GET['clinica'] ?? 0);
$clinica = null;
if ($clinicaId) {
    $st = $pdo->prepare("SELECT * FROM empresas WHERE id = ? AND tipo = 'clinica'");
    $st->execute([$clinicaId]);
    $clinica = $st->fetch() ?: null;
}
$aqui = 'mensalidades.php?' . ($clinica ? 'clinica=' . $clinica['id'] : 'mes=' . $comp);

// ---------------------------------------------------------------
// AÇÕES
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';
    if ($acao === 'gerar') {
        $n = gerar_cobrancas($pdo, $comp);
        flash($n ? "$n cobrança(s) de " . rotulo_competencia($comp) . ' gerada(s).' : 'Nenhuma cobrança nova: todas as clínicas ativas já têm a de ' . rotulo_competencia($comp) . '.');
        redirecionar($aqui);
    }
    $st = $pdo->prepare('SELECT c.*, e.nome FROM cobrancas c JOIN empresas e ON e.id = c.empresa_id WHERE c.id = ?');
    $st->execute([(int)($_POST['id'] ?? 0)]);
    $c = $st->fetch();
    if (!$c) { flash('Cobrança não encontrada.', false); redirecionar($aqui); }

    if ($acao === 'pagar') {
        $data  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['pago_em'] ?? '') ? $_POST['pago_em'] : $hoje;
        $valor = trim($_POST['valor_pago'] ?? '') === '' ? (float)$c['valor'] : valor_br($_POST['valor_pago']);
        $forma = in_array($_POST['forma_pagamento'] ?? '', $FORMAS, true) ? $_POST['forma_pagamento'] : null;
        $pdo->prepare("UPDATE cobrancas SET status = 'paga', pago_em = ?, valor_pago = ?, forma_pagamento = ?, registrado_por = ? WHERE id = ?")
            ->execute([$data, $valor, $forma, $_SESSION['uid'], $c['id']]);
        flash("Pagamento de {$c['nome']} (" . rotulo_competencia($c['competencia']) . ') registrado: ' . brl($valor) . '.');
    } elseif ($acao === 'desfazer' || $acao === 'reabrir') {
        $pdo->prepare("UPDATE cobrancas SET status = 'aberta', pago_em = NULL, valor_pago = NULL, forma_pagamento = NULL WHERE id = ?")->execute([$c['id']]);
        flash('Cobrança de ' . $c['nome'] . ' voltou para em aberto.');
    } elseif ($acao === 'cancelar') {
        $pdo->prepare("UPDATE cobrancas SET status = 'cancelada' WHERE id = ?")->execute([$c['id']]);
        flash('Cobrança de ' . $c['nome'] . ' cancelada.');
    } elseif ($acao === 'editar') {
        $venc = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['vencimento'] ?? '') ? $_POST['vencimento'] : $c['vencimento'];
        $valor = valor_br($_POST['valor'] ?? $c['valor']);
        if ($valor <= 0) { flash('Informe um valor maior que zero.', false); redirecionar($aqui); }
        $pdo->prepare('UPDATE cobrancas SET valor = ?, vencimento = ?, observacao = ? WHERE id = ?')
            ->execute([$valor, $venc, trim($_POST['observacao'] ?? '') ?: null, $c['id']]);
        flash('Cobrança de ' . $c['nome'] . ' atualizada.');
    }
    redirecionar($aqui);
}

// ---------------------------------------------------------------
// DADOS
// ---------------------------------------------------------------
$sqlBase = 'SELECT c.*, e.nome, e.telefone, e.responsavel, e.status AS clinica_status FROM cobrancas c JOIN empresas e ON e.id = c.empresa_id';
if ($clinica) {
    $st = $pdo->prepare("$sqlBase WHERE c.empresa_id = ? ORDER BY c.competencia DESC");
    $st->execute([$clinica['id']]);
} else {
    $st = $pdo->prepare("$sqlBase WHERE c.competencia = ? ORDER BY FIELD(c.status, 'aberta', 'paga', 'cancelada'), c.vencimento, e.nome");
    $st->execute([$comp]);
}
$cobrancas = $st->fetchAll();

$validas  = array_filter($cobrancas, function ($c) { return $c['status'] !== 'cancelada'; });
$previsto = array_sum(array_column($validas, 'valor'));
$recebido = array_sum(array_map(function ($c) { return $c['status'] === 'paga' ? (float)$c['valor_pago'] : 0; }, $cobrancas));
$abertas  = array_filter($cobrancas, function ($c) { return $c['status'] === 'aberta'; });
$atrasadas = array_filter($abertas, function ($c) use ($hoje) { return $c['vencimento'] < $hoje; });
$emAberto = array_sum(array_column($abertas, 'valor')) - array_sum(array_column($atrasadas, 'valor'));
$qtdPagas = count(array_filter($cobrancas, function ($c) { return $c['status'] === 'paga'; }));

// Clínicas ativas ainda sem cobrança nesta competência
$faltam = 0;
if (!$clinica) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM empresas e WHERE e.tipo = 'clinica' AND e.status = 'ativa' AND e.mensalidade > 0
                           AND (e.inicio_contrato IS NULL OR e.inicio_contrato <= LAST_DAY(?))
                           AND NOT EXISTS (SELECT 1 FROM cobrancas c WHERE c.empresa_id = e.id AND c.competencia = ?)");
    $st->execute([$comp . '-01', $comp]);
    $faltam = (int)$st->fetchColumn();
}

// Atrasadas de OUTROS meses (inadimplência acumulada)
$st = $pdo->prepare("$sqlBase WHERE c.status = 'aberta' AND c.vencimento < CURDATE() AND c.competencia <> ? ORDER BY c.vencimento");
$st->execute([$clinica ? '' : $comp]);
$outrasAtrasadas = $clinica ? [] : $st->fetchAll();

$competencias = [];
for ($i = -12; $i <= 2; $i++) { $t = strtotime(date('Y-m-01') . " $i months"); $competencias[date('Y-m', $t)] = ucfirst(MESES_PT[(int)date('n', $t)]) . ' ' . date('Y', $t); }
krsort($competencias);

pagina_inicio($clinica ? 'Mensalidades — ' . $clinica['nome'] : 'Mensalidades', 'mensalidades');

/** Linha da tabela de cobranças. $mostrarClinica: true na visão do mês; false no histórico. */
function linha_cobranca($c, $mostrarClinica, $aqui) {
    $s = situacao_cobranca($c);
    $wa = $c['status'] === 'aberta' ? link_cobranca($c) : null; ?>
    <tr class="<?= $c['status'] === 'cancelada' ? 'opacity-50' : '' ?>">
        <td class="px-4 py-3">
            <?php if ($mostrarClinica): ?>
                <a href="mensalidades.php?clinica=<?= (int)$c['empresa_id'] ?>" class="font-semibold hover:underline" title="Ver histórico da clínica"><?= e($c['nome']) ?></a>
                <?= $c['clinica_status'] !== 'ativa' ? '<span class="text-xs text-slate-400">(' . e($c['clinica_status']) . ')</span>' : '' ?>
            <?php else: ?>
                <span class="font-semibold"><?= e(ucfirst(rotulo_competencia($c['competencia']))) ?></span>
            <?php endif; ?>
            <?php if ($c['observacao']): ?><p class="text-xs text-slate-500"><?= e($c['observacao']) ?></p><?php endif; ?>
        </td>
        <td class="px-4 py-3 text-right font-semibold tabular-nums whitespace-nowrap"><?= brl($c['valor']) ?></td>
        <td class="px-4 py-3 tabular-nums whitespace-nowrap"><?= date('d/m/Y', strtotime($c['vencimento'])) ?></td>
        <td class="px-4 py-3">
            <span class="inline-flex items-center gap-1 text-xs font-semibold px-2 py-1 rounded-full <?= $s[2] ?>"><i class="fa-solid <?= $s[3] ?>"></i> <?= e($s[1]) ?></span>
            <?php if ($c['status'] === 'paga'): ?>
                <p class="text-xs text-slate-500 mt-1"><?= date('d/m', strtotime($c['pago_em'])) ?> · <?= brl($c['valor_pago']) ?><?= $c['forma_pagamento'] ? ' · ' . e($c['forma_pagamento']) : '' ?></p>
            <?php endif; ?>
        </td>
        <td class="px-4 py-3 text-right whitespace-nowrap">
            <?php if ($c['status'] === 'aberta'): ?>
                <button onclick='abrirPagamento(<?= e(json_encode(['id' => $c['id'], 'nome' => $c['nome'], 'comp' => rotulo_competencia($c['competencia']), 'valor' => number_format($c['valor'], 2, ',', '.')])) ?>)'
                        class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white"><i class="fa-solid fa-check"></i> Recebido</button>
                <?php if ($wa): ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener" title="Enviar lembrete por WhatsApp" class="inline-flex items-center justify-center w-8 h-8 rounded-lg hover:bg-emerald-50 text-emerald-600 align-middle"><i class="fa-brands fa-whatsapp text-lg"></i></a><?php endif; ?>
                <button title="Editar valor/vencimento" onclick='abrirEdicao(<?= e(json_encode(['id' => $c['id'], 'nome' => $c['nome'], 'valor' => number_format($c['valor'], 2, ',', '.'), 'vencimento' => $c['vencimento'], 'observacao' => $c['observacao']])) ?>)' class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-600"><i class="fa-solid fa-pen"></i></button>
            <?php endif; ?>
            <form method="POST" class="inline"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                <?php if ($c['status'] === 'paga'): ?>
                    <button name="acao" value="desfazer" data-confirmar="Desfazer o pagamento de <?= e($c['nome']) ?>? A cobrança volta para em aberto." class="text-xs px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200"><i class="fa-solid fa-rotate-left"></i> Desfazer</button>
                <?php elseif ($c['status'] === 'cancelada'): ?>
                    <button name="acao" value="reabrir" class="text-xs px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200"><i class="fa-solid fa-rotate-left"></i> Reativar</button>
                <?php else: ?>
                    <button name="acao" value="cancelar" title="Cancelar cobrança" data-confirmar="Cancelar a cobrança de <?= e($c['nome']) ?>? (ex.: mês de cortesia)" class="w-8 h-8 rounded-lg hover:bg-red-50 text-red-500"><i class="fa-solid fa-ban"></i></button>
                <?php endif; ?>
            </form>
        </td>
    </tr>
<?php }
?>

<!-- Navegação -->
<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <?php if ($clinica): ?>
        <a href="mensalidades.php" class="text-sm text-slate-500 hover:text-marca-navy"><i class="fa-solid fa-arrow-left"></i> Todas as clínicas</a>
        <p class="text-sm text-slate-500">Contrato atual: <strong class="text-marca-navy"><?= brl($clinica['mensalidade']) ?></strong>/mês · vence dia <?= (int)($clinica['dia_vencimento'] ?: 10) ?> · <?= e($clinica['status']) ?></p>
    <?php else: ?>
        <form method="GET" class="flex items-center gap-2">
            <a href="?mes=<?= date('Y-m', strtotime($comp . '-01 -1 month')) ?>" class="w-9 h-9 flex items-center justify-center rounded-lg bg-white border border-slate-200 hover:bg-slate-50" title="Mês anterior"><i class="fa-solid fa-chevron-left"></i></a>
            <select name="mes" onchange="this.form.submit()" class="<?= cls_input() ?> !w-auto font-semibold" aria-label="Competência">
                <?php if (!isset($competencias[$comp])): ?><option value="<?= e($comp) ?>" selected><?= e(ucfirst(rotulo_competencia($comp))) ?></option><?php endif; ?>
                <?php foreach ($competencias as $k => $v): ?><option value="<?= $k ?>" <?= $k === $comp ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
            </select>
            <a href="?mes=<?= date('Y-m', strtotime($comp . '-01 +1 month')) ?>" class="w-9 h-9 flex items-center justify-center rounded-lg bg-white border border-slate-200 hover:bg-slate-50" title="Próximo mês"><i class="fa-solid fa-chevron-right"></i></a>
        </form>
        <a href="clinicas.php" class="text-sm text-slate-500 hover:text-marca-navy"><i class="fa-solid fa-hospital"></i> Contratos das clínicas</a>
    <?php endif; ?>
</div>

<?php if ($faltam): ?>
    <form method="POST" class="mb-5 rounded-xl px-4 py-3 text-sm bg-amber-50 text-amber-900 border border-amber-200 flex flex-wrap items-center justify-between gap-3">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="gerar">
        <span><i class="fa-solid fa-circle-info"></i> <strong><?= $faltam ?> clínica(s) ativa(s)</strong> ainda sem a cobrança de <?= e(rotulo_competencia($comp)) ?>. O valor e o vencimento vêm do contrato de cada uma.</span>
        <button class="<?= cls_btn() ?>"><i class="fa-solid fa-file-invoice-dollar"></i> Gerar cobranças de <?= e(rotulo_competencia($comp)) ?></button>
    </form>
<?php endif; ?>

<!-- Resumo -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
    <div class="bg-white rounded-2xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Previsto</p><p class="text-2xl font-extrabold mt-1"><?= brl($previsto) ?></p><p class="text-xs text-slate-500 mt-1"><?= count($validas) ?> cobrança(s)</p></div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Recebido</p><p class="text-2xl font-extrabold mt-1"><?= brl($recebido) ?></p>
        <p class="text-xs mt-1 font-semibold" style="color:#006300"><i class="fa-solid fa-circle-check"></i> <?= $qtdPagas ?> paga(s) · <?= fmt_pct(pct($recebido, $previsto)) ?></p></div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4"><p class="text-xs text-slate-500">A vencer</p><p class="text-2xl font-extrabold mt-1"><?= brl($emAberto) ?></p><p class="text-xs text-slate-500 mt-1"><?= count($abertas) - count($atrasadas) ?> em aberto no prazo</p></div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Atrasado</p><p class="text-2xl font-extrabold mt-1"><?= brl(array_sum(array_column($atrasadas, 'valor'))) ?></p>
        <p class="text-xs mt-1 font-semibold <?= $atrasadas ? '' : 'text-slate-500' ?>" style="<?= $atrasadas ? 'color:#d03b3b' : '' ?>"><?php if ($atrasadas): ?><i class="fa-solid fa-triangle-exclamation"></i> <?php endif; ?><?= count($atrasadas) ?> cobrança(s) vencida(s)</p></div>
</div>

<?php if ($outrasAtrasadas): ?>
<section class="bg-red-50/60 border border-red-200 rounded-2xl p-4 mb-5">
    <h2 class="font-display font-extrabold text-red-800 text-sm mb-2"><i class="fa-solid fa-triangle-exclamation"></i> Atrasadas de outros meses (<?= count($outrasAtrasadas) ?>) · <?= brl(array_sum(array_column($outrasAtrasadas, 'valor'))) ?></h2>
    <div class="overflow-x-auto bg-white rounded-xl border border-red-100">
        <table class="w-full text-sm"><tbody class="divide-y divide-slate-100">
            <?php foreach ($outrasAtrasadas as $c): ?>
                <?php $c['nome'] .= ' · ' . rotulo_competencia($c['competencia']); linha_cobranca($c, true, $aqui); ?>
            <?php endforeach; ?>
        </tbody></table>
    </div>
</section>
<?php endif; ?>

<?php if (!$cobrancas): ?>
    <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-10 text-center text-slate-500">
        <i class="fa-solid fa-file-invoice-dollar text-3xl text-slate-300"></i>
        <p class="mt-3"><?= $clinica ? 'Nenhuma cobrança registrada para esta clínica ainda.' : 'Nenhuma cobrança em ' . e(rotulo_competencia($comp)) . '.' . ($faltam ? ' Use o botão acima para gerar.' : ' Cadastre a mensalidade das clínicas em "Clínicas clientes".') ?></p>
    </div>
<?php else: ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide">
                <tr><th class="text-left px-4 py-3"><?= $clinica ? 'Competência' : 'Clínica' ?></th><th class="text-right px-4 py-3">Valor</th><th class="text-left px-4 py-3">Vencimento</th><th class="text-left px-4 py-3">Situação</th><th class="px-4 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($cobrancas as $c) linha_cobranca($c, !$clinica, $aqui); ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<!-- Modal pagamento -->
<div id="modal-pagar" class="modal hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
    <form method="POST" class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-4">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="pagar"><input type="hidden" name="id">
        <div class="flex items-center justify-between">
            <h2 class="font-display text-lg font-extrabold text-marca-navy">Registrar pagamento</h2>
            <button type="button" data-fechar class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <p class="text-sm text-slate-600" id="pg-desc"></p>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="block text-sm font-semibold mb-1" for="pg-data">Pago em</label><input id="pg-data" type="date" name="pago_em" value="<?= $hoje ?>" max="<?= $hoje ?>" required class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1" for="pg-valor">Valor recebido (R$)</label><input id="pg-valor" name="valor_pago" inputmode="decimal" class="<?= cls_input() ?>"></div>
        </div>
        <div><span class="block text-sm font-semibold mb-1">Forma de pagamento</span>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($FORMAS as $i => $f): ?>
                    <label class="text-sm border border-slate-300 rounded-lg px-3 py-1.5 cursor-pointer has-[:checked]:border-marca-gold has-[:checked]:bg-marca-gold/10 has-[:checked]:font-semibold">
                        <input type="radio" name="forma_pagamento" value="<?= e($f) ?>" <?= $i === 0 ? 'checked' : '' ?> class="sr-only"> <?= e($f) ?></label>
                <?php endforeach; ?>
            </div></div>
        <div class="flex justify-end gap-2">
            <button type="button" data-fechar class="px-4 py-2 text-sm rounded-lg hover:bg-slate-100">Cancelar</button>
            <button class="inline-flex items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-sm px-4 py-2 rounded-lg"><i class="fa-solid fa-check"></i> Confirmar recebimento</button>
        </div>
    </form>
</div>

<!-- Modal edição -->
<div id="modal-editar" class="modal hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
    <form method="POST" class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-4">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="editar"><input type="hidden" name="id">
        <div class="flex items-center justify-between">
            <h2 class="font-display text-lg font-extrabold text-marca-navy" id="ed-tit">Editar cobrança</h2>
            <button type="button" data-fechar class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="block text-sm font-semibold mb-1" for="ed-valor">Valor (R$)</label><input id="ed-valor" name="valor" inputmode="decimal" required class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1" for="ed-venc">Vencimento</label><input id="ed-venc" type="date" name="vencimento" required class="<?= cls_input() ?>"></div>
        </div>
        <div><label class="block text-sm font-semibold mb-1" for="ed-obs">Observação</label><input id="ed-obs" name="observacao" maxlength="255" placeholder="Ex.: desconto de 10% combinado" class="<?= cls_input() ?>"></div>
        <p class="text-xs text-slate-500">Muda só esta cobrança. Para mudar todos os meses seguintes, altere o contrato em "Clínicas clientes".</p>
        <div class="flex justify-end gap-2">
            <button type="button" data-fechar class="px-4 py-2 text-sm rounded-lg hover:bg-slate-100">Cancelar</button>
            <button class="<?= cls_btn() ?>"><i class="fa-solid fa-check"></i> Salvar</button>
        </div>
    </form>
</div>
<script>
function abrirPagamento(c){
    var f = document.querySelector('#modal-pagar form');
    f.id.value = c.id; f.valor_pago.value = c.valor;
    document.getElementById('pg-desc').textContent = c.nome + ' · mensalidade de ' + c.comp + ' · R$ ' + c.valor;
    document.getElementById('modal-pagar').classList.remove('hidden');
}
function abrirEdicao(c){
    var f = document.querySelector('#modal-editar form');
    f.id.value = c.id; f.valor.value = c.valor; f.vencimento.value = c.vencimento; f.observacao.value = c.observacao || '';
    document.getElementById('ed-tit').textContent = 'Editar cobrança · ' + c.nome;
    document.getElementById('modal-editar').classList.remove('hidden');
}
</script>
<?php pagina_fim();
