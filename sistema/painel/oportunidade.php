<?php
/*
================================================================
 OPORTUNIDADE — a "pasta" de cada lead
================================================================
 - Cabeçalho: etapa atual (barra clicável), Ganho / Perdido,
   WhatsApp, valor total
 - Dados do lead (todos os campos da lista) — salvar registra no
   histórico o que mudou
 - Produtos vendidos: produto × quantidade × preço = valor total
 - Histórico: anotações, ligações, e-mails, WhatsApp + alterações
 - Atividades: entram na fase 3
================================================================
*/
require_once __DIR__ . '/_atividades.php';
exigir_login();

$pdo = conectar();
$id  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$op  = carregar_oportunidade($pdo, $id);
if (!$op) { flash('Oportunidade não encontrada.', false); redirecionar('oportunidades.php'); }

$canais = canais_empresa($pdo, true);
$equipe = equipe_empresa($pdo);
$volta  = 'oportunidade.php?id=' . $id;

// ---------------------------------------------------------------
// AÇÕES
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';

    // ---- Mudar etapa (barra, Ganho, Perdido, Reabrir) ----
    if ($acao === 'etapa') {
        $nova = (string)($_POST['etapa'] ?? '');
        if (mover_etapa($pdo, $op, $nova, trim($_POST['motivo'] ?? ''))) {
            flash($nova === 'fechado' ? 'Negócio marcado como GANHO! 🎉' : 'Etapa atualizada: ' . ETAPAS[$nova][0] . '.');
        }
        redirecionar($volta);
    }

    // ---- Salvar dados ----
    if ($acao === 'salvar') {
        $novo = [
            'nome'             => trim($_POST['nome'] ?? ''),
            'telefone'         => trim($_POST['telefone'] ?? ''),
            'email'            => trim($_POST['email'] ?? '') ?: null,
            'organizacao'      => trim($_POST['organizacao'] ?? '') ?: null,
            'tipo_lead'        => isset(TIPOS_LEAD[$_POST['tipo_lead'] ?? '']) ? $_POST['tipo_lead'] : $op['tipo_lead'],
            'abordagem'        => isset(ABORDAGENS[$_POST['abordagem'] ?? '']) ? $_POST['abordagem'] : $op['abordagem'],
            'canal_id'         => id_da_empresa($pdo, 'canais', (int)($_POST['canal_id'] ?? 0)),
            'responsavel_id'   => id_da_empresa($pdo, 'usuarios', (int)($_POST['responsavel_id'] ?? 0)),
            'status_comercial' => trim($_POST['status_comercial'] ?? '') ?: null,
            'interesse'        => trim($_POST['interesse'] ?? '') ?: null,
            'observacao'       => trim($_POST['observacao'] ?? '') ?: null,
        ];
        $ent = trim($_POST['entrada_em'] ?? '');
        $novo['entrada_em'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $ent)
            ? $ent . ' ' . date('H:i:s', strtotime($op['entrada_em'])) : $op['entrada_em'];

        if (mb_strlen($novo['nome']) < 2 || strlen(preg_replace('/\D/', '', $novo['telefone'])) < 8) {
            flash('Nome e telefone válidos são obrigatórios.', false);
            redirecionar($volta);
        }
        // O que mudou? (vai para o histórico)
        $rotulos = ['nome' => 'Nome', 'telefone' => 'Telefone', 'email' => 'E-mail', 'organizacao' => 'Organização',
                    'tipo_lead' => 'Tipo', 'abordagem' => 'Abordagem', 'canal_id' => 'Canal', 'responsavel_id' => 'Responsável',
                    'status_comercial' => 'Status comercial', 'interesse' => 'Interesse', 'observacao' => 'Observação', 'entrada_em' => 'Data de entrada'];
        $legivel = function ($campo, $v) use ($canais, $pdo) {
            if ($v === null || $v === '') return '—';
            if ($campo === 'canal_id') return $canais[$v] ?? '—';
            if ($campo === 'responsavel_id') { $s = $pdo->prepare('SELECT nome FROM usuarios WHERE id = ?'); $s->execute([$v]); return $s->fetchColumn() ?: '—'; }
            if ($campo === 'tipo_lead') return TIPOS_LEAD[$v];
            if ($campo === 'abordagem') return ABORDAGENS[$v];
            if ($campo === 'entrada_em') return date('d/m/Y', strtotime($v));
            if ($campo === 'observacao') return '(texto alterado)';
            return $v;
        };
        $mudancas = [];
        foreach ($novo as $c => $v) {
            $antes = $op[$c];
            $igual = $c === 'entrada_em' ? substr((string)$antes, 0, 10) === substr((string)$v, 0, 10) : (string)$antes === (string)$v;
            if (!$igual) $mudancas[] = $c === 'observacao' ? 'Observação alterada' : $rotulos[$c] . ': ' . $legivel($c, $antes) . ' → ' . $legivel($c, $v);
        }
        if ($mudancas) {
            $sets = implode(', ', array_map(function ($c) { return "$c = ?"; }, array_keys($novo)));
            $pdo->prepare("UPDATE oportunidades SET $sets WHERE id = ? AND empresa_id = ?")
                ->execute(array_merge(array_values($novo), [$id, empresa_id()]));
            registrar_evento($pdo, $id, 'sistema', implode("\n", $mudancas));
            flash('Dados salvos.');
        } else {
            flash('Nada foi alterado.');
        }
        redirecionar($volta);
    }

    // ---- Produtos vendidos ----
    if ($acao === 'add_produto') {
        $pid  = id_da_empresa($pdo, 'produtos', (int)($_POST['produto_id'] ?? 0));
        $qtd  = valor_br($_POST['quantidade'] ?? '1');
        $preco = valor_br($_POST['preco_unit'] ?? '0');
        if (!$pid || $qtd <= 0 || $preco < 0) { flash('Escolha o produto e informe quantidade e preço válidos.', false); redirecionar($volta . '#produtos'); }
        $s = $pdo->prepare('SELECT nome FROM produtos WHERE id = ?'); $s->execute([$pid]); $nomeProd = $s->fetchColumn();
        $pdo->prepare('INSERT INTO oportunidade_produtos (oportunidade_id, produto_id, descricao, quantidade, preco_unit) VALUES (?,?,?,?,?)')
            ->execute([$id, $pid, $nomeProd, $qtd, $preco]);
        recalcular_total($pdo, $id);
        registrar_evento($pdo, $id, 'sistema', 'Produto adicionado: ' . $nomeProd . ' — ' . rtrim(rtrim(number_format($qtd, 2, ',', ''), '0'), ',') . ' × ' . brl($preco));
        flash('Produto adicionado.');
        redirecionar($volta . '#produtos');
    }
    if ($acao === 'rem_produto') {
        $s = $pdo->prepare('SELECT descricao FROM oportunidade_produtos WHERE id = ? AND oportunidade_id = ?');
        $s->execute([(int)($_POST['item_id'] ?? 0), $id]);
        if ($desc = $s->fetchColumn()) {
            $pdo->prepare('DELETE FROM oportunidade_produtos WHERE id = ? AND oportunidade_id = ?')->execute([(int)$_POST['item_id'], $id]);
            recalcular_total($pdo, $id);
            registrar_evento($pdo, $id, 'sistema', 'Produto removido: ' . $desc);
            flash('Produto removido.');
        }
        redirecionar($volta . '#produtos');
    }

    // ---- Histórico: anotação / ligação / e-mail / WhatsApp ----
    if ($acao === 'evento') {
        $tipo = $_POST['tipo'] ?? 'nota';
        $txt  = trim($_POST['texto'] ?? '');
        if ($tipo !== 'sistema' && isset(TIPOS_EVENTO[$tipo]) && $txt !== '') {
            registrar_evento($pdo, $id, $tipo, $txt);
            $pdo->prepare('UPDATE oportunidades SET atualizado_em = NOW() WHERE id = ?')->execute([$id]);
            flash(TIPOS_EVENTO[$tipo][0] . ' registrada.');
        } else {
            flash('Escreva o que aconteceu antes de registrar.', false);
        }
        redirecionar($volta . '#historico');
    }

    // ---- Excluir (só admin) ----
    if ($acao === 'excluir' && eh_admin()) {
        $pdo->prepare('DELETE FROM oportunidades WHERE id = ? AND empresa_id = ?')->execute([$id, empresa_id()]);
        flash('Oportunidade "' . $op['nome'] . '" excluída.');
        redirecionar('oportunidades.php');
    }
    redirecionar($volta);
}

