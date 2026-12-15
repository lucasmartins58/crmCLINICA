<?php
/*
================================================================
 LOGIN
================================================================
 - login.php              -> tela padrão (agência)
 - login.php?c=<slug>     -> tela personalizada da clínica (cores,
   fonte, logo/monograma e frase dela). Endereço curto:
   /crm-clinica/<slug> (regra no .htaccess).
 Numa tela de clínica só entra quem é da equipe daquela clínica.
 O e-mail identifica o usuário e, com ele, a empresa dele.
================================================================
*/
require_once __DIR__ . '/_app.php';   // config + cabeçalhos + identidade visual

// ---- Clínica do endereço (?c=slug) ----
$clinica = null;
$slug = strtolower(trim((string)($_GET['c'] ?? '')));
if ($slug !== '' && preg_match('/^[a-z0-9-]{2,60}$/', $slug)) {
    $st = conectar()->prepare("SELECT * FROM empresas WHERE slug = ? AND tipo = 'clinica' AND status <> 'cancelada'");
    $st->execute([$slug]);
    $clinica = $st->fetch() ?: null;
}
if ($clinica && !tem_identidade($clinica)) {   // sem cores definidas: usa um padrão neutro
    $clinica['cor_primaria'] = '#221E3D'; $clinica['cor_destaque'] = '#C9A45C';
}
$aqui = 'login.php' . ($clinica ? '?c=' . rawurlencode($clinica['slug']) : '');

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
        } elseif ($clinica && (int)$u['empresa_id'] !== (int)$clinica['id']) {
            $erro = 'Este acesso é exclusivo da equipe da ' . $clinica['nome'] . '.';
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
            if ($clinica) $_SESSION['login_slug'] = $clinica['slug'];   // "Sair" volta para esta tela
            // lembra (só neste navegador) qual tela de login usar se a sessão expirar
            setcookie('crm_acesso', $clinica ? $clinica['slug'] : '', [
                'expires' => $clinica ? time() + 60 * 86400 : time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);

            $pdo->prepare('UPDATE usuarios SET ultimo_login = NOW() WHERE id = ?')->execute([$u['id']]);
            redirecionar('entrando.php?para=' . rawurlencode($u['deve_trocar_senha'] ? 'senha.php?trocar=1' : 'index.php'));   // tela de carregamento
        }
    }
}

// ---- Campos do formulário (iguais nas duas telas) ----
function campos_login($erro, $corFoco) { ?>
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
                <input type="email" id="email" name="email" required autofocus value="<?= e($_POST['email'] ?? '') ?>" placeholder="seu@email.com"
                       class="w-full pl-11 pr-4 py-3 rounded-xl bg-slate-50 border-2 border-slate-200 focus:outline-none focus:border-marca-<?= $corFoco ?>">
            </div>
        </div>
        <div>
            <label class="block text-sm font-semibold text-marca-navy mb-1" for="senha">Senha</label>
            <div class="relative">
                <i class="fa-solid fa-lock absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                <input type="password" id="senha" name="senha" required placeholder="••••••••"
                       class="w-full pl-11 pr-12 py-3 rounded-xl bg-slate-50 border-2 border-slate-200 focus:outline-none focus:border-marca-<?= $corFoco ?>">
                <button type="button" onclick="verSenha(this)" aria-label="Mostrar senha"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-marca-navy p-1"><i class="fa-solid fa-eye"></i></button>
            </div>
        </div>
        <button class="w-full bg-marca-navy hover:bg-marca-ink text-white font-bold py-3 rounded-xl transition">
            Entrar <i class="fa-solid fa-arrow-right ml-2"></i>
        </button>
    </form>
<?php }

if ($clinica) {
    $paleta = paleta_clinica($clinica);
    $fonte  = in_array($clinica['fonte'], FONTES_CLINICA, true) ? $clinica['fonte'] : null;
    $logo   = logo_clinica($clinica);
    $icone  = $logo ?: 'data:image/svg+xml;base64,' . base64_encode(monograma_svg($clinica, 64, false));
} else {
    $paleta = ['ink' => '#16132A', 'navy' => '#221E3D', 'gold' => '#C9A45C', 'golddark' => '#A9853F', 'light' => '#F7F6FB'];
    $icone  = '../assets/selo.svg';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Entrar | <?= e($clinica ? $clinica['nome'] : 'CRM Clínica') ?></title>
    <link rel="icon" href="<?= e($icone) ?>">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: {
            colors: { marca: <?= json_encode($paleta) ?> },
            fontFamily: { sans: ['Inter','sans-serif'], display: ['"Plus Jakarta Sans"','sans-serif'] }
        }}};
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
    <?php if (!empty($fonte)): ?><link href="<?= e(link_fonte($fonte)) ?>" rel="stylesheet"><?php endif; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<?php if ($clinica):
    // ======================= TELA DA CLÍNICA =======================
    $p = e($clinica['cor_primaria']); $d = e($clinica['cor_destaque']); $ink = e($paleta['ink']);
    $estiloNome = $fonte ? "font-family:'" . e($fonte) . "',Georgia,serif;" : ''; ?>
