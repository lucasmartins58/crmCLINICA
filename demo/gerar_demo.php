<?php
/*
================================================================
 GERAR_DEMO.PHP — carrega dados de DEMONSTRAÇÃO no CRM Clínica
================================================================
 ATENÇÃO: APAGA todos os dados do banco e recria tudo do zero.
 Uso: php gerar_demo.php      (ou duplo clique em "Resetar demo.bat")

 Cenário (datas sempre relativas ao dia em que roda):
   - AGÊNCIA: a empresa principal, com funil próprio de prospecção de clínicas
   - Clínica Alfa ....... a clínica modelo (bate meta)
   - Clínica Beta .......... vai bem, mensalidade a vencer
   - Clínica Gama ..... abandonada: dispara os alertas
   - Clínica Delta ............ pausada
 Todos os nomes de pessoas e clínicas são fictícios.
 Senha de todos os usuários da demo: Demo@2026 (veja o README)
================================================================
*/
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Somente pela linha de comando.'); }
require __DIR__ . '/../sistema/config.local.php';

const SENHA_DEMO = 'Demo@2026';
mt_srand(20261201);
date_default_timezone_set('America/Sao_Paulo');

$pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("SET time_zone = '-03:00'");

$AGORA = time();
$HOJE  = date('Y-m-d');
$HASH  = password_hash(SENHA_DEMO, PASSWORD_BCRYPT);

// ---------------------------------------------------------------- ajudantes
function ins($tabela, $linha) {
    global $pdo;
    $cols = array_keys($linha);
    $pdo->prepare("INSERT INTO $tabela (" . implode(',', $cols) . ') VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ')')
        ->execute(array_values($linha));
    return (int)$pdo->lastInsertId();
}
function dt($ts) { return date('Y-m-d H:i:s', $ts); }
function sorteia($lista) { return $lista[mt_rand(0, count($lista) - 1)]; }
/** Escolha ponderada: ['a' => 30, 'b' => 10] */
function pondera($pesos) { $r = mt_rand(1, array_sum($pesos)); foreach ($pesos as $k => $p) { $r -= $p; if ($r <= 0) return $k; } return array_key_first($pesos); }
function chance($p) { return mt_rand(0, 9999) < $p * 10000; }
/** Horário comercial "redondo" no dia do timestamp. */
function em_horario($ts, $hMin = 8, $hMax = 18) { return strtotime(date('Y-m-d', $ts) . sprintf(' %02d:%02d:00', mt_rand($hMin, $hMax - 1), sorteia([0, 0, 30]))); }
/** Empurra sábado/domingo para segunda. */
function dia_util($ts) { $n = (int)date('N', $ts); return $n >= 6 ? $ts + (8 - $n) * 86400 : $ts; }
function telefone($ddd = '11') { return "($ddd) 9" . mt_rand(8100, 9999) . '-' . mt_rand(1000, 9999); }

$NOMES = ['Ana', 'Beatriz', 'Bruna', 'Camila', 'Carolina', 'Daniela', 'Débora', 'Eduarda', 'Fernanda', 'Gabriela', 'Helena', 'Isabela', 'Jéssica', 'Juliana',
          'Larissa', 'Letícia', 'Luana', 'Mariana', 'Marina', 'Natália', 'Patrícia', 'Priscila', 'Rafaela', 'Renata', 'Sabrina', 'Tatiane', 'Thaís', 'Vanessa',
          'Viviane', 'Aline', 'Cláudia', 'Simone', 'Lorena', 'Paula', 'Rodrigo', 'Marcelo', 'Felipe', 'Gustavo', 'André'];
$SOBRENOMES = ['Silva', 'Souza', 'Oliveira', 'Santos', 'Lima', 'Costa', 'Pereira', 'Almeida', 'Rocha', 'Carvalho', 'Ribeiro', 'Barbosa', 'Freitas',
               'Mendes', 'Teixeira', 'Moura', 'Cardoso', 'Nogueira', 'Duarte', 'Vieira', 'Campos', 'Rezende', 'Borges'];
function nome_pessoa() { global $NOMES, $SOBRENOMES; return sorteia($NOMES) . ' ' . sorteia($SOBRENOMES) . (chance(.35) ? ' ' . sorteia($SOBRENOMES) : ''); }

const CANAIS = ['WhatsApp', 'Instagram', 'Indicação', 'Tráfego pago', 'Ligação', 'Presencial', 'Google', 'Outro'];
const STATUS_COM = ['Aguardando retorno', 'Em negociação', 'Sem resposta', 'Retornar depois', 'Pensando no valor', 'Reagendar'];
const MOTIVOS = ['Achou caro', 'Sem resposta', 'Fechou com outra clínica', 'Não compareceu', 'Sem interesse no momento', 'Vai fazer mais pra frente'];
const NOTAS = ['Pediu valores pelo WhatsApp, enviei a tabela.', 'Prefere horários no fim da tarde.', 'Veio por indicação de uma paciente antiga.',
               'Tem receio de ficar artificial, expliquei a técnica.', 'Quer parcelar no cartão.', 'Vai conversar com o marido e retorna.',
               'Já fez o procedimento em outra clínica, quer comparar.', 'Retornar depois do dia 10, quando recebe.', 'Ficou muito animada na avaliação.',
               'Pediu fotos de antes e depois.'];

