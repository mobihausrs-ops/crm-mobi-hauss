<?php
// <head> comum: bibliotecas via CDN com verificação de integridade (SRI).
$cdn = cdn_base();
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<link rel="icon" type="image/png" sizes="32x32" href="<?= h(asset('img/marca/icone-32.png')) ?>">
<link rel="apple-touch-icon" href="<?= h(asset('img/marca/icone-180.png')) ?>">
<meta name="theme-color" content="#0b1316">
<link rel="preload" href="<?= h(url('/assets/fonts/montserrat-latin-wght-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<title><?= h($titulo ?? 'CRM') ?> · CRM Mobi Hauss</title>
<link rel="stylesheet" href="<?= h($cdn) ?>/bootstrap@5.3.9/dist/css/bootstrap.min.css" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
<link rel="stylesheet" href="<?= h($cdn) ?>/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css" integrity="sha384-nWN3KqaaVcbEsCjLSV+2jMjh62Iny/+mN3srM8TZeM8N6aj7eDl5wwYggjAJ4/sJ" crossorigin="anonymous">
<link rel="stylesheet" href="<?= h(asset('css/app.css')) ?>">
<link rel="stylesheet" href="<?= h(asset('css/extras.css')) ?>">
<link rel="stylesheet" href="<?= h(asset('css/marca.css')) ?>">
<?php foreach ($cssExtras ?? [] as $css): if (preg_match('#^css/[a-z0-9_]+\.css$#', (string) $css)): ?>
<link rel="stylesheet" href="<?= h(asset($css)) ?>">
<?php endif; endforeach; ?>
