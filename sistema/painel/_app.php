<?php
/*
================================================================
 _APP.PHP — núcleo do painel (incluído por todas as telas)
================================================================
 - Carrega o config e aplica os cabeçalhos de segurança
 - pagina_inicio($titulo, $ativa) / pagina_fim(): esqueleto HTML,
   menu lateral retrátil, identidade visual por contexto,
   faixa "você está dentro da clínica X" e mensagens flash
================================================================
*/
require_once __DIR__ . '/../config.php';
headers_seguranca();

/*
 ---------------------------------------------------------------
 IDENTIDADE VISUAL POR CONTEXTO
 ---------------------------------------------------------------
  - Agência: visual padrão do produto (azul/dourado + selo "CRM Clínica")
  - Clínicas: identidade de CADA clínica (empresas.cor_primaria, cor_destaque,
    fonte, frase e slug). Logo próprio em assets/clinicas/<slug>.(svg|png|webp)
    ou, sem arquivo, um monograma com as iniciais desenhado pelo sistema.
    Clínica sem cores definidas usa o visual genérico (azul/dourado + selo).
  As classes das telas são sempre as mesmas (bg-marca-ink, text-marca-gold…);
  só os VALORES das cores mudam conforme o contexto.
*/

/** Fontes oferecidas para o nome da clínica (Google Fonts, peso 400). */
const FONTES_CLINICA = ['Cormorant Garamond', 'Playfair Display', 'Marcellus', 'Josefin Sans', 'Cinzel', 'Lora', 'DM Serif Display', 'Montserrat'];

/** Mistura duas cores #RRGGBB (t=0 -> a, t=1 -> b). */
function misturar_cor($a, $b, $t) {
    $ca = sscanf($a, '#%02x%02x%02x'); $cb = sscanf($b, '#%02x%02x%02x');
    return sprintf('#%02X%02X%02X', ...array_map(function ($x, $y) use ($t) { return (int)round($x + ($y - $x) * $t); }, $ca, $cb));
}

/** Linha da empresa em contexto (com cache por requisição). */
function empresa_contexto() {
    static $cache = [];
    $id = empresa_id();
    if (!$id) return null;
    if (!array_key_exists($id, $cache)) {
        $st = conectar()->prepare('SELECT * FROM empresas WHERE id = ?');
        $st->execute([$id]);
        $cache[$id] = $st->fetch() ?: null;
    }
    return $cache[$id];
}

/** A clínica tem identidade própria configurada? */
function tem_identidade($e) {
    return $e && preg_match('/^#[0-9A-Fa-f]{6}$/', (string)$e['cor_primaria']) && preg_match('/^#[0-9A-Fa-f]{6}$/', (string)$e['cor_destaque']);
}

/** Paleta do painel derivada das duas cores da clínica. */
function paleta_clinica($e) {
    $p = strtoupper($e['cor_primaria']); $d = strtoupper($e['cor_destaque']);
    return ['ink' => misturar_cor($p, '#000000', .38), 'navy' => $p, 'gold' => $d,
            'golddark' => misturar_cor($d, '#000000', .45), 'light' => misturar_cor($d, '#FFFFFF', .9)];
}

/** URL do Google Fonts para a fonte da clínica (ou null). */
function link_fonte($fonte) {
    if (!in_array($fonte, FONTES_CLINICA, true)) return null;
    return 'https://fonts.googleapis.com/css2?family=' . str_replace(' ', '+', $fonte) . '&display=swap';
}

/** Logo próprio da clínica (arquivo em assets/clinicas/<slug>.*), ou null. */
function logo_clinica($e) {
    if (!$e || empty($e['slug'])) return null;
    foreach (['svg', 'png', 'webp', 'jpg', 'jpeg'] as $ext) {
        if (is_file(__DIR__ . "/../assets/clinicas/{$e['slug']}.$ext")) return "../assets/clinicas/{$e['slug']}.$ext";
    }
    return null;
}

/** Iniciais para o monograma: ignora "Clínica", "Instituto", "Studio", "de"... */
function iniciais_marca($nome) {
    $palavras = array_values(array_filter(preg_split('/\s+/u', trim((string)$nome)), function ($w) {
        return !in_array(mb_strtolower($w), ['clínica', 'clinica', 'instituto', 'studio', 'espaço', 'centro', 'de', 'da', 'do', 'das', 'dos', 'e'], true);
    }));
    if (!$palavras) $palavras = [$nome];
    $ini = mb_substr($palavras[0], 0, 1) . (isset($palavras[1]) ? mb_substr($palavras[1], 0, 1) : '');
    return mb_strtoupper($ini);
}

