<?php
// Instalador do CRM Mobi Hauss.
// Testa o servidor, grava /app/config.php, roda as migrations, cria o gestor e se autobloqueia.
// Depois de instalar, APAGUE este arquivo pelo Gerenciador de arquivos do hPanel.
declare(strict_types=1);

define('PUBLIC_DIR', __DIR__);
require __DIR__ . '/caminho_app.php';
require APP_BOOT;

$arquivoConfig = APP_DIR . '/config.php';
$arquivoLock = STORAGE_DIR . '/instalado.lock';
$arquivoChave = STORAGE_DIR . '/instalacao.chave';

Resposta::cabecalhosSeguranca();
header('Content-Type: text/html; charset=utf-8');

// ---------- Já instalado: bloqueia ----------
if (is_file($arquivoLock)) {
    http_response_code(403);
    pagina('Instalador bloqueado', '<div class="alert alert-warning">O CRM já está instalado e este instalador está bloqueado. <strong>Apague o arquivo <code>install.php</code></strong> da pasta pública pelo Gerenciador de arquivos do hPanel.</div><a class="btn btn-primary" href="./">Ir para o login</a>');
    exit;
}

// ---------- Requisitos ----------
$requisitos = [
    ['PHP 8.1 ou mais novo (atual: ' . PHP_VERSION . ')', version_compare(PHP_VERSION, '8.1.0', '>=')],
];
// zlib: o backup diário (app/cron/backup.php) grava e lê o banco compactado com gzopen (Etapa 8)
foreach (['pdo_mysql', 'curl', 'mbstring', 'fileinfo', 'openssl', 'zlib'] as $ext) {
    $requisitos[] = ["Extensão $ext", extension_loaded($ext)];
}
$requisitos[] = ['Pasta app/ com permissão de escrita (para criar config.php)', is_writable(APP_DIR)];
$requisitos[] = ['Pasta app/storage/ com permissão de escrita', is_dir(STORAGE_DIR) && is_writable(STORAGE_DIR)];
$requisitos[] = ['Pasta app/storage/logs/ com permissão de escrita', is_dir(STORAGE_DIR . '/logs') && is_writable(STORAGE_DIR . '/logs')];
$requisitosOk = !in_array(false, array_column($requisitos, 1), true);

// Chave de instalação: só quem tem acesso aos arquivos do servidor consegue instalar
if ($requisitosOk && !is_file($arquivoChave)) {
    file_put_contents($arquivoChave, strtoupper(bin2hex(random_bytes(6))) . "\n", LOCK_EX);
    @chmod($arquivoChave, 0600);
}

