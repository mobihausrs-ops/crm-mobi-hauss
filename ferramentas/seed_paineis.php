<?php
// Seed de carga da Etapa 7 (painéis): 5.000 leads NORMAIS (is_teste = 0, porque os painéis excluem leads de teste)
// para medir o tempo de carregamento. SÓ para a cópia local de testes. Nunca rode no servidor da loja.
//
// Tudo o que este script cria é marcado e apagável:
//   - contatos.observacoes = 'SEED_ETAPA7' e WhatsApp +5599970xxxxxx (apagar o contato apaga em cascata
//     oportunidades, ambientes, histórico, conversas, mensagens, notificações e tarefas);
//   - oportunidades.titulo = 'SEED_ETAPA7';
//   - campanhas/conjuntos/anúncios com ID começando por 9707 e os insights deles.
//
// Uso (na cópia local, como o usuário do servidor web):
//   sudo -u www-data php /var/www/crm/ferramentas/seed_paineis.php --confirmo-copia-local [--leads=5000]
//   sudo -u www-data php /var/www/crm/ferramentas/seed_paineis.php --confirmo-copia-local --apagar
//   sudo -u www-data php /var/www/crm/ferramentas/seed_paineis.php --confirmo-copia-local --contar
// Trava: só roda pela linha de comando, com --confirmo-copia-local, e com app.url em localhost/127.0.0.1.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Somente pela linha de comando.');
}
$raiz = dirname(__DIR__);
define('PUBLIC_DIR', $raiz . '/public_html');
require $raiz . '/app/bootstrap.php';

$args = $argv ?? [];
if (!in_array('--confirmo-copia-local', $args, true)) {
    fwrite(STDERR, "Recusado: passe --confirmo-copia-local (este seed é só para a cópia local de testes).\n");
    exit(2);
}
$host = (string) parse_url((string) Config::get('app.url', ''), PHP_URL_HOST);
// 13/12/2026 (pedido da usuária: medir os painéis na Hostinger): além da cópia local, aceita SÓ a cópia de testes
// crm-teste.mobihauss.com.br, e só com --confirmo-crm-teste. A produção (crm.mobihauss.com.br) continua recusada.
$hostsAceitos = ['localhost', '127.0.0.1'];
if (in_array('--confirmo-crm-teste', $args, true)) {
    $hostsAceitos[] = 'crm-teste.mobihauss.com.br';
}
if (!in_array($host, $hostsAceitos, true)) {
    fwrite(STDERR, "Recusado: app.url não é localhost (host atual: $host). O seed nunca roda fora da cópia local.\n");
    exit(2);
}

const MARCA = 'SEED_ETAPA7';
const PREFIXO_META = '9707';

function contar(): array
{
    return [
        'contatos' => (int) Db::valor('SELECT COUNT(*) FROM contatos WHERE observacoes = ?', [MARCA]),
        'oportunidades' => (int) Db::valor('SELECT COUNT(*) FROM oportunidades WHERE titulo = ?', [MARCA]),
        'mensagens' => (int) Db::valor('SELECT COUNT(*) FROM mensagens m JOIN conversas c ON c.id = m.conversa_id JOIN contatos ct ON ct.id = c.contato_id WHERE ct.observacoes = ?', [MARCA]),
        'insights' => (int) Db::valor("SELECT COUNT(*) FROM meta_insights_diarios WHERE objeto_id LIKE '" . PREFIXO_META . "%'"),
        'campanhas' => (int) Db::valor("SELECT COUNT(*) FROM meta_campanhas WHERE id LIKE '" . PREFIXO_META . "%'"),
    ];
}

if (in_array('--contar', $args, true)) {
    echo json_encode(contar()) . PHP_EOL;
    exit(0);
}

