<?php
// <option> de uma lista. Espera: $itens (id, valor, ativo), $sel (id selecionado), $vazio (texto da opção vazia ou null)
if ($vazio !== null): ?><option value=""><?= h($vazio) ?></option><?php endif;
foreach ($itens as $i):
    $selecionado = (string) $sel === (string) $i['id'];
    if (isset($i['ativo']) && !(int) $i['ativo'] && !$selecionado) {
        continue;
    } ?>
<option value="<?= (int) $i['id'] ?>"<?= $selecionado ? ' selected' : '' ?>><?= h($i['valor'] ?? $i['nome']) ?></option>
<?php endforeach;
