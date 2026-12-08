<?php
// Confere as migrations de app/migrations contra a regra MySQL 8 + MariaDB (ferramenta de desenvolvimento; não publicar).
// Uso: php ferramentas/conferir_migrations.php   (sai com código 1 e lista os problemas se a regra for quebrada)
//
// Regra (ver o comentário do topo de app/src/Service/Migrador.php):
// - nada de sintaxe exclusiva do MariaDB: "IF NOT EXISTS"/"IF EXISTS" só valem em CREATE TABLE e DROP TABLE
//   (ADD COLUMN IF NOT EXISTS, DROP INDEX IF EXISTS, CREATE INDEX IF NOT EXISTS etc. são recusados, inclusive
//   dentro do texto montado para PREPARE); nada de CREATE OR REPLACE nem DELIMITER;
// - da 011 em diante, ALTER TABLE / CREATE INDEX / DROP INDEX não podem ser comando direto: vão dentro do bloco
//   SET @sql = (SELECT IF(... information_schema ...)); PREPARE ...; EXECUTE ...; DEALLOCATE PREPARE ...;
// - todo SET @sql precisa consultar information_schema e ser seguido de PREPARE, EXECUTE e DEALLOCATE.
declare(strict_types=1);

define('APP_DIR', dirname(__DIR__) . '/app');
require APP_DIR . '/src/Service/Migrador.php';

$arquivos = glob(APP_DIR . '/migrations/[0-9][0-9][0-9]_*.sql') ?: [];
sort($arquivos, SORT_STRING);
$problemas = [];

foreach ($arquivos as $arquivo) {
    $nome = basename($arquivo);
    $numero = (int) substr($nome, 0, 3);
    $comandos = Migrador::comandos((string) file_get_contents($arquivo));
    foreach ($comandos as $i => $sql) {
        $ref = "$nome, comando " . ($i + 1);
        $plano = preg_replace('/\s+/', ' ', $sql);

        // IF [NOT] EXISTS fora de CREATE TABLE / DROP TABLE (também dentro de aspas)
        if (preg_match_all('/(\S+\s+\S+\s+)IF\s+(NOT\s+)?EXISTS/i', $plano, $m, PREG_SET_ORDER)) {
            foreach ($m as $ocorrencia) {
                if (!preg_match('/^(CREATE|DROP)\s+TABLE\s+$/i', $ocorrencia[1])) {
                    $problemas[] = "$ref: \"" . trim($ocorrencia[0]) . '" é sintaxe exclusiva do MariaDB; confira em information_schema';
                }
            }
        }
        if (preg_match('/\bCREATE\s+OR\s+REPLACE\b/i', $plano)) {
            $problemas[] = "$ref: CREATE OR REPLACE não é aceito igual nos dois bancos";
        }
        if (preg_match('/^\s*DELIMITER\b/im', $sql)) {
            $problemas[] = "$ref: DELIMITER não funciona no Migrador";
        }
        if ($numero >= 11 && preg_match('/^(ALTER\s+TABLE|CREATE\s+(UNIQUE\s+)?INDEX|DROP\s+INDEX)\b/i', $plano)) {
            $problemas[] = "$ref: ALTER/INDEX direto; use o bloco com information_schema (modelo na 011)";
        }
        if (preg_match('/^SET\s+@sql\s*=/i', $plano)) {
            if (stripos($plano, 'information_schema.') === false) {
                $problemas[] = "$ref: SET @sql sem consulta a information_schema";
            }
            $seguintes = array_map(static fn ($c) => strtoupper(preg_replace('/\s+/', ' ', $c)), array_slice($comandos, $i + 1, 3));
            if ($seguintes !== ['PREPARE ST FROM @SQL', 'EXECUTE ST', 'DEALLOCATE PREPARE ST']) {
                $problemas[] = "$ref: SET @sql precisa ser seguido de PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;";
            }
        }
    }
}

if ($problemas) {
    fwrite(STDERR, "FALHOU: " . count($problemas) . " problema(s) nas migrations\n- " . implode("\n- ", $problemas) . "\n");
    exit(1);
}
echo 'OK: ' . count($arquivos) . " migrations conferidas, sem sintaxe exclusiva do MariaDB e com ALTER protegido da 011 em diante\n";