// ================================================================ 1) LIMPA TUDO
echo "Apagando dados atuais...\n";
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['atividades', 'oportunidade_eventos', 'oportunidade_produtos', 'oportunidades', 'metas', 'cobrancas', 'produtos', 'categorias_produto', 'canais', 'usuarios', 'empresas'] as $t) {
    $pdo->exec("TRUNCATE TABLE $t");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

// ================================================================ 2) EMPRESAS
$INICIO_MES = date('Y-m-01');
$cfgClinicas = [
    'alfa' => [
        'nome' => 'Clínica Alfa', 'responsavel' => 'Responsável Alfa', 'telefone' => '(11) 90000-0001', 'email' => 'contato@alfa.exemplo.com',
        'cidade' => 'Cidade A', 'mensalidade' => 4000, 'dia' => 5, 'status' => 'ativa',
        'inicio' => date('Y-m-d', strtotime('-7 months', strtotime($INICIO_MES))),
        'usuarios' => [['Gestor(a) Alfa', 'gestor@alfa.exemplo.com', 'admin', 0], ['Recepção Alfa', 'recepcao@alfa.exemplo.com', 'atendente', 0], ['Comercial Alfa', 'comercial@alfa.exemplo.com', 'atendente', 1]],
        'leads' => 115, 'p' => [.78, .66, .85, .62], 'perda' => .55, 'followup' => .95, 'meta' => [35000, 30], 'acesso_dias' => 0,
    ],
    'beta' => [
        'nome' => 'Clínica Beta', 'responsavel' => 'Responsável Beta', 'telefone' => '(11) 90000-0002', 'email' => 'contato@beta.exemplo.com',
        // vencimento poucos dias à frente de hoje: na demo aparece "a vencer"
        'cidade' => 'Cidade B', 'mensalidade' => 2800, 'dia' => min(28, (int)date('j') + 3), 'status' => 'ativa',
        'inicio' => date('Y-m-d', strtotime('-4 months', strtotime($INICIO_MES))),
        'usuarios' => [['Gestor(a) Beta', 'gestor@beta.exemplo.com', 'admin', 1], ['Recepção Beta', 'recepcao@beta.exemplo.com', 'atendente', 0]],
        'leads' => 85, 'p' => [.72, .62, .82, .60], 'perda' => .6, 'followup' => .85, 'meta' => [45000, 25], 'acesso_dias' => 0,
    ],
    'gama' => [
        'nome' => 'Clínica Gama', 'responsavel' => 'Responsável Gama', 'telefone' => '(11) 90000-0003', 'email' => 'contato@gama.exemplo.com',
        'cidade' => 'Cidade C', 'mensalidade' => 2500, 'dia' => 10, 'status' => 'ativa',
        'inicio' => date('Y-m-d', strtotime('-3 months', strtotime($INICIO_MES))),
        'usuarios' => [['Gestor(a) Gama', 'gestor@gama.exemplo.com', 'admin', 16]],
        'leads' => 38, 'p' => [.48, .45, .7, .35], 'perda' => .35, 'followup' => .15, 'meta' => [40000, 25], 'acesso_dias' => 16,
    ],
    'delta' => [
        'nome' => 'Clínica Delta', 'responsavel' => 'Responsável Delta', 'telefone' => '(11) 90000-0004', 'email' => 'contato@delta.exemplo.com',
        'cidade' => 'Cidade D', 'mensalidade' => 1800, 'dia' => 15, 'status' => 'pausada',
        'inicio' => date('Y-m-d', strtotime('-6 months', strtotime($INICIO_MES))),
        'usuarios' => [['Gestor(a) Delta', 'gestor@delta.exemplo.com', 'admin', 45]],
        'leads' => 14, 'p' => [.6, .5, .7, .4], 'perda' => .8, 'followup' => .3, 'meta' => null, 'acesso_dias' => 45, 'parou_ha' => 45,
    ],
];

// Catálogo das clínicas: [nome, categoria, preço, vende em unidades]
$CATALOGO = [
    ['Consulta de avaliação', 'Consultas', 150, 0], ['Retorno', 'Consultas', 0, 0],
    ['Toxina botulínica (por região)', 'Injetáveis', 1100, 1], ['Preenchimento labial', 'Injetáveis', 1650, 0], ['Preenchimento malar', 'Injetáveis', 2200, 0],
    ['Rinomodelação', 'Injetáveis', 2300, 0], ['Bioestimulador de colágeno', 'Injetáveis', 2600, 1], ['Skinbooster', 'Injetáveis', 1300, 0],
    ['Fios de PDO', 'Injetáveis', 2900, 0], ['Harmonização facial completa', 'Injetáveis', 6800, 0],
    ['Ultraformer MPT', 'Tecnologias', 3200, 0], ['Laser CO2 fracionado', 'Tecnologias', 1800, 1], ['Microagulhamento', 'Tecnologias', 600, 1],
    ['Lipo enzimática de papada', 'Corporal', 1500, 1], ['Depilação a laser (sessão)', 'Corporal', 180, 1],
    ['Peeling químico', 'Outros', 450, 1], ['Limpeza de pele profunda', 'Outros', 250, 1],
];
// Popularidade (peso) de cada produto como "tratamento de interesse"/venda
$POP = [0, 0, 30, 18, 8, 7, 12, 10, 5, 4, 8, 5, 6, 4, 6, 5, 7];

$CATALOGO_AGENCIA = [
    ['Diagnóstico comercial', 'Serviços avulsos', 1500, 0], ['Treinamento de secretárias', 'Serviços avulsos', 1200, 1],
    ['Plano Estruturação (mensal)', 'Planos', 2500, 0], ['Plano Performance (mensal)', 'Planos', 4000, 0], ['Gestão de tráfego (mensal)', 'Planos', 1800, 0],
];

$usuariosLog = [];   // para o resumo final

/** Cria empresa + usuários + canais + categorias + produtos. Devolve contexto. */
function criar_empresa($tipo, $dados, $usuarios, $catalogo, $categorias) {
    global $HASH, $AGORA, $usuariosLog;
    $id = ins('empresas', ['tipo' => $tipo] + $dados);
    $uids = [];
    foreach ($usuarios as $u) {
        $uids[] = ins('usuarios', ['empresa_id' => $id, 'nome' => $u[0], 'email' => $u[1], 'senha' => $HASH, 'papel' => $u[2], 'deve_trocar_senha' => 0,
                                   'ultimo_login' => $u[3] === null ? null : dt($AGORA - $u[3] * 86400 - mt_rand(600, 7200)),
                                   'criado_em' => dt($AGORA - 200 * 86400)]);
        $usuariosLog[] = [$dados['nome'], $u[0], $u[1], $u[2]];
    }
    $canais = [];
    foreach (CANAIS as $c) $canais[$c] = ins('canais', ['empresa_id' => $id, 'nome' => $c]);
    $cats = [];
    foreach ($categorias as $c) $cats[$c] = ins('categorias_produto', ['empresa_id' => $id, 'nome' => $c]);
    $prods = [];
    foreach ($catalogo as $p) {
        $prods[] = ['id' => ins('produtos', ['empresa_id' => $id, 'categoria_id' => $cats[$p[1]], 'nome' => $p[0], 'preco' => $p[2], 'vende_em_unidades' => $p[3]]),
                    'nome' => $p[0], 'preco' => $p[2], 'unid' => $p[3]];
    }
    return ['id' => $id, 'uids' => $uids, 'canais' => $canais, 'prods' => $prods];
}

/** Grava um evento no histórico. */
function evento($op, $uid, $tipo, $texto, $ts) {
    ins('oportunidade_eventos', ['oportunidade_id' => $op, 'usuario_id' => $uid, 'tipo' => $tipo, 'texto' => $texto, 'criado_em' => dt($ts)]);
}
/** Atividade. */
function atividade($emp, $op, $uid, $tipo, $titulo, $ts, $comHora = true, $dur = 30, $concluida = false, $resultado = null, $obs = null) {
    global $AGORA;
    ins('atividades', ['empresa_id' => $emp, 'oportunidade_id' => $op, 'tipo' => $tipo, 'titulo' => $titulo, 'data' => date('Y-m-d', $ts),
        'hora' => $comHora ? date('H:i:00', $ts) : null, 'duracao_min' => $dur, 'responsavel_id' => $uid, 'observacao' => $obs,
        'concluida' => $concluida ? 1 : 0, 'resultado' => $concluida ? ($resultado ?: 'feita') : null,
        'concluida_em' => $concluida ? dt(min($AGORA, $ts + 1800)) : null, 'concluida_por' => $concluida ? $uid : null,
        'criado_em' => dt(min($AGORA, $ts - 86400))]);
}

const ROT = ['entrada' => 'Entrada', 'agendou' => 'Agendou', 'compareceu' => 'Compareceu', 'orcamento_tirado' => 'Orçamento tirado',
             'orcamento_aberto' => 'Orçamento em aberto', 'fechado' => 'Fechado', 'perdido' => 'Perdido'];

/**
 * Gera os leads de uma empresa com funil, produtos, histórico e atividades.
 * $cfg: leads, p[agendar, comparecer, orçar, fechar], perda, followup, janela (dias), parou_ha (dias sem movimento)
 */
function gerar_leads($ctx, $cfg, $opcoes = []) {
    global $AGORA, $POP;
    $emp = $ctx['id']; $uids = $ctx['uids']; $prods = $ctx['prods'];
    $janela = $opcoes['janela'] ?? 95;
    $fimJanela = $AGORA - (($cfg['parou_ha'] ?? 0) * 86400);
    $pesosCanal = $opcoes['canais'] ?? ['WhatsApp' => 30, 'Instagram' => 24, 'Indicação' => 15, 'Tráfego pago' => 18, 'Presencial' => 5, 'Google' => 5, 'Ligação' => 3];
    $pop = $opcoes['pop'] ?? $POP;
    $rotAg = $opcoes['rotulo_consulta'] ?? 'Consulta de avaliação';
    $orgs = $opcoes['organizacoes'] ?? null;
    $resumo = ['leads' => 0, 'fechados' => 0, 'receita' => 0];

    for ($i = 0; $i < $cfg['leads']; $i++) {
        // entrada: mais leads recentes, menos no fim de semana
        $ent = $fimJanela - (int)(pow(mt_rand(0, 1000) / 1000, 1.15) * $janela * 86400);
        if ((int)date('N', $ent) >= 6 && chance(.6)) $ent -= 2 * 86400;
        $ent = em_horario($ent, 8, 21);
        if ($ent > $AGORA) $ent = $AGORA - mt_rand(600, 7200);
        $uid = sorteia($uids);
        $canal = pondera($pesosCanal);
        $tipo = chance(.62) ? 'novo' : 'base';
        if ($canal === 'Indicação') $tipo = chance(.5) ? 'novo' : 'base';
        $abord = chance($opcoes['p_ativa'] ?? .2) ? 'ativa' : 'passiva';
        $pidx = pondera($pop);
        $interesse = $prods[$pidx]['nome'];

        // ---- caminhada no funil ----
        $t = ['entrada' => $ent]; $etapa = 'entrada';
        $passos = [['agendou', $cfg['p'][0], [0.2, 3]], ['compareceu', $cfg['p'][1], [2, 8]], ['orcamento', $cfg['p'][2], [0, 1]], ['fechado', $cfg['p'][3], [0, 12]]];
        $ult = $ent;
        foreach ($passos as $ps) {
            if (!chance($ps[1])) break;
            $prox = em_horario(dia_util($ult + (int)(mt_rand((int)($ps[2][0] * 100), (int)($ps[2][1] * 100)) / 100 * 86400)), 9, 19);
            if ($prox <= $ult) $prox = $ult + 3600;
            if ($prox > $fimJanela) break;
            $t[$ps[0]] = $prox; $ult = $prox;
            $etapa = $ps[0] === 'orcamento' ? (chance(.5) ? 'orcamento_tirado' : 'orcamento_aberto') : $ps[0];
        }
        // perdido: quem parou no meio e já tem algum tempo
        $idade = ($AGORA - $ult) / 86400;
        $perdido = $etapa !== 'fechado' && $idade > 6 && chance($cfg['perda'] * min(1, $idade / 25));
        $tPerda = $perdido ? min($fimJanela, $ult + mt_rand(3, 14) * 86400) : null;
        if ($perdido && $etapa === 'agendou') $motivo = chance(.6) ? 'Não compareceu' : sorteia(MOTIVOS);
        else $motivo = $perdido ? sorteia(MOTIVOS) : null;

        // ---- produtos (fechado ou orçado) ----
        $itens = []; $valor = 0;
        if (in_array($etapa, ['fechado', 'orcamento_tirado', 'orcamento_aberto'], true)) {
            $qtdItens = chance(.3) ? 2 : 1;
            $escolhidos = [$pidx];
            if ($qtdItens === 2) { $o = pondera($pop); if ($o !== $pidx) $escolhidos[] = $o; }
            foreach ($escolhidos as $pi) {
                $p = $prods[$pi];
                $q = $p['unid'] ? sorteia([1, 1, 2, 2, 3, 4]) : 1;
                $preco = $p['preco'] * (chance(.25) ? sorteia([.9, .95]) : 1);
                $itens[] = [$p, $q, round($preco, 2)];
                $valor += $q * round($preco, 2);
            }
        }
        $etapaFinal = $perdido ? 'perdido' : $etapa;
        $atualizado = $perdido ? $tPerda : max($ult, $ent);

        $op = ins('oportunidades', [
            'empresa_id' => $emp, 'nome' => nome_pessoa(), 'telefone' => telefone($opcoes['ddd'] ?? '11'),
            'email' => chance(.3) ? strtolower(sorteia(['ana', 'bia', 'carol', 'dani', 'fe', 'gabi', 'ju', 'lari', 'mari', 'nat'])) . mt_rand(10, 99) . '@email.com' : null,
            'organizacao' => $orgs ? sorteia($orgs) : null,
            'tipo_lead' => $tipo, 'abordagem' => $abord, 'canal_id' => $ctx['canais'][$canal], 'responsavel_id' => $uid, 'etapa' => $etapaFinal,
            'status_comercial' => in_array($etapaFinal, ['fechado', 'perdido'], true) ? null : (chance(.6) ? sorteia(STATUS_COM) : null),
            'interesse' => $interesse, 'observacao' => chance(.25) ? sorteia(NOTAS) : null, 'valor_total' => $valor, 'motivo_perda' => $motivo,
            'entrada_em' => dt($ent), 'agendou_em' => isset($t['agendou']) ? dt($t['agendou']) : null,
            'compareceu_em' => isset($t['compareceu']) ? dt($t['compareceu']) : null, 'orcamento_em' => isset($t['orcamento']) ? dt($t['orcamento']) : null,
            'fechado_em' => $etapa === 'fechado' && !$perdido ? dt($t['fechado']) : null, 'perdido_em' => $perdido ? dt($tPerda) : null,
            'criado_por' => $uid, 'criado_em' => dt($ent), 'atualizado_em' => dt($atualizado),
        ]);
        foreach ($itens as $it) {
            ins('oportunidade_produtos', ['oportunidade_id' => $op, 'produto_id' => $it[0]['id'], 'descricao' => $it[0]['nome'], 'quantidade' => $it[1], 'preco_unit' => $it[2],
                                          'criado_em' => dt($t['orcamento'] ?? $ult)]);
        }

        // ---- histórico ----
        evento($op, $uid, 'sistema', 'Oportunidade criada', $ent);
        if (chance(.5)) evento($op, $uid, sorteia(['whatsapp', 'ligacao', 'whatsapp']), sorteia(['Primeiro contato feito, pediu informações sobre ' . mb_strtolower($interesse) . '.',
            'Respondeu rápido, quer saber valores e formas de pagamento.', 'Liguei e expliquei como funciona a avaliação.']), $ent + mt_rand(600, 5400));
        $anterior = 'entrada';
        foreach (['agendou', 'compareceu', 'orcamento', 'fechado'] as $k) {
            if (!isset($t[$k])) break;
            $para = $k === 'orcamento' ? ($etapa === 'fechado' ? 'orcamento_tirado' : $etapa) : $k;
            if ($k === 'orcamento' && $etapa === 'fechado') $para = 'orcamento_aberto';
            evento($op, $uid, 'sistema', 'Etapa: ' . ROT[$anterior] . ' → ' . ROT[$para], $t[$k]);
            if ($k === 'orcamento') foreach ($itens as $it) evento($op, $uid, 'sistema', 'Produto adicionado: ' . $it[0]['nome'] . ' — ' . $it[1] . ' × R$ ' . number_format($it[2], 2, ',', '.'), $t[$k] + 60);
            $anterior = $para;
        }
        if (chance(.35)) evento($op, $uid, 'nota', sorteia(NOTAS), $ent + mt_rand(1, 3) * 86400 > $AGORA ? $ent + 3600 : $ent + mt_rand(1, 3) * 86400);
        if ($perdido) evento($op, $uid, 'sistema', 'Etapa: ' . ROT[$anterior] . ' → Perdido' . ($motivo ? " (motivo: $motivo)" : ''), $tPerda);

        // ---- atividades ----
        if (isset($t['agendou'])) {
            // a consulta marcada quando agendou
            $consulta = em_horario(dia_util($t['agendou'] + mt_rand(1, 5) * 86400), 9, 18);
            if (isset($t['compareceu'])) $consulta = $t['compareceu'];
            $foi = isset($t['compareceu']);
            if ($foi || $consulta < $AGORA) {
                $passou = $consulta < $AGORA;
                if ($foi)                     atividade($emp, $op, $uid, 'consulta', $rotAg, $consulta, true, 60, true, 'compareceu');
                elseif ($perdido)             atividade($emp, $op, $uid, 'consulta', $rotAg, $consulta, true, 60, true, 'faltou');
                elseif ($passou && chance($cfg['followup'])) {
                    // reagendou: nova consulta futura
                    atividade($emp, $op, $uid, 'consulta', $rotAg, $consulta, true, 60, true, 'faltou');
                    atividade($emp, $op, $uid, 'consulta', $rotAg . ' (remarcada)', em_horario(dia_util($AGORA + mt_rand(1, 6) * 86400), 9, 18), true, 60);
                } else                        atividade($emp, $op, $uid, 'consulta', $rotAg, $consulta, true, 60);   // pendente (pode estar atrasada)
            } else {
                atividade($emp, $op, $uid, 'consulta', $rotAg, $consulta, true, 60);
                if (chance(.6)) atividade($emp, $op, $uid, 'whatsapp', 'Confirmar consulta', em_horario($consulta - 86400, 9, 12), true, 15);
            }
        }
        if (!$perdido && $etapaFinal !== 'fechado') {
            // próximo passo do lead em aberto (clínica que faz follow-up tem; quem não faz, deixa sem ou atrasado)
            if (chance($cfg['followup'])) {
                $quando = $AGORA + mt_rand($cfg['followup'] >= .8 ? 1 : -1, 6) * 86400;   // clínica organizada não deixa atrasar
                $tipoAt = in_array($etapaFinal, ['orcamento_tirado', 'orcamento_aberto'], true) ? 'follow_up' : sorteia(['ligacao', 'whatsapp', 'follow_up']);
                $tit = in_array($etapaFinal, ['orcamento_tirado', 'orcamento_aberto'], true) ? 'Retomar orçamento' : ($etapaFinal === 'entrada' ? 'Fazer primeiro contato' : 'Acompanhar após avaliação');
                atividade($emp, $op, $uid, $tipoAt, $tit, em_horario(dia_util($quando), 8, 18), true, 15);
                // quem faz follow-up mexeu no lead recentemente (não conta como "parado")
                global $pdo;
                $recente = max($atualizado, $AGORA - mt_rand(0, 5) * 86400 - mt_rand(0, 30000));
                $pdo->prepare('UPDATE oportunidades SET atualizado_em = ? WHERE id = ?')->execute([dt(min($AGORA, $recente)), $op]);
                if (chance(.6)) evento($op, $uid, sorteia(['whatsapp', 'ligacao']), sorteia(['Conversei pelo WhatsApp, ficou de confirmar.', 'Liguei, pediu para retornar em alguns dias.',
                    'Enviei condições de pagamento.', 'Mandei fotos de resultados, gostou bastante.']), min($AGORA, $recente));
            } elseif (chance(.5)) {
                atividade($emp, $op, $uid, sorteia(['ligacao', 'follow_up']), 'Retornar contato', em_horario($AGORA - mt_rand(3, 20) * 86400, 8, 18), true, 15);
            }
        }
        if ($etapaFinal === 'fechado' && chance(.5)) {
            $proc = em_horario(dia_util($t['fechado'] + mt_rand(2, 15) * 86400), 9, 18);
            atividade($emp, $op, $uid, 'procedimento', 'Procedimento: ' . $itens[0][0]['nome'], $proc, true, 60, $proc < $AGORA, $proc < $AGORA ? 'compareceu' : null);
        }
        $resumo['leads']++;
        if ($etapaFinal === 'fechado') { $resumo['fechados']++; $resumo['receita'] += $valor; }
    }
    return $resumo;
}

/** Garante uma agenda movimentada HOJE para cada usuário (para a demonstração). */
function agenda_de_hoje($ctx, $qtd) {
    global $pdo, $AGORA;
    $st = $pdo->prepare("SELECT id, nome, etapa FROM oportunidades WHERE empresa_id = ? AND etapa NOT IN ('fechado','perdido') ORDER BY RAND(?) LIMIT ?");
    $st->bindValue(1, $ctx['id']); $st->bindValue(2, mt_rand(1, 999), PDO::PARAM_INT); $st->bindValue(3, $qtd * count($ctx['uids']), PDO::PARAM_INT);
    $st->execute();
    // Horários a partir da próxima meia hora (assim nada aparece "atrasado" logo após carregar a demo);
    // se já passou das 18h, ficam como atividades do dia, sem horário.
    $base = max(strtotime(date('Y-m-d') . ' 08:00'), (int)(ceil(($AGORA + 1800) / 1800) * 1800));
    $i = 0;
    foreach ($st->fetchAll() as $o) {
        $uid = $ctx['uids'][$i % count($ctx['uids'])];
        $h = $base + intdiv($i, count($ctx['uids'])) * 3600 + ($i % count($ctx['uids'])) * 1800;
        $comHora = $h <= strtotime(date('Y-m-d') . ' 19:00');
        if (!$comHora) $h = strtotime(date('Y-m-d') . ' 12:00');
        if (in_array($o['etapa'], ['agendou'], true)) atividade($ctx['id'], $o['id'], $uid, 'consulta', 'Consulta de avaliação', $h, $comHora, 60);
        elseif (in_array($o['etapa'], ['orcamento_tirado', 'orcamento_aberto'], true)) atividade($ctx['id'], $o['id'], $uid, 'follow_up', 'Retomar orçamento', $h, $comHora, 15);
        else atividade($ctx['id'], $o['id'], $uid, sorteia(['ligacao', 'whatsapp']), 'Retornar contato', $h, $comHora, 15);
        $i++;
    }
}

// ================================================================ 3) AGÊNCIA (empresa principal)
echo "Criando a agência...\n";
$agenciaCtx = criar_empresa('agencia', ['nome' => 'AGÊNCIA', 'responsavel' => 'Equipe da agência', 'cidade' => 'Cidade A', 'status' => 'ativa'],
    [['Admin Agência', 'admin@agencia.exemplo.com', 'admin', 0], ['Comercial Agência', 'comercial@agencia.exemplo.com', 'atendente', 0]],
    $CATALOGO_AGENCIA, ['Planos', 'Serviços avulsos']);
$orgsProspects = ['Prospect 01', 'Prospect 02', 'Prospect 03', 'Prospect 04', 'Prospect 05', 'Prospect 06', 'Prospect 07',
                  'Prospect 08', 'Prospect 09', 'Prospect 10', 'Prospect 11', 'Prospect 12', 'Prospect 13', 'Prospect 14'];
$resAgencia = gerar_leads($agenciaCtx, ['leads' => 34, 'p' => [.62, .75, .8, .5], 'perda' => .5, 'followup' => .9], [
    'janela' => 110, 'canais' => ['Indicação' => 35, 'Instagram' => 25, 'Tráfego pago' => 15, 'Ligação' => 10, 'Presencial' => 10, 'Outro' => 5],
    'pop' => [30, 10, 25, 20, 15], 'rotulo_consulta' => 'Reunião de diagnóstico', 'organizacoes' => $orgsProspects, 'p_ativa' => .45,
]);
agenda_de_hoje($agenciaCtx, 3);

// ================================================================ 4) CLÍNICAS
// Identidade visual de cada clínica (login em /crm-clinica/<slug> e cores do painel) — marcas fictícias
$IDENTIDADE = [
    'alfa'  => ['slug' => 'alfa',  'cor_primaria' => '#7A3E4E', 'cor_destaque' => '#E9C2B4', 'fonte' => 'Cormorant Garamond', 'frase' => 'Estética avançada e harmonização facial'],
    'beta'  => ['slug' => 'beta',  'cor_primaria' => '#3F3566', 'cor_destaque' => '#C7B8E8', 'fonte' => 'Playfair Display',   'frase' => 'Beleza com ciência e naturalidade'],
    'gama'  => ['slug' => 'gama',  'cor_primaria' => '#1F4E6B', 'cor_destaque' => '#B9D4E3', 'fonte' => 'Marcellus',          'frase' => 'Harmonização orofacial'],
    'delta' => ['slug' => 'delta', 'cor_primaria' => '#8A4A2F', 'cor_destaque' => '#EFC9A9', 'fonte' => 'Josefin Sans',       'frase' => 'Dermatologia e bem-estar'],
];
$ctxClinicas = [];
foreach ($cfgClinicas as $chave => $c) {
    echo "Criando {$c['nome']}...\n";
    $usuarios = array_map(function ($u) { return [$u[0], $u[1], $u[2], $u[3]]; }, $c['usuarios']);
    $ctx = criar_empresa('clinica', [
        'nome' => $c['nome'], 'responsavel' => $c['responsavel'], 'telefone' => $c['telefone'], 'email' => $c['email'], 'cidade' => $c['cidade'],
        'mensalidade' => $c['mensalidade'], 'dia_vencimento' => $c['dia'], 'inicio_contrato' => $c['inicio'], 'status' => $c['status'],
        'observacao' => $chave === 'delta' ? 'Pausou o contrato por reforma da clínica. Previsão de retorno em 2 meses.' : null,
    ] + $IDENTIDADE[$chave], $usuarios, $CATALOGO, ['Consultas', 'Injetáveis', 'Tecnologias', 'Corporal', 'Outros']);
    $res = gerar_leads($ctx, $c, ['ddd' => '11']);
    if ($c['status'] === 'ativa' && $chave !== 'gama') agenda_de_hoje($ctx, $chave === 'alfa' ? 4 : 3);
    $ctxClinicas[$chave] = $ctx + ['cfg' => $c];

    // a agência "vendeu" esta clínica: negócio fechado no CRM da agência
    $fech = strtotime($c['inicio'] . ' -5 days 10:00');
    $op = ins('oportunidades', ['empresa_id' => $agenciaCtx['id'], 'nome' => $c['responsavel'], 'telefone' => $c['telefone'], 'organizacao' => $c['nome'],
        'tipo_lead' => 'novo', 'abordagem' => 'ativa', 'canal_id' => $agenciaCtx['canais'][sorteia(['Indicação', 'Instagram', 'Presencial'])], 'responsavel_id' => $agenciaCtx['uids'][1],
        'etapa' => 'fechado', 'interesse' => $c['mensalidade'] >= 4000 ? 'Plano Performance (mensal)' : 'Plano Estruturação (mensal)',
        'valor_total' => 1500 + $c['mensalidade'], 'entrada_em' => dt($fech - 25 * 86400), 'agendou_em' => dt($fech - 20 * 86400), 'compareceu_em' => dt($fech - 15 * 86400),
        'orcamento_em' => dt($fech - 14 * 86400), 'fechado_em' => dt($fech), 'criado_por' => $agenciaCtx['uids'][1], 'criado_em' => dt($fech - 25 * 86400), 'atualizado_em' => dt($fech)]);
    ins('oportunidade_produtos', ['oportunidade_id' => $op, 'produto_id' => $agenciaCtx['prods'][0]['id'], 'descricao' => 'Diagnóstico comercial', 'quantidade' => 1, 'preco_unit' => 1500]);
    $plano = $c['mensalidade'] >= 4000 ? 3 : 2;
    ins('oportunidade_produtos', ['oportunidade_id' => $op, 'produto_id' => $agenciaCtx['prods'][$plano]['id'], 'descricao' => $agenciaCtx['prods'][$plano]['nome'], 'quantidade' => 1, 'preco_unit' => $c['mensalidade']]);
    evento($op, $agenciaCtx['uids'][1], 'sistema', 'Oportunidade criada', $fech - 25 * 86400);
    evento($op, $agenciaCtx['uids'][1], 'nota', 'Clínica usava Pipedrive/Notion sem padrão. Dor principal: não sabia de onde vinham os pacientes.', $fech - 15 * 86400);
    evento($op, $agenciaCtx['uids'][1], 'sistema', 'Etapa: Orçamento em aberto → Fechado', $fech);
}

// ================================================================ 5) METAS
// Calculadas a partir do que foi gerado, para a história da demo sempre bater:
// Alfa ~108% (meta batida), Beta ~72%, Agência ~90%, Gama com meta fixa e quase nada feito.
$FATOR_META = ['alfa' => 1.08, 'beta' => 0.72, 'gama' => null];
function realizado_mes($empId, $mes) {
    global $pdo;
    $st = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN etapa = 'fechado' AND DATE_FORMAT(fechado_em, '%Y-%m') = ? THEN valor_total END), 0) AS receita,
                                SUM(DATE_FORMAT(agendou_em, '%Y-%m') = ?) AS agend FROM oportunidades WHERE empresa_id = ?");
    $st->execute([$mes, $mes, $empId]);
    return $st->fetch();
}
function arredonda($v, $passo) { return max($passo, round($v / $passo) * $passo); }
foreach ($ctxClinicas as $chave => $ctx) {
    $m = $ctx['cfg']['meta'];
    if (!$m) continue;
    foreach ([date('Y-m', strtotime('-1 month', strtotime($INICIO_MES))), date('Y-m')] as $mes) {
        $f = $FATOR_META[$chave] ?? null;
        if ($f) {
            $r = realizado_mes($ctx['id'], $mes);
            // Beta: compara com a projeção do mês; Alfa: já bateu a meta hoje
            $proj = ($mes === date('Y-m') && $chave !== 'alfa') ? (int)date('t') / max(1, (int)date('j')) : 1;
            $fat = arredonda($r['receita'] * $proj / $f, 1000);
            $ag  = (int)max(5, round($r['agend'] * $proj / $f));
        } else { $fat = $m[0]; $ag = $m[1]; }
        ins('metas', ['empresa_id' => $ctx['id'], 'mes' => $mes, 'meta_faturamento' => $fat, 'meta_agendamentos' => $ag]);
    }
}

