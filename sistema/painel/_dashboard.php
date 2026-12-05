<?php
/*
================================================================
 _DASHBOARD.PHP — cálculos do dashboard (tudo da empresa atual)
================================================================
 Dois jeitos de contar, cada um no lugar certo:

 1) FUNIL / TAXAS (coorte): pega os leads que ENTRARAM no período e
    vê até onde cada um chegou (agendou_em, compareceu_em, fechado).
    Assim as taxas nunca passam de 100% e mostram a conversão real.
      taxa de agendamento    = agendaram   / leads
      taxa de comparecimento = compareceram / agendaram
      taxa de fechamento     = fecharam    / compareceram
      taxa de ganho          = fecharam    / leads

 2) RESULTADOS DO PERÍODO (eventos): o que ACONTECEU no período,
    não importa quando o lead entrou — agendamentos feitos,
    fechamentos e receita (data de fechamento). É o que conta para
    as METAS do mês.
================================================================
*/
require_once __DIR__ . '/_oportunidades.php';

const MESES_PT = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
const DIAS_SEMANA = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];   // WEEKDAY() do MySQL: 0 = segunda

/** Mesma data um mês antes (31/03 -> 28 ou 29/02). */
function mes_antes($data) {
    $t = strtotime($data);
    $primeiro = strtotime(date('Y-m-01', $t) . ' -1 month');
    $dia = min((int)date('j', $t), (int)date('t', $primeiro));
    return date('Y-m-', $primeiro) . str_pad($dia, 2, '0', STR_PAD_LEFT);
}

/** O período é um mês-calendário inteiro (ou o mês atual até hoje)? Devolve 'AAAA-MM' ou null. */
function mes_do_periodo($ini, $fim) {
    if (substr($ini, 8) !== '01' || substr($ini, 0, 7) !== substr($fim, 0, 7)) return null;
    $ultimo = date('Y-m-t', strtotime($ini));
    return ($fim === $ultimo || ($fim === date('Y-m-d') && substr($ini, 0, 7) === date('Y-m'))) ? substr($ini, 0, 7) : null;
}

/**
 * Lê o período do GET. Devolve ['ini','fim','rotulo','chave','mes','ant_ini','ant_fim'].
 * Datas inclusivas (AAAA-MM-DD).
 */
function periodo_dashboard($get) {
    $hoje = date('Y-m-d');
    $p = (string)($get['p'] ?? 'mes');
    $mesmoTrecho = true;    // comparação: mesmo trecho do mês anterior (true) ou período de mesmo tamanho imediatamente antes

    if ($p === 'mes_passado') {
        $ini = date('Y-m-01', strtotime('first day of last month')); $fim = date('Y-m-t', strtotime($ini));
        $rot = 'Mês passado (' . MESES_PT[(int)date('n', strtotime($ini))] . ')';
    } elseif (preg_match('/^m(\d{4}-\d{2})$/', $p, $m) && strtotime($m[1] . '-01')) {
        $ini = $m[1] . '-01'; $fim = min(date('Y-m-t', strtotime($ini)), $hoje);
        $rot = ucfirst(MESES_PT[(int)substr($m[1], 5)]) . ' de ' . substr($m[1], 0, 4);
    } elseif (in_array($p, ['7d', '30d', '90d'], true)) {
        $n = (int)$p; $ini = date('Y-m-d', strtotime("-" . ($n - 1) . " days")); $fim = $hoje;
        $rot = "Últimos $n dias"; $mesmoTrecho = false;
    } elseif ($p === 'ano') {
        $ini = date('Y-01-01'); $fim = $hoje; $rot = 'Este ano';
    } elseif ($p === 'custom') {
        $de = (string)($get['de'] ?? ''); $ate = (string)($get['ate'] ?? '');
        $ok = preg_match('/^\d{4}-\d{2}-\d{2}$/', $de) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate) && strtotime($de) && strtotime($ate) && $de <= $ate;
        if ($ok && (strtotime($ate) - strtotime($de)) <= 731 * 86400) {
            $ini = $de; $fim = $ate;
            $rot = date('d/m/Y', strtotime($de)) . ' a ' . date('d/m/Y', strtotime($ate));
            $mesmoTrecho = false;
        } else {
            $p = 'mes';
        }
    } else {
        $p = 'mes';
    }
    if ($p === 'mes') {
        $ini = date('Y-m-01'); $fim = $hoje;
        $rot = 'Este mês (' . MESES_PT[(int)date('n')] . ')';
    }

    if ($p === 'ano') {
        $antIni = date('Y-m-d', strtotime($ini . ' -1 year')); $antFim = date('Y-m-d', strtotime($fim . ' -1 year'));
    } elseif ($mesmoTrecho) {
        $antIni = mes_antes($ini); $antFim = mes_antes($fim);
        if ($fim === date('Y-m-t', strtotime($fim))) $antFim = date('Y-m-t', strtotime($antIni));   // mês inteiro -> mês anterior inteiro
    } else {
        $dias = (int)round((strtotime($fim) - strtotime($ini)) / 86400) + 1;
        $antFim = date('Y-m-d', strtotime($ini . ' -1 day'));
        $antIni = date('Y-m-d', strtotime($antFim . ' -' . ($dias - 1) . ' days'));
    }
    return ['ini' => $ini, 'fim' => $fim, 'rotulo' => $rot, 'chave' => $p, 'mes' => mes_do_periodo($ini, $fim),
            'ant_ini' => $antIni, 'ant_fim' => $antFim];
}

