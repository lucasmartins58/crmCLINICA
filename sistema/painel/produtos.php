<?php
/*
================================================================
 PRODUTOS — catálogo de procedimentos da empresa atual
 (na agência: os planos/serviços que ela vende às clínicas)
================================================================
 Campos: nome, código (opcional), categoria, se vende em unidades
 e o preço da unidade. Mais à frente cada oportunidade vai receber
 os produtos vendidos (quantidade × preço) e alimentar o dashboard.
 Admin cadastra/edita; atendente só consulta.
================================================================
*/
require_once __DIR__ . '/_app.php';
exigir_login();

$pdo   = conectar();
$emp   = empresa_id();
$admin = eh_admin();

/** Confere se a categoria é da empresa atual (ou devolve null). */
function categoria_valida($pdo, $id, $emp) {
    if (!$id) return null;
    $st = $pdo->prepare('SELECT id FROM categorias_produto WHERE id = ? AND empresa_id = ?');
    $st->execute([$id, $emp]);
    return $st->fetchColumn() ? (int)$id : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$admin) { flash('Só administradores podem alterar o catálogo.', false); redirecionar('produtos.php'); }
    $acao = $_POST['acao'] ?? '';
    $id   = (int)($_POST['id'] ?? 0);
    $volta = 'produtos.php';

    if ($acao === 'salvar') {
        $nome   = trim($_POST['nome'] ?? '');
        $codigo = trim($_POST['codigo'] ?? '') ?: null;
        $cat    = categoria_valida($pdo, (int)($_POST['categoria_id'] ?? 0), $emp);
        $unid   = (int)!empty($_POST['vende_em_unidades']);
        $preco  = valor_br($_POST['preco'] ?? '');
        $ativo  = (int)!empty($_POST['ativo']);

        if (mb_strlen($nome) < 2)  flash('Informe o nome do produto.', false);
        elseif ($preco < 0)        flash('O preço não pode ser negativo.', false);
        elseif ($id) {
            $pdo->prepare('UPDATE produtos SET nome=?, codigo=?, categoria_id=?, vende_em_unidades=?, preco=?, ativo=? WHERE id=? AND empresa_id=?')
                ->execute([$nome, $codigo, $cat, $unid, $preco, $ativo, $id, $emp]);
            flash("Produto \"$nome\" atualizado.");
        } else {
            $pdo->prepare('INSERT INTO produtos (empresa_id, nome, codigo, categoria_id, vende_em_unidades, preco, ativo) VALUES (?,?,?,?,?,?,?)')
                ->execute([$emp, $nome, $codigo, $cat, $unid, $preco, $ativo]);
            flash("Produto \"$nome\" cadastrado.");
        }
    }

    if ($acao === 'excluir') {
        $pdo->prepare('DELETE FROM produtos WHERE id = ? AND empresa_id = ?')->execute([$id, $emp]);
        flash('Produto excluído.');
    }

    // ---- Categorias ----
    if ($acao === 'cat_criar' || $acao === 'cat_renomear') {
        $nome = trim($_POST['cat_nome'] ?? '');
        $volta = 'produtos.php?categorias=1';
        if (mb_strlen($nome) < 2) flash('Informe o nome da categoria.', false);
        else {
            try {
                if ($acao === 'cat_criar') {
                    $pdo->prepare('INSERT INTO categorias_produto (empresa_id, nome) VALUES (?, ?)')->execute([$emp, $nome]);
                    flash("Categoria \"$nome\" criada.");
                } else {
                    $pdo->prepare('UPDATE categorias_produto SET nome = ? WHERE id = ? AND empresa_id = ?')->execute([$nome, $id, $emp]);
                    flash('Categoria renomeada.');
                }
            } catch (PDOException $ex) {
                flash('Já existe uma categoria com esse nome.', false);
            }
        }
    }
    if ($acao === 'cat_excluir') {
        $pdo->prepare('DELETE FROM categorias_produto WHERE id = ? AND empresa_id = ?')->execute([$id, $emp]);
        flash('Categoria excluída. Os produtos dela ficaram sem categoria.');
        $volta = 'produtos.php?categorias=1';
    }
    redirecionar($volta);
}

// ---- Filtros ----
$busca     = trim($_GET['q'] ?? '');
$filtroCat = (int)($_GET['cat'] ?? 0);
$inativos  = !empty($_GET['inativos']);

