<!doctype html>
<html lang="pt-BR">
<head>
<?php View::partial('head', ['titulo' => $titulo ?? '']); ?>
</head>
<body class="pagina-publica">
<main class="container caixa-publica">
  <div class="text-center mb-4">
    <div class="marca">Mobi Hauss</div>
    <div class="text-body-secondary">CRM</div>
  </div>
  <?php View::partial('flash'); ?>
  <?= $conteudo ?>
</main>
<?php View::partial('scripts'); ?>
</body>
</html>