if (in_array('--apagar', $args, true)) {
    $ids = 'SELECT id FROM oportunidades WHERE titulo = ?';
    $n = [];
    $n['eventos_conversao'] = Db::q("DELETE FROM eventos_conversao WHERE oportunidade_id IN (SELECT id FROM ($ids) x)", [MARCA])->rowCount();
    $n['auditoria'] = Db::q("DELETE FROM auditoria WHERE entidade = 'oportunidades' AND entidade_id IN (SELECT id FROM ($ids) x)", [MARCA])->rowCount();
    $n['contatos'] = 0;
    do { // em lotes, para não segurar trava longa
        $apagados = Db::q('DELETE FROM contatos WHERE observacoes = ? LIMIT 500', [MARCA])->rowCount();
        $n['contatos'] += $apagados;
    } while ($apagados > 0);
    $n['insights'] = Db::q("DELETE FROM meta_insights_diarios WHERE objeto_id LIKE '" . PREFIXO_META . "%'")->rowCount();
    $n['anuncios'] = Db::q("DELETE FROM meta_anuncios WHERE id LIKE '" . PREFIXO_META . "%'")->rowCount();
    $n['conjuntos'] = Db::q("DELETE FROM meta_conjuntos WHERE id LIKE '" . PREFIXO_META . "%'")->rowCount();
    $n['campanhas'] = Db::q("DELETE FROM meta_campanhas WHERE id LIKE '" . PREFIXO_META . "%'")->rowCount();
    Db::q('DELETE FROM painel_cache');
    echo 'Apagado: ' . json_encode($n) . PHP_EOL . 'Restante: ' . json_encode(contar()) . PHP_EOL;
    exit(0);
}

if (contar()['oportunidades'] > 0) {
    fwrite(STDERR, "Já existe seed carregado. Rode --apagar antes de carregar de novo.\n");
    exit(1);
}

$total = 5000;
foreach ($args as $a) {
    if (preg_match('/^--leads=(\d{1,5})$/', $a, $m)) {
        $total = max(1, min(20000, (int) $m[1]));
    }
}
mt_srand(7); // sempre os mesmos dados

$etapas = [];
foreach (Db::todas('SELECT id, funil_id, ordem, tipo, marca_qualificado, exige_valor_orcamento FROM etapas WHERE ativa = 1 ORDER BY funil_id, ordem') as $e) {
    $etapas[(int) $e['funil_id']][] = $e;
}
$funis = array_keys($etapas);
$linhas = array_map('intval', array_column(Db::todas("SELECT id FROM listas WHERE tipo = 'linha' AND ativo = 1"), 'id'));
$origens = array_column(Db::todas("SELECT id, valor FROM listas WHERE tipo = 'origem'"), 'id', 'valor');
$origemAnuncio = (int) ($origens['Meta Ads (WhatsApp)'] ?? reset($origens));
$outrasOrigens = array_values(array_diff(array_map('intval', $origens), [$origemAnuncio]));
$motPerda = array_map('intval', array_column(Db::todas("SELECT id FROM listas WHERE tipo = 'motivo_perda'"), 'id'));
$motNq = array_map('intval', array_column(Db::todas("SELECT id FROM listas WHERE tipo = 'motivo_nao_qualificado'"), 'id'));
$usuarios = array_map('intval', array_column(Db::todas('SELECT id FROM usuarios WHERE ativo = 1'), 'id'));
$pick = static fn(array $a) => $a[mt_rand(0, count($a) - 1)];

