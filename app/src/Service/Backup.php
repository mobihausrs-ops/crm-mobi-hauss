<?php
// Etapa 8: backup diário do banco e dos arquivos (mídia do WhatsApp e PDFs das propostas) em PHP puro,
// sem exec/shell/mysqldump (a hospedagem compartilhada costuma bloquear). Usado por app/cron/backup.php
// (gera) e app/cron/restaurar.php (lê e restaura). Os arquivos ficam em app/storage/backups/, fora da
// pasta pública, com permissão só do dono (0600 / pasta 0700).
//
// Formato do banco (crm-backup-v1): texto SQL compactado com gzip, um comando por linha terminado em ";"
// (os INSERTs escapam quebras de linha; só o CREATE TABLE ocupa várias linhas). Strings em utf8mb4 com
// escape do MySQL, NULL como NULL, colunas binárias (BLOB, BINARY, VARBINARY) em hexadecimal 0x... e BIT como número
// (o driver mysqlnd devolve BIT como número em texto).
declare(strict_types=1);

final class Backup
{
    public const FORMATO = 'crm-backup-v1';
    public const CABECALHO = '-- CRM Mobi Hauss: backup do banco';
    public const RODAPE = '-- FIM DO BACKUP';
    public const DIAS_MANTER = 14;
    /** Só arquivos com este nome entram na rotação (nunca apaga outra coisa da pasta). */
    public const PADRAO_NOME = '/^crm-(banco|arquivos)-(\d{4}-\d{2}-\d{2})\.(sql\.gz|zip|tar\.gz)$/';
    /** Pastas de arquivos enviados/recebidos que não estão no banco (relativas a app/storage). */
    public const PASTAS_ARQUIVOS = ['midia', 'propostas'];