/** Resultados do período (eventos): agendamentos, comparecimentos, fechamentos, receita. */
function resultados_periodo($pdo, $ini, $fim, $resp) {
    $rf = $resp ? ' AND responsavel_id = ' . (int)$resp : '';
    $fimEx = date('Y-m-d', strtotime($fim . ' +1 day'));
    $st = $pdo->prepare("SELECT
            SUM(entrada_em    >= :i1 AND entrada_em    < :f1) AS leads,
            SUM(agendou_em    >= :i2 AND agendou_em    < :f2) AS agendamentos,
            SUM(compareceu_em >= :i3 AND compareceu_em < :f3) AS comparecimentos,
            SUM(etapa = 'fechado' AND fechado_em >= :i4 AND fechado_em < :f4) AS fechamentos,
            COALESCE(SUM(CASE WHEN etapa = 'fechado' AND fechado_em >= :i5 AND fechado_em < :f5 THEN valor_total END), 0) AS receita
          FROM oportunidades WHERE empresa_id = :e $rf");
    $par = [':e' => empresa_id()];
    for ($k = 1; $k <= 5; $k++) { $par[":i$k"] = $ini; $par[":f$k"] = $fimEx; }
    $st->execute($par);
    $r = array_map('floatval', $st->fetch());
    $r['ticket'] = $r['fechamentos'] > 0 ? $r['receita'] / $r['fechamentos'] : 0;
    return $r;
}

/** Tudo que o dashboard mostra. */
function dados_dashboard($pdo, $per, $resp) {
    $emp   = empresa_id();
    $rf    = $resp ? ' AND o.responsavel_id = ' . (int)$resp : '';
    $ini   = $per['ini'];
    $fimEx = date('Y-m-d', strtotime($per['fim'] . ' +1 day'));
    $coorte = "o.empresa_id = $emp AND o.entrada_em >= " . $pdo->quote($ini) . " AND o.entrada_em < " . $pdo->quote($fimEx) . $rf;
    $q = function ($sql) use ($pdo) { return $pdo->query($sql)->fetchAll(); };

    $d = [];
    $d['periodo']  = resultados_periodo($pdo, $ini, $per['fim'], $resp);
    $d['anterior'] = resultados_periodo($pdo, $per['ant_ini'], $per['ant_fim'], $resp);

    // ---- Funil (coorte) ----
    $f = $q("SELECT COUNT(*) AS leads,
                    SUM(o.agendou_em IS NOT NULL)    AS agendaram,
                    SUM(o.compareceu_em IS NOT NULL) AS compareceram,
                    SUM(o.etapa = 'fechado')         AS fecharam,
                    SUM(o.etapa = 'perdido')         AS perdidos,
                    COALESCE(SUM(CASE WHEN o.etapa = 'fechado' THEN o.valor_total END), 0) AS receita
               FROM oportunidades o WHERE $coorte")[0];
    $d['funil'] = array_map('floatval', $f);

    // ---- Leads por semana (segunda a domingo), com as semanas vazias ----
    $semanas = [];
    $seg = strtotime($ini . ' -' . (date('N', strtotime($ini)) - 1) . ' days');   // segunda-feira da semana de início
    for ($t = $seg; $t <= strtotime($per['fim']); $t = strtotime('+7 days', $t)) $semanas[date('Y-m-d', $t)] = 0;
    foreach ($q("SELECT DATE_SUB(DATE(o.entrada_em), INTERVAL WEEKDAY(o.entrada_em) DAY) AS semana, COUNT(*) AS n
                   FROM oportunidades o WHERE $coorte GROUP BY semana") as $r) {
        if (isset($semanas[$r['semana']])) $semanas[$r['semana']] = (int)$r['n'];
    }
    $d['semanas'] = $semanas;

    // ---- Dias da semana e os dias campeões ----
    $dias = array_fill(0, 7, 0);
    foreach ($q("SELECT WEEKDAY(o.entrada_em) AS d, COUNT(*) AS n FROM oportunidades o WHERE $coorte GROUP BY d") as $r) $dias[(int)$r['d']] = (int)$r['n'];
    $d['dias_semana'] = $dias;
    $d['top_dias'] = $q("SELECT DATE(o.entrada_em) AS dia, COUNT(*) AS n FROM oportunidades o WHERE $coorte GROUP BY dia ORDER BY n DESC, dia DESC LIMIT 3");

    // ---- Canais (coorte) ----
    $d['canais'] = $q("SELECT COALESCE(c.nome, 'Sem canal') AS canal, COUNT(*) AS leads,
                              SUM(o.agendou_em IS NOT NULL) AS agendaram, SUM(o.etapa = 'fechado') AS fecharam,
                              COALESCE(SUM(CASE WHEN o.etapa = 'fechado' THEN o.valor_total END), 0) AS receita
                         FROM oportunidades o LEFT JOIN canais c ON c.id = o.canal_id
                        WHERE $coorte GROUP BY canal ORDER BY leads DESC, canal");

    // ---- Novo × base / passiva × ativa (coorte) ----
    $seg2 = function ($campo) use ($q, $coorte) {
        $out = [];
        foreach ($q("SELECT o.$campo AS k, COUNT(*) AS leads, SUM(o.etapa = 'fechado') AS fecharam,
                            COALESCE(SUM(CASE WHEN o.etapa = 'fechado' THEN o.valor_total END), 0) AS receita
                       FROM oportunidades o WHERE $coorte GROUP BY o.$campo") as $r) $out[$r['k']] = $r;
        return $out;
    };
    $d['tipos']      = $seg2('tipo_lead');
    $d['abordagens'] = $seg2('abordagem');

    // ---- Produtos vendidos (fechados no período) ----
    $d['produtos'] = $q("SELECT op.descricao AS produto, SUM(op.quantidade) AS qtd, SUM(op.quantidade * op.preco_unit) AS receita
                           FROM oportunidade_produtos op JOIN oportunidades o ON o.id = op.oportunidade_id
                          WHERE o.empresa_id = $emp AND o.etapa = 'fechado'
                            AND o.fechado_em >= " . $pdo->quote($ini) . " AND o.fechado_em < " . $pdo->quote($fimEx) . $rf . "
                          GROUP BY op.descricao ORDER BY qtd DESC, receita DESC LIMIT 15");

    // ---- Agora no funil (retrato atual, sem período) ----
    $d['agora'] = [];
    foreach ($q("SELECT o.etapa, COUNT(*) AS n, COALESCE(SUM(o.valor_total), 0) AS valor FROM oportunidades o
                  WHERE o.empresa_id = $emp AND o.etapa NOT IN ('fechado','perdido') $rf GROUP BY o.etapa") as $r) $d['agora'][$r['etapa']] = $r;

    // ---- Metas do mês ----
    $d['meta'] = null;
    if ($per['mes']) {
        $st = $pdo->prepare('SELECT * FROM metas WHERE empresa_id = ? AND mes = ?');
        $st->execute([$emp, $per['mes']]);
        $d['meta'] = $st->fetch() ?: ['meta_faturamento' => null, 'meta_agendamentos' => null];
    }
    return $d;
}

/** a / b em %, ou null se b = 0. */
function pct($a, $b) { return $b > 0 ? $a / $b * 100 : null; }
function fmt_pct($v, $casas = 0) { return $v === null ? '—' : number_format($v, $casas, ',', '.') . '%'; }
function fmt_num($v) { return number_format((float)$v, 0, ',', '.'); }