/**
 * Monograma SVG da clínica (círculo duplo + iniciais na fonte dela).
 * $sobreEscuro: true = traço no destaque e letras brancas (login, menu); false = tudo na cor primária.
 */
function monograma_svg($e, $tam = 64, $sobreEscuro = true) {
    $p = e($e['cor_primaria'] ?: '#221E3D'); $d = e($e['cor_destaque'] ?: '#C9A45C');
    $linha = $sobreEscuro ? $d : $p; $letra = $sobreEscuro ? '#FFFFFF' : $p;
    $fonte = e(in_array($e['fonte'] ?? '', FONTES_CLINICA, true) ? $e['fonte'] : 'Georgia');
    $ini = e(iniciais_marca($e['nome']));
    $tamFonte = mb_strlen(iniciais_marca($e['nome'])) > 1 ? 34 : 42;
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="' . (int)$tam . '" height="' . (int)$tam . '" role="img" aria-label="' . e($e['nome']) . '">'
         . '<circle cx="50" cy="50" r="47" fill="none" stroke="' . $linha . '" stroke-width="2"/>'
         . '<circle cx="50" cy="50" r="41" fill="none" stroke="' . $linha . '" stroke-width=".8" opacity=".7"/>'
         . '<text x="50" y="50" dy=".35em" text-anchor="middle" font-family="\'' . $fonte . '\', Georgia, serif" font-size="' . $tamFonte . '" letter-spacing="1" fill="' . $letra . '">' . $ini . '</text>'
         . '</svg>';
}

/** Tema do contexto atual: paleta + logos. */
function tema() {
    $e = contexto_eh_agencia() ? null : empresa_contexto();   // a agência usa o visual padrão
    if (tem_identidade($e)) {
        $logo = logo_clinica($e);
        return [
            'marca'   => 'clinica',
            'nome'    => $e['nome'],
            'cores'   => paleta_clinica($e),
            'empresa' => $e,
            'logo'    => $logo,
            // ícone da aba: logo próprio, ou o monograma como SVG embutido
            'icone'   => $logo ?: 'data:image/svg+xml;base64,' . base64_encode(str_replace('#FFFFFF', $e['cor_primaria'], monograma_svg($e, 64, false))),
            'textura' => null,
            'fonte'   => in_array($e['fonte'], FONTES_CLINICA, true) ? $e['fonte'] : null,
        ];
    }
    return [
        'marca'  => 'generico',
        'nome'   => 'CRM Clínica',
        'cores'  => ['ink' => '#16132A', 'navy' => '#221E3D', 'gold' => '#C9A45C', 'golddark' => '#A9853F', 'light' => '#F7F6FB'],
        'simbolo'=> '../assets/selo.svg',
        'simbolo_claro' => '../assets/selo.svg',
        'icone'  => '../assets/selo.svg',
        'textura'=> null,
        'fonte'  => null,
    ];
}

/** Fundo do menu lateral: na clínica, um degradê nas cores dela; no padrão, a cor sólida. */
function estilo_menu() {
    $t = tema();
    if ($t['marca'] === 'clinica') {
        return 'background-image:linear-gradient(170deg,' . e($t['cores']['navy']) . ' 0%,' . e($t['cores']['ink']) . ' 70%);';
    }
    return '';
}

/** Marca do topo do menu (fundo escuro) e da barra do celular (fundo claro). */
function marca_html($fundoEscuro = true) {
    $t = tema();
    if ($t['marca'] === 'clinica') {
        $e = $t['empresa'];
        $icone = $t['logo'] ? '<img src="' . e($t['logo']) . '" alt="" class="h-8 w-8 object-contain flex-shrink-0">' : monograma_svg($e, 32, $fundoEscuro);
        $fonte = $t['fonte'] ? "font-family:'" . e($t['fonte']) . "',Georgia,serif;" : '';
        return '<span class="flex-shrink-0">' . $icone . '</span><span class="text-lg leading-tight truncate" style="' . $fonte . '">' . e($e['nome']) . '</span>';
    }
    return '<img src="../assets/selo.svg" alt="" class="w-7 h-7 flex-shrink-0"><span class="font-display font-extrabold text-lg whitespace-nowrap">CRM Clínica</span>';
}

