<!doctype html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
<?php View::partial('head', ['titulo' => $titulo ?? '']); ?>
</head>
<body class="pagina-publica">
<main class="container caixa-publica">
  <div class="text-center mb-3">
    <img class="marca-assinatura" src="<?= h(asset('img/marca/assinatura-marfim.webp')) ?>" alt="Mobi Hauss · Móveis planejados" width="382" height="294">
    <div class="marca-publica-sistema">CRM</div>
  </div>
  <?php View::partial('flash'); ?>
  <?= $conteudo ?>
</main>
<?php View::partial('scripts'); ?>
</body>
</html>
