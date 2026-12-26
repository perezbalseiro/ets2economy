<?php /** @var \Ets2Economy\Web\View $this */
// Formulario para anunciar a otros jugadores. $field: 'vehicle' o 'garage'; $id; $sale y $rent: precios de ejemplo en céntimos; $sale null si no se puede vender.
$hint = fn (int $cents): string => $this->e($this->num(max(1, (int) round($cents / 100))));
?>
<details class="sell">
  <summary class="btn btn--small btn--ghost"><?= $this->te('fleet.list') ?></summary>
  <form class="form" method="post"><?= $this->csrf() ?>
    <input type="hidden" name="action" value="list"><input type="hidden" name="<?= $field ?>" value="<?= (int) $id ?>">
    <?php if ($sale !== null): ?><label><?= $this->te('fleet.price') ?><input name="price" inputmode="decimal" placeholder="<?= $hint($sale) ?>"></label><?php endif ?>
    <label><?= $this->te('rental.price') ?><input name="rent" inputmode="decimal" placeholder="<?= $hint($rent) ?>"></label>
    <?php if ($sale !== null): ?><p class="muted small"><?= $this->te('rental.price_help') ?></p><?php endif ?>
    <label><?= $this->te('fleet.description') ?><input name="description" maxlength="500"></label>
    <button class="btn btn--small" type="submit"><?= $this->te('fleet.list') ?></button>
  </form>
</details>
