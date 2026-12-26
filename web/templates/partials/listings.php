<?php
/** @var \Ets2Economy\Web\View $this */
// $listings: anuncios de VehicleMarket::listings()
?>
<div class="grid">
<?php foreach ($listings as $l):
    $wear = \Ets2Economy\Domain\VehicleMarket::wear($l);
    $mine = $this->player && $l['seller_type'] === 'player' && (int) $l['seller_id'] === (int) $this->player['id']; ?>
  <article class="card listing">
    <a href="<?= $this->url('listing', ['slug' => $l['id']]) ?>" tabindex="-1" aria-hidden="true"><?= $this->vehiclePhoto($l['model_slug'], $l['model']) ?></a>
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
    <?= $this->include('partials/asking', ['sale' => $l['price_cents'], 'rent' => $l['rent_cents'], 'id' => (int) $l['id'], 'to' => in_array($this->route, ['market.shop', 'market.players'], true) ? '' : $this->url('market'), 'finance' => true, 'system' => $l['seller_type'] === 'system', 'own' => $mine,
        'tow' => $this->player ? \Ets2Economy\Domain\Dealerships::towTo($this->player, $l['city_code'], $l) : 0]) ?>
    <p class="small"><a href="<?= $this->url('listing', ['slug' => $l['id']]) ?>"><?= $this->te('listing.see') ?> →</a></p>
  </article>
<?php endforeach ?>
</div>
