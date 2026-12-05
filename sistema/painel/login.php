<?php
/*
================================================================
 LOGIN — um só endereço para a agência e para todas as clínicas.
 O e-mail identifica o usuário e, com ele, a empresa dele.
================================================================
*/
require_once __DIR__ . '/../config.php';
headers_seguranca();

if (esta_logado()) redirecionar('index.php');

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $email = trim($_POST['email'] ?? '');
    $senha = (string)($_POST['senha'] ?? '');

    if ($email === '' || $senha === '') {
        $erro = 'Preencha e-mail e senha.';
    } else {
        $pdo = conectar();
        $st = $pdo->prepare('SELECT u.*, emp.tipo AS empresa_tipo, emp.nome AS empresa_nome, emp.status AS empresa_status
                               FROM usuarios u JOIN empresas emp ON emp.id = u.empresa_id
                              WHERE u.email = ? LIMIT 1');
        $st->execute([$email]);
        $u = $st->fetch();

        if (!$u || !password_verify($senha, $u['senha'])) {
            usleep(700000);   // freio simples contra tentativa em massa
            $erro = 'E-mail ou senha incorretos.';
        } elseif (!$u['ativo']) {
            $erro = 'Seu usuário está desativado. Fale com o administrador.';
        } elseif ($u['empresa_tipo'] === 'clinica' && $u['empresa_status'] === 'cancelada') {
            $erro = 'O acesso desta clínica está suspenso. Fale com a agência.';
        } else {
            session_regenerate_id(true);
            $_SESSION = [];
            $_SESSION['uid']          = (int)$u['id'];
            $_SESSION['nome']         = $u['nome'];
            $_SESSION['email']        = $u['email'];
            $_SESSION['papel']        = $u['papel'];
            $_SESSION['empresa_id']   = (int)$u['empresa_id'];
            $_SESSION['empresa_tipo'] = $u['empresa_tipo'];
            $_SESSION['empresa_nome'] = $u['empresa_nome'];
            $_SESSION['trocar_senha'] = (int)$u['deve_trocar_senha'];

            $pdo->prepare('UPDATE usuarios SET ultimo_login = NOW() WHERE id = ?')->execute([$u['id']]);
            redirecionar($u['deve_trocar_senha'] ? 'senha.php?trocar=1' : 'index.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Entrar | CRM Clínica</title>
    <link rel="icon" type="image/svg+xml" href="../assets/selo.svg">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: {
            colors: { marca: { ink:'#16132A', navy:'#221E3D', gold:'#C9A45C', golddark:'#A9853F', light:'#F7F6FB' } },
            fontFamily: { sans: ['Inter','sans-serif'], display: ['"Plus Jakarta Sans"','sans-serif'] }
        }}};
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="min-h-screen bg-marca-ink font-sans flex items-center justify-center p-4 relative overflow-hidden">
    <div class="absolute -top-32 -left-32 w-96 h-96 rounded-full bg-marca-gold/20 blur-3xl"></div>
    <div class="absolute -bottom-32 -right-32 w-96 h-96 rounded-full bg-indigo-500/20 blur-3xl"></div>

    <div class="relative w-full max-w-md">
        <div class="text-center mb-8 text-white">
            <img src="../assets/selo.svg" alt="" class="w-14 h-14 mx-auto">
            <h1 class="font-display text-3xl font-extrabold mt-3">CRM Clínica</h1>
            <p class="text-slate-400 text-sm mt-1">CRM para clínicas de estética</p>
        </div>

        <div class="bg-white rounded-3xl shadow-2xl p-8 border-t-4 border-marca-gold">
            <?php if ($erro): ?>
                <div class="bg-red-50 border-l-4 border-red-500 text-red-800 p-3 rounded mb-5 text-sm flex items-center gap-2">
                    <i class="fa-solid fa-circle-exclamation"></i> <?= e($erro) ?>
                </div>
            <?php endif; ?>
            <form method="POST" class="space-y-4">
                <?= csrf_campo() ?>
                <div>
                    <label class="block text-sm font-semibold text-marca-navy mb-1" for="email">E-mail</label>
                    <div class="relative">
                        <i class="fa-solid fa-envelope absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                        <input type="email" id="email" name="email" required autofocus value="<?= e($_POST['email'] ?? '') ?>"
                               placeholder="seu@email.com"
                               class="w-full pl-11 pr-4 py-3 rounded-xl bg-slate-50 border-2 border-slate-200 focus:outline-none focus:border-marca-gold">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-marca-navy mb-1" for="senha">Senha</label>
                    <div class="relative">
                        <i class="fa-solid fa-lock absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                        <input type="password" id="senha" name="senha" required placeholder="••••••••"
                               class="w-full pl-11 pr-12 py-3 rounded-xl bg-slate-50 border-2 border-slate-200 focus:outline-none focus:border-marca-gold">
                        <button type="button" onclick="verSenha(this)" aria-label="Mostrar senha"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-marca-navy p-1"><i class="fa-solid fa-eye"></i></button>
                    </div>
                </div>
                <button class="w-full bg-marca-navy hover:bg-marca-ink text-white font-bold py-3 rounded-xl transition">
                    Entrar <i class="fa-solid fa-arrow-right ml-2"></i>
                </button>
            </form>
        </div>
        <p class="text-center text-xs text-slate-500 mt-6"><i class="fa-solid fa-shield-halved"></i> Acesso restrito · CRM Clínica &copy; <?= date('Y') ?></p>
    </div>
<script>
function verSenha(b){
    var c = document.getElementById('senha'), m = c.type === 'text';
    c.type = m ? 'password' : 'text';
    b.innerHTML = '<i class="fa-solid ' + (m ? 'fa-eye' : 'fa-eye-slash') + '"></i>';
}
</script>
</body>
</html>