// ================================================================ 6) MENSALIDADES (cobranças da agência às clínicas)
foreach ($ctxClinicas as $chave => $ctx) {
    $c = $ctx['cfg'];
    for ($t = strtotime(date('Y-m-01', strtotime($c['inicio']))); $t <= strtotime($INICIO_MES); $t = strtotime('+1 month', $t)) {
        $comp = date('Y-m', $t);
        if ($c['status'] === 'pausada' && $t > strtotime('-1 month', strtotime($INICIO_MES))) break;   // pausada: sem cobranças recentes
        $venc = $comp . '-' . str_pad(min($c['dia'], (int)date('t', $t)), 2, '0', STR_PAD_LEFT);
        $vencido = $venc < $GLOBALS['HOJE'];
        $atual = $comp === date('Y-m');
        $paga = !$atual || $vencido;
        if ($chave === 'gama' && ($atual || $comp === date('Y-m', strtotime('-1 month', strtotime($INICIO_MES))))) $paga = false;   // Gama: 2 em aberto
        if ($chave === 'beta' && $atual && !$vencido) $paga = false;                                                                   // Beta: a vencer
        $pagoEm = date('Y-m-d', strtotime($venc . ' ' . sorteia(['-3 days', '-1 day', '0 days', '+1 day', '+2 days'])));
        if ($pagoEm > $GLOBALS['HOJE']) $pagoEm = $GLOBALS['HOJE'];
        ins('cobrancas', ['empresa_id' => $ctx['id'], 'competencia' => $comp, 'valor' => $c['mensalidade'], 'vencimento' => $venc,
            'status' => $paga ? 'paga' : 'aberta', 'pago_em' => $paga ? $pagoEm : null, 'valor_pago' => $paga ? $c['mensalidade'] : null,
            'forma_pagamento' => $paga ? sorteia(['Pix', 'Pix', 'Boleto', 'Transferência']) : null, 'registrado_por' => $agenciaCtx['uids'][0]]);
    }
}

