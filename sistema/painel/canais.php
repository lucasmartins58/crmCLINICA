<?php
/*
================================================================
 CANAIS DE AQUISIÇÃO — lista configurável por empresa
 (Instagram, WhatsApp, Indicação, Tráfego pago...). Desativar
 tira o canal dos cadastros novos sem apagar o histórico.
================================================================
*/
require_once __DIR__ . '/_oportunidades.php';
exigir_admin();

$pdo = conectar();
$emp = empresa_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';
    $id   = (int)($_POST['id'] ?? 0);
    $nome = trim($_POST['nome'] ?? '');
    try {
        if ($acao === 'criar' || $acao === 'renomear') {
            if (mb_strlen($nome) < 2) flash('Informe o nome do canal.', false);
            elseif ($acao === 'criar') {
                $pdo->prepare('INSERT INTO canais (empresa_id, nome) VALUES (?, ?)')->execute([$emp, $nome]);
                flash("Canal \"$nome\" criado.");
            } else {
                $pdo->prepare('UPDATE canais SET nome = ? WHERE id = ? AND empresa_id = ?')->execute([$nome, $id, $emp]);
                flash('Canal renomeado.');
            }
        }
    } catch (PDOException $ex) {
        flash('Já existe um canal com esse nome.', false);
    }
    if ($acao === 'alternar') {
        $pdo->prepare('UPDATE canais SET ativo = 1 - ativo WHERE id = ? AND empresa_id = ?')->execute([$id, $emp]);
        flash('Canal atualizado.');
    }
    if ($acao === 'excluir') {
        $st = $pdo->prepare('SELECT COUNT(*) FROM oportunidades WHERE canal_id = ? AND empresa_id = ?');
        $st->execute([$id, $emp]);
        if ($st->fetchColumn() > 0) flash('Esse canal já tem oportunidades. Desative-o em vez de excluir, para não perder o histórico.', false);
        else { $pdo->prepare('DELETE FROM canais WHERE id = ? AND empresa_id = ?')->execute([$id, $emp]); flash('Canal excluído.'); }
    }
    redirecionar('canais.php');
}

$st = $pdo->prepare('SELECT c.*, (SELECT COUNT(*) FROM oportunidades o WHERE o.canal_id = c.id) AS qtd FROM canais c WHERE c.empresa_id = ? ORDER BY c.ativo DESC, c.nome');
$st->execute([$emp]);
$canais = $st->fetchAll();

pagina_inicio('Canais de aquisição', 'canais');
?>
<div class="max-w-2xl">
    <p class="text-sm text-slate-500 mb-4">De onde os leads chegam. Esses canais aparecem no cadastro das oportunidades e nos relatórios por canal.</p>
    <form method="POST" class="flex gap-2 mb-4">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="criar">
        <input name="nome" required placeholder="Novo canal (ex.: TikTok)" class="<?= cls_input() ?>">
        <button class="<?= cls_btn() ?> whitespace-nowrap"><i class="fa-solid fa-plus"></i> Adicionar</button>
    </form>
    <ul class="bg-white rounded-2xl border border-slate-200 divide-y divide-slate-100">
        <?php foreach ($canais as $c): ?>
            <li class="p-3 <?= $c['ativo'] ? '' : 'opacity-50' ?>">
                <form method="POST" class="flex items-center gap-2">
                    <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                    <input name="nome" value="<?= e($c['nome']) ?>" aria-label="Nome do canal" class="<?= cls_input() ?>">
                    <span class="text-xs text-slate-400 whitespace-nowrap w-16 text-right"><?= (int)$c['qtd'] ?> lead(s)</span>
                    <button name="acao" value="renomear" title="Salvar nome" class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-600 flex-shrink-0"><i class="fa-solid fa-check"></i></button>
                    <button name="acao" value="alternar" formnovalidate title="<?= $c['ativo'] ? 'Desativar' : 'Reativar' ?>" class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-600 flex-shrink-0"><i class="fa-solid <?= $c['ativo'] ? 'fa-eye-slash' : 'fa-eye' ?>"></i></button>
                    <button name="acao" value="excluir" formnovalidate title="Excluir" data-confirmar="Excluir o canal <?= e($c['nome']) ?>?" class="w-8 h-8 rounded-lg hover:bg-red-50 text-red-500 flex-shrink-0"><i class="fa-solid fa-trash"></i></button>
                </form>
            </li>
        <?php endforeach; ?>
        <?php if (!$canais): ?><li class="p-4 text-sm text-slate-500">Nenhum canal cadastrado.</li><?php endif; ?>
    </ul>
</div>
<?php pagina_fim();
