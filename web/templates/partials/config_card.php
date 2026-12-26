<?php /** @var \Ets2Economy\Web\View $this */
// Configuración nueva de un modelo. $c: fila de VehicleCatalog::configs(); $model. Con $buy se puede comprar: 'tow' es lo que cobra la grúa (0 = se recoge aquí).
$main = array_filter($c['part_rows'], static fn ($p) => in_array($p['slot'], ['chassis', 'cabin', 'engine', 'transmission', 'body'], true));
$price = (int) $c['price_cents'];
?>
<article class="card">
  <p class="tag"><?= $this->e($this->name($c)) ?><?= $c['dlc'] && $c['dlc'] !== $model['dlc'] ? ' · DLC' : '' ?></p>
  <ul class="plain small">
    <?php foreach ($main as $p): ?><li><span class="muted"><?= $this->te('slot.' . $p['slot']) ?>:</span> <?= $this->e($this->name($p)) ?></li><?php endforeach ?>
  </ul>
  <p class="price"><?= $this->money($price) ?></p>
  <?php if ($model['sold_new']): ?><p class="muted"><?= $this->te('rental.or_from', ['rent' => $this->money(\Ets2Economy\Domain\Lenders::from($price, false, 0))]) ?></p><?php endif ?>
  <?php if (isset($buy) && $this->player): $tow = $buy['tow']; $short = (int) $this->player['cash_cents'] < $price + $tow; ?>
  <?php if ($tow): ?><p class="small"><?= $this->icon('crane') ?> <?= $this->te('shop.plus_tow', ['price' => $this->money($tow)]) ?></p><?php endif ?>
  <form class="actions" method="post"><?= $this->csrf() ?><input type="hidden" name="config" value="<?= (int) $c['id'] ?>"><?php if ($tow): ?><input type="hidden" name="delivery" value="tow"><?php endif ?>
    <button class="btn btn--small" type="submit" name="action" value="buy_new"<?= $short ? ' disabled' : '' ?>><?= $this->te($tow ? 'shop.buy_tow' : 'catalog.buy_new') ?></button>
    <a class="btn btn--small btn--ghost" href="<?= $this->url('panel.bank') ?>?config=<?= (int) $c['id'] ?><?= $tow ? '&amp;delivery=tow' : '' ?>"><?= $this->te('bank.finance') ?></a>
    <a class="btn btn--small btn--ghost" href="<?= $this->url('panel.leasing') ?>?config=<?= (int) $c['id'] ?><?= $tow ? '&amp;delivery=tow' : '' ?>"><?= $this->te('rental.rent') ?></a>
    <?php if ($short): ?><span class="muted small"><?= $this->te('err.no_money') ?></span><?php endif ?>
  </form>
  <?php endif ?>
</article>
