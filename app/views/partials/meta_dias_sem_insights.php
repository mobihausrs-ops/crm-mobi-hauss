<?php
// Aviso de dias sem insights da Meta (Etapa 5). Espera: $faltam (MetaSync::diasSemInsights() ou null).
if (!$faltam) {
    return;
}
$fmt = static fn(string $d): string => substr($d, 8, 2) . '/' . substr($d, 5, 2) . '/' . substr($d, 0, 4);
$lista = implode(', ', array_map($fmt, $faltam['dias'])) . ($faltam['total'] > count($faltam['dias']) ? '…' : '');
?>
<div class="alert alert-warning" role="status" data-dias-sem-insights="<?= (int) $faltam['total'] ?>">
  <strong>Faltam dados da Meta em <?= (int) $faltam['total'] ?> dia(s)</strong> entre <?= h($fmt($faltam['inicio'])) ?> e hoje: <?= h($lista) ?>.
  O investimento desses dias pode estar menor do que o real.
  <?php if ($faltam['antigos'] > 0): ?>
  A sincronização automática recupera só os últimos <?= (int) MetaSync::JANELA_MAX_DIAS ?> dias; para os mais antigos, use a
  <a class="link-alvo" href="<?= h(url('/configuracoes?aba=meta#carga')) ?>">Carga inicial em Configurações &gt; Anúncios Meta</a>.
  <?php else: ?>
  A sincronização automática das 6h recupera esses dias (ou use "Sincronizar agora").
  <?php endif; ?>
</div>
