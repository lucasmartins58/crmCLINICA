<?php
/*
================================================================
 USUÁRIOS — da empresa em que se está trabalhando.
 Admin da clínica gerencia a equipe dela; o admin da agência gerencia
 a equipe da agência e, ao "acessar" uma clínica, a equipe daquela clínica.
 Novos usuários recebem uma SENHA PROVISÓRIA (mostrada uma vez) e
 são obrigados a trocá-la no primeiro acesso.
================================================================
*/
require_once __DIR__ . '/_app.php';
exigir_admin();

$pdo = conectar();
$emp = empresa_id();
$PAPEIS = ['admin' => 'Administrador', 'atendente' => 'Atendente'];

/** Carrega um usuário garantindo que é da empresa atual. */
function usuario_da_empresa($pdo, $id, $emp) {
    $st = $pdo->prepare('SELECT * FROM usuarios WHERE id = ? AND empresa_id = ?');
    $st->execute([$id, $emp]);
    return $st->fetch();
}
/** Quantos admins ATIVOS a empresa tem. */
function admins_ativos($pdo, $emp) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE empresa_id = ? AND papel = 'admin' AND ativo = 1");
    $st->execute([$emp]);
    return (int)$st->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao  = $_POST['acao'] ?? '';
    $id    = (int)($_POST['id'] ?? 0);
    $nome  = trim($_POST['nome'] ?? '');
    $email = mb_strtolower(trim($_POST['email'] ?? ''));
    $papel = isset($PAPEIS[$_POST['papel'] ?? '']) ? $_POST['papel'] : 'atendente';

    if ($acao === 'criar' || $acao === 'editar') {
        $alvo = $acao === 'editar' ? usuario_da_empresa($pdo, $id, $emp) : null;
        $ativo = $acao === 'editar' ? (int)!empty($_POST['ativo']) : 1;
        $dup = $pdo->prepare('SELECT id FROM usuarios WHERE email = ? AND id <> ?');
        $dup->execute([$email, $id]);

        if ($acao === 'editar' && !$alvo)                         flash('Usuário não encontrado.', false);
        elseif (mb_strlen($nome) < 2)                             flash('Informe o nome do usuário.', false);
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL))       flash('E-mail inválido.', false);
        elseif ($dup->fetch())                                    flash('Já existe um usuário com esse e-mail (pode ser de outra clínica).', false);
        elseif ($alvo && $alvo['papel'] === 'admin' && $alvo['ativo'] && ($papel !== 'admin' || !$ativo) && admins_ativos($pdo, $emp) <= 1)
                                                                  flash('A empresa precisa ter pelo menos um administrador ativo.', false);
        elseif ($alvo && (int)$alvo['id'] === (int)$_SESSION['uid'] && !$ativo)
                                                                  flash('Você não pode desativar o seu próprio usuário.', false);
        elseif ($acao === 'criar') {
            $prov = senha_provisoria();
            $pdo->prepare('INSERT INTO usuarios (empresa_id, nome, email, senha, papel, deve_trocar_senha) VALUES (?,?,?,?,?,1)')
                ->execute([$emp, $nome, $email, password_hash($prov, PASSWORD_BCRYPT), $papel]);
            flash("Usuário criado! Senha provisória de {$email}: {$prov} — anote e repasse; ela será trocada no primeiro acesso.");
        } else {
            $pdo->prepare('UPDATE usuarios SET nome = ?, email = ?, papel = ?, ativo = ? WHERE id = ? AND empresa_id = ?')
                ->execute([$nome, $email, $papel, $ativo, $id, $emp]);
            if ($id === (int)$_SESSION['uid']) { $_SESSION['nome'] = $nome; $_SESSION['email'] = $email; }
            flash('Usuário atualizado.');
        }
    }

    if ($acao === 'redefinir' && ($alvo = usuario_da_empresa($pdo, $id, $emp))) {
        $prov = senha_provisoria();
        $pdo->prepare('UPDATE usuarios SET senha = ?, deve_trocar_senha = 1 WHERE id = ? AND empresa_id = ?')
            ->execute([password_hash($prov, PASSWORD_BCRYPT), $id, $emp]);
        flash("Nova senha provisória de {$alvo['email']}: {$prov} — ela será trocada no próximo acesso.");
    }

    if ($acao === 'excluir' && ($alvo = usuario_da_empresa($pdo, $id, $emp))) {
        if ((int)$alvo['id'] === (int)$_SESSION['uid'])                                    flash('Você não pode excluir o seu próprio usuário.', false);
        elseif ($alvo['papel'] === 'admin' && $alvo['ativo'] && admins_ativos($pdo, $emp) <= 1) flash('Não dá para excluir o único administrador ativo.', false);
        else {
            $pdo->prepare('DELETE FROM usuarios WHERE id = ? AND empresa_id = ?')->execute([$id, $emp]);
            flash('Usuário excluído.');
        }
    }
    redirecionar('usuarios.php');
}

$st = $pdo->prepare('SELECT id, nome, email, papel, ativo, deve_trocar_senha, ultimo_login FROM usuarios WHERE empresa_id = ? ORDER BY ativo DESC, nome');
$st->execute([$emp]);
$usuarios = $st->fetchAll();