// Estrutura de anúncios do seed: 4 campanhas × 2 conjuntos × 2 anúncios
$agoraUtc = agora_utc();
$anuncios = [];
for ($c = 1; $c <= 4; $c++) {
    $cid = PREFIXO_META . sprintf('%09d', $c);
    $linhaC = $linhas ? $linhas[($c - 1) % count($linhas)] : null;
    Db::q('INSERT INTO meta_campanhas (id, nome, status, effective_status, linha_id, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$cid, 'SEED7 Campanha ' . $c, 'ACTIVE', 'ACTIVE', $linhaC, $agoraUtc, $agoraUtc]);
    for ($j = 1; $j <= 2; $j++) {
        $jid = PREFIXO_META . sprintf('%09d', 100 + $c * 10 + $j);
        Db::q('INSERT INTO meta_conjuntos (id, campanha_id, nome, status, effective_status, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$jid, $cid, 'SEED7 Conjunto ' . $c . '.' . $j, 'ACTIVE', 'ACTIVE', $agoraUtc, $agoraUtc]);
        for ($a = 1; $a <= 2; $a++) {
            $aid = PREFIXO_META . sprintf('%09d', 1000 + $c * 100 + $j * 10 + $a);
            Db::q('INSERT INTO meta_anuncios (id, conjunto_id, campanha_id, nome, status, effective_status, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$aid, $jid, $cid, 'SEED7 Anúncio ' . $c . '.' . $j . '.' . $a, 'ACTIVE', 'ACTIVE', $agoraUtc, $agoraUtc]);
            $anuncios[] = [$cid, $jid, $aid];
        }
    }
}
// Insights diários dos últimos 120 dias (nível anúncio, conjunto e campanha, somados como na Etapa 5)
$hoje = new DateTimeImmutable(Periodo::hojeLocal(), fuso_exibicao()); // datas e horas no horário da loja
$lote = [];
$somaJ = [];
$somaC = [];
for ($d = 0; $d < 120; $d++) {
    $dia = $hoje->modify("-$d day")->format('Y-m-d');
    foreach ($anuncios as [$cid, $jid, $aid]) {
        $cent = mt_rand(500, 4000);
        $conv = mt_rand(0, 6);
        $lote[] = [$dia, 'anuncio', $aid, $cid, $jid, $cent, $conv];
        $somaJ["$dia|$jid|$cid"] = [($somaJ["$dia|$jid|$cid"][0] ?? 0) + $cent, ($somaJ["$dia|$jid|$cid"][1] ?? 0) + $conv];
        $somaC["$dia|$cid"] = [($somaC["$dia|$cid"][0] ?? 0) + $cent, ($somaC["$dia|$cid"][1] ?? 0) + $conv];
    }
}
foreach ($somaJ as $k => [$cent, $conv]) {
    [$dia, $jid, $cid] = explode('|', $k);
    $lote[] = [$dia, 'conjunto', $jid, $cid, null, $cent, $conv];
}
foreach ($somaC as $k => [$cent, $conv]) {
    [$dia, $cid] = explode('|', $k);
    $lote[] = [$dia, 'campanha', $cid, null, null, $cent, $conv];
}
foreach (array_chunk($lote, 500) as $parte) {
    $sql = 'INSERT INTO meta_insights_diarios (data, nivel, objeto_id, campanha_id, conjunto_id, investimento, conversas_iniciadas, criado_em, atualizado_em) VALUES '
        . implode(',', array_fill(0, count($parte), '(?, ?, ?, ?, ?, ?, ?, ?, ?)'));
    $p = [];
    foreach ($parte as [$dia, $nivel, $obj, $cid, $jid, $cent, $conv]) {
        array_push($p, $dia, $nivel, $obj, $cid, $jid, number_format($cent / 100, 2, '.', ''), $conv, $agoraUtc, $agoraUtc);
    }
    Db::q($sql, $p);
}

// Leads
$inicioSeed = microtime(true);
$criados = 0;
for ($i = 1; $i <= $total; $i++) {
    $diasAtras = mt_rand(0, 119);
    $criadoLocal = $hoje->modify("-$diasAtras day")->setTime(mt_rand(6, 23), mt_rand(0, 59), mt_rand(0, 59));
    $criado = $criadoLocal->setTimezone(new DateTimeZone('UTC'));
    $criadoTxt = $criado->format('Y-m-d H:i:s');
    if ($criadoTxt > agora_utc()) {
        $criado = new DateTimeImmutable(agora_utc(), new DateTimeZone('UTC'));
        $criadoTxt = $criado->format('Y-m-d H:i:s');
    }
    $funil = $funis[mt_rand(0, 9) < 7 ? 0 : min(1, count($funis) - 1)];
    $etFunil = $etapas[$funil];
    $porTipo = [];
    foreach ($etFunil as $e) {
        $porTipo[$e['tipo']][] = $e;
    }
    $abertas = $porTipo['aberta'];
    $sorte = mt_rand(1, 100);
    $tipo = $sorte <= 10 ? 'ganho' : ($sorte <= 30 ? 'perdido' : ($sorte <= 45 ? 'nao_qualificado' : 'aberta'));
    if ($tipo === 'aberta') {
        $etapa = $abertas[mt_rand(0, count($abertas) - 1)];
    } else {
        $etapa = $porTipo[$tipo][0];
    }
    $ordemQualif = 99;
    foreach ($abertas as $e) {
        if ((int) $e['marca_qualificado'] === 1) {
            $ordemQualif = (int) $e['ordem'];
        }
    }
    $qualificado = $tipo === 'ganho' || ($tipo === 'aberta' && (int) $etapa['ordem'] >= $ordemQualif) || ($tipo === 'perdido' && mt_rand(0, 1)) ? 1 : ($tipo === 'nao_qualificado' ? 0 : null);
    $anuncio = mt_rand(1, 100) <= 60;
    [$cid, $jid, $aid] = $anuncio ? $pick($anuncios) : [null, null, null];
    $linha = $linhas ? $pick($linhas) : null;
    // 1ª resposta: de 1 min a 6 h de relógio (o painel desconta a noite pelo horário comercial)
    $respondido = mt_rand(1, 100) <= 92;
    $resp = $respondido ? $criado->modify('+' . (mt_rand(1, 100) <= 60 ? mt_rand(1, 15) : mt_rand(16, 360)) . ' minutes') : null;
    $respTxt = $resp?->format('Y-m-d H:i:s');
    $min = $respTxt ? Expediente::minutosEntre($criadoTxt, $respTxt) : null;
    $orcEnviado = ($tipo === 'ganho' || ($tipo === 'aberta' && (int) $etapa['ordem'] >= 4) || ($tipo === 'perdido' && mt_rand(0, 1))) ? $criado->modify('+' . mt_rand(1, 10) . ' days') : null;
    if ($orcEnviado && $orcEnviado->format('Y-m-d H:i:s') > agora_utc()) {
        $orcEnviado = new DateTimeImmutable(agora_utc(), new DateTimeZone('UTC'));
    }
    $valorOrc = $orcEnviado ? mt_rand(3000, 60000) : null;
    $dataVenda = null;
    $valorVenda = null;
    if ($tipo === 'ganho') {
        $dv = $criadoLocal->modify('+' . mt_rand(3, 40) . ' days');
        $dataVenda = min($dv->format('Y-m-d'), $hoje->format('Y-m-d'));
        $valorVenda = mt_rand(4000, 80000);
    }
    $alterado = $tipo === 'aberta' && (int) $etapa['ordem'] === 1 ? $criadoTxt : ($resp ?? $criado)->modify('+' . mt_rand(1, 72) . ' hours')->format('Y-m-d H:i:s');
    if ($alterado > agora_utc()) {
        $alterado = agora_utc();
    }
    Db::transacao(static function () use ($i, $criadoTxt, $funil, $etapa, $usuarios, $pick, $linha, $anuncio, $origemAnuncio, $outrasOrigens, $qualificado, $valorOrc, $orcEnviado, $valorVenda, $dataVenda, $tipo, $motPerda, $motNq, $respTxt, $min, $cid, $jid, $aid, $alterado, $etFunil, $linhas) {
        Db::q('INSERT INTO contatos (nome, whatsapp, observacoes, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?)',
            ['Seed Etapa7 ' . $i, '+5599970' . sprintf('%06d', $i), MARCA, $criadoTxt, $criadoTxt]);
        $contato = Db::ultimoId();
        Db::q(
            'INSERT INTO oportunidades (contato_id, funil_id, etapa_id, vendedor_id, titulo, linha_principal_id, origem_id, qualificado,
                motivo_nao_qualificado_id, valor_orcamento, orcamento_enviado_em, valor_venda, data_venda, motivo_perda_id, is_teste,
                etapa_alterada_em, primeira_mensagem_em, primeira_resposta_em, primeira_resposta_origem, primeira_resposta_min,
                campanha_id, conjunto_id, anuncio_id, atribuicao_tipo, venda_presencial, fechado_em, criado_em, atualizado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $contato, $funil, (int) $etapa['id'], $pick($usuarios), MARCA, $linha, $anuncio ? $origemAnuncio : $pick($outrasOrigens), $qualificado,
                $tipo === 'nao_qualificado' ? $pick($motNq) : null, $valorOrc, $orcEnviado?->format('Y-m-d H:i:s'), $valorVenda, $dataVenda,
                $tipo === 'perdido' ? $pick($motPerda) : null,
                $alterado, $criadoTxt, $respTxt, $respTxt ? 'crm' : null, $min,
                $cid, $jid, $aid, $anuncio ? 'ctwa' : 'nenhuma', $tipo === 'ganho' && mt_rand(1, 10) <= 2 ? 1 : 0,
                $tipo === 'ganho' || $tipo === 'perdido' || $tipo === 'nao_qualificado' ? $alterado : null, $criadoTxt, $alterado,
            ]
        );
        $op = Db::ultimoId();
        // Histórico: entrada na 1ª etapa e passagem até a atual
        $primeira = $etFunil[0];
        Db::q('INSERT INTO historico_etapas (oportunidade_id, etapa_de, etapa_para, usuario_id, criado_em) VALUES (?, NULL, ?, NULL, ?)', [$op, (int) $primeira['id'], $criadoTxt]);
        if ((int) $etapa['id'] !== (int) $primeira['id']) {
            Db::q('INSERT INTO historico_etapas (oportunidade_id, etapa_de, etapa_para, usuario_id, criado_em) VALUES (?, ?, ?, NULL, ?)', [$op, (int) $primeira['id'], (int) $etapa['id'], $alterado]);
        }
        // Ambientes nas vendas (metade com 2 linhas: testa o rateio)
        if ($tipo === 'ganho' && $linhas) {
            if (mt_rand(0, 1)) {
                $parte = (int) round($valorVenda * mt_rand(30, 70) / 100);
                Db::q('INSERT INTO oportunidade_ambientes (oportunidade_id, linha_id, descricao, valor, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?), (?, ?, ?, ?, ?, ?)',
                    [$op, $linha, 'Seed A', $parte, $criadoTxt, $criadoTxt, $op, $linhas[array_rand($linhas)], 'Seed B', $valorVenda - $parte, $criadoTxt, $criadoTxt]);
            }
        }
        // Conversa com 1 a 3 mensagens do cliente (mapa de calor)
        Db::q('INSERT INTO conversas (contato_id, oportunidade_id, wa_id, status, ultima_msg_em, ultima_msg_de, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$contato, $op, '5599970' . sprintf('%06d', $i), 'aberta', $criadoTxt, 'cliente', $criadoTxt, $criadoTxt]);
        $conv = Db::ultimoId();
        $n = mt_rand(1, 3);
        $vals = [];
        $p = [];
        for ($k = 0; $k < $n; $k++) {
            $t = gmdate('Y-m-d H:i:s', strtotime($criadoTxt . ' UTC') + $k * mt_rand(60, 7200));
            $vals[] = "(?, ?, 'entrada', 'cliente', 'text', 'mensagem de teste do seed', 'recebida', ?, ?, ?)";
            array_push($p, $conv, 'seed7.' . $i . '.' . $k, $t, $t, $t);
        }
        Db::q('INSERT INTO mensagens (conversa_id, wamid, direcao, origem, tipo, texto, status, enviada_em, criado_em, atualizado_em) VALUES ' . implode(',', $vals), $p);
    });
    $criados++;
}
Db::q('DELETE FROM painel_cache');
echo 'Seed carregado: ' . $criados . ' leads em ' . round(microtime(true) - $inicioSeed, 1) . " s.\n" . json_encode(contar()) . PHP_EOL;
echo "Para apagar: sudo -u www-data php " . __FILE__ . " --confirmo-copia-local --apagar\n";
