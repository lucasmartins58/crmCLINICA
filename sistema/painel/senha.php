<?php
/*
================================================================
 TROCAR SENHA — obrigatória no 1º acesso / após redefinição
================================================================
*/
require_once __DIR__ . '/_app.php';
exigir_login();

$obrigatorio = !empty($_SESSION['trocar_senha']);
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $atual = (string)($_POST['senha_atual'] ?? '');
    $nova  = (string)($_POST['senha_nova'] ?? '');
    $conf  = (string)($_POST['senha_conf'] ?? '');
    $pdo   = conectar();
    $st = $pdo->prepare('SELECT senha FROM usuarios WHERE id = ?');
    $st->execute([$_SESSION['uid']]);
    $hash = (string)$st->fetchColumn();

    if (!password_verify($atual, $hash))            $erro = 'Senha atual incorreta.';
    elseif (($f = senha_forte($nova)) !== '')       $erro = $f;
    elseif ($nova !== $conf)                         $erro = 'A confirmação não bate com a nova senha.';
    elseif (password_verify($nova, $hash))           $erro = 'A nova senha precisa ser diferente da atual.';
    else {
        $pdo->prepare('UPDATE usuarios SET senha = ?, deve_trocar_senha = 0 WHERE id = ?')
            ->execute([password_hash($nova, PASSWORD_BCRYPT), $_SESSION['uid']]);
        $_SESSION['trocar_senha'] = 0;
        flash('Senha alterada com sucesso!');
        redirecionar('index.php');
    }
}

pagina_inicio('Trocar senha', '');
?>
<div class="max-w-lg">
    <?php if ($obrigatorio): ?>
        <div class="mb-5 rounded-xl px-4 py-3 text-sm bg-amber-50 text-amber-900 border border-amber-200">
            <i class="fa-solid fa-key mr-1"></i> Você está usando uma senha provisória. Escolha uma senha própria para continuar.
        </div>
    <?php endif; ?>
    <?php if ($erro): ?>
        <div class="mb-5 rounded-xl px-4 py-3 text-sm bg-red-50 text-red-800 border border-red-200"><i class="fa-solid fa-circle-exclamation mr-1"></i> <?= e($erro) ?></div>
    <?php endif; ?>

    <form method="POST" class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-4">
        <?= csrf_campo() ?>
        <div>
            <label class="block text-sm font-semibold mb-1" for="senha_atual"><?= $obrigatorio ? 'Senha provisória' : 'Senha atual' ?></label>
            <input type="password" id="senha_atual" name="senha_atual" required class="<?= cls_input() ?>">
        </div>
        <div>
            <label class="block text-sm font-semibold mb-1" for="senha_nova">Nova senha</label>
            <input type="password" id="senha_nova" name="senha_nova" required class="<?= cls_input() ?>" oninput="checar()">
            <ul class="mt-2 space-y-1 text-xs" id="regras">
                <?php foreach (senha_regras() as $r): ?>
                    <li data-re="<?= e($r['js']) ?>" class="text-slate-400"><i class="fa-solid fa-circle text-[0.4rem] align-middle mr-1"></i> <?= e($r['rotulo']) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div>
            <label class="block text-sm font-semibold mb-1" for="senha_conf">Confirmar nova senha</label>
            <input type="password" id="senha_conf" name="senha_conf" required class="<?= cls_input() ?>">
        </div>
        <button class="<?= cls_btn() ?>"><i class="fa-solid fa-check"></i> Salvar nova senha</button>
    </form>
</div>
<script>
function checar(){
    var v = document.getElementById('senha_nova').value;
    document.querySelectorAll('#regras li').forEach(function(li){
        var ok = new RegExp(li.dataset.re).test(v);
        li.className = ok ? 'text-emerald-600' : 'text-slate-400';
        li.querySelector('i').className = 'fa-solid ' + (ok ? 'fa-check' : 'fa-circle text-[0.4rem]') + ' align-middle mr-1';
    });
}
</script>
<?php pagina_fim();