pagina_inicio('Usuários — ' . empresa_nome(), 'usuarios');
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <p class="text-sm text-slate-500"><?= count($usuarios) ?> usuário(s). <strong>Administrador</strong> gerencia equipe e cadastros; <strong>Atendente</strong> opera o dia a dia (secretária / comercial).</p>
    <button data-abrir="modal-usuario" onclick="formUsuario(null)" class="<?= cls_btn() ?>"><i class="fa-solid fa-user-plus"></i> Novo usuário</button>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide">
            <tr><th class="text-left px-4 py-3">Nome</th><th class="text-left px-4 py-3">E-mail</th><th class="text-left px-4 py-3">Papel</th><th class="text-left px-4 py-3">Situação</th><th class="text-left px-4 py-3">Último acesso</th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($usuarios as $u): ?>
            <tr class="<?= $u['ativo'] ? '' : 'opacity-50' ?>">
                <td class="px-4 py-3 font-semibold"><?= e($u['nome']) ?><?= (int)$u['id'] === (int)$_SESSION['uid'] ? ' <span class="text-xs text-slate-400 font-normal">(você)</span>' : '' ?></td>
                <td class="px-4 py-3"><?= e($u['email']) ?></td>
                <td class="px-4 py-3"><span class="text-xs font-semibold px-2 py-1 rounded-full <?= $u['papel'] === 'admin' ? 'bg-marca-gold/20 text-marca-golddark' : 'bg-slate-100 text-slate-600' ?>"><?= e($PAPEIS[$u['papel']]) ?></span></td>
                <td class="px-4 py-3 text-xs">
                    <?= $u['ativo'] ? '<span class="text-emerald-600 font-semibold">Ativo</span>' : '<span class="text-slate-500">Desativado</span>' ?>
                    <?= $u['deve_trocar_senha'] ? '<br><span class="text-amber-600">senha provisória</span>' : '' ?>
                </td>
                <td class="px-4 py-3 text-xs text-slate-500"><?= $u['ultimo_login'] ? date('d/m/Y H:i', strtotime($u['ultimo_login'])) : 'nunca' ?></td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <button title="Editar" data-abrir="modal-usuario" onclick='formUsuario(<?= e(json_encode($u)) ?>)' class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-600"><i class="fa-solid fa-pen"></i></button>
                    <form method="POST" class="inline">
                        <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                        <button name="acao" value="redefinir" title="Gerar nova senha provisória" data-confirmar="Gerar uma nova senha provisória para <?= e($u['nome']) ?>?" class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-600"><i class="fa-solid fa-key"></i></button>
                        <button name="acao" value="excluir" title="Excluir" data-confirmar="Excluir o usuário <?= e($u['nome']) ?>? Isso não pode ser desfeito." class="w-8 h-8 rounded-lg hover:bg-red-50 text-red-500"><i class="fa-solid fa-trash"></i></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Modal criar/editar -->
<div id="modal-usuario" class="modal hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
    <form method="POST" class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-4">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="criar"><input type="hidden" name="id" value="0">
        <div class="flex items-center justify-between">
            <h2 class="font-display text-lg font-extrabold text-marca-navy" id="tit-usuario">Novo usuário</h2>
            <button type="button" data-fechar class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <div><label class="block text-sm font-semibold mb-1">Nome</label><input name="nome" required class="<?= cls_input() ?>"></div>
        <div><label class="block text-sm font-semibold mb-1">E-mail (login)</label><input type="email" name="email" required class="<?= cls_input() ?>"></div>
        <div><label class="block text-sm font-semibold mb-1">Papel</label>
            <select name="papel" class="<?= cls_input() ?>"><?php foreach ($PAPEIS as $k => $v): ?><option value="<?= $k ?>"><?= $v ?></option><?php endforeach; ?></select>
        </div>
        <label id="campo-ativo" class="hidden items-center gap-2 text-sm"><input type="checkbox" name="ativo" value="1" class="w-4 h-4"> Usuário ativo (pode entrar no sistema)</label>
        <p id="aviso-senha" class="text-xs text-slate-500"><i class="fa-solid fa-circle-info"></i> Uma senha provisória será gerada e mostrada depois de salvar.</p>
        <div class="flex justify-end gap-2 pt-2">
            <button type="button" data-fechar class="px-4 py-2 text-sm rounded-lg hover:bg-slate-100">Cancelar</button>
            <button class="<?= cls_btn() ?>"><i class="fa-solid fa-check"></i> Salvar</button>
        </div>
    </form>
</div>
<script>
function formUsuario(u){
    var f = document.querySelector('#modal-usuario form');
    f.acao.value = u ? 'editar' : 'criar';
    f.id.value = u ? u.id : 0;
    f.nome.value = u ? u.nome : '';
    f.email.value = u ? u.email : '';
    f.papel.value = u ? u.papel : 'atendente';
    f.ativo.checked = u ? u.ativo == 1 : true;
    document.getElementById('tit-usuario').textContent = u ? 'Editar usuário' : 'Novo usuário';
    document.getElementById('campo-ativo').style.display = u ? 'flex' : 'none';
    document.getElementById('aviso-senha').style.display = u ? 'none' : 'block';
}
</script>
<?php pagina_fim();
