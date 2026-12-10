<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<?php
// Fontes e ícone da marca só quando a pasta pública é conhecida: a página de erro não pode falhar por causa deles.
$marcaIcone = $marcaCss = null;
try {
    if (defined('PUBLIC_DIR')) { $marcaIcone = asset('img/marca/icone-32.png'); $marcaCss = asset('css/marca.css'); }
} catch (Throwable $e) {
    $marcaIcone = $marcaCss = null;
}
?>
<?php if ($marcaIcone): ?><link rel="icon" type="image/png" sizes="32x32" href="<?= h($marcaIcone) ?>"><?php else: ?><link rel="icon" href="data:,"><?php endif; ?>
<?php if ($marcaCss): ?><link rel="stylesheet" href="<?= h($marcaCss) ?>"><?php endif; ?>
<title><?= h($titulo) ?> · CRM Mobi Hauss</title>
<style nonce="<?= h(Resposta::nonce()) ?>">
  body{font-family:var(--mh-fonte-texto,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif);background:#F2EEE5;color:#101B20;margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center;padding:16px}
  .caixa{background:#fff;border-radius:12px;padding:32px;max-width:480px;width:100%;box-shadow:0 2px 12px rgba(16,27,32,.08);border-top:3px solid #C79B52;text-align:center}
  .codigo{font-size:14px;color:rgba(16,27,32,.75)}
  h1{font-family:var(--mh-fonte-titulo,Georgia,serif);font-weight:600;font-size:24px;margin:8px 0 12px}
  p{font-size:16px;line-height:1.5}
  a{display:inline-flex;align-items:center;min-height:44px;padding:0 20px;background:#101B20;color:#F2EEE5;border-radius:8px;font-weight:600;text-decoration:none;margin-top:8px}
</style>
</head>
<body>
<div class="caixa">
  <div class="codigo">Erro <?= (int) $codigo ?></div>
  <h1><?= h($titulo) ?></h1>
  <p><?= h($mensagem) ?></p>
  <a href="<?= h(url('/')) ?>">Voltar ao início</a>
</div>
</body>
</html>