/** Atividades atrasadas + de hoje do usuário (ou sem responsável) — o número vermelho no menu. */
function contador_atividades() {
    try {
        $st = conectar()->prepare('SELECT COUNT(*) FROM atividades WHERE empresa_id = ? AND concluida = 0 AND data <= CURDATE()
                                    AND (responsavel_id = ? OR responsavel_id IS NULL)');
        $st->execute([empresa_id(), $_SESSION['uid'] ?? 0]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) { return 0; }   // banco sem a tabela (fase3.sql não rodado)
}

/** Itens do menu. [arquivo|null, ícone, rótulo, quem vê]. arquivo null = "em breve". */
function menu_itens() {
    $crm = [
        'inicio'        => ['index.php',    'fa-solid fa-house',          'Início'],
        'oportunidades' => ['oportunidades.php', 'fa-solid fa-filter-circle-dollar', 'Oportunidades'],
        'atividades'    => ['atividades.php', 'fa-solid fa-calendar-check', 'Atividades', contador_atividades()],
        'dashboard'     => ['dashboard.php', 'fa-solid fa-chart-line',    'Dashboard'],
        'produtos'      => ['produtos.php', 'fa-solid fa-syringe',        'Produtos'],
    ];
    if (contexto_eh_agencia()) $crm['produtos'][1] = 'fa-solid fa-box-open';   // na agência são planos/serviços

    $agencia = [];
    if (eh_super() && !acessando_clinica()) {
        $agencia = [
            'clinicas'     => ['clinicas.php', 'fa-solid fa-hospital',    'Clínicas clientes'],
            'visao'        => ['visao_clinicas.php', 'fa-solid fa-binoculars', 'Visão das clínicas'],
            'mensalidades' => ['mensalidades.php', 'fa-solid fa-file-invoice-dollar', 'Mensalidades'],
        ];
    }
    $config = [];
    if (eh_admin()) {
        $config['usuarios'] = ['usuarios.php', 'fa-solid fa-users-gear', 'Usuários'];
        $config['canais']   = ['canais.php',   'fa-solid fa-bullhorn',    'Canais de aquisição'];
    }

    return ['CRM' => $crm, 'Agência' => $agencia, 'Configurações' => $config];
}

function pagina_inicio($titulo, $ativa = '') {
    $nome  = $_SESSION['nome'] ?? 'Usuário';
    $papel = eh_admin() ? 'Administrador' : 'Atendente';
    $flash = pegar_flash();
    $tema  = tema();
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($titulo) ?> | <?= e($tema['nome']) ?></title>
    <link rel="icon" href="<?= e($tema['icone']) ?>">
    <?php if (!empty($tema['fonte'])): ?><link href="<?= e(link_fonte($tema['fonte'])) ?>" rel="stylesheet"><?php endif; ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: {
            colors: { marca: <?= json_encode($tema['cores']) ?> },
            fontFamily: { sans: ['Inter','sans-serif'], display: ['"Plus Jakarta Sans"','sans-serif'] }
        }}};
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @media (min-width: 768px){
            #sidebar{ width: 4.25rem; transition: width .22s ease; }
            #sidebar:hover, html.sb-fixo #sidebar{ width: 15rem; }
            #sidebar .sb-label{ opacity: 0; transition: opacity .12s ease; pointer-events: none; }
            #sidebar:hover .sb-label, html.sb-fixo #sidebar .sb-label{ opacity: 1; pointer-events: auto; }
            #sidebar .sb-sec{ height: 0; opacity: 0; overflow: hidden; padding: 0; margin: 0; }
            #sidebar:hover .sb-sec, html.sb-fixo #sidebar .sb-sec{ height: auto; opacity: 1; }
            body{ padding-left: 4.25rem; transition: padding-left .22s ease; }
            html.sb-fixo body{ padding-left: 15rem; }
        }
        @media (max-width: 767px){
            #sidebar{ transform: translateX(-100%); transition: transform .2s ease; }
            #sidebar.sb-mob{ transform: translateX(0); }
            body{ padding-top: 4rem; }
        }
        [x-cloak]{ display:none !important; }
    </style>
    <script>(function(){ try { if (localStorage.getItem('crm_sb_fixo') === '1') document.documentElement.classList.add('sb-fixo'); } catch(e){} })();</script>
</head>
<body class="bg-marca-light text-slate-800 font-sans min-h-screen">

    <!-- Barra superior (celular) -->
    <div class="md:hidden fixed top-0 inset-x-0 h-16 bg-white border-b border-slate-200 z-40 flex items-center justify-between px-4">
        <button onclick="sbMobileOpen()" class="text-marca-navy text-xl w-10 h-10" aria-label="Abrir menu"><i class="fa-solid fa-bars"></i></button>
        <span class="flex items-center gap-2 text-marca-navy"><?= marca_html(false) ?></span>
        <span class="w-10"></span>
    </div>
    <div id="sb-backdrop" onclick="sbMobileClose()" class="md:hidden fixed inset-0 bg-black/40 z-40 hidden"></div>

    <!-- Menu lateral -->
    <aside id="sidebar" class="fixed top-0 left-0 h-screen w-60 bg-marca-ink text-white z-50 flex flex-col overflow-x-hidden" style="<?= estilo_menu() ?>">
        <div class="flex items-center gap-2 h-16 flex-shrink-0 border-b border-white/10 px-3">
            <button onclick="sbHamburger()" title="Recolher / fixar o menu" class="w-11 h-10 rounded-lg hover:bg-white/10 flex items-center justify-center flex-shrink-0"><i class="fa-solid fa-bars text-lg"></i></button>
            <a href="index.php" class="sb-label flex items-center gap-2 min-w-0">
                <?= marca_html(true) ?>
            </a>
        </div>

        <!-- Empresa em que está trabalhando -->
        <div class="sb-label px-4 py-3 border-b border-white/10">
            <p class="text-[0.6rem] uppercase tracking-wider text-slate-500"><?= contexto_eh_agencia() ? 'Agência' : 'Clínica' ?></p>
            <p class="text-sm font-semibold text-marca-gold truncate whitespace-nowrap" title="<?= e(empresa_nome()) ?>"><?= e(empresa_nome()) ?></p>
        </div>

        <nav class="flex-1 overflow-y-auto overflow-x-hidden px-2 py-3 space-y-1">
            <?php $primeira = true;
            foreach (menu_itens() as $secao => $itens):
                if (!$itens) continue;
                if (!$primeira): ?>
                    <div class="my-2 border-t border-white/10"></div>
                    <p class="sb-sec px-3 pb-1 text-[0.6rem] font-bold uppercase tracking-wider text-slate-500"><?= e($secao) ?></p>
                <?php endif; $primeira = false;
                foreach ($itens as $chave => $it):
                    $base = 'flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm transition';
                    if ($it[0] === null): ?>
                        <span title="<?= e($it[2]) ?> — em breve" class="<?= $base ?> text-slate-500 cursor-default">
                            <i class="<?= $it[1] ?> w-6 text-center text-base flex-shrink-0"></i>
                            <span class="sb-label whitespace-nowrap"><?= e($it[2]) ?> <span class="ml-1 text-[0.6rem] uppercase bg-white/10 rounded px-1.5 py-0.5">em breve</span></span>
                        </span>
                    <?php else:
                        $cls = ($ativa === $chave) ? 'bg-white/15 text-white font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white'; ?>
                        <a href="<?= $it[0] ?>" title="<?= e($it[2]) ?>" class="<?= $base ?> <?= $cls ?> relative">
                            <i class="<?= $it[1] ?> w-6 text-center text-base flex-shrink-0"></i>
                            <span class="sb-label whitespace-nowrap"><?= e($it[2]) ?></span>
                            <?php if (!empty($it[3])): ?>
                                <span class="absolute top-1 left-7 min-w-[1.1rem] h-[1.1rem] px-1 rounded-full bg-red-500 text-white text-[0.6rem] font-bold flex items-center justify-center" title="<?= (int)$it[3] ?> atividade(s) para hoje ou atrasada(s)"><?= (int)$it[3] > 99 ? '99+' : (int)$it[3] ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endif;
                endforeach;
            endforeach; ?>
        </nav>

        <div class="flex-shrink-0 border-t border-white/10 p-2">
            <div class="flex items-center gap-2 px-1.5 py-1.5">
                <div class="bg-marca-gold text-marca-ink w-9 h-9 rounded-full flex items-center justify-center font-bold flex-shrink-0" title="<?= e($nome) ?>">
                    <?= e(mb_strtoupper(mb_substr($nome, 0, 1))) ?>
                </div>
                <div class="sb-label min-w-0">
                    <p class="text-sm font-bold truncate whitespace-nowrap"><?= e($nome) ?></p>
                    <p class="text-[0.65rem] text-slate-400"><?= $papel ?><?= eh_agencia() ? ' · Agência' : '' ?></p>
                </div>
            </div>
            <div class="sb-label flex gap-1 mt-1">
                <a href="senha.php" class="flex-1 flex items-center justify-center gap-2 text-xs text-slate-300 hover:bg-white/10 rounded-lg py-2 whitespace-nowrap"><i class="fa-solid fa-key"></i> Senha</a>
                <a href="logout.php" class="flex-1 flex items-center justify-center gap-2 text-xs text-slate-300 hover:bg-red-500/20 hover:text-red-300 rounded-lg py-2 whitespace-nowrap"><i class="fa-solid fa-right-from-bracket"></i> Sair</a>
            </div>
        </div>
    </aside>

    <main class="min-h-screen">
        <?php if (acessando_clinica()): ?>
            <div class="bg-marca-gold/15 border-b border-marca-gold/40 px-4 md:px-8 py-2.5 flex flex-wrap items-center justify-between gap-2 text-sm">
                <span class="text-marca-navy"><i class="fa-solid fa-eye mr-1"></i> Você está dentro da clínica <strong><?= e(empresa_nome()) ?></strong> como administrador agência.</span>
                <form method="POST" action="trocar_empresa.php">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="acao" value="sair">
                    <button class="bg-marca-navy hover:bg-marca-ink text-white text-xs font-semibold px-3 py-1.5 rounded-lg"><i class="fa-solid fa-arrow-left mr-1"></i> Voltar para a agência</button>
                </form>
            </div>
        <?php endif; ?>

        <div class="max-w-7xl mx-auto px-4 md:px-8 py-6">
            <h1 class="font-display text-2xl font-extrabold text-marca-navy mb-5"><?= e($titulo) ?></h1>
            <?php if ($flash): ?>
                <div class="mb-5 rounded-xl px-4 py-3 text-sm flex items-start gap-2 <?= $flash['ok'] ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200' ?>">
                    <i class="fa-solid <?= $flash['ok'] ? 'fa-circle-check' : 'fa-circle-exclamation' ?> mt-0.5"></i>
                    <span><?= e($flash['msg']) ?></span>
                </div>
            <?php endif; ?>
    <?php
}