    private const LOTE_LINHAS = 500;
    private const LOTE_BYTES = 1048576; // 1 MB por INSERT (o max_allowed_packet padrão do MariaDB 10.11 é 16 MB)
    private const TIPOS_NUMERO = ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint', 'decimal', 'numeric', 'float', 'double', 'real', 'year', 'bit'];
    private const TIPOS_BINARIO = ['binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'geometry', 'point', 'linestring', 'polygon', 'multipoint', 'multilinestring', 'multipolygon', 'geometrycollection'];
    private const COMANDOS_PERMITIDOS = "/^(SET (NAMES utf8mb4|time_zone = '\\+00:00'|SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO'|FOREIGN_KEY_CHECKS = [01]|UNIQUE_CHECKS = [01])$|DROP TABLE IF EXISTS `|CREATE TABLE `|INSERT INTO `)/";

    public static function pasta(): string
    {
        return STORAGE_DIR . '/backups';
    }

    /** Cria a pasta com permissão só do dono e um .htaccess de proteção extra. */
    public static function prepararPasta(): string
    {
        $p = self::pasta();
        if (!is_dir($p) && !@mkdir($p, 0700, true) && !is_dir($p)) {
            throw new RuntimeException('Não foi possível criar a pasta de backups.');
        }
        @chmod($p, 0700);
        if (!is_file($p . '/.htaccess')) {
            @file_put_contents($p . '/.htaccess', "Require all denied\n");
        }
        return $p;
    }

    /** Data local (fuso da loja) usada no nome do arquivo: um backup por dia; rodar de novo no mesmo dia substitui. */
    public static function dataHoje(): string
    {
        return Agendador::hoje(); // America/Sao_Paulo, o mesmo dia que o agendador usa
    }

    /** Backups existentes (só os que seguem o padrão do nome), do mais novo para o mais antigo. */
    public static function lista(): array
    {
        $p = self::pasta();
        $r = [];
        if (!is_dir($p)) {
            return $r;
        }
        foreach (scandir($p) ?: [] as $nome) {
            if (!preg_match(self::PADRAO_NOME, $nome, $m)) {
                continue;
            }
            $abs = $p . '/' . $nome;
            if (is_link($abs) || !is_file($abs)) {
                continue;
            }
            $r[] = ['nome' => $nome, 'tipo' => $m[1], 'data' => $m[2], 'bytes' => (int) filesize($abs), 'mtime' => (int) filemtime($abs)];
        }
        usort($r, static fn($a, $b) => [$b['data'], $a['tipo']] <=> [$a['data'], $b['tipo']]);
        return $r;
    }

    // ================================================================ banco

    /**
     * Conexão própria para o backup: texto (prepares emulados) e valores sempre como string, para gravar
     * exatamente o que o servidor devolve (sem arredondar DECIMAL/FLOAT), e sem buffer (não carrega a
     * tabela inteira na memória: as linhas vêm do servidor conforme são lidas).
     */
    public static function conexaoLeitura(?string $banco = null): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', (string) Config::get('db.host', 'localhost'),
            (int) Config::get('db.porta', 3306), $banco ?? (string) Config::get('db.nome', ''));
        $pdo = new PDO($dsn, (string) Config::get('db.usuario', ''), (string) Config::get('db.senha', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_NUM,
            PDO::ATTR_EMULATE_PREPARES => true,
            PDO::ATTR_STRINGIFY_FETCHES => true,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
            PDO::ATTR_TIMEOUT => 10,
        ]);
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("SET time_zone = '+00:00'");
        try {
            // Dá folga ao servidor enquanto o PHP compacta (padrão 60 s). Algumas hospedagens não deixam mudar: segue sem.
            $pdo->exec('SET SESSION net_write_timeout = 600, SESSION net_read_timeout = 600');
        } catch (PDOException) {
        }
        return $pdo;
    }

    /**
     * Grava o dump do banco em $destino (.sql.gz) em streaming. Tudo numa transação com "consistent snapshot"
     * (InnoDB): o retrato é de um instante só, sem travar o CRM (as gravações continuam normalmente).
     * Devolve ['tabelas' => n, 'linhas' => n, 'ignoradas' => [views...]].
     */
    public static function gerarBanco(PDO $pdo, string $destino): array
    {
        $gz = gzopen($destino, 'wb6');
        if ($gz === false) {
            throw new RuntimeException('Não foi possível criar o arquivo do backup.');
        }
        $escrever = static function (string $s) use ($gz): void {
            if ($s !== '' && gzwrite($gz, $s) !== strlen($s)) {
                throw new RuntimeException('Falha ao gravar o backup (disco cheio ou sem permissão?).');
            }
        };
        $totLinhas = 0;
        $tabelas = [];
        $ignoradas = [];
        try {
            $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $t) {
                if (strtoupper((string) $t[1]) === 'BASE TABLE') {
                    $tabelas[] = (string) $t[0];
                } else {
                    $ignoradas[] = (string) $t[0];
                }
            }
            sort($tabelas, SORT_STRING);
            $escrever(self::CABECALHO . "\n-- formato: " . self::FORMATO . "\n-- gerado em (UTC): " . gmdate('Y-m-d H:i:s') . "\n"
                . "-- Restaurar: php app/cron/restaurar.php --arquivo=ESTE_ARQUIVO --confirmo (instruções no topo do script)\n"
                . "SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n"
                . "SET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\n");
            foreach ($tabelas as $tabela) {
                $id = self::ident($tabela);
                $criar = $pdo->query('SHOW CREATE TABLE ' . $id)->fetchAll(PDO::FETCH_NUM);
                $colunas = self::colunas($pdo, $tabela);
                $escrever("\n-- Tabela $id\nDROP TABLE IF EXISTS $id;\n" . (string) $criar[0][1] . ";\n");
                if (!$colunas) {
                    continue;
                }
                $lista = implode(',', array_map(self::ident(...), array_keys($colunas)));
                $tipos = array_values($colunas);
                $prefixo = 'INSERT INTO ' . $id . ' (' . $lista . ') VALUES ';
                $st = $pdo->query('SELECT ' . $lista . ' FROM ' . $id);
                $lote = '';
                $nLote = 0;
                while (($linha = $st->fetch(PDO::FETCH_NUM)) !== false) {
                    $vals = [];
                    foreach ($linha as $i => $v) {
                        $vals[] = self::valorSql($v, $tipos[$i]);
                    }
                    $lote .= ($nLote ? ',' : '') . '(' . implode(',', $vals) . ')';
                    $nLote++;
                    $totLinhas++;
                    if ($nLote >= self::LOTE_LINHAS || strlen($lote) >= self::LOTE_BYTES) {
                        $escrever($prefixo . $lote . ";\n");
                        $lote = '';
                        $nLote = 0;
                    }
                }
                $st->closeCursor();
                if ($nLote) {
                    $escrever($prefixo . $lote . ";\n");
                }
            }
            $pdo->exec('COMMIT');
            $escrever("\nSET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n" . self::RODAPE . ' ' . self::FORMATO
                . ' tabelas=' . count($tabelas) . ' linhas=' . $totLinhas . "\n");
        } finally {
            gzclose($gz);
        }
        return ['tabelas' => count($tabelas), 'linhas' => $totLinhas, 'ignoradas' => $ignoradas];
    }

    /** Colunas gravadas (sem as geradas, que o banco recalcula) => tipo de valor: n (número), b (binário) ou s (texto). */
    private static function colunas(PDO $pdo, string $tabela): array
    {
        $st = $pdo->prepare('SELECT COLUMN_NAME, DATA_TYPE, EXTRA FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION');
        $st->execute([$tabela]);
        $r = [];
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$nome, $tipo, $extra]) {
            if (stripos((string) $extra, 'GENERATED') !== false || preg_match('/\b(VIRTUAL|PERSISTENT|STORED)\b/i', (string) $extra)) {
                continue;
            }
            $tipo = strtolower((string) $tipo);
            $r[(string) $nome] = in_array($tipo, self::TIPOS_NUMERO, true) ? 'n' : (in_array($tipo, self::TIPOS_BINARIO, true) ? 'b' : 's');
        }
        return $r;
    }

    private static function ident(string $nome): string
    {
        return '`' . str_replace('`', '``', $nome) . '`';
    }

    /** Valor pronto para o INSERT: NULL, número como veio, binário em hexadecimal, texto com o escape do MySQL. */
    public static function valorSql(?string $v, string $tipo): string
    {
        if ($v === null) {
            return 'NULL';
        }
        if ($tipo === 'n' && preg_match('/^-?(\d+\.?\d*|\.\d+)([eE][-+]?\d+)?$/', $v)) {
            return $v;
        }
        if ($tipo === 'b') {
            return $v === '' ? "''" : '0x' . bin2hex($v);
        }
        // Escape do MySQL (o mesmo de mysql_real_escape_string). Nenhum destes bytes aparece dentro de
        // um caractere UTF-8 de vários bytes, então emojis e acentos passam intactos.
        return "'" . strtr($v, ['\\' => '\\\\', "\0" => '\\0', "\n" => '\\n', "\r" => '\\r', "'" => "\\'", '"' => '\\"', "\x1a" => '\\Z']) . "'";
    }

    // ================================================================ leitura (restauração e conferência)

    /**
     * Lê o .sql.gz em streaming e devolve um comando por vez (sem o ";" final). Só aceita o formato deste
     * sistema: cabeçalho, comandos permitidos (SET, DROP TABLE IF EXISTS, CREATE TABLE, INSERT INTO) e rodapé.
     * Lança exceção em arquivo corrompido, cortado ou com comando fora da lista.
     *
     * @return Generator<int, string>
     */
    public static function comandos(string $arquivo): Generator
    {
        // gzopen também lê texto puro: exige a assinatura do gzip (1f 8b) para recusar arquivo que não foi compactado
        $fh = @fopen($arquivo, 'rb');
        $magica = $fh !== false ? (string) fread($fh, 2) : '';
        if ($fh !== false) {
            fclose($fh);
        }
        if ($magica !== "\x1f\x8b") {
            throw new RuntimeException('O arquivo não é um .sql.gz compactado deste sistema.');
        }
        $gz = @gzopen($arquivo, 'rb');
        if ($gz === false) {
            throw new RuntimeException('Não foi possível abrir o arquivo.');
        }
        // CRC32 e tamanho de tudo o que foi descompactado: conferidos no fim contra o rodapé do gzip (últimos 8 bytes),
        // para recusar dados extras colados depois do fim do gzip (o zlib ignora esse lixo sem avisar)
        $crc = hash_init('crc32b');
        $tamanho = 0;
        try {
            $primeira = gzgets($gz);
            if ($primeira !== false) {
                hash_update($crc, $primeira);
                $tamanho += strlen($primeira);
            }
            if ($primeira === false || rtrim($primeira, "\r\n") !== self::CABECALHO) {
                throw new RuntimeException('O arquivo não é um backup deste sistema (cabeçalho diferente).');
            }
            $buf = '';
            $rodape = false;
            while (($l = gzgets($gz)) !== false) {
                hash_update($crc, $l);
                $tamanho += strlen($l);
                if ($rodape) {
                    if (trim($l) !== '') {
                        throw new RuntimeException('Há conteúdo depois do fim do backup.');
                    }
                    continue;
                }
                if ($buf === '') {
                    if (trim($l) === '') {
                        continue;
                    }
                    if (str_starts_with($l, '-- ')) {
                        if (str_starts_with($l, self::RODAPE . ' ' . self::FORMATO)) {
                            $rodape = true;
                        }
                        continue;
                    }
                }
                $buf .= $l;
                $sem = rtrim($buf, "\r\n");
                if (!str_ends_with($sem, ';') || !self::aspasFechadas($sem)) {
                    continue;
                }
                $cmd = substr($sem, 0, -1);
                if (!preg_match(self::COMANDOS_PERMITIDOS, $cmd) || self::temPontoEVirgulaFora($cmd)) {
                    throw new RuntimeException('Comando não permitido no backup: ' . mb_substr(preg_replace('/\s+/', ' ', $cmd), 0, 40));
                }
                $buf = '';
                yield $cmd;
            }
            if (!gzeof($gz)) {
                throw new RuntimeException('Erro de leitura no arquivo compactado.');
            }
            if (trim($buf) !== '') {
                throw new RuntimeException('O arquivo terminou no meio de um comando (backup incompleto).');
            }
            if (!$rodape) {
                throw new RuntimeException('Backup incompleto: falta a linha final "' . self::RODAPE . '".');
            }
            if (!self::fimDoGzipConfere($arquivo, hash_final($crc, true), $tamanho)) {
                throw new RuntimeException('Há dados extras depois do fim do arquivo compactado (arquivo alterado).');
            }
        } finally {
            gzclose($gz);
        }
    }

    /**
     * O backup é gravado como um único bloco gzip; os últimos 8 bytes do arquivo são o CRC32 e o tamanho
     * (módulo 2^32) do conteúdo, em little-endian (RFC 1952). Com qualquer byte colado depois, não conferem.
     */
    private static function fimDoGzipConfere(string $arquivo, string $crcBinario, int $tamanho): bool
    {
        $fh = @fopen($arquivo, 'rb');
        if ($fh === false) {
            return false;
        }
        try {
            if (fseek($fh, -8, SEEK_END) !== 0) {
                return false;
            }
            $fim = fread($fh, 8);
        } finally {
            fclose($fh);
        }
        if (!is_string($fim) || strlen($fim) !== 8) {
            return false;
        }
        $u = unpack('Vcrc/Vtam', $fim);
        $crcLido = unpack('Ncrc', $crcBinario)['crc'];
        return $u['crc'] === $crcLido && $u['tam'] === ($tamanho & 0xFFFFFFFF);
    }

    /** true quando há ";" fora de aspas (dois comandos na mesma linha: arquivo alterado, recusado). */
    private static function temPontoEVirgulaFora(string $s): bool
    {
        $n = strlen($s);
        $i = 0;
        while (true) {
            $i += strcspn($s, "'\"`;", $i);
            if ($i >= $n) {
                return false;
            }
            $q = $s[$i++];
            if ($q === ';') {
                return true;
            }
            $busca = $q === '`' ? '`' : $q . '\\';
            while (true) {
                $i += strcspn($s, $busca, $i);
                if ($i >= $n) {
                    return false;
                }
                if ($s[$i] === '\\') {
                    $i += 2;
                    continue;
                }
                if ($i + 1 < $n && $s[$i + 1] === $q) {
                    $i += 2;
                    continue;
                }
                $i++;
                break;
            }
        }
    }

    /** true quando o texto não termina dentro de aspas ('...', "..." ou `...`), respeitando \ e aspas dobradas. */
    private static function aspasFechadas(string $s): bool
    {
        $n = strlen($s);
        $i = 0;
        while (true) {
            $i += strcspn($s, "'\"`", $i);
            if ($i >= $n) {
                return true;
            }
            $q = $s[$i++];
            $busca = $q === '`' ? '`' : $q . '\\';
            while (true) {
                $i += strcspn($s, $busca, $i);
                if ($i >= $n) {
                    return false;
                }
                if ($s[$i] === '\\') {
                    $i += 2;
                    continue;
                }
                if ($i + 1 < $n && $s[$i + 1] === $q) { // aspa dobrada
                    $i += 2;
                    continue;
                }
                $i++;
                break;
            }
        }
    }

    // ================================================================ arquivos (mídia e propostas)

    /** Lista [caminho absoluto, nome dentro do pacote] dos arquivos das pastas de mídia e propostas (sem links simbólicos). */
    public static function arquivosParaPacote(): array
    {
        $r = [];
        foreach (self::PASTAS_ARQUIVOS as $pasta) {
            $base = STORAGE_DIR . '/' . $pasta;
            if (!is_dir($base)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                /** @var SplFileInfo $f */
                if ($f->isLink() || !$f->isFile()) {
                    continue;
                }
                $rel = $pasta . '/' . ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($base))), '/');
                $r[] = [$f->getPathname(), $rel];
            }
        }
        usort($r, static fn($a, $b) => strcmp($a[1], $b[1]));
        return $r;
    }

    /**
     * Gera o pacote dos arquivos. Com ZipArchive: .zip sem recompressão (fotos, áudios e PDFs já são compactados).
     * Sem a extensão zip: .tar.gz escrito em PHP puro (formato ustar) com gzopen, em streaming.
     * Grava em "$pasta/.crm-arquivos-$dia.EXT.parcial" (quem chama renomeia para o nome final).
     * Devolve ['formato' => 'zip'|'tar.gz', 'parcial' => caminho, 'arquivos' => n, 'bytes_origem' => n].
     */
    public static function gerarPacote(string $pasta, string $dia, bool $forcarTar = false): array
    {
        $usarZip = !$forcarTar && class_exists('ZipArchive');
        $formato = $usarZip ? 'zip' : 'tar.gz';
        $arq = $pasta . '/.crm-arquivos-' . $dia . '.' . $formato . '.parcial';
        if (is_file($arq)) {
            @unlink($arq);
        }
        $lista = self::arquivosParaPacote();
        $origem = 0;
        foreach ($lista as [$abs]) {
            $origem += (int) @filesize($abs);
        }
        $leiame = "Backup dos arquivos do CRM Mobi Hauss gerado em (UTC) " . gmdate('Y-m-d H:i:s') . "\n"
            . "Arquivos: " . count($lista) . "\nPastas: " . implode(', ', self::PASTAS_ARQUIVOS) . " (de app/storage/)\n"
            . "Para restaurar: extraia e copie as pastas de volta para app/storage/ (mesmo dono do PHP).\n";
        if ($usarZip) {
            $zip = new ZipArchive();
            if ($zip->open($arq, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Não foi possível criar o arquivo .zip.');
            }
            $zip->addFromString('LEIA-ME.txt', $leiame);
            foreach ($lista as [$abs, $rel]) {
                if (!$zip->addFile($abs, $rel)) {
                    throw new RuntimeException('Falha ao incluir um arquivo no .zip.');
                }
                $zip->setCompressionName($rel, ZipArchive::CM_STORE);
            }
            if (!$zip->close()) {
                throw new RuntimeException('Falha ao fechar o .zip (disco cheio?).');
            }
            return ['formato' => 'zip', 'parcial' => $arq, 'arquivos' => count($lista), 'bytes_origem' => $origem];
        }
        $gz = gzopen($arq, 'wb1');
        if ($gz === false) {
            throw new RuntimeException('Não foi possível criar o arquivo .tar.gz.');
        }
        try {
            self::tarString($gz, 'LEIA-ME.txt', $leiame);
            foreach ($lista as [$abs, $rel]) {
                self::tarArquivo($gz, $abs, $rel);
            }
            self::gravar($gz, str_repeat("\0", 1024)); // fim do tar: dois blocos vazios
        } finally {
            gzclose($gz);
        }
        return ['formato' => 'tar.gz', 'parcial' => $arq, 'arquivos' => count($lista), 'bytes_origem' => $origem];
    }

    private static function gravar($gz, string $s): void
    {
        if ($s !== '' && gzwrite($gz, $s) !== strlen($s)) {
            throw new RuntimeException('Falha ao gravar o pacote de arquivos (disco cheio?).');
        }
    }

    /** Cabeçalho ustar de 512 bytes. */
    private static function tarCabecalho(string $nome, int $tamanho, int $mtime): string
    {
        $prefixo = '';
        if (strlen($nome) > 100) {
            $corte = strrpos(substr($nome, 0, 155), '/');
            if ($corte === false || strlen($nome) - $corte - 1 > 100) {
                throw new RuntimeException('Nome de arquivo longo demais para o pacote.');
            }
            $prefixo = substr($nome, 0, $corte);
            $nome = substr($nome, $corte + 1);
        }
        $h = pack('a100a8a8a8a12a12', $nome, sprintf('%07o', 0640), sprintf('%07o', 0), sprintf('%07o', 0),
            sprintf('%011o', $tamanho), sprintf('%011o', $mtime))
            . '        ' . '0' . str_repeat("\0", 100) . "ustar\0" . '00' . pack('a32a32', '', '')
            . pack('a8a8', '', '') . pack('a155', $prefixo) . str_repeat("\0", 12);
        $soma = 0;
        for ($i = 0; $i < 512; $i++) {
            $soma += ord($h[$i]);
        }
        return substr_replace($h, sprintf('%06o', $soma) . "\0 ", 148, 8);
    }

    private static function tarString($gz, string $nome, string $conteudo): void
    {
        self::gravar($gz, self::tarCabecalho($nome, strlen($conteudo), time()));
        self::gravar($gz, $conteudo . str_repeat("\0", (512 - strlen($conteudo) % 512) % 512));
    }

    private static function tarArquivo($gz, string $abs, string $rel): void
    {
        $tam = (int) filesize($abs);
        $fp = fopen($abs, 'rb');
        if ($fp === false) {
            throw new RuntimeException('Não foi possível ler um arquivo de mídia.');
        }
        try {
            self::gravar($gz, self::tarCabecalho($rel, $tam, (int) filemtime($abs)));
            $lidos = 0;
            while ($lidos < $tam && !feof($fp)) {
                $bloco = fread($fp, min(1048576, $tam - $lidos));
                if ($bloco === false || $bloco === '') {
                    break;
                }
                self::gravar($gz, $bloco);
                $lidos += strlen($bloco);
            }
            if ($lidos !== $tam) {
                throw new RuntimeException('Um arquivo de mídia mudou de tamanho durante o backup.');
            }
            self::gravar($gz, str_repeat("\0", (512 - $tam % 512) % 512));
        } finally {
            fclose($fp);
        }
    }

    // ================================================================ rotação

    /**
     * Apaga os backups com mais de DIAS_MANTER dias: só arquivos comuns da pasta de backups com o nome no padrão
     * (crm-banco-AAAA-MM-DD.sql.gz, crm-arquivos-AAAA-MM-DD.zip/.tar.gz), com a data do nome E a data de
     * modificação antigas. Também apaga sobras temporárias (.parcial) com mais de 1 dia. Devolve quantos apagou.
     */
    public static function rotacionar(?int $agora = null): int
    {
        $agora ??= time();
        $p = self::pasta();
        if (!is_dir($p)) {
            return 0;
        }
        $hoje = new DateTimeImmutable('@' . $agora);
        $limiteNome = $hoje->setTimezone(fuso_exibicao())->modify('-' . (self::DIAS_MANTER - 1) . ' days')->format('Y-m-d');
        $limiteMtime = $agora - (self::DIAS_MANTER - 1) * 86400;
        $n = 0;
        foreach (scandir($p) ?: [] as $nome) {
            $abs = $p . '/' . $nome;
            if (is_link($abs) || !is_file($abs)) {
                continue;
            }
            $velho = false;
            if (preg_match(self::PADRAO_NOME, $nome, $m)) {
                $velho = $m[2] < $limiteNome && (int) filemtime($abs) < $limiteMtime;
            } elseif (preg_match('/^\.crm-(banco|arquivos)-\d{4}-\d{2}-\d{2}\.(sql\.gz|zip|tar\.gz)\.parcial$/', $nome)) {
                $velho = (int) filemtime($abs) < $agora - 86400;
            }
            if ($velho && @unlink($abs)) {
                $n++;
            }
        }
        return $n;
    }

    /** Tamanho total de uma pasta (recursivo, sem seguir links). Para a tela de saúde: para em $max arquivos. */
    public static function tamanhoPasta(string $abs, int $max = 200000): array
    {
        $bytes = 0;
        $n = 0;
        if (!is_dir($abs)) {
            return ['bytes' => 0, 'arquivos' => 0, 'incompleto' => false];
        }
        try {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($abs, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isLink() || !$f->isFile() || str_starts_with($f->getFilename(), '.')) {
                    continue; // .htaccess e .gitkeep não contam como arquivo guardado
                }
                $bytes += (int) $f->getSize();
                if (++$n >= $max) {
                    return ['bytes' => $bytes, 'arquivos' => $n, 'incompleto' => true];
                }
            }
        } catch (Throwable) {
            return ['bytes' => $bytes, 'arquivos' => $n, 'incompleto' => true];
        }
        return ['bytes' => $bytes, 'arquivos' => $n, 'incompleto' => false];
    }
}
