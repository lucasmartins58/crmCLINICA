<?php
/*
================================================================
 ENTRANDO — tela de carregamento ao entrar num sistema
================================================================
 Mostrada depois do login, quando o admin da agência entra numa
 clínica e quando volta para a agência. Animação em 4 estados
 (verificando → carregando → preparando → pronto), nas cores do
 sistema em que a pessoa está entrando; depois segue para ?para=.
 Clique em qualquer lugar pula a animação.
 Respeita "reduzir movimento" do sistema operacional.
================================================================
*/
require_once __DIR__ . '/_app.php';
if (!esta_logado()) redirecionar('login.php');

// Só destinos internos conhecidos (nada de redirecionamento aberto)
$destinos = ['index.php', 'dashboard.php', 'oportunidades.php', 'atividades.php', 'clinicas.php', 'senha.php?trocar=1'];
$para = in_array($_GET['para'] ?? '', $destinos, true) ? $_GET['para'] : 'index.php';
$modo = $_GET['modo'] ?? 'login';            // login | clinica | agencia

$t       = tema();
$c       = $t['cores'];
$nome    = $t['nome'];
$pessoa  = explode(' ', trim($_SESSION['nome'] ?? ''))[0];
$ehAgencia = contexto_eh_agencia();

$copy = [
    'starting'  => ['Verificando acesso', 'Confirmando sua sessão'],
    'working'   => ['Carregando', ($ehAgencia ? 'Buscando os dados da agência' : 'Buscando os dados da ' . $nome)],
    'progress'  => ['Preparando', $ehAgencia ? 'Clínicas, mensalidades e funil' : 'Funil, agenda e metas'],
    'completed' => ['Pronto', $pessoa ? 'Olá, ' . $pessoa : 'Bem-vindo'],
];
if ($modo === 'clinica') {
    $copy['starting'] = ['Entrando na clínica', $nome];
    $copy['completed'] = ['Pronto', 'Você está no CRM da ' . $nome];
} elseif ($modo === 'agencia') {
    $copy['starting'] = ['Voltando para a agência', 'Saindo da visão da clínica'];
    $copy['completed'] = ['Pronto', 'De volta ao painel da agência'];
}

