<?php
// Relatórios no modo "Apresentar" (28/12/2026): mesmo conteúdo, sem o menu e o cabeçalho do CRM, fundo marfim.
// Montador nunca chega aqui (AcessoMontador bloqueia as rotas); a página continua exigindo login como as outras.
?>
<!doctype html>
<html lang="pt-BR" data-bs-theme="light">
<head>
<?php View::partial('head', ['titulo' => $titulo ?? 'Relatório', 'cssExtras' => $cssExtras ?? []]); ?>
</head>
<body class="pagina-relatorio modo-apresentar"<?= !empty($atualizarSozinho) ? ' data-atualizar-sozinho="300"' : '' ?>>
<main id="conteudo" class="rel-apresentar">
<?= $conteudo ?>
</main>
<?php View::partial('scripts', ['usaChart' => true, 'scriptsExtras' => $scriptsExtras ?? []]); ?>
</body>
</html>
