<?php
/*
================================================================
 CLÍNICAS CLIENTES — exclusivo da administração da agência
================================================================
 - Cadastra a clínica + o primeiro administrador dela (com senha
   provisória) e as categorias de procedimento padrão
 - Guarda o contrato: mensalidade, dia de vencimento, início
 - Status: ativa / pausada / cancelada (cancelada bloqueia o login)
 - "Acessar": o admin da agência entra no CRM da clínica
================================================================
*/
require_once __DIR__ . '/_oportunidades.php';   // CANAIS_PADRAO
exigir_super();

$pdo = conectar();
$STATUS = [
    'ativa'     => ['Ativa',     'bg-emerald-100 text-emerald-700'],
    'pausada'   => ['Pausada',   'bg-amber-100 text-amber-700'],
    'cancelada' => ['Cancelada', 'bg-slate-200 text-slate-600'],
];
$CATEGORIAS_PADRAO = ['Consultas', 'Injetáveis', 'Tecnologias', 'Corporal', 'Outros'];

/** "Clínica Alfa Estética" -> "clinica-alfa-estetica" (endereço do login). */
function gerar_slug($txt) {
    $txt = strtr(mb_strtolower(trim((string)$txt)), ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','ê'=>'e','è'=>'e','í'=>'i','ì'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ò'=>'o','ú'=>'u','ù'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n']);
    return trim(preg_replace('/[^a-z0-9]+/', '-', $txt), '-');
}

/** Endereço público do login de uma clínica (ex.: http://localhost/crm-clinica/alfa). */
function url_login_clinica($slug) {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $base  = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/');
    return ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $base . '/' . $slug;
}

/** Campos do contrato/cadastro vindos do formulário. */
function dados_clinica($STATUS) {
    $dia = (int)($_POST['dia_vencimento'] ?? 0);
    $ini = trim($_POST['inicio_contrato'] ?? '');
    $cor = function ($k) { $v = strtoupper(trim($_POST[$k] ?? '')); return preg_match('/^#[0-9A-F]{6}$/', $v) ? $v : null; };
    $slug = gerar_slug($_POST['slug'] ?? '') ?: gerar_slug($_POST['nome'] ?? '');
    return [
        // identidade visual e acesso (login personalizado)
        'slug'            => $slug !== '' ? mb_substr($slug, 0, 60) : null,
        'cor_primaria'    => $cor('cor_primaria'),
        'cor_destaque'    => $cor('cor_destaque'),
        'fonte'           => in_array($_POST['fonte'] ?? '', FONTES_CLINICA, true) ? $_POST['fonte'] : null,
        'frase'           => mb_substr(trim($_POST['frase'] ?? ''), 0, 150) ?: null,
        // cadastro e contrato
        'nome'            => trim($_POST['nome'] ?? ''),
        'responsavel'     => trim($_POST['responsavel'] ?? '') ?: null,
        'telefone'        => trim($_POST['telefone'] ?? '') ?: null,
        'email'           => trim($_POST['email_clinica'] ?? '') ?: null,
        'cidade'          => trim($_POST['cidade'] ?? '') ?: null,
        'documento'       => trim($_POST['documento'] ?? '') ?: null,
        'mensalidade'     => valor_br($_POST['mensalidade'] ?? ''),
        'dia_vencimento'  => ($dia >= 1 && $dia <= 31) ? $dia : null,
        'inicio_contrato' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) ? $ini : null,
        'status'          => isset($STATUS[$_POST['status'] ?? '']) ? $_POST['status'] : 'ativa',
        'observacao'      => trim($_POST['observacao'] ?? '') ?: null,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';
    $d = dados_clinica($STATUS);
    // o endereço do login precisa ser único e não pode colidir com pastas do sistema
    $slugOcupado = false;
    if ($d['slug']) {
        $st = $pdo->prepare('SELECT id FROM empresas WHERE slug = ? AND id <> ?');
        $st->execute([$d['slug'], (int)($_POST['id'] ?? 0)]);
        $slugOcupado = (bool)$st->fetch() || in_array($d['slug'], ['painel', 'assets', 'database', 'index'], true);
    }
    if ($slugOcupado) { flash('O endereço "' . $d['slug'] . '" já está em uso. Escolha outro.', false); redirecionar('clinicas.php'); }

    if ($acao === 'criar') {
        $adm_nome  = trim($_POST['admin_nome'] ?? '');
        $adm_email = mb_strtolower(trim($_POST['admin_email'] ?? ''));
        $dup = $pdo->prepare('SELECT id FROM usuarios WHERE email = ?');
        $dup->execute([$adm_email]);

        if (mb_strlen($d['nome']) < 2)                          flash('Informe o nome da clínica.', false);
        elseif (mb_strlen($adm_nome) < 2)                       flash('Informe o nome do administrador da clínica.', false);
        elseif (!filter_var($adm_email, FILTER_VALIDATE_EMAIL)) flash('E-mail do administrador inválido.', false);
        elseif ($dup->fetch())                                  flash('Já existe um usuário com o e-mail do administrador.', false);
        else {
            $prov = senha_provisoria();
            $pdo->beginTransaction();
            try {
                $cols = array_keys($d);
                $pdo->prepare("INSERT INTO empresas (tipo, " . implode(',', $cols) . ") VALUES ('clinica', " . rtrim(str_repeat('?,', count($cols)), ',') . ")")
                    ->execute(array_values($d));
                $cid = (int)$pdo->lastInsertId();
                $pdo->prepare("INSERT INTO usuarios (empresa_id, nome, email, senha, papel, deve_trocar_senha) VALUES (?,?,?,?, 'admin', 1)")
                    ->execute([$cid, $adm_nome, $adm_email, password_hash($prov, PASSWORD_BCRYPT)]);
                $cat = $pdo->prepare('INSERT INTO categorias_produto (empresa_id, nome) VALUES (?, ?)');
                foreach ($CATEGORIAS_PADRAO as $c) $cat->execute([$cid, $c]);
                $can = $pdo->prepare('INSERT INTO canais (empresa_id, nome) VALUES (?, ?)');
                foreach (CANAIS_PADRAO as $c) $can->execute([$cid, $c]);
                $pdo->commit();
                flash("Clínica \"{$d['nome']}\" criada! Acesso do administrador: {$adm_email} / senha provisória {$prov} — anote e repasse; será trocada no primeiro acesso.");
            } catch (Throwable $ex) {
                $pdo->rollBack();
                flash('Não foi possível criar a clínica: ' . $ex->getMessage(), false);
            }
        }
    }

    if ($acao === 'editar') {
        $id = (int)($_POST['id'] ?? 0);
        if (mb_strlen($d['nome']) < 2) flash('Informe o nome da clínica.', false);
        else {
            $sets = implode(', ', array_map(function ($c) { return "$c = ?"; }, array_keys($d)));
            $pdo->prepare("UPDATE empresas SET $sets WHERE id = ? AND tipo = 'clinica'")
                ->execute(array_merge(array_values($d), [$id]));
            flash('Dados da clínica atualizados.');
        }
    }
    redirecionar('clinicas.php');
}

// ---- Lista + números por clínica ----
$clinicas = $pdo->query("
    SELECT emp.*,
           (SELECT COUNT(*) FROM usuarios u WHERE u.empresa_id = emp.id AND u.ativo = 1) AS qtd_usuarios,
           (SELECT COUNT(*) FROM produtos p WHERE p.empresa_id = emp.id AND p.ativo = 1) AS qtd_produtos,
           (SELECT MAX(u.ultimo_login) FROM usuarios u WHERE u.empresa_id = emp.id)      AS ultimo_acesso,
           (SELECT COUNT(*) FROM cobrancas c WHERE c.empresa_id = emp.id AND c.status = 'aberta' AND c.vencimento < CURDATE()) AS mensal_atrasadas
      FROM empresas emp
     WHERE emp.tipo = 'clinica'
     ORDER BY FIELD(emp.status, 'ativa', 'pausada', 'cancelada'), emp.nome
")->fetchAll();

$ativas = array_filter($clinicas, function ($c) { return $c['status'] === 'ativa'; });
$mrr    = array_sum(array_column($ativas, 'mensalidade'));

pagina_inicio('Clínicas clientes', 'clinicas');
?>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-2xl border border-slate-200 p-4"><p class="text-xs text-slate-500 uppercase tracking-wide">Clínicas ativas</p><p class="text-2xl font-extrabold text-marca-navy mt-1"><?= count($ativas) ?></p></div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4"><p class="text-xs text-slate-500 uppercase tracking-wide">Receita mensal (ativas)</p><p class="text-2xl font-extrabold text-marca-navy mt-1"><?= brl($mrr) ?></p></div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4"><p class="text-xs text-slate-500 uppercase tracking-wide">Ticket médio</p><p class="text-2xl font-extrabold text-marca-navy mt-1"><?= brl($ativas ? $mrr / count($ativas) : 0) ?></p></div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4"><p class="text-xs text-slate-500 uppercase tracking-wide">Pausadas / canceladas</p><p class="text-2xl font-extrabold text-marca-navy mt-1"><?= count($clinicas) - count($ativas) ?></p></div>
</div>

<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <input type="search" placeholder="Buscar clínica..." oninput="filtrar(this.value)" class="<?= cls_input() ?> max-w-xs">
    <button data-abrir="modal-clinica" onclick="formClinica(null)" class="<?= cls_btn() ?>"><i class="fa-solid fa-plus"></i> Nova clínica</button>
</div>

<?php if (!$clinicas): ?>
    <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-10 text-center text-slate-500">
        <i class="fa-solid fa-hospital text-3xl text-slate-300"></i>
        <p class="mt-3">Nenhuma clínica cadastrada ainda. Clique em <strong>Nova clínica</strong> para começar.</p>
    </div>
<?php else: ?>
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-x-auto">
    <table class="w-full text-sm" id="tabela">
        <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide">
            <tr><th class="text-left px-4 py-3">Clínica</th><th class="text-left px-4 py-3">Contato</th><th class="text-left px-4 py-3">Mensalidade</th><th class="text-left px-4 py-3">Status</th><th class="text-left px-4 py-3">Uso</th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($clinicas as $c): ?>
            <tr data-busca="<?= e(mb_strtolower($c['nome'] . ' ' . $c['cidade'] . ' ' . $c['responsavel'])) ?>">
                <td class="px-4 py-3">
                    <p class="font-semibold flex items-center gap-2">
                        <?php if (tem_identidade($c)): ?><span class="w-3 h-3 rounded-full flex-shrink-0 ring-2" style="background:<?= e($c['cor_primaria']) ?>;--tw-ring-color:<?= e($c['cor_destaque']) ?>" title="Cores da clínica"></span><?php endif; ?>
                        <?= e($c['nome']) ?></p>
                    <p class="text-xs text-slate-500"><?= e($c['cidade'] ?: '—') ?></p>
                    <?php if ($c['slug']): ?>
                        <a href="<?= e(url_login_clinica($c['slug'])) ?>" target="_blank" rel="noopener" class="text-xs text-marca-golddark hover:underline" title="Tela de login personalizada da clínica">
                            <i class="fa-solid fa-link"></i> /<?= e($c['slug']) ?></a>
                    <?php endif; ?>
                </td>
                <td class="px-4 py-3 text-xs">
                    <p><?= e($c['responsavel'] ?: '—') ?></p>
                    <p class="text-slate-500"><?= e($c['telefone'] ?: '') ?></p>
                </td>
                <td class="px-4 py-3">
                    <p class="font-semibold"><?= brl($c['mensalidade']) ?></p>
                    <p class="text-xs text-slate-500"><?= $c['dia_vencimento'] ? 'vence dia ' . (int)$c['dia_vencimento'] : 'vence dia 10 (padrão)' ?></p>
                    <a href="mensalidades.php?clinica=<?= (int)$c['id'] ?>" class="text-xs font-semibold hover:underline" style="color:<?= $c['mensal_atrasadas'] ? '#d03b3b' : '#006300' ?>">
                        <i class="fa-solid <?= $c['mensal_atrasadas'] ? 'fa-triangle-exclamation' : 'fa-circle-check' ?>"></i>
                        <?= $c['mensal_atrasadas'] ? (int)$c['mensal_atrasadas'] . ' em atraso' : 'em dia' ?></a>
                </td>
                <td class="px-4 py-3"><span class="text-xs font-semibold px-2 py-1 rounded-full <?= $STATUS[$c['status']][1] ?>"><?= $STATUS[$c['status']][0] ?></span></td>
                <td class="px-4 py-3 text-xs text-slate-500">
                    <?= (int)$c['qtd_usuarios'] ?> usuário(s) · <?= (int)$c['qtd_produtos'] ?> produto(s)<br>
                    último acesso: <?= $c['ultimo_acesso'] ? date('d/m/Y', strtotime($c['ultimo_acesso'])) : 'nunca' ?>
                </td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <button title="Editar" data-abrir="modal-clinica" onclick='formClinica(<?= e(json_encode($c)) ?>)' class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-600"><i class="fa-solid fa-pen"></i></button>
                    <form method="POST" action="trocar_empresa.php" class="inline">
                        <?= csrf_campo() ?><input type="hidden" name="acao" value="entrar"><input type="hidden" name="empresa_id" value="<?= (int)$c['id'] ?>">
                        <button class="ml-1 inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg bg-marca-gold/20 text-marca-golddark hover:bg-marca-gold/30"><i class="fa-solid fa-right-to-bracket"></i> Acessar</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<!-- Modal criar/editar clínica -->
<div id="modal-clinica" class="modal hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4 overflow-y-auto">
    <form method="POST" class="bg-white rounded-2xl shadow-xl w-full max-w-2xl p-6 my-8">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="criar"><input type="hidden" name="id" value="0">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-display text-lg font-extrabold text-marca-navy" id="tit-clinica">Nova clínica</h2>
            <button type="button" data-fechar class="text-slate-400 hover:text-slate-700"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>

        <p class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Dados da clínica</p>
        <div class="grid sm:grid-cols-2 gap-3 mb-5">
            <div class="sm:col-span-2"><label class="block text-sm font-semibold mb-1">Nome da clínica *</label><input name="nome" required class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1">Responsável (dono/a)</label><input name="responsavel" class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1">Telefone / WhatsApp</label><input name="telefone" class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1">E-mail da clínica</label><input type="email" name="email_clinica" class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1">Cidade</label><input name="cidade" class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1">CNPJ / CPF</label><input name="documento" class="<?= cls_input() ?>"></div>
        </div>

        <p class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Identidade visual e tela de login</p>
        <div class="grid sm:grid-cols-5 gap-3 mb-5">
            <div class="sm:col-span-3 space-y-3">
                <div><label class="block text-sm font-semibold mb-1" for="cl-slug">Endereço do login</label>
                    <div class="flex items-center rounded-lg border border-slate-300 bg-white focus-within:border-marca-gold overflow-hidden">
                        <span class="pl-3 text-xs text-slate-400 whitespace-nowrap"><?= e(preg_replace('#/[^/]*$#', '/', url_login_clinica('x'))) ?></span>
                        <input id="cl-slug" name="slug" placeholder="nome-da-clinica" pattern="[a-z0-9-]{2,60}" title="Letras minúsculas, números e hífen" class="flex-1 px-1 py-2 text-sm outline-none min-w-0" oninput="previa()">
                    </div></div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="block text-sm font-semibold mb-1" for="cl-cor1">Cor principal</label>
                        <input id="cl-cor1" type="color" name="cor_primaria" value="#221E3D" class="w-full h-10 rounded-lg border border-slate-300 cursor-pointer" oninput="previa()"></div>
                    <div><label class="block text-sm font-semibold mb-1" for="cl-cor2">Cor de destaque</label>
                        <input id="cl-cor2" type="color" name="cor_destaque" value="#C9A45C" class="w-full h-10 rounded-lg border border-slate-300 cursor-pointer" oninput="previa()"></div>
                </div>
                <div><label class="block text-sm font-semibold mb-1" for="cl-fonte">Fonte do nome</label>
                    <select id="cl-fonte" name="fonte" class="<?= cls_input() ?>" onchange="previa()">
                        <?php foreach (FONTES_CLINICA as $fo): ?><option value="<?= e($fo) ?>" style="font-family:'<?= e($fo) ?>'"><?= e($fo) ?></option><?php endforeach; ?>
                    </select></div>
                <div><label class="block text-sm font-semibold mb-1" for="cl-frase">Frase da tela de login</label>
                    <input id="cl-frase" name="frase" maxlength="150" placeholder="Ex.: Estética avançada e harmonização facial" class="<?= cls_input() ?>" oninput="previa()"></div>
            </div>
            <!-- Prévia da tela de login -->
            <div class="sm:col-span-2">
                <span class="block text-sm font-semibold mb-1">Prévia</span>
                <div id="pv" class="rounded-xl p-5 text-white h-[calc(100%-1.75rem)] min-h-[13rem] flex flex-col justify-center relative overflow-hidden">
                    <div id="pv-mono" class="w-14 h-14 rounded-full border-2 flex items-center justify-center text-xl mb-3"></div>
                    <p id="pv-nome" class="text-2xl leading-tight">Nome da clínica</p>
                    <p id="pv-frase" class="text-xs mt-2"></p>
                </div>
            </div>
            <p class="sm:col-span-5 text-xs text-slate-500"><i class="fa-solid fa-image"></i> Logo próprio (opcional): salve o arquivo como <code>assets/clinicas/<b id="pv-arq">endereco</b>.png</code> (ou .svg). Sem arquivo, o sistema usa o monograma com as iniciais.</p>
        </div>
        <link href="https://fonts.googleapis.com/css2?<?= e(implode('&', array_map(function ($f) { return 'family=' . str_replace(' ', '+', $f); }, FONTES_CLINICA))) ?>&display=swap" rel="stylesheet">

        <p class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Contrato com a agência</p>
        <div class="grid sm:grid-cols-4 gap-3 mb-5">
            <div><label class="block text-sm font-semibold mb-1">Mensalidade (R$)</label><input name="mensalidade" inputmode="decimal" placeholder="0,00" class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1">Dia de vencimento</label><input type="number" min="1" max="31" name="dia_vencimento" class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1">Início do contrato</label><input type="date" name="inicio_contrato" class="<?= cls_input() ?>"></div>
            <div><label class="block text-sm font-semibold mb-1">Status</label>
                <select name="status" class="<?= cls_input() ?>"><?php foreach ($STATUS as $k => $s): ?><option value="<?= $k ?>"><?= $s[0] ?></option><?php endforeach; ?></select>
            </div>
            <div class="sm:col-span-4"><label class="block text-sm font-semibold mb-1">Observações</label><textarea name="observacao" rows="2" class="<?= cls_input() ?>"></textarea></div>
        </div>

        <div id="bloco-admin">
            <p class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Primeiro acesso da clínica (administrador)</p>
            <div class="grid sm:grid-cols-2 gap-3 mb-2">
                <div><label class="block text-sm font-semibold mb-1">Nome *</label><input name="admin_nome" class="<?= cls_input() ?>"></div>
                <div><label class="block text-sm font-semibold mb-1">E-mail (login) *</label><input type="email" name="admin_email" class="<?= cls_input() ?>"></div>
            </div>
            <p class="text-xs text-slate-500 mb-2"><i class="fa-solid fa-circle-info"></i> Uma senha provisória será gerada. A clínica já começa com as categorias: <?= e(implode(', ', $CATEGORIAS_PADRAO)) ?>.</p>
        </div>

        <div class="flex justify-end gap-2 pt-3">
            <button type="button" data-fechar class="px-4 py-2 text-sm rounded-lg hover:bg-slate-100">Cancelar</button>
            <button class="<?= cls_btn() ?>"><i class="fa-solid fa-check"></i> Salvar</button>
        </div>
    </form>
</div>
<script>
function formClinica(c){
    var f = document.querySelector('#modal-clinica form');
    f.acao.value = c ? 'editar' : 'criar';
    f.id.value = c ? c.id : 0;
    ['nome','responsavel','telefone','cidade','documento','dia_vencimento','inicio_contrato','observacao'].forEach(function(k){ f[k].value = c && c[k] ? c[k] : ''; });
    f.email_clinica.value = c && c.email ? c.email : '';
    f.mensalidade.value = c ? Number(c.mensalidade).toFixed(2).replace('.', ',') : '';
    f.status.value = c ? c.status : 'ativa';
    f.slug.value = c && c.slug ? c.slug : '';
    f.cor_primaria.value = c && c.cor_primaria ? c.cor_primaria.toLowerCase() : '#221e3d';
    f.cor_destaque.value = c && c.cor_destaque ? c.cor_destaque.toLowerCase() : '#c9a45c';
    f.fonte.value = c && c.fonte ? c.fonte : 'Cormorant Garamond';
    f.frase.value = c && c.frase ? c.frase : '';
    document.getElementById('tit-clinica').textContent = c ? 'Editar clínica' : 'Nova clínica';
    document.getElementById('bloco-admin').style.display = c ? 'none' : 'block';
    f.admin_nome.required = f.admin_email.required = !c;
    previa();
}
/* sugere o endereço a partir do nome enquanto o campo estiver vazio/automático */
function slugDe(t){ return t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g,'').replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,''); }
document.addEventListener('input', function(ev){
    var f = document.querySelector('#modal-clinica form');
    if (ev.target === f.nome && (f.slug.dataset.auto !== '0') && f.id.value == 0) { f.slug.value = slugDe(f.nome.value); previa(); }
    if (ev.target === f.slug) f.slug.dataset.auto = f.slug.value ? '0' : '1';
});
function iniciais(n){
    var ign = ['clínica','clinica','instituto','studio','espaço','centro','de','da','do','das','dos','e'];
    var p = n.trim().split(/\s+/).filter(function(w){ return ign.indexOf(w.toLowerCase()) < 0; });
    if (!p.length) p = [n || '?'];
    return ((p[0]||'')[0] + (p[1] ? p[1][0] : '')).toUpperCase();
}
function previa(){
    var f = document.querySelector('#modal-clinica form');
    var c1 = f.cor_primaria.value, c2 = f.cor_destaque.value, fonte = "'" + f.fonte.value + "', Georgia, serif";
    var pv = document.getElementById('pv');
    pv.style.background = 'linear-gradient(140deg,' + c1 + ' 0%,' + c1 + 'cc 45%, #000000 160%)';
    var mono = document.getElementById('pv-mono');
    mono.style.borderColor = c2; mono.style.fontFamily = fonte; mono.textContent = iniciais(f.nome.value || 'Nome Clínica');
    var nome = document.getElementById('pv-nome'); nome.textContent = f.nome.value || 'Nome da clínica'; nome.style.fontFamily = fonte;
    var fr = document.getElementById('pv-frase'); fr.textContent = f.frase.value; fr.style.color = c2;
    document.getElementById('pv-arq').textContent = f.slug.value || 'endereco';
}
function filtrar(q){
    q = q.toLowerCase();
    document.querySelectorAll('#tabela tbody tr').forEach(function(tr){ tr.style.display = tr.dataset.busca.indexOf(q) >= 0 ? '' : 'none'; });
}
</script>
<?php pagina_fim();