// Marca pequena acima da animação
if ($t['marca'] === 'clinica') {
    $marca = ($t['logo'] ? '<img src="' . e($t['logo']) . '" alt="" class="m-ico" style="object-fit:contain">' : monograma_svg($t['empresa'], 38, false))
           . '<span style="font-size:20px;color:' . e($c['navy']) . ';' . ($t['fonte'] ? "font-family:'" . e($t['fonte']) . "',Georgia,serif" : '') . '">' . e($nome) . '</span>';
} else {
    $marca = '<img src="../assets/selo.svg" alt="" class="m-ico"><span style="font-weight:700;color:' . e($c['navy']) . '">CRM Clínica</span>';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Entrando… | <?= e($nome) ?></title>
    <link rel="icon" href="<?= e($t['icone']) ?>">
    <?php if (!empty($t['fonte'])): ?><link href="<?= e(link_fonte($t['fonte'])) ?>" rel="stylesheet"><?php endif; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <noscript><meta http-equiv="refresh" content="0;url=<?= e($para) ?>"></noscript>
    <style>
        :root { --aa-fg: <?= e($c['navy']) ?>; --aa-dim: <?= e($c['gold']) ?>; --aa-ease: cubic-bezier(0.16, 1, 0.3, 1); }
        * { box-sizing: border-box; }
        html, body { margin: 0; height: 100%; }
        body {
            font-family: Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: radial-gradient(ellipse at 50% 42%, #FFFFFF 0%, <?= e($c['light']) ?> 70%);
            color: var(--aa-fg); cursor: default;
            display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 44px;
        }
        .marca { display: flex; align-items: center; gap: 12px; opacity: .9; }
        .marca svg { display: block; }
        .marca .m-ico { height: 36px; width: 36px; display: block; }
        .marca .m-nome { height: 20px; width: auto; display: block; }

        /* ----- Cartão: ícone + título + descrição ----- */
        .aa-card { display: flex; align-items: center; gap: 18px; min-height: 64px;
                   transition: opacity .22s cubic-bezier(.22,1,.36,1), transform .22s cubic-bezier(.22,1,.36,1), filter .22s cubic-bezier(.22,1,.36,1); }
        .aa-card.saindo  { opacity: 0; transform: translateY(-4px); filter: blur(4px); }
        .aa-card.chegando{ opacity: 0; transform: translateY(6px);  filter: blur(4px); transition: none; }
        .aa-icon { position: relative; width: 52px; height: 52px; display: flex; align-items: center; justify-content: center; color: var(--aa-fg); flex-shrink: 0; }
        .aa-icon::before { content: ''; position: absolute; inset: 0; border-radius: 50%;
                           background: radial-gradient(circle, color-mix(in srgb, var(--aa-fg) 12%, transparent), transparent 70%); filter: blur(8px); }
        .aa-icon svg { position: relative; transform: scale(1.3); overflow: visible; display: none; }
        .aa-icon svg.ativo { display: block; }
        .aa-text { display: flex; flex-direction: column; gap: 4px; }
        .aa-title { font-size: 22px; line-height: 28px; font-weight: 500; letter-spacing: -0.02em; color: var(--aa-fg); }
        .aa-desc  { font-size: 15px; line-height: 20px; letter-spacing: -0.01em; color: color-mix(in srgb, var(--aa-fg) 60%, #8a8a8a); }

        /* ----- Animações (portadas do componente Agent Activity) ----- */
        .aa-rule { opacity: 0.24; }
        .aa-band { opacity: 0.22; animation: aa-band 1.8s ease-in-out infinite; }
        @keyframes aa-band { 0% { opacity: 0.22; } 32% { opacity: 1; } 66%, 100% { opacity: 0.22; } }
        .aa-dot { transform-box: fill-box; transform-origin: center; animation: aa-dot 1.5s ease-in-out infinite; }
        @keyframes aa-dot { 0%, 100% { transform: translateY(-8px); } 50% { transform: translateY(8px); } }
        .aa-dot-window { opacity: 0; animation: aa-dot-window 2.2s linear infinite; }
        @keyframes aa-dot-window { 0% { opacity: 0; } 12% { opacity: 1; } 52% { opacity: 1; } 68%, 100% { opacity: 0; } }
        .aa-packet { animation-name: aa-packet; animation-timing-function: cubic-bezier(0.45, 0, 0.55, 1); animation-iteration-count: infinite; }
        @keyframes aa-packet { 0% { transform: translateX(0); } 100% { transform: translateX(52px); } }
        .aa-drop { opacity: 0; animation: aa-drop 1.15s cubic-bezier(0.55, 0, 0.75, 0.6) both; }
        @keyframes aa-drop { 0% { opacity: 1; transform: translateY(0); } 92% { opacity: 1; } 100% { opacity: 0; transform: translateY(54px); } }
        .aa-rule-settle { animation: aa-rule-settle 0.5s ease-out 1.05s both; }
        @keyframes aa-rule-settle { from { opacity: 0.24; } to { opacity: 0.1; } }
        .aa-ring { stroke-dasharray: 1; stroke-dashoffset: 1; opacity: 0.35; animation: aa-draw 0.7s var(--aa-ease) 1.05s both; }
        .aa-check { stroke-dasharray: 1; stroke-dashoffset: 1; animation: aa-draw 0.55s var(--aa-ease) 1.2s both; }
        @keyframes aa-draw { to { stroke-dashoffset: 0; } }
        .aa-title-live {
            background: linear-gradient(90deg, var(--aa-fg) 0%, var(--aa-fg) 38%, var(--aa-dim) 50%, var(--aa-fg) 62%, var(--aa-fg) 100%);
            background-size: 260% 100%; -webkit-background-clip: text; background-clip: text; color: transparent;
            animation: aa-shimmer 2.2s linear infinite;
        }
        @keyframes aa-shimmer { from { background-position: 100% 0; } to { background-position: 0% 0; } }
        .aa-ellipsis span { animation: aa-ellipsis 1.4s ease-in-out infinite; }
        .aa-ellipsis span:nth-child(2) { animation-delay: 0.18s; }
        .aa-ellipsis span:nth-child(3) { animation-delay: 0.36s; }
        @keyframes aa-ellipsis { 0%, 60%, 100% { opacity: 0.25; } 30% { opacity: 1; } }
        .aa-enter { animation: aa-enter 0.8s var(--aa-ease) both; }
        @keyframes aa-enter { from { opacity: 0; transform: translateY(14px) scale(0.97); filter: blur(6px); } }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation: none !important; transition: none !important; }
            .aa-band { opacity: 0.6; } .aa-dot-window { opacity: 1; }
            .aa-packet, .aa-drop { opacity: 0; } .aa-ring, .aa-check { stroke-dashoffset: 0; }
            .aa-title-live { color: var(--aa-fg); background: none; }
        }
    </style>
</head>
<body>
    <div class="marca aa-enter"><?= $marca ?></div>

    <div class="aa-enter" role="status" aria-live="polite">
        <div class="aa-card" id="aa-card">
            <div class="aa-icon" aria-hidden="true">
                <!-- Verificando: esfera com faixas que acendem de cima para baixo -->
                <svg data-estado="starting" width="40" height="40" viewBox="0 0 40 40" fill="none">
                    <defs>
                        <clipPath id="cp-sphere"><circle cx="20" cy="20" r="18"/></clipPath>
                        <radialGradient id="g-shade" cx="38%" cy="30%" r="72%">
                            <stop offset="0%" stop-color="#fff"/><stop offset="70%" stop-color="#b3b3b3"/><stop offset="100%" stop-color="#4d4d4d"/>
                        </radialGradient>
                        <mask id="m-shade" maskUnits="userSpaceOnUse" x="0" y="0" width="40" height="40"><rect width="40" height="40" fill="url(#g-shade)"/></mask>
                    </defs>
                    <g clip-path="url(#cp-sphere)"><g mask="url(#m-shade)">
                    <?php for ($i = 0; $i < 8; $i++): $y = 2.4 + $i * 4.5; $bow = 1.2 + abs($i - 3.5) * 0.35; $h = 2.7; ?>
                        <path d="M0 <?= $y ?> Q20 <?= $y + $bow ?> 40 <?= $y ?> L40 <?= $y + $h ?> Q20 <?= $y + $h + $bow ?> 0 <?= $y + $h ?> Z" fill="currentColor" class="aa-band" style="animation-delay:<?= $i * 0.11 ?>s"/>
                    <?php endfor; ?>
                    </g></g>
                </svg>
                <!-- Carregando: linhas verticais com pontos numa onda -->
                <svg data-estado="working" width="40" height="40" viewBox="0 0 40 40" fill="none">
                    <defs><clipPath id="cp-wave"><circle cx="20" cy="20" r="18"/></clipPath></defs>
                    <g clip-path="url(#cp-wave)">
                    <?php $xs = [4, 8, 12, 16, 20, 24, 28, 32, 36];
                    foreach ($xs as $x): ?><line x1="<?= $x ?>" x2="<?= $x ?>" y1="0" y2="40" stroke="currentColor" stroke-width="0.9" class="aa-rule"/><?php endforeach;
                    foreach ($xs as $i => $x): ?>
                        <g class="aa-dot-window" style="animation-delay:<?= round($i * 0.13 - 2.2, 2) ?>s"><circle cx="<?= $x ?>" cy="20" r="1.75" fill="currentColor" class="aa-dot" style="animation-delay:<?= round(-$i * 0.16, 2) ?>s"/></g>
                    <?php endforeach; ?>
                    </g>
                </svg>
                <!-- Preparando: linhas horizontais com pacotes correndo -->
                <svg data-estado="progress" width="40" height="40" viewBox="0 0 40 40" fill="none">
                    <defs><clipPath id="cp-stream"><circle cx="20" cy="20" r="18"/></clipPath></defs>
                    <g clip-path="url(#cp-stream)">
                    <?php $streams = [[6,7,1.5,.1],[10,5,1.9,.9],[14,9,1.3,.4],[18,6,1.7,1.2],[22,8,1.4,.2],[26,5,2.0,.7],[30,7,1.6,1.0],[34,6,1.8,.5]];
                    foreach ($streams as $s): ?><line x1="0" x2="40" y1="<?= $s[0] ?>" y2="<?= $s[0] ?>" stroke="currentColor" stroke-width="0.9" class="aa-rule"/><?php endforeach;
                    foreach ($streams as $s): ?>
                        <rect x="<?= -$s[1] ?>" y="<?= $s[0] - 0.95 ?>" width="<?= $s[1] ?>" height="1.9" rx="0.95" fill="currentColor" class="aa-packet" style="animation-duration:<?= $s[2] ?>s;animation-delay:<?= -$s[3] ?>s"/>
                    <?php endforeach; ?>
                    </g>
                </svg>
                <!-- Pronto: chuva de barras e o "check" -->
                <svg data-estado="completed" width="40" height="40" viewBox="0 0 40 40" fill="none">
                    <defs><clipPath id="cp-rain"><circle cx="20" cy="20" r="18"/></clipPath></defs>
                    <g clip-path="url(#cp-rain)">
                    <?php $rain = [0.06, 0.22, 0, 0.3, 0.12, 0.26, 0.04, 0.18, 0.1];
                    foreach ($xs as $x): ?><line x1="<?= $x ?>" x2="<?= $x ?>" y1="0" y2="40" stroke="currentColor" stroke-width="0.9" class="aa-rule aa-rule-settle"/><?php endforeach;
                    foreach ($xs as $i => $x): ?><rect x="<?= $x - 0.8 ?>" y="-9" width="1.6" height="7" rx="0.8" fill="currentColor" class="aa-drop" style="animation-delay:<?= $rain[$i] ?>s"/><?php endforeach; ?>
                    </g>
                    <circle cx="20" cy="20" r="18.6" stroke="currentColor" stroke-width="1" pathLength="1" class="aa-ring"/>
                    <path d="M12.6 20.6 L17.6 25.4 L27.6 14.8" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" pathLength="1" class="aa-check"/>
                </svg>
            </div>
            <div class="aa-text">
                <span class="aa-title" id="aa-title"></span>
                <span class="aa-desc" id="aa-desc"></span>
            </div>
        </div>
    </div>

    <script>
    (function () {
        var COPY  = <?= json_encode($copy, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        var PARA  = <?= json_encode($para, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        var ORDEM = ['starting', 'working', 'progress', 'completed'];
        var reduz = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var PASSO = reduz ? 350 : 700;          // tempo de cada estado
        var FINAL = reduz ? 500 : 1600;         // o "check" termina de desenhar em ~1,75 s
        var card = document.getElementById('aa-card');
        var titulo = document.getElementById('aa-title');
        var desc = document.getElementById('aa-desc');
        var foi = false;

        function ir() { if (foi) return; foi = true; window.location.replace(PARA); }

        function pintar(estado) {
            document.querySelectorAll('.aa-icon svg').forEach(function (svg) {
                var ativo = svg.getAttribute('data-estado') === estado;
                if (ativo) {   // recria o nó para reiniciar as animações de "uma vez só"
                    var novo = svg.cloneNode(true); novo.classList.add('ativo'); svg.parentNode.replaceChild(novo, svg);
                } else svg.classList.remove('ativo');
            });
            var vivo = estado !== 'completed';
            titulo.className = 'aa-title' + (vivo ? ' aa-title-live' : '');
            titulo.textContent = COPY[estado][0];
            if (vivo) {
                var r = document.createElement('span'); r.className = 'aa-ellipsis'; r.setAttribute('aria-hidden', 'true');
                r.innerHTML = '<span>.</span><span>.</span><span>.</span>'; titulo.appendChild(r);
            }
            desc.textContent = COPY[estado][1];
        }

        function trocar(estado) {
            if (reduz) { pintar(estado); return; }
            card.classList.add('saindo');
            setTimeout(function () {
                pintar(estado);
                card.classList.remove('saindo'); card.classList.add('chegando');
                void card.offsetWidth;   // força o reflow para a transição de entrada
                card.classList.remove('chegando');
            }, 200);
        }

        pintar('starting');
        ORDEM.slice(1).forEach(function (estado, i) { setTimeout(function () { trocar(estado); }, PASSO * (i + 1)); });
        setTimeout(ir, PASSO * 3 + FINAL);
        document.addEventListener('click', ir);
        document.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' || ev.key === 'Escape' || ev.key === ' ') ir(); });
    })();
    </script>
</body>
</html>
