<?php /** @var \Ets2Economy\Web\View $this */
// Precios de un anuncio y botones para comprar o alquilar. $sale y $rent en céntimos o null; $id: anuncio; $to: adónde se envía; $own: es suyo; $finance: se puede pedir un préstamo;
// $tow: lo que cobra la grúa si está en otra ciudad (0 o nada = se recoge en persona); $system: es del sistema y se alquila con una financiera.
$tow ??= 0;
?>
<?php if ($tow && !$own && $this->player): ?><p class="small"><?= $this->icon('crane') ?> <?= $this->te('shop.plus_tow', ['price' => $this->money($tow)]) ?></p><?php endif ?>
<?php if ($sale !== null): ?><p class="price"><?= $this->money($sale) ?></p><?php endif ?>
<?php if ($rent !== null): ?><p class="<?= $sale === null ? 'price' : 'muted' ?>"><?= $this->te(!empty($system) ? 'rental.or_from' : ($sale === null ? 'rental.month' : 'rental.or_month'), ['rent' => $this->money($rent)]) ?></p><?php endif ?>
<?php if ($own): ?><p class="muted small"><?= $this->te('market.your_listing') ?></p>
<?php elseif ($this->player): ?>
<form class="actions" method="post" action="<?= $to ?>"><?= $this->csrf() ?>
  <input type="hidden" name="listing" value="<?= (int) $id ?>"><?php if ($tow): ?><input type="hidden" name="delivery" value="tow"><?php endif ?>

  <?php if ($sale !== null): ?><button class="btn btn--small" type="submit" name="action" value="buy_listing"><?= $this->te($tow ? 'shop.buy_tow' : 'market.buy') ?></button><?php endif ?>
  <?php if ($sale !== null && !empty($finance)): ?><a class="btn btn--small btn--ghost" href="<?= $this->url('panel.bank') ?>?listing=<?= (int) $id ?><?= $tow ? '&amp;delivery=tow' : '' ?>"><?= $this->te('bank.finance') ?></a><?php endif ?>
  <?php if (!empty($system)): ?><a class="btn btn--small btn--ghost" href="<?= $this->url('panel.leasing') ?>?listing=<?= (int) $id ?><?= $tow ? '&amp;delivery=tow' : '' ?>"><?= $this->te('rental.rent') ?></a>
  <?php elseif ($rent !== null): ?><button class="btn btn--small<?= $sale !== null ? ' btn--ghost' : '' ?>" type="submit" name="action" value="rent_listing"><?= $this->te('rental.rent') ?></button><?php endif ?>
</form>
<?php endif ?>
