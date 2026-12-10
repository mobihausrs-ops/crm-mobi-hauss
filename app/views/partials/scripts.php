<?php $cdn = cdn_base(); ?>
<script src="<?= h($cdn) ?>/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
<?php if (!empty($usaSortable)): ?>
<script src="<?= h($cdn) ?>/sortablejs@1.15.7/Sortable.min.js" integrity="sha384-DgmC6Xe2bSN2WjTDXzWYbUbxyhNP+NNkGDR/g78pCXV7E7rcVTGxVg0uIVCUUcBc" crossorigin="anonymous"></script>
<?php endif; ?>
<?php if (!empty($usaChart)): ?>
<script src="<?= h($cdn) ?>/chart.js@4.6.3/dist/chart.umd.min.js" integrity="sha384-15+MaZPOQzB6LgzespevqKOM2SRE6r5627BhWsFOtm0OQQS0adbw35Gsmt3mxPVE" crossorigin="anonymous"></script>
<?php endif; ?>
<script src="<?= h(asset('js/app.js')) ?>"></script>
<?php if (!empty($areaLogada)): ?>
<script src="<?= h(asset('js/oportunidades.js')) ?>"></script>
<script src="<?= h(asset('js/agenda.js')) ?>"></script>
<script src="<?= h(asset('js/vendas.js')) ?>"></script>
<?php endif; ?>
<?php foreach ($scriptsExtras ?? [] as $js): if (preg_match('#^js/[a-z0-9_]+\.js$#', (string) $js)): ?>
<script src="<?= h(asset($js)) ?>"></script>
<?php endif; endforeach; ?>