<body class="min-h-screen bg-white font-sans lg:grid lg:grid-cols-[1.05fr_1fr]">
    <!-- Painel da marca -->
    <section class="relative overflow-hidden text-white flex flex-col justify-between px-8 py-10 lg:px-14 lg:py-14 min-h-[42vh] lg:min-h-screen"
             style="background:linear-gradient(140deg, <?= $p ?> 0%, <?= $ink ?> 100%);">
        <!-- ornamentos: anéis concêntricos e o monograma gigante, bem suaves -->
        <svg class="absolute -right-40 -bottom-40 w-[34rem] h-[34rem] opacity-[0.16]" viewBox="0 0 200 200" aria-hidden="true">
            <?php for ($r = 98; $r > 20; $r -= 13): ?><circle cx="100" cy="100" r="<?= $r ?>" fill="none" stroke="<?= $d ?>" stroke-width=".6"/><?php endfor; ?>
        </svg>
        <div class="absolute -left-24 -top-24 w-80 h-80 rounded-full blur-3xl opacity-25" style="background:<?= $d ?>"></div>
        <div class="absolute -left-20 -bottom-36 opacity-[0.05] hidden lg:block" aria-hidden="true"><?= monograma_svg($clinica, 360, true) ?></div>

        <p class="relative text-[0.7rem] uppercase tracking-[0.3em]" style="color:<?= $d ?>">Área exclusiva da equipe</p>

        <div class="relative my-10">
            <div class="mb-6">
                <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="" class="h-24 w-auto">
                <?php else: ?><?= monograma_svg($clinica, 96, true) ?><?php endif; ?>
            </div>
            <h1 class="text-4xl lg:text-5xl leading-tight" style="<?= $estiloNome ?>"><?= e($clinica['nome']) ?></h1>
            <?php if ($clinica['frase']): ?>
                <div class="flex items-center gap-3 mt-4">
                    <span class="h-px w-10" style="background:<?= $d ?>"></span>
                    <p class="text-base lg:text-lg" style="color:<?= $d ?>"><?= e($clinica['frase']) ?></p>
                </div>
            <?php endif; ?>
        </div>

        <p class="relative text-xs text-white/60"><?= e($clinica['cidade'] ?: '') ?></p>
    </section>

    <!-- Formulário -->
    <section class="flex flex-col justify-center px-6 py-10 sm:px-12 lg:px-20" style="background:<?= e($paleta['light']) ?>;">
        <div class="w-full max-w-sm mx-auto">
            <h2 class="text-2xl font-bold text-marca-ink">Acesse sua conta</h2>
            <p class="text-sm text-slate-500 mt-1 mb-7">Entre com o e-mail e a senha que você recebeu da clínica.</p>
            <div class="bg-white rounded-2xl shadow-xl shadow-black/5 p-7 border-t-4" style="border-color:<?= $d ?>">
                <?php campos_login($erro, 'navy'); ?>
            </div>
            <p class="text-xs text-slate-400 mt-8 flex items-center justify-center gap-2">
                <i class="fa-solid fa-shield-halved"></i> Acesso restrito · <?= e($clinica['nome']) ?>
            </p>
            <p class="text-[0.7rem] text-slate-400 mt-3 flex items-center justify-center gap-1.5">
                <img src="../assets/selo.svg" alt="" class="h-3.5 w-auto">
                Plataforma <strong class="font-semibold text-slate-500">CRM Clínica</strong>
            </p>
        </div>
    </section>

<?php else:
    // ======================= TELA PADRÃO (AGÊNCIA) ======================= ?>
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
            <?php campos_login($erro, 'gold'); ?>
        </div>
        <p class="text-center text-xs text-slate-500 mt-6"><i class="fa-solid fa-shield-halved"></i> Acesso restrito · CRM Clínica &copy; <?= date('Y') ?></p>
    </div>
<?php endif; ?>

<script>
function verSenha(b){
    var c = document.getElementById('senha'), m = c.type === 'text';
    c.type = m ? 'password' : 'text';
    b.innerHTML = '<i class="fa-solid ' + (m ? 'fa-eye' : 'fa-eye-slash') + '"></i>';
}
</script>
</body>
</html>