Sessao::iniciar();
$erros = [];
$v = [
    'db_host' => 'localhost', 'db_porta' => '3306', 'db_nome' => '', 'db_usuario' => '',
    'url' => '', 'nome' => '', 'email' => '',
];
if (Requisicao::metodo() === 'GET' && $v['url'] === '') {
    $v['url'] = (em_https() ? 'https://' : 'http://') . preg_replace('/[^a-z0-9.\-:]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
}

if (Requisicao::metodo() === 'POST' && $requisitosOk) {
    if (!Csrf::valido()) {
        $erros[] = 'O formulário expirou. Recarregue a página e tente de novo.';
    }
    foreach (array_keys($v) as $c) {
        $v[$c] = post_texto($c, 190);
    }
    $dbSenha = is_string($_POST['db_senha'] ?? null) ? $_POST['db_senha'] : '';
    $senha = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
    $confirma = is_string($_POST['senha_confirmacao'] ?? null) ? $_POST['senha_confirmacao'] : '';
    $chave = strtoupper(post_texto('chave', 40));

    $chaveCerta = trim((string) @file_get_contents($arquivoChave));
    if ($chaveCerta === '' || !hash_equals($chaveCerta, $chave)) {
        $erros[] = 'Chave de instalação incorreta. Abra o arquivo app/storage/instalacao.chave no Gerenciador de arquivos e copie o código.';
    }
    if ($v['db_nome'] === '' || $v['db_usuario'] === '') {
        $erros[] = 'Informe o nome do banco e o usuário do MySQL.';
    }
    if (!ctype_digit($v['db_porta'])) {
        $erros[] = 'A porta do MySQL deve ser um número.';
    }
    $v['url'] = rtrim($v['url'], '/');
    $hostUrl = (string) parse_url($v['url'], PHP_URL_HOST);
    $local = in_array($hostUrl, ['localhost', '127.0.0.1'], true);
    if (!filter_var($v['url'], FILTER_VALIDATE_URL) || (!str_starts_with($v['url'], 'https://') && !$local)) {
        $erros[] = 'A URL do sistema deve começar com https:// (ex.: https://crm.mobihauss.com.br).';
    }
    if ($v['nome'] === '') {
        $erros[] = 'Informe o nome do gestor.';
    }
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'Informe um e-mail válido para o gestor.';
    }
    $p = Senha::problemas($senha);
    if ($p) {
        $erros[] = Senha::mensagem($p);
    } elseif (!hash_equals($senha, $confirma)) {
        $erros[] = 'A confirmação não é igual à senha do gestor.';
    }

    $pdo = null;
    if (!$erros) {
        try {
            $pdo = Db::conectar($v['db_host'], (int) $v['db_porta'], $v['db_nome'], $v['db_usuario'], $dbSenha);
            $tabelas = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
            if ($tabelas > 0) {
                $erros[] = 'O banco informado já tem tabelas. Use um banco vazio, criado só para o CRM.';
            }
        } catch (PDOException $e) {
            Log::aviso('Instalador: conexão MySQL falhou', ['codigo' => $e->getCode()]);
            $erros[] = 'Não foi possível conectar ao MySQL com esses dados. Confira host, porta, banco, usuário e senha no hPanel (Bancos de dados > Gerenciamento).';
        }
    }

    if (!$erros && $pdo) {
        try {
            $aplicadas = (new Migrador($pdo))->aplicarPendentes();
            $st = $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, perfil, ativo, criado_em, atualizado_em) VALUES (?, ?, ?, ?, 1, ?, ?)');
            $st->execute([$v['nome'], mb_strtolower($v['email']), Senha::hash($senha), 'gestor', agora_utc(), agora_utc()]);
            $gestorId = (int) $pdo->lastInsertId();

            $config = [
                'app' => [
                    'url' => $v['url'],
                    'debug' => false,
                    'chave' => bin2hex(random_bytes(32)),
                    'cdn' => cdn_base(),
                ],
                'db' => [
                    'host' => $v['db_host'],
                    'porta' => (int) $v['db_porta'],
                    'nome' => $v['db_nome'],
                    'usuario' => $v['db_usuario'],
                    'senha' => $dbSenha,
                ],
                'email' => [
                    'modo' => 'smtp',
                    'smtp_host' => 'smtp.hostinger.com',
                    'smtp_porta' => 465,
                    'smtp_usuario' => 'financeiro@mobihauss.com.br',
                    'smtp_senha' => '',
                    'remetente' => 'financeiro@mobihauss.com.br',
                    'remetente_nome' => 'CRM Mobi Hauss',
                ],
                // WhatsApp Cloud API (Etapa 4): a usuária digita o token e o app secret direto neste arquivo
                'whatsapp' => [
                    'token' => '',
                    'app_secret' => '',
                    'graph_base' => 'https://graph.facebook.com',
                ],
                // Meta Marketing API (Etapa 5): token com ads_read, digitado pela usuária direto neste arquivo
                'meta_ads' => [
                    'token' => '',
                    'graph_base' => 'https://graph.facebook.com',
                ],
                // API de Conversões (Etapa 6): ID do dataset e token, digitados pela usuária direto neste arquivo
                'conversoes' => [
                    'dataset_id' => '',
                    'token' => '',
                    'graph_base' => 'https://graph.facebook.com',
                ],
            ];
            $php = "<?php\n// Configuração do CRM Mobi Hauss. Gerado pelo instalador em " . gmdate('Y-m-d H:i') . " UTC.\n"
                . "// Contém senhas: nunca envie este arquivo para o Git nem por chat.\n"
                . "// E-mail (recuperação de senha): preencha smtp_usuario, smtp_senha e remetente com a conta de e-mail da Hostinger.\n"
                . 'return ' . var_export($config, true) . ";\n";
            if (file_put_contents($arquivoConfig, $php, LOCK_EX) === false) {
                throw new RuntimeException('Não foi possível gravar app/config.php');
            }
            @chmod($arquivoConfig, 0600);
            if (file_put_contents($arquivoLock, 'Instalado em ' . gmdate('Y-m-d H:i:s') . " UTC\n", LOCK_EX) === false) {
                throw new RuntimeException('Não foi possível gravar app/storage/instalado.lock');
            }
            @unlink($arquivoChave);

            $st = $pdo->prepare('INSERT INTO auditoria (usuario_id, acao, entidade, entidade_id, dados_json, ip, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $st->execute([$gestorId, 'sistema_instalado', 'usuarios', (string) $gestorId, json_encode(['migrations' => $aplicadas]), ip_cliente(), agora_utc()]);

            $lista = '<li>' . implode('</li><li>', array_map('h', $aplicadas)) . '</li>';
            pagina('Instalação concluída', '<div class="alert alert-success">CRM instalado. Migrations aplicadas:<ul class="mb-0">' . $lista . '</ul></div>'
                . '<div class="alert alert-warning"><strong>Agora apague o arquivo <code>install.php</code></strong> da pasta pública pelo Gerenciador de arquivos do hPanel. Ele já está bloqueado, mas não deve ficar no servidor.</div>'
                . '<div class="alert alert-info">Para a recuperação de senha funcionar, digite a senha do e-mail financeiro@mobihauss.com.br no campo <code>smtp_senha</code> de <code>app/config.php</code>.</div>'
                . '<a class="btn btn-primary" href="' . h($v['url']) . '/login">Ir para o login</a>');
            exit;
        } catch (Throwable $e) {
            Log::erro('Instalador falhou', ['msg' => $e->getMessage()]);
            // O texto da exceção (SQL, caminhos) fica só no log; a tela diz onde procurar
            $erros[] = 'A instalação parou no meio (detalhes no arquivo de log do dia em app/storage/logs). Apague as tabelas criadas no banco (phpMyAdmin) e tente de novo.';
        }
    }
}