// ---------------------------------------------------------------
// DADOS PARA A TELA
// ---------------------------------------------------------------
$st = $pdo->prepare('SELECT * FROM oportunidade_produtos WHERE oportunidade_id = ? ORDER BY id');
$st->execute([$id]);
$itens = $st->fetchAll();

$st = $pdo->prepare('SELECT ev.*, u.nome AS autor FROM oportunidade_eventos ev LEFT JOIN usuarios u ON u.id = ev.usuario_id
                      WHERE ev.oportunidade_id = ? ORDER BY ev.criado_em DESC, ev.id DESC');
$st->execute([$id]);
$eventos = $st->fetchAll();

$st = $pdo->prepare('SELECT p.id, p.nome, p.preco, p.vende_em_unidades, c.nome AS categoria FROM produtos p
                       LEFT JOIN categorias_produto c ON c.id = p.categoria_id
                      WHERE p.empresa_id = ? AND p.ativo = 1 ORDER BY c.nome IS NULL, c.nome, p.nome');
$st->execute([empresa_id()]);
$catalogo = $st->fetchAll();

$st = $pdo->prepare('SELECT a.*, u.nome AS responsavel FROM atividades a LEFT JOIN usuarios u ON u.id = a.responsavel_id
                      WHERE a.oportunidade_id = ? AND a.empresa_id = ?
                      ORDER BY a.concluida, CASE WHEN a.concluida = 0 THEN a.data END ASC, a.hora, a.concluida_em DESC');
$st->execute([$id, empresa_id()]);
$atividades = $st->fetchAll();

$wa = link_whatsapp($op['telefone']);
$perdido = $op['etapa'] === 'perdido';
$ordemAtual = ETAPAS[$op['etapa']][2];

pagina_inicio($op['nome'], 'oportunidades');
?>
<a href="oportunidades.php" class="inline-block -mt-3 mb-4 text-sm text-slate-500 hover:text-marca-navy"><i class="fa-solid fa-arrow-left"></i> Oportunidades</a>

<!-- ===== Cabeçalho ===== -->
<div class="bg-white rounded-2xl border border-slate-200 p-5 mb-5">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <?= etiqueta_etapa($op['etapa']) ?> <?= etiqueta_tipo($op['tipo_lead']) ?> <?= etiqueta_abordagem($op['abordagem']) ?>
                <?php if ($op['canal']): ?><?= etiqueta($op['canal'], 'bg-slate-100 text-slate-600') ?><?php endif; ?>
            </div>
            <p class="mt-2 text-slate-600"><i class="fa-solid fa-phone text-slate-400 mr-1"></i> <?= e($op['telefone']) ?>
                <?php if ($wa): ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="ml-2 inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 px-2 py-1 rounded-lg"><i class="fa-brands fa-whatsapp"></i> Abrir WhatsApp</a><?php endif; ?>
            </p>
            <p class="text-xs text-slate-400 mt-1">Entrou em <?= date('d/m/Y', strtotime($op['entrada_em'])) ?> · responsável: <?= e($op['responsavel'] ?: 'ninguém') ?></p>
        </div>
        <div class="text-right">
            <p class="text-xs uppercase tracking-wide text-slate-500">Valor do negócio</p>
            <p class="text-3xl font-extrabold <?= $op['etapa'] === 'fechado' ? 'text-emerald-600' : 'text-marca-navy' ?>"><?= brl($op['valor_total']) ?></p>
            <div class="flex justify-end gap-2 mt-2">
                <?php if ($perdido || $op['etapa'] === 'fechado'): ?>
                    <form method="POST"><?= csrf_campo() ?><input type="hidden" name="acao" value="etapa"><input type="hidden" name="etapa" value="orcamento_aberto">
                        <button class="text-sm font-semibold px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200"><i class="fa-solid fa-rotate-left"></i> Reabrir</button></form>
                <?php endif; ?>
                <?php if ($op['etapa'] !== 'fechado'): ?>
                    <form method="POST"><?= csrf_campo() ?><input type="hidden" name="acao" value="etapa"><input type="hidden" name="etapa" value="fechado">
                        <button <?= !$itens ? 'data-confirmar="Ainda não há produtos neste negócio, então ele vai entrar com valor R$ 0,00. Marcar como ganho mesmo assim?"' : '' ?> class="text-sm font-semibold px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white"><i class="fa-solid fa-trophy"></i> Ganho</button></form>
                <?php endif; ?>
                <?php if (!$perdido): ?>
                    <button data-abrir="modal-perdido" class="text-sm font-semibold px-4 py-2 rounded-lg bg-red-50 hover:bg-red-100 text-red-700"><i class="fa-solid fa-thumbs-down"></i> Perdido</button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Barra de etapas -->
    <div class="mt-5 grid grid-cols-3 sm:grid-cols-6 gap-1">
        <?php foreach (ETAPAS as $k => $et): if ($k === 'perdido') continue;
            $feita = !$perdido && $et[2] <= $ordemAtual; ?>
            <form method="POST"><?= csrf_campo() ?><input type="hidden" name="acao" value="etapa"><input type="hidden" name="etapa" value="<?= $k ?>">
                <button title="Mover para <?= e($et[0]) ?>" <?= $k === $op['etapa'] ? 'disabled' : '' ?>
                        class="w-full text-[0.7rem] sm:text-xs font-semibold py-2 px-1 rounded-lg transition <?= $feita ? 'text-white' : 'bg-slate-100 text-slate-500 hover:bg-slate-200' ?> <?= $k === $op['etapa'] ? 'ring-2 ring-offset-1 ring-marca-navy' : '' ?>"
                        style="<?= $feita ? 'background:' . $et[1] : '' ?>"><?= e($et[0]) ?></button>
            </form>
        <?php endforeach; ?>
    </div>
    <?php if ($perdido): ?>
        <p class="mt-3 text-sm text-slate-600 bg-slate-100 rounded-lg px-3 py-2"><i class="fa-solid fa-circle-xmark text-slate-400"></i>
            Perdido em <?= date('d/m/Y', strtotime($op['perdido_em'])) ?><?= $op['motivo_perda'] ? ' — motivo: <strong>' . e($op['motivo_perda']) . '</strong>' : '' ?></p>
    <?php endif; ?>
</div>

<div class="grid lg:grid-cols-3 gap-5">
    <!-- ===== Dados do lead ===== -->
    <section class="bg-white rounded-2xl border border-slate-200 p-5 lg:row-span-3 self-start">
        <h2 class="font-display font-extrabold text-marca-navy mb-3"><i class="fa-solid fa-id-card text-marca-gold mr-1"></i> Dados do lead</h2>
        <form method="POST" class="space-y-3 text-sm">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar">
            <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-nome">Nome *</label><input id="f-nome" name="nome" required value="<?= e($op['nome']) ?>" class="<?= cls_input() ?>"></div>
            <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-tel">Telefone *</label><input id="f-tel" name="telefone" required value="<?= e($op['telefone']) ?>" class="<?= cls_input() ?>"></div>
            <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-email">E-mail</label><input id="f-email" type="email" name="email" value="<?= e($op['email']) ?>" class="<?= cls_input() ?>"></div>
            <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-org">Organização</label><input id="f-org" name="organizacao" value="<?= e($op['organizacao']) ?>" class="<?= cls_input() ?>"></div>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-tipo">Tipo</label>
                    <select id="f-tipo" name="tipo_lead" class="<?= cls_input() ?>"><?php foreach (TIPOS_LEAD as $k => $v): ?><option value="<?= $k ?>" <?= $op['tipo_lead'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
                <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-abord">Abordagem</label>
                    <select id="f-abord" name="abordagem" class="<?= cls_input() ?>"><?php foreach (ABORDAGENS as $k => $v): ?><option value="<?= $k ?>" <?= $op['abordagem'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
            </div>
            <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-canal">Canal de aquisição</label>
                <select id="f-canal" name="canal_id" class="<?= cls_input() ?>"><option value="0">—</option><?php foreach ($canais as $cid => $n): ?><option value="<?= $cid ?>" <?= (int)$op['canal_id'] === $cid ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></div>
            <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-resp">Responsável pelo atendimento</label>
                <select id="f-resp" name="responsavel_id" class="<?= cls_input() ?>"><option value="0">—</option><?php foreach ($equipe as $uid => $n): ?><option value="<?= $uid ?>" <?= (int)$op['responsavel_id'] === $uid ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></div>
            <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-sc">Status comercial</label>
                <input id="f-sc" name="status_comercial" list="lista-status" value="<?= e($op['status_comercial']) ?>" placeholder="Ex.: Aguardando retorno" class="<?= cls_input() ?>">
                <datalist id="lista-status"><?php foreach (STATUS_COMERCIAIS as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist></div>
            <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-int">Tratamento de interesse</label>
                <input id="f-int" name="interesse" list="lista-prod" value="<?= e($op['interesse']) ?>" class="<?= cls_input() ?>">
                <datalist id="lista-prod"><?php foreach ($catalogo as $p): ?><option value="<?= e($p['nome']) ?>"><?php endforeach; ?></datalist></div>
            <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-ent">Data de entrada</label><input id="f-ent" type="date" name="entrada_em" value="<?= e(substr($op['entrada_em'], 0, 10)) ?>" class="<?= cls_input() ?>"></div>
            <div><label class="block text-xs font-semibold text-slate-500 mb-1" for="f-obs">Observação</label><textarea id="f-obs" name="observacao" rows="3" class="<?= cls_input() ?>"><?= e($op['observacao']) ?></textarea></div>
            <button class="<?= cls_btn() ?> w-full justify-center"><i class="fa-solid fa-floppy-disk"></i> Salvar dados</button>
        </form>
        <?php if (eh_admin()): ?>
            <form method="POST" class="mt-3 text-center"><?= csrf_campo() ?><input type="hidden" name="acao" value="excluir">
                <button data-confirmar="Excluir esta oportunidade com produtos e histórico? Isso não pode ser desfeito. Para negócios que não andaram, prefira marcar como Perdido." class="text-xs text-red-500 hover:underline"><i class="fa-solid fa-trash"></i> Excluir oportunidade</button>
            </form>
        <?php endif; ?>
    </section>

    <!-- ===== Produtos vendidos ===== -->
    <section id="produtos" class="bg-white rounded-2xl border border-slate-200 p-5 lg:col-span-2">
        <h2 class="font-display font-extrabold text-marca-navy mb-3"><i class="fa-solid fa-syringe text-marca-gold mr-1"></i> Produtos vendidos</h2>
        <?php if ($itens): ?>
            <div class="overflow-x-auto">
            <table class="w-full text-sm mb-3">
                <thead class="text-xs text-slate-500 uppercase"><tr><th class="text-left py-2">Produto</th><th class="text-right py-2">Qtd.</th><th class="text-right py-2">Preço un.</th><th class="text-right py-2">Subtotal</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                <?php foreach ($itens as $it): ?>
                    <tr>
                        <td class="py-2 font-semibold"><?= e($it['descricao']) ?></td>
                        <td class="py-2 text-right"><?= rtrim(rtrim(number_format($it['quantidade'], 2, ',', '.'), '0'), ',') ?></td>
                        <td class="py-2 text-right"><?= brl($it['preco_unit']) ?></td>
                        <td class="py-2 text-right font-semibold"><?= brl($it['quantidade'] * $it['preco_unit']) ?></td>
                        <td class="py-2 text-right">
                            <form method="POST"><?= csrf_campo() ?><input type="hidden" name="acao" value="rem_produto"><input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                                <button title="Remover" data-confirmar="Remover <?= e($it['descricao']) ?> deste negócio?" class="w-7 h-7 rounded-lg hover:bg-red-50 text-red-500"><i class="fa-solid fa-xmark"></i></button></form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr class="border-t-2 border-slate-200"><td colspan="3" class="py-2 text-right font-bold">Total</td><td class="py-2 text-right font-extrabold text-marca-navy"><?= brl($op['valor_total']) ?></td><td></td></tr></tfoot>
            </table>
            </div>
        <?php else: ?>
            <p class="text-sm text-slate-500 mb-3">Nenhum produto ainda. Adicione o que foi orçado/vendido para o valor do negócio ser calculado.</p>
        <?php endif; ?>

        <?php if ($catalogo): ?>
        <form method="POST" class="grid grid-cols-2 sm:grid-cols-12 gap-2 items-end bg-marca-light rounded-xl p-3">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="add_produto">
            <div class="col-span-2 sm:col-span-6"><label class="block text-xs font-semibold text-slate-500 mb-1" for="ap-prod">Produto</label>
                <select id="ap-prod" name="produto_id" required class="<?= cls_input() ?>" onchange="precoProduto(this)">
                    <option value="">Escolha...</option>
                    <?php $grupo = false; foreach ($catalogo as $p):
                        $g = $p['categoria'] ?: 'Sem categoria';
                        if ($g !== $grupo) { if ($grupo !== false) echo '</optgroup>'; echo '<optgroup label="' . e($g) . '">'; $grupo = $g; } ?>
                        <option value="<?= (int)$p['id'] ?>" data-preco="<?= number_format($p['preco'], 2, ',', '') ?>"><?= e($p['nome']) ?> — <?= brl($p['preco']) ?><?= $p['vende_em_unidades'] ? '/un.' : '' ?></option>
                    <?php endforeach; if ($grupo !== false) echo '</optgroup>'; ?>
                </select></div>
            <div class="sm:col-span-2"><label class="block text-xs font-semibold text-slate-500 mb-1" for="ap-qtd">Qtd.</label><input id="ap-qtd" name="quantidade" value="1" inputmode="decimal" class="<?= cls_input() ?>"></div>
            <div class="sm:col-span-2"><label class="block text-xs font-semibold text-slate-500 mb-1" for="ap-preco">Preço un.</label><input id="ap-preco" name="preco_unit" inputmode="decimal" placeholder="0,00" class="<?= cls_input() ?>"></div>
            <div class="col-span-2 sm:col-span-2"><button class="<?= cls_btn() ?> w-full justify-center"><i class="fa-solid fa-plus"></i> Adicionar</button></div>
        </form>
        <?php else: ?>
            <p class="text-sm bg-amber-50 text-amber-800 rounded-lg px-3 py-2">Nenhum produto ativo no catálogo. <a href="produtos.php" class="font-semibold underline">Cadastre os produtos</a> primeiro.</p>
        <?php endif; ?>
    </section>

    <!-- ===== Atividades ===== -->
    <section id="atividades" class="bg-white rounded-2xl border border-slate-200 p-5 lg:col-span-2">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-display font-extrabold text-marca-navy"><i class="fa-solid fa-calendar-check text-marca-gold mr-1"></i> Atividades</h2>
            <div class="flex gap-1">
                <button onclick="abrirAtividade(null, {tipo:'ligacao'})" class="text-xs font-semibold px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200"><i class="fa-solid fa-phone"></i> Ligação</button>
                <button onclick="abrirAtividade(null, {tipo:'consulta'})" class="text-xs font-semibold px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200"><i class="fa-solid fa-user-doctor"></i> Consulta</button>
                <button onclick="abrirAtividade(null)" class="<?= cls_btn() ?> !text-xs !px-2.5 !py-1.5"><i class="fa-solid fa-plus"></i> Atividade</button>
            </div>
        </div>
        <?php
        $pendentes = array_filter($atividades, function ($a) { return !$a['concluida']; });
        $feitas    = array_slice(array_values(array_filter($atividades, function ($a) { return $a['concluida']; })), 0, 5);
        if (!$atividades): ?>
            <p class="text-sm text-slate-500">Nenhuma atividade. Agende o próximo passo com este lead: uma ligação, um follow-up ou a consulta.</p>
        <?php elseif (!$pendentes && !in_array($op['etapa'], ['fechado', 'perdido'], true)): ?>
            <p class="text-sm bg-amber-50 text-amber-800 rounded-lg px-3 py-2 mb-2"><i class="fa-solid fa-triangle-exclamation"></i> Nenhuma atividade pendente: este lead está sem próximo passo.</p>
        <?php endif; ?>
        <ul class="divide-y divide-slate-100">
            <?php foreach (array_merge($pendentes, $feitas) as $a):
                $t = TIPOS_ATIVIDADE[$a['tipo']]; $sit = situacao_atividade($a); ?>
                <li class="py-2.5 flex flex-wrap sm:flex-nowrap items-center gap-3 <?= $a['concluida'] ? 'opacity-55' : '' ?>">
                    <span class="w-8 h-8 rounded-lg flex items-center justify-center text-white text-sm flex-shrink-0" style="background:<?= $t[2] ?>"><i class="<?= $t[1] ?>"></i></span>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-semibold <?= $a['concluida'] ? 'line-through' : '' ?>"><?= e($a['titulo']) ?></p>
                        <p class="text-xs <?= $sit === 'atrasada' ? 'text-red-600 font-semibold' : 'text-slate-500' ?>">
                            <?= quando_atividade($a) ?><?= $sit === 'atrasada' ? ' · atrasada' : '' ?><?= $a['responsavel'] ? ' · ' . e($a['responsavel']) : '' ?>
                            <?php if ($a['concluida'] && $a['resultado'] !== 'feita'): ?> · <?= $a['resultado'] === 'compareceu' ? 'compareceu' : 'faltou' ?><?php endif; ?>
                        </p>
                    </div>
                    <form method="POST" action="atividades.php" class="flex gap-1 ml-auto">
                        <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="volta" value="oportunidade.php?id=<?= $id ?>#atividades">
                        <?php if ($a['concluida']): ?>
                            <button name="acao" value="reabrir" class="text-xs px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200">Reabrir</button>
                        <?php elseif ($a['tipo'] === 'consulta' || $a['tipo'] === 'procedimento'): ?>
                            <input type="hidden" name="acao" value="concluir">
                            <button name="resultado" value="compareceu" class="text-xs font-semibold px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100">Compareceu</button>
                            <button name="resultado" value="faltou" class="text-xs font-semibold px-2.5 py-1 rounded-lg bg-red-50 text-red-700 hover:bg-red-100">Faltou</button>
                        <?php else: ?>
                            <input type="hidden" name="acao" value="concluir"><input type="hidden" name="resultado" value="feita">
                            <button class="text-xs font-semibold px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100"><i class="fa-solid fa-check"></i> Concluir</button>
                        <?php endif; ?>
                    </form>
                    <?php if (!$a['concluida']): ?>
                        <button title="Editar" onclick='abrirAtividade(<?= e(json_encode($a)) ?>)' class="w-7 h-7 rounded-lg hover:bg-slate-100 text-slate-500"><i class="fa-solid fa-pen text-xs"></i></button>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($atividades): ?><a href="atividades.php?v=calendario" class="inline-block mt-2 text-xs text-slate-500 hover:text-marca-navy"><i class="fa-regular fa-calendar"></i> Ver no calendário</a><?php endif; ?>
    </section>

    <!-- ===== Histórico ===== -->
    <section id="historico" class="bg-white rounded-2xl border border-slate-200 p-5 lg:col-span-2">
        <h2 class="font-display font-extrabold text-marca-navy mb-3"><i class="fa-solid fa-clock-rotate-left text-marca-gold mr-1"></i> Histórico</h2>
        <form method="POST" class="mb-5">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="evento">
            <div class="flex flex-wrap gap-2 mb-2">
                <?php foreach (TIPOS_EVENTO as $k => $t): if ($k === 'sistema') continue; ?>
                    <label class="flex items-center gap-1.5 text-xs font-semibold border border-slate-200 rounded-lg px-3 py-1.5 cursor-pointer has-[:checked]:border-marca-gold has-[:checked]:bg-marca-gold/10">
                        <input type="radio" name="tipo" value="<?= $k ?>" <?= $k === 'nota' ? 'checked' : '' ?> class="sr-only"><i class="<?= $t[1] ?> <?= $t[2] ?>"></i> <?= $t[0] ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <textarea name="texto" rows="2" required placeholder="O que aconteceu? Ex.: liguei, pediu para retornar sexta..." class="<?= cls_input() ?>"></textarea>
            <div class="text-right mt-2"><button class="<?= cls_btn() ?>"><i class="fa-solid fa-paper-plane"></i> Registrar</button></div>
        </form>

        <ol class="relative border-l-2 border-slate-100 ml-2 space-y-4">
            <?php foreach ($eventos as $ev): $t = TIPOS_EVENTO[$ev['tipo']]; ?>
                <li class="ml-5">
                    <span class="absolute -left-[0.7rem] w-5 h-5 rounded-full bg-white border border-slate-200 flex items-center justify-center text-[0.65rem]"><i class="<?= $t[1] ?> <?= $t[2] ?>"></i></span>
                    <p class="text-xs text-slate-400"><?= e($t[0]) ?> · <?= date('d/m/Y H:i', strtotime($ev['criado_em'])) ?> · <?= e($ev['autor'] ?: 'sistema') ?></p>
                    <p class="text-sm <?= $ev['tipo'] === 'sistema' ? 'text-slate-500' : 'text-slate-800' ?> whitespace-pre-line"><?= e($ev['texto']) ?></p>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>
</div>

<!-- Modal perdido -->
<div id="modal-perdido" class="modal hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
    <form method="POST" class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-4">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="etapa"><input type="hidden" name="etapa" value="perdido">
        <div class="flex items-center justify-between">
            <h2 class="font-display text-lg font-extrabold text-marca-navy">Marcar como perdido</h2>
            <button type="button" data-fechar class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <div><label class="block text-sm font-semibold mb-1" for="motivo">Motivo da perda</label>
            <input id="motivo" name="motivo" list="lista-motivos" placeholder="Ex.: achou caro, sem resposta..." class="<?= cls_input() ?>">
            <datalist id="lista-motivos"><option value="Achou caro"><option value="Sem resposta"><option value="Fechou com outra clínica"><option value="Não compareceu"><option value="Sem interesse no momento"></datalist></div>
        <div class="flex justify-end gap-2">
            <button type="button" data-fechar class="px-4 py-2 text-sm rounded-lg hover:bg-slate-100">Cancelar</button>
            <button class="inline-flex items-center gap-2 bg-red-600 hover:bg-red-700 text-white font-semibold text-sm px-4 py-2 rounded-lg"><i class="fa-solid fa-thumbs-down"></i> Confirmar perda</button>
        </div>
    </form>
</div>
<?php modal_atividade($pdo, 'oportunidade.php?id=' . $id . '#atividades', $op); ?>
<script>
function precoProduto(sel){
    var o = sel.options[sel.selectedIndex];
    document.getElementById('ap-preco').value = o && o.dataset.preco ? o.dataset.preco : '';
}
</script>
<?php pagina_fim();