function pagina_fim() {
    ?>
        </div>
    </main>
    <script>
        function sbMobileOpen(){ document.getElementById('sidebar').classList.add('sb-mob'); document.getElementById('sb-backdrop').classList.remove('hidden'); }
        function sbMobileClose(){ document.getElementById('sidebar').classList.remove('sb-mob'); document.getElementById('sb-backdrop').classList.add('hidden'); }
        function sbHamburger(){
            if (window.innerWidth < 768){ sbMobileClose(); return; }
            var fixo = document.documentElement.classList.toggle('sb-fixo');
            try { localStorage.setItem('crm_sb_fixo', fixo ? '1' : '0'); } catch(e){}
        }
        // Modais simples: data-abrir="id" / data-fechar
        document.addEventListener('click', function(ev){
            var a = ev.target.closest('[data-abrir]');
            if (a){ document.getElementById(a.dataset.abrir).classList.remove('hidden'); return; }
            var f = ev.target.closest('[data-fechar]');
            if (f){ f.closest('.modal').classList.add('hidden'); }
        });
        document.addEventListener('keydown', function(ev){
            if (ev.key === 'Escape') document.querySelectorAll('.modal').forEach(function(m){ m.classList.add('hidden'); });
        });
        // Confirmação em botões perigosos: data-confirmar="mensagem"
        document.addEventListener('submit', function(ev){
            var b = ev.submitter;
            var msg = (b && b.dataset.confirmar) || ev.target.dataset.confirmar;
            if (msg && !confirm(msg)) ev.preventDefault();
        });
    </script>
</body>
</html>
    <?php
}

/** Classes padrão de campo de formulário. */
function cls_input() { return 'w-full px-3 py-2 rounded-lg bg-white border border-slate-300 focus:outline-none focus:border-marca-gold focus:ring-2 focus:ring-marca-gold/30 text-sm'; }
function cls_btn()   { return 'inline-flex items-center gap-2 bg-marca-navy hover:bg-marca-ink text-white font-semibold text-sm px-4 py-2 rounded-lg transition'; }