// ---------- Formulário ----------
ob_start();
?>
<h2 class="h5">1. Requisitos do servidor</h2>
<ul class="list-group mb-4">
  <?php foreach ($requisitos as [$rotulo, $ok]): ?>
  <li class="list-group-item d-flex justify-content-between align-items-center">
    <?= h($rotulo) ?>
    <span class="badge <?= $ok ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $ok ? 'OK' : 'Falta' ?></span>
  </li>
  <?php endforeach; ?>
</ul>
<?php if (!$requisitosOk): ?>
<div class="alert alert-danger">Corrija os itens marcados como "Falta" (no hPanel: Avançado &gt; Configuração do PHP, ou permissões de pasta) e recarregue esta página.</div>
<?php else: ?>
<?php foreach ($erros as $e): ?>
<div class="alert alert-danger" role="alert"><?= h($e) ?></div>
<?php endforeach; ?>
<form method="post" action="install.php" novalidate>
  <?= Csrf::campo() ?>
  <h2 class="h5">2. Chave de instalação</h2>
  <p class="text-body-secondary">Por segurança, abra no Gerenciador de arquivos do hPanel o arquivo <code>app/storage/instalacao.chave</code> e copie o código.</p>
  <div class="mb-4">
    <label class="form-label" for="chave">Código da chave</label>
    <input class="form-control" id="chave" name="chave" maxlength="40" required autocomplete="off">
  </div>

  <h2 class="h5">3. Banco MySQL</h2>
  <p class="text-body-secondary">Crie antes um banco vazio no hPanel (Bancos de dados &gt; Gerenciamento) e use os dados dele aqui.</p>
  <div class="row g-2 mb-4">
    <div class="col-8"><label class="form-label" for="db_host">Host</label><input class="form-control" id="db_host" name="db_host" required value="<?= h($v['db_host']) ?>"></div>
    <div class="col-4"><label class="form-label" for="db_porta">Porta</label><input class="form-control" id="db_porta" name="db_porta" inputmode="numeric" required value="<?= h($v['db_porta']) ?>"></div>
    <div class="col-12"><label class="form-label" for="db_nome">Nome do banco</label><input class="form-control" id="db_nome" name="db_nome" required value="<?= h($v['db_nome']) ?>"></div>
    <div class="col-12"><label class="form-label" for="db_usuario">Usuário do banco</label><input class="form-control" id="db_usuario" name="db_usuario" required autocomplete="off" value="<?= h($v['db_usuario']) ?>"></div>
    <div class="col-12"><label class="form-label" for="db_senha">Senha do banco</label><input type="password" class="form-control" id="db_senha" name="db_senha" autocomplete="new-password"></div>
  </div>

  <h2 class="h5">4. Sistema</h2>
  <div class="mb-4">
    <label class="form-label" for="url">URL do sistema</label>
    <input class="form-control" id="url" name="url" required placeholder="https://crm.mobihauss.com.br" value="<?= h($v['url']) ?>">
  </div>

  <h2 class="h5">5. Gestor (primeiro usuário)</h2>
  <div class="mb-3"><label class="form-label" for="nome">Nome</label><input class="form-control" id="nome" name="nome" maxlength="120" required value="<?= h($v['nome']) ?>"></div>
  <div class="mb-3"><label class="form-label" for="email">E-mail</label><input type="email" class="form-control" id="email" name="email" maxlength="190" required autocomplete="off" value="<?= h($v['email']) ?>"></div>
  <div class="mb-3">
    <label class="form-label" for="senha">Senha</label>
    <input type="password" class="form-control" id="senha" name="senha" maxlength="200" required autocomplete="new-password" aria-describedby="regrasSenha">
    <div class="form-text" id="regrasSenha">Mínimo de 8 caracteres, com letra maiúscula, letra minúscula e número.</div>
  </div>
  <div class="mb-4"><label class="form-label" for="senha_confirmacao">Repita a senha</label><input type="password" class="form-control" id="senha_confirmacao" name="senha_confirmacao" maxlength="200" required autocomplete="new-password"></div>

  <button class="btn btn-primary w-100" type="submit">Instalar</button>
</form>
<?php endif;
pagina('Instalação do CRM', (string) ob_get_clean());

/** Página simples do instalador (não depende do banco). */
function pagina(string $titulo, string $corpo): void
{
    ?>
<!doctype html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<link rel="icon" type="image/png" sizes="32x32" href="assets/img/marca/icone-32.png">
<title><?= h($titulo) ?> · CRM Mobi Hauss</title>
<link rel="stylesheet" href="<?= h(cdn_base()) ?>/bootstrap@5.3.9/dist/css/bootstrap.min.css" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
<link rel="stylesheet" href="assets/css/app.css">
<link rel="stylesheet" href="assets/css/marca.css">
</head>
<body>
<main class="container py-4 caixa-instalador">
  <div class="text-center mb-4"><img class="marca-assinatura mb-3" src="assets/img/marca/assinatura-marfim.webp" alt="Mobi Hauss · Móveis planejados" width="382" height="294"><h1 class="h4"><?= h($titulo) ?></h1></div>
  <?= $corpo ?>
</main>
</body>
</html>
<?php
}
