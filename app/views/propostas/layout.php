<?php
// Lote 2 (v1.2.0): página sem menu para o documento da proposta (impressão "Salvar como PDF" e link do cliente).
// $titulo vira o nome sugerido do PDF. Botões [data-imprimir] abrem a impressão do navegador.
$cdn = cdn_base();
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<link rel="icon" type="image/png" sizes="32x32" href="<?= h(asset('img/marca/icone-32.png')) ?>">
<title><?= h($titulo ?? 'Proposta') ?></title>
<link rel="stylesheet" href="<?= h($cdn) ?>/bootstrap@5.3.9/dist/css/bootstrap.min.css" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
<link rel="stylesheet" href="<?= h($cdn) ?>/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css" integrity="sha384-nWN3KqaaVcbEsCjLSV+2jMjh62Iny/+mN3srM8TZeM8N6aj7eDl5wwYggjAJ4/sJ" crossorigin="anonymous">
<link rel="stylesheet" href="<?= h(asset('css/app.css')) ?>">
<link rel="stylesheet" href="<?= h(asset('css/extras.css')) ?>">
<link rel="stylesheet" href="<?= h(asset('css/marca.css')) ?>">
</head>
<body class="pagina-proposta">
<?= $conteudo ?>
<?php View::partial('scripts'); ?>
<script nonce="<?= h(Resposta::nonce()) ?>">
document.querySelectorAll('[data-imprimir]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
</script>
</body>
</html>
