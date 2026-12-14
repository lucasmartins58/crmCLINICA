<?php
/*
================================================================
 CONFIG.PHP — "motor" do CRM Clínica (não contém segredos)
================================================================
 Carrega o config.local.php (banco/ambiente) e concentra:
   - sessão endurecida e cabeçalhos de segurança
   - conexão com o banco (PDO)
   - proteção CSRF dos formulários
   - login, papéis e o CONTEXTO DE EMPRESA (multi-clínica)

 MULTI-CLÍNICA — como funciona:
   Todo dado pertence a uma empresa (empresa_id). O usuário logado
   trabalha sempre dentro de UMA empresa: a dele, ou — no caso de um
   admin da agência — a clínica que ele escolheu "acessar". Toda
   consulta deve filtrar por empresa_id() para uma clínica nunca
   ver dados de outra.
================================================================
*/

$__local = __DIR__ . '/config.local.php';
if (!is_file($__local)) {
    die('Configuração ausente: copie config.local.example.php para config.local.php e preencha.');
}
require $__local;

date_default_timezone_set('America/Sao_Paulo');

if (($AMBIENTE ?? 'producao') === 'local') {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

// ---------------------------------------------------------------
// SESSÃO (cookie próprio, httponly, samesite)
// ---------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    $__https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    ini_set('session.use_strict_mode', '1');
    session_name('CRMSESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'secure'   => $__https,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Cabeçalhos de segurança das páginas do painel. */
function headers_seguranca() {
    if (headers_sent()) return;
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: "
        . "default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com; "
        . "font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com data:; "
        . "img-src 'self' data: https:; "
        . "connect-src 'self'; "
        . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none';");
}

// ---------------------------------------------------------------
// BANCO
// ---------------------------------------------------------------
function conectar() {
    static $pdo = null;
    if ($pdo) return $pdo;
    try {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        try { $pdo->exec("SET time_zone = '-03:00'"); } catch (Throwable $e) {}
        return $pdo;
    } catch (PDOException $e) {
        die('Erro ao conectar no banco. Verifique o config.local.php e se o MySQL está ligado.');
    }
}

// ---------------------------------------------------------------
// AJUDANTES GERAIS
// ---------------------------------------------------------------
/** Escapa texto para HTML. */
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** Formata em Real: 1234.5 -> "R$ 1.234,50". */
function brl($v) { return 'R$ ' . number_format((float)$v, 2, ',', '.'); }

/** Converte "1.234,50" / "1234.50" / "1234,5" em float. */
function valor_br($s) {
    $s = trim(str_replace(['R$', ' '], '', (string)$s));
    if ($s === '') return 0.0;
    if (strpos($s, ',') !== false) {           // formato brasileiro
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    }
    return round((float)$s, 2);
}

/** Mensagem que aparece uma vez na próxima página (padrão POST -> redirect). */
function flash($msg, $ok = true) { $_SESSION['flash'] = ['msg' => $msg, 'ok' => $ok]; }
function pegar_flash() { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }

function redirecionar($url) { header('Location: ' . $url); exit; }

// ---------------------------------------------------------------
// CSRF — todo formulário POST leva o campo e é conferido
// ---------------------------------------------------------------
function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_campo() { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function exigir_csrf() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    if (!hash_equals(csrf_token(), (string)($_POST['_csrf'] ?? ''))) {
        http_response_code(400);
        die('Sessão expirada ou formulário inválido. Volte e tente de novo.');
    }
}

// ---------------------------------------------------------------
// SENHA
// ---------------------------------------------------------------
function senha_regras() {
    return [
        ['rotulo' => 'Pelo menos 8 caracteres',        'regex' => '/^.{8,}$/u',          'js' => '.{8,}',
         'erro' => 'A senha precisa ter pelo menos 8 caracteres.'],
        ['rotulo' => 'Uma letra maiúscula',            'regex' => '/\p{Lu}/u',           'js' => '[A-ZÀ-Þ]',
         'erro' => 'A senha precisa ter pelo menos uma letra maiúscula.'],
        ['rotulo' => 'Um número',                      'regex' => '/\p{N}/u',            'js' => '[0-9]',
         'erro' => 'A senha precisa ter pelo menos um número.'],
        ['rotulo' => 'Um caractere especial (! @ # $)', 'regex' => '/[^\p{L}\p{N}\s]/u', 'js' => '[^A-Za-zÀ-ÿ0-9\\s]',
         'erro' => 'A senha precisa ter pelo menos um caractere especial.'],
    ];
}
function senha_forte($senha) {
    foreach (senha_regras() as $r) if (!preg_match($r['regex'], (string)$senha)) return $r['erro'];
    return '';
}

/** Senha provisória legível para novos usuários (ex.: "Acesso-4827!x"). */
function senha_provisoria() {
    return 'Acesso-' . random_int(1000, 9999) . '!' . substr(str_shuffle('abcdefghjkmnpqrstuvwxyz'), 0, 1);
}

// ---------------------------------------------------------------
// LOGIN, PAPÉIS E CONTEXTO DE EMPRESA
// ---------------------------------------------------------------
function esta_logado() { return !empty($_SESSION['uid']); }

/** Admin da empresa em que está trabalhando (o admin da agência é admin em qualquer clínica que acessar). */
function eh_admin() { return ($_SESSION['papel'] ?? '') === 'admin'; }

/** O usuário é da agência? */
function eh_agencia() { return ($_SESSION['empresa_tipo'] ?? '') === 'agencia'; }

/** Admin da agência: gerencia clínicas, mensalidades e entra em qualquer clínica. */
function eh_super() { return eh_agencia() && eh_admin(); }

/** Empresa em que o usuário está trabalhando agora (filtro de TODAS as consultas). */
function empresa_id() { return (int)($_SESSION['ctx_empresa_id'] ?? $_SESSION['empresa_id'] ?? 0); }
function empresa_nome() { return $_SESSION['ctx_empresa_nome'] ?? $_SESSION['empresa_nome'] ?? ''; }

/** Admin da agência dentro de uma clínica? */
function acessando_clinica() { return !empty($_SESSION['ctx_empresa_id']); }

/** A empresa em contexto é a própria agência? */
function contexto_eh_agencia() { return eh_agencia() && !acessando_clinica(); }

function exigir_login() {
    if (!esta_logado()) {
        // sessão expirada: volta para o login da clínica em que a pessoa entrou por último neste navegador
        $c = (string)($_COOKIE['crm_acesso'] ?? '');
        redirecionar(preg_match('/^[a-z0-9-]{2,60}$/', $c) ? 'login.php?c=' . $c : 'login.php');
    }
    if (!empty($_SESSION['trocar_senha'])) {
        $atual = basename($_SERVER['SCRIPT_NAME'] ?? '');
        if ($atual !== 'senha.php' && $atual !== 'logout.php') redirecionar('senha.php?trocar=1');
    }
    exigir_csrf();
}
function exigir_admin() {
    exigir_login();
    if (!eh_admin()) { flash('Você não tem permissão para acessar essa área.', false); redirecionar('index.php'); }
}
function exigir_super() {
    exigir_login();
    if (!eh_super()) { flash('Área exclusiva da administração da agência.', false); redirecionar('index.php'); }
}
