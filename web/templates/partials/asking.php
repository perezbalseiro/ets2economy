<?php /** @var \Ets2Economy\Web\View $this */
// Precios de un anuncio y botones para comprar o alquilar. $sale y $rent en céntimos o null; $id: anuncio; $to: adónde se envía; $own: es suyo; $finance: se puede pedir un préstamo; $system: es del sistema y se alquila con una financiera.
?>
<?php if ($sale !== null): ?><p class="price"><?= $this->money($sale) ?></p><?php endif ?>
<?php if ($rent !== null): ?><p class="<?= $sale === null ? 'price' : 'muted' ?>"><?= $this->te(!empty($system) ? 'rental.or_from' : ($sale === null ? 'rental.month' : 'rental.or_month'), ['rent' => $this->money($rent)]) ?></p><?php endif ?>
<?php if ($own): ?><p class="muted small"><?= $this->te('market.your_listing') ?></p>
<?php elseif ($this->player): ?>
<form class="actions" method="post" action="<?= $to ?>"><?= $this->csrf() ?>
  <input type="hidden" name="listing" value="<?= (int) $id ?>">
  <?php if ($sale !== null): ?><button class="btn btn--small" type="submit" name="action" value="buy_listing"><?= $this->te('market.buy') ?></button><?php endif ?>
  <?php if ($sale !== null && !empty($finance)): ?><a class="btn btn--small btn--ghost" href="<?= $this->url('panel.bank') ?>?listing=<?= (int) $id ?>"><?= $this->te('bank.finance') ?></a><?php endif ?>
  <?php if (!empty($system)): ?><a class="btn btn--small btn--ghost" href="<?= $this->url('panel.leasing') ?>?listing=<?= (int) $id ?>"><?= $this->te('rental.rent') ?></a>
  <?php elseif ($rent !== null): ?><button class="btn btn--small<?= $sale !== null ? ' btn--ghost' : '' ?>" type="submit" name="action" value="rent_listing"><?= $this->te('rental.rent') ?></button><?php endif ?>
</form>
<?php endif ?>