$st = $pdo->prepare('SELECT c.id, c.nome, (SELECT COUNT(*) FROM produtos p WHERE p.categoria_id = c.id) AS qtd
                       FROM categorias_produto c WHERE c.empresa_id = ? ORDER BY c.nome');
$st->execute([$emp]);
$categorias = $st->fetchAll();

$sql = 'SELECT p.*, c.nome AS categoria FROM produtos p LEFT JOIN categorias_produto c ON c.id = p.categoria_id WHERE p.empresa_id = ?';
$par = [$emp];
if (!$inativos)       { $sql .= ' AND p.ativo = 1'; }
if ($filtroCat === -1){ $sql .= ' AND p.categoria_id IS NULL'; }
elseif ($filtroCat)   { $sql .= ' AND p.categoria_id = ?'; $par[] = $filtroCat; }
if ($busca !== '')    { $sql .= ' AND (p.nome LIKE ? OR p.codigo LIKE ?)'; $par[] = "%$busca%"; $par[] = "%$busca%"; }
$sql .= ' ORDER BY p.ativo DESC, c.nome IS NULL, c.nome, p.nome';
$st = $pdo->prepare($sql);
$st->execute($par);
$produtos = $st->fetchAll();

$titulo = contexto_eh_agencia() ? 'Planos e serviços' : 'Produtos e procedimentos';
pagina_inicio($titulo, 'produtos');
?>
<form method="GET" class="flex flex-wrap items-end gap-3 mb-4">
    <div class="flex-1 min-w-[12rem] max-w-sm">
        <label class="block text-xs font-semibold text-slate-500 mb-1">Buscar</label>
        <input type="search" name="q" value="<?= e($busca) ?>" placeholder="Nome ou código..." class="<?= cls_input() ?>">
    </div>
    <div>
        <label class="block text-xs font-semibold text-slate-500 mb-1">Categoria</label>
        <select name="cat" class="<?= cls_input() ?>" onchange="this.form.submit()">
            <option value="0">Todas</option>
            <?php foreach ($categorias as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $filtroCat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?>
            <option value="-1" <?= $filtroCat === -1 ? 'selected' : '' ?>>Sem categoria</option>
        </select>
    </div>
    <label class="flex items-center gap-2 text-sm pb-2"><input type="checkbox" name="inativos" value="1" <?= $inativos ? 'checked' : '' ?> onchange="this.form.submit()" class="w-4 h-4"> Mostrar inativos</label>
    <button class="px-4 py-2 text-sm rounded-lg bg-white border border-slate-300 hover:bg-slate-50"><i class="fa-solid fa-magnifying-glass"></i> Filtrar</button>
    <?php if ($admin): ?>
        <div class="ml-auto flex gap-2">
            <button type="button" data-abrir="modal-categorias" class="px-4 py-2 text-sm rounded-lg bg-white border border-slate-300 hover:bg-slate-50"><i class="fa-solid fa-tags"></i> Categorias</button>
            <button type="button" data-abrir="modal-produto" onclick="formProduto(null)" class="<?= cls_btn() ?>"><i class="fa-solid fa-plus"></i> Novo produto</button>
        </div>
    <?php endif; ?>
</form>

<p class="text-sm text-slate-500 mb-3"><?= count($produtos) ?> produto(s) encontrado(s).</p>

<?php if (!$produtos): ?>
    <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-10 text-center text-slate-500">
        <i class="fa-solid fa-syringe text-3xl text-slate-300"></i>
        <p class="mt-3"><?= ($busca || $filtroCat) ? 'Nenhum produto com esse filtro.' : 'Nenhum produto cadastrado ainda.' ?></p>
    </div>
<?php else: ?>
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide">
            <tr><th class="text-left px-4 py-3">Produto</th><th class="text-left px-4 py-3">Código</th><th class="text-left px-4 py-3">Categoria</th><th class="text-left px-4 py-3">Venda</th><th class="text-right px-4 py-3">Preço</th><?php if ($admin): ?><th class="px-4 py-3"></th><?php endif; ?></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($produtos as $p): ?>
            <tr class="<?= $p['ativo'] ? '' : 'opacity-50' ?>">
                <td class="px-4 py-3 font-semibold"><?= e($p['nome']) ?><?= $p['ativo'] ? '' : ' <span class="text-xs font-normal text-slate-500">(inativo)</span>' ?></td>
                <td class="px-4 py-3 text-slate-500"><?= e($p['codigo'] ?: '—') ?></td>
                <td class="px-4 py-3"><?= $p['categoria'] ? '<span class="text-xs font-semibold px-2 py-1 rounded-full bg-marca-gold/15 text-marca-golddark">' . e($p['categoria']) . '</span>' : '<span class="text-slate-400">—</span>' ?></td>
                <td class="px-4 py-3 text-xs text-slate-500"><?= $p['vende_em_unidades'] ? 'Por unidade' : 'Valor fechado' ?></td>
                <td class="px-4 py-3 text-right font-semibold whitespace-nowrap"><?= brl($p['preco']) ?><?= $p['vende_em_unidades'] ? '<span class="text-xs font-normal text-slate-400"> /un.</span>' : '' ?></td>
                <?php if ($admin): ?>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <button title="Editar" data-abrir="modal-produto" onclick='formProduto(<?= e(json_encode($p)) ?>)' class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-600"><i class="fa-solid fa-pen"></i></button>
                    <form method="POST" class="inline">
                        <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                        <button name="acao" value="excluir" title="Excluir" data-confirmar="Excluir o produto <?= e($p['nome']) ?>? Se ele já foi vendido, prefira desativá-lo." class="w-8 h-8 rounded-lg hover:bg-red-50 text-red-500"><i class="fa-solid fa-trash"></i></button>
                    </form>
                </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php if ($admin): ?>
<!-- Modal produto -->
<div id="modal-produto" class="modal hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
    <form method="POST" class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6 space-y-4">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="salvar"><input type="hidden" name="id" value="0">
        <div class="flex items-center justify-between">
            <h2 class="font-display text-lg font-extrabold text-marca-navy" id="tit-produto">Novo produto</h2>
            <button type="button" data-fechar class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <div class="grid sm:grid-cols-3 gap-3">
            <div class="sm:col-span-2"><label class="block text-sm font-semibold mb-1">Nome *</label><input name="nome" required placeholder="Ex.: Botox, Preenchimento Labial..." class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1">Código</label><input name="codigo" class="<?= cls_input() ?>"></div>
            <div class="sm:col-span-2"><label class="block text-sm font-semibold mb-1">Categoria</label>
                <select name="categoria_id" class="<?= cls_input() ?>">
                    <option value="0">— Sem categoria —</option>
                    <?php foreach ($categorias as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['nome']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div><label class="block text-sm font-semibold mb-1" id="rot-preco">Preço da unidade (R$)</label><input name="preco" inputmode="decimal" placeholder="0,00" class="<?= cls_input() ?>"></div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="vende_em_unidades" value="1" class="w-4 h-4" onchange="rotuloPreco(this.checked)"> Vende em unidades (ex.: ml, seringa, sessão)</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="ativo" value="1" class="w-4 h-4"> Ativo (aparece para venda)</label>
        <div class="flex justify-end gap-2 pt-2">
            <button type="button" data-fechar class="px-4 py-2 text-sm rounded-lg hover:bg-slate-100">Cancelar</button>
            <button class="<?= cls_btn() ?>"><i class="fa-solid fa-check"></i> Salvar</button>
        </div>
    </form>
</div>

<!-- Modal categorias -->
<div id="modal-categorias" class="modal <?= !empty($_GET['categorias']) ? '' : 'hidden' ?> fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-display text-lg font-extrabold text-marca-navy">Categorias</h2>
            <button type="button" data-fechar class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <form method="POST" class="flex gap-2 mb-4">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="cat_criar">
            <input name="cat_nome" required placeholder="Nova categoria..." class="<?= cls_input() ?>">
            <button class="<?= cls_btn() ?>"><i class="fa-solid fa-plus"></i></button>
        </form>
        <ul class="divide-y divide-slate-100 max-h-80 overflow-y-auto">
            <?php foreach ($categorias as $c): ?>
            <li class="py-2">
                <form method="POST" class="flex items-center gap-2">
                    <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                    <input name="cat_nome" value="<?= e($c['nome']) ?>" class="<?= cls_input() ?>">
                    <span class="text-xs text-slate-400 whitespace-nowrap"><?= (int)$c['qtd'] ?> prod.</span>
                    <button name="acao" value="cat_renomear" title="Salvar nome" class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-600 flex-shrink-0"><i class="fa-solid fa-check"></i></button>
                    <button name="acao" value="cat_excluir" title="Excluir" formnovalidate data-confirmar="Excluir a categoria <?= e($c['nome']) ?>? Os produtos dela ficam sem categoria." class="w-8 h-8 rounded-lg hover:bg-red-50 text-red-500 flex-shrink-0"><i class="fa-solid fa-trash"></i></button>
                </form>
            </li>
            <?php endforeach; ?>
            <?php if (!$categorias): ?><li class="py-3 text-sm text-slate-500">Nenhuma categoria ainda.</li><?php endif; ?>
        </ul>
    </div>
</div>
<script>
function rotuloPreco(un){ document.getElementById('rot-preco').textContent = un ? 'Preço da unidade (R$)' : 'Preço (R$)'; }
function formProduto(p){
    var f = document.querySelector('#modal-produto form');
    f.id.value = p ? p.id : 0;
    f.nome.value = p ? p.nome : '';
    f.codigo.value = p && p.codigo ? p.codigo : '';
    f.categoria_id.value = p && p.categoria_id ? p.categoria_id : 0;
    f.preco.value = p ? Number(p.preco).toFixed(2).replace('.', ',') : '';
    f.vende_em_unidades.checked = p ? p.vende_em_unidades == 1 : true;
    f.ativo.checked = p ? p.ativo == 1 : true;
    rotuloPreco(f.vende_em_unidades.checked);
    document.getElementById('tit-produto').textContent = p ? 'Editar produto' : 'Novo produto';
}
</script>
<?php endif; ?>
<?php pagina_fim();
