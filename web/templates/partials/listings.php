<?php
/** @var \Ets2Economy\Web\View $this */
// $listings: anuncios de VehicleMarket::listings(). $buy: mostrar el botón de compra (por defecto, si hay sesión).
$buy ??= $this->player !== null;
?>
<div class="grid">
<?php foreach ($listings as $l):
    $wear = \Ets2Economy\Domain\VehicleMarket::wear($l);
    $mine = $this->player && $l['seller_type'] === 'player' && (int) $l['seller_id'] === (int) $this->player['id']; ?>
  <article class="card listing">
    <p class="tag"><?= $this->te('vehicle.' . $l['kind']) ?> · <?= $this->te($l['seller_type'] === 'system' ? 'market.used_dealer' : 'market.used_private') ?></p>
    <h3><?php if ($l['model_slug']): ?><a href="<?= $this->url('vehicle', ['slug' => $l['model_slug']]) ?>"><?= $this->e($this->name($l, 'model_name')) ?></a><?php else: ?><?= $this->e($l['model']) ?><?php endif ?></h3>
    <dl class="kv">
      <div><dt><?= $this->te('vehicle.odometer') ?></dt><dd><?= $this->num($l['odometer_km']) ?> km</dd></div>
      <div><dt><?= $this->te('vehicle.wear') ?></dt><dd><?= $this->num($wear * 100, 0) ?> %</dd></div>
      <div><dt><?= $this->te('vehicle.where') ?></dt><dd><a href="<?= $this->url('city', ['slug' => $l['city_slug']]) ?>"><?= $this->e($this->name($l, 'city')) ?></a></dd></div>
      <div><dt><?= $this->te('vehicle.seller') ?></dt><dd><?= $l['seller_type'] === 'system' ? $this->te('vehicle.seller_system') : $this->e($l['seller_name']) ?></dd></div>
      <?php if ((int) $l['new_value_cents'] > 0): ?><div><dt><?= $this->te('vehicle.new_value') ?></dt><dd><?= $this->money($l['new_value_cents']) ?></dd></div><?php endif ?>
    </dl>
    <?php if (!empty($l['description'])): ?><p class="muted small"><?= $this->e($l['description']) ?></p><?php endif ?>
    <p class="price"><?= $this->money($l['price_cents']) ?></p>
    <?php if ($buy && !$mine): ?>
    <form method="post" action="<?= $this->url('market') ?>"><?= $this->csrf() ?>
      <input type="hidden" name="action" value="buy_listing"><input type="hidden" name="listing" value="<?= (int) $l['id'] ?>">
      <button class="btn btn--small" type="submit"><?= $this->te('market.buy') ?></button>
      <a class="btn btn--small btn--ghost" href="<?= $this->url('panel.bank') ?>?listing=<?= (int) $l['id'] ?>"><?= $this->te('bank.finance') ?></a>
    </form>
    <?php elseif ($mine): ?><p class="muted small"><?= $this->te('market.your_listing') ?></p><?php endif ?>
  </article>
<?php endforeach ?>
</div>
