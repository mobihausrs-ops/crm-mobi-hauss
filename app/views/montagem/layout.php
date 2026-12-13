<?php
// Lote 4 (4.3): layout do celular para a montagem. Sem o menu do CRM: o montador só vê as montagens do dia da equipe.
// Também é usado quando o montador abre uma página com o layout padrão (ex.: Trocar senha; gancho em layout/app.php).
$usuario = Auth::usuario();
$montador = Auth::perfil() === 'montador';
?>
<!doctype html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
<?php View::partial('head', ['titulo' => $titulo ?? 'Montagem']); ?>
<style nonce="<?= h(Resposta::nonce()) ?>">
  body.app-montagem { background: var(--mh-marfim); }
  .barra-montagem { background: var(--mh-carbono); color: var(--mh-marfim); border-bottom: 2px solid var(--mh-ouro); min-height: 56px; position: sticky; top: 0; z-index: 1020; }
  .barra-montagem a, .barra-montagem button { color: var(--mh-marfim); }
  .barra-montagem .btn { min-height: 44px; }
  .conteudo-montagem { max-width: 760px; margin: 0 auto; padding: 12px 12px 96px; }
  .alvo { min-height: 44px; }
  .check-grande .form-check-input { width: 1.6em; height: 1.6em; margin-top: .1em; }
  .check-grande .form-check-label { padding-left: .4em; min-height: 44px; display: flex; align-items: center; }
  .check-grande .form-check { display: flex; align-items: flex-start; min-height: 44px; }
  .fotos-grade { display: grid; grid-template-columns: repeat(auto-fill, minmax(96px, 1fr)); gap: 8px; }
  .fotos-grade img { width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 6px; background: #ddd; }
  .quadro-assinatura { width: 100%; height: 220px; border: 2px dashed #6c757d; border-radius: 8px; background: #fff; touch-action: none; display: block; }
  .barra-concluir { position: fixed; left: 0; right: 0; bottom: 0; background: #fff; border-top: 1px solid #dee2e6; padding: 8px 12px; z-index: 1010; }
</style>
</head>
<body class="app-montagem">
<a class="visually-hidden-focusable" href="#conteudo">Pular para o conteúdo</a>
<header class="barra-montagem d-flex align-items-center gap-2 px-2">
  <a class="btn btn-link text-decoration-none fw-semibold px-2" href="<?= h(url('/montagem')) ?>"><i class="bi bi-tools" aria-hidden="true"></i> Montagens</a>
  <span class="flex-grow-1 text-truncate small"><?= h($usuario['nome'] ?? '') ?></span>
  <?php if (!$montador): ?><a class="btn btn-link px-2" href="<?= h(url('/agenda')) ?>">Voltar ao CRM</a><?php endif; ?>
  <div class="dropdown">
    <button class="btn btn-link px-2" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Conta"><i class="bi bi-person-circle fs-5" aria-hidden="true"></i></button>
    <ul class="dropdown-menu dropdown-menu-end">
      <li><a class="dropdown-item alvo d-flex align-items-center" href="<?= h(url('/conta/senha')) ?>"><i class="bi bi-key me-2" aria-hidden="true"></i>Trocar senha</a></li>
      <li>
        <form method="post" action="<?= h(url('/sair')) ?>">
          <?= Csrf::campo() ?>
          <button class="dropdown-item alvo" type="submit"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Sair</button>
        </form>
      </li>
    </ul>
  </div>
</header>
<main id="conteudo" class="conteudo-montagem" tabindex="-1">
  <h1 class="h5 my-2"><?= h($titulo ?? '') ?></h1>
  <?php View::partial('flash'); ?>
  <?= $conteudo ?>
</main>
<?php View::partial('scripts', ['scriptsExtras' => ['js/obra.js']]); ?>
</body>
</html>