// ================================================================ 7) AGÊNCIA: 2 contratos novos fechados neste mês (fixos)
// (feito por último e sem sorteio, para não mudar os dados gerados acima)
$novos = [['Responsável Épsilon', 'Clínica Épsilon', '(11) 90000-0005', 3, 5500, 'Indicação', 6],
          ['Responsável Zeta', 'Clínica Zeta', '(11) 90000-0006', 2, 4000, 'Instagram', 2]];
foreach ($novos as $n) {
    $fech = strtotime(date('Y-m-d') . ' 11:00') - $n[6] * 86400;
    if ($fech < strtotime($INICIO_MES)) $fech = strtotime($INICIO_MES . ' 11:00');
    $op = ins('oportunidades', ['empresa_id' => $agenciaCtx['id'], 'nome' => $n[0], 'telefone' => $n[2], 'organizacao' => $n[1], 'tipo_lead' => 'novo', 'abordagem' => 'passiva',
        'canal_id' => $agenciaCtx['canais'][$n[5]], 'responsavel_id' => $agenciaCtx['uids'][1], 'etapa' => 'fechado', 'interesse' => $agenciaCtx['prods'][$n[3]]['nome'],
        'valor_total' => $n[4], 'entrada_em' => dt($fech - 21 * 86400), 'agendou_em' => dt($fech - 16 * 86400), 'compareceu_em' => dt($fech - 12 * 86400),
        'orcamento_em' => dt($fech - 11 * 86400), 'fechado_em' => dt($fech), 'criado_por' => $agenciaCtx['uids'][1], 'criado_em' => dt($fech - 21 * 86400), 'atualizado_em' => dt($fech)]);
    ins('oportunidade_produtos', ['oportunidade_id' => $op, 'produto_id' => $agenciaCtx['prods'][0]['id'], 'descricao' => 'Diagnóstico comercial', 'quantidade' => 1, 'preco_unit' => 1500]);
    ins('oportunidade_produtos', ['oportunidade_id' => $op, 'produto_id' => $agenciaCtx['prods'][$n[3]]['id'], 'descricao' => $agenciaCtx['prods'][$n[3]]['nome'], 'quantidade' => 1, 'preco_unit' => $n[4] - 1500]);
    evento($op, $agenciaCtx['uids'][1], 'sistema', 'Oportunidade criada', $fech - 21 * 86400);
    evento($op, $agenciaCtx['uids'][1], 'nota', 'Gostou muito da demonstração do CRM: quer ver os números da clínica toda semana.', $fech - 12 * 86400);
    evento($op, $agenciaCtx['uids'][1], 'sistema', 'Etapa: Orçamento em aberto → Fechado', $fech);
}
// Meta da agência: ~90% do ritmo do mês
$r = realizado_mes($agenciaCtx['id'], date('Y-m'));
$proj = (int)date('t') / max(1, (int)date('j'));
ins('metas', ['empresa_id' => $agenciaCtx['id'], 'mes' => date('Y-m'), 'meta_faturamento' => arredonda($r['receita'] * $proj / 0.9, 1000),
              'meta_agendamentos' => (int)max(5, round($r['agend'] * $proj / 0.9))]);

// ================================================================ RESUMO
echo "\nDemo carregada com sucesso!\n";
printf("  Agência: %d leads (%d fechados)\n", $resAgencia['leads'], $resAgencia['fechados'] + count($cfgClinicas));
foreach ($ctxClinicas as $ctx) {
    $n = $pdo->query('SELECT COUNT(*) FROM oportunidades WHERE empresa_id = ' . (int)$ctx['id'])->fetchColumn();
    $a = $pdo->query('SELECT COUNT(*) FROM atividades WHERE empresa_id = ' . (int)$ctx['id'])->fetchColumn();
    printf("  %-28s %3d leads · %3d atividades\n", $ctx['cfg']['nome'], $n, $a);
}
echo "\nUsuários (senha de todos: Demo@2026):\n";
foreach ($usuariosLog as $u) printf("  %-28s %-24s %-28s %s\n", $u[0], $u[1], $u[2], $u[3]);
