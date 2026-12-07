<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<link rel="icon" href="data:,">
<title><?= h($titulo) ?> · CRM Mobi Hauss</title>
<style nonce="<?= h(Resposta::nonce()) ?>">
  body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f4f5f7;color:#212529;margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center;padding:16px}
  .caixa{background:#fff;border-radius:12px;padding:32px;max-width:480px;width:100%;box-shadow:0 2px 12px rgba(0,0,0,.08);text-align:center}
  .codigo{font-size:14px;color:#6c757d}
  h1{font-size:22px;margin:8px 0 12px}
  p{font-size:16px;line-height:1.5}
  a{display:inline-flex;align-items:center;min-height:44px;padding:0 20px;background:#1f3a5f;color:#fff;border-radius:8px;text-decoration:none;margin-top:8px}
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
