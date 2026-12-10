<?php
// Aplica as migrations numeradas de /app/migrations (001_..., 002_...) uma única vez cada.
// Regras para as próximas migrations: nunca alterar uma já entregue; o SQL precisa rodar igual em MySQL 8 e
// MariaDB 10.6+, então nada de sintaxe exclusiva do MariaDB (ADD COLUMN IF NOT EXISTS, DROP INDEX IF EXISTS,
// DROP FOREIGN KEY IF EXISTS e similares). Antes de cada ALTER, conferir em information_schema (COLUMNS, STATISTICS,
// TABLE_CONSTRAINTS) e executar o ALTER só se faltar, com SET @sql = (SELECT IF(...)); PREPARE/EXECUTE/DEALLOCATE
// (modelo na 011). CREATE TABLE IF NOT EXISTS vale nos dois. Sem DELIMITER/procedure: aqui cada ";" fora de aspas
// encerra um comando. O teste ferramentas/conferir_migrations.php falha se a regra for quebrada.
declare(strict_types=1);

final class Migrador
{
    public function __construct(private PDO $pdo)
    {
    }

    /** Aplica as pendentes e devolve a lista de arquivos aplicados. */
    public function aplicarPendentes(): array
    {
        // Trava contra duas execuções ao mesmo tempo (instalador x cron)
        $trava = (int) $this->pdo->query("SELECT GET_LOCK('crm_migrate', 10)")->fetchColumn();
        if ($trava !== 1) {
            throw new RuntimeException('Outra atualização do banco está em andamento. Tente de novo em instantes.');
        }
        try {
            return $this->aplicar();
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('crm_migrate')");
        }
    }

    /** Nomes das migrations ainda não aplicadas (sem aplicar nada). Lote 1: usado pela atualização automática do cron. */
    public function pendentes(): array
    {
        $existe = (int) $this->pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migrations'")->fetchColumn();
        $feitas = $existe ? $this->pdo->query('SELECT arquivo FROM migrations')->fetchAll(PDO::FETCH_COLUMN) : [];
        return array_values(array_diff(array_map('basename', $this->arquivos()), $feitas));
    }

    private function aplicar(): array
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS migrations (
                arquivo VARCHAR(190) NOT NULL PRIMARY KEY,
                aplicada_em DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $feitas = $this->pdo->query('SELECT arquivo FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
        $aplicadas = [];
        foreach ($this->arquivos() as $arquivo) {
            $nome = basename($arquivo);
            if (in_array($nome, $feitas, true)) {
                continue;
            }
            foreach (self::comandos((string) file_get_contents($arquivo)) as $n => $sql) {
                try {
                    $this->pdo->exec($sql);
                } catch (PDOException $e) {
                    $trecho = mb_substr(preg_replace('/\s+/', ' ', $sql), 0, 80);
                    throw new RuntimeException("Erro na migration $nome, comando " . ($n + 1) . " ($trecho): " . $e->getMessage(), 0, $e);
                }
            }
            $st = $this->pdo->prepare('INSERT INTO migrations (arquivo, aplicada_em) VALUES (?, ?)');
            $st->execute([$nome, gmdate('Y-m-d H:i:s')]);
            $aplicadas[] = $nome;
        }
        return $aplicadas;
    }

    private function arquivos(): array
    {
        $lista = glob(APP_DIR . '/migrations/[0-9][0-9][0-9]_*.sql') ?: [];
        sort($lista, SORT_STRING);
        return $lista;
    }

    /**
     * Divide o SQL em comandos pelo ";", respeitando textos entre aspas e
     * ignorando comentários "-- " e "#" fora das aspas.
     */
    public static function comandos(string $sql): array
    {
        $comandos = [];
        $atual = '';
        $aspa = null;
        $n = strlen($sql);
        for ($i = 0; $i < $n; $i++) {
            $c = $sql[$i];
            if ($aspa !== null) {
                $atual .= $c;
                if ($c === '\\' && $i + 1 < $n) {
                    $atual .= $sql[++$i];
                } elseif ($c === $aspa) {
                    if ($i + 1 < $n && $sql[$i + 1] === $aspa) {
                        $atual .= $sql[++$i]; // aspa dobrada ('') dentro do texto
                    } else {
                        $aspa = null;
                    }
                }
                continue;
            }
            if ($c === "'" || $c === '"' || $c === '`') {
                $aspa = $c;
                $atual .= $c;
                continue;
            }
            $comentarioTraco = $c === '-' && substr($sql, $i, 2) === '--' && ($i + 2 >= $n || ctype_space($sql[$i + 2]));
            if ($comentarioTraco || $c === '#') {
                $fim = strpos($sql, "\n", $i);
                $i = $fim === false ? $n : $fim;
                $atual .= "\n";
                continue;
            }
            if ($c === ';') {
                if (trim($atual) !== '') {
                    $comandos[] = trim($atual);
                }
                $atual = '';
                continue;
            }
            $atual .= $c;
        }
        if (trim($atual) !== '') {
            $comandos[] = trim($atual);
        }
        return $comandos;
    }
}
