<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\VehicleMarket;

$title = $veh['model_name'] ? $this->name($veh, 'model_name') : $veh['model'];
// Los anuncios duran poco: no se indexan
$this->meta = ['title' => $title . ' ' . $veh['plate'] . ' · ETS2 Economy', 'robots' => 'noindex,follow'];
$own = $this->player && $l['seller_type'] === 'player' && (int) $l['seller_id'] === (int) $this->player['id'];
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <a href="<?= $this->url('market') ?>"><?= $this->te('nav.market') ?></a> / <span><?= $this->e($title) ?></span></nav>
    <div class="vhead"><div>
    <h1><?= $this->e($title) ?></h1>
    <p class="lead"><?= $this->te('vehicle.' . $veh['kind']) ?> · <?= $this->e($veh['plate']) ?></p>
    </div><?= $this->vehiclePhoto($veh['model_slug'], $title, false) ?></div>
  </header>
  <?php $tow = $this->player ? \Ets2Economy\Domain\Dealerships::towTo($this->player, $l['city_code'], $l) : 0; ?>
  <?= $own ? '' : $this->include('partials/how_to_get', ['city' => $l['city_code'], 'point' => $l, 'tow' => $tow]) ?>
  <div class="grid section">
    <article class="card">
      <dl class="kv">
        <div><dt><?= $this->te('vehicle.odometer') ?></dt><dd><?= $this->num($veh['odometer_km']) ?> km</dd></div>
        <div><dt><?= $this->te('vehicle.wear') ?></dt><dd><?= $this->num(VehicleMarket::wear($veh) * 100) ?> %</dd></div>
        <div><dt><?= $this->te('vehicle.where') ?></dt><dd><a href="<?= $this->url('city', ['slug' => $l['city_slug']]) ?>"><?= $this->e($this->name($l, 'city')) ?></a></dd></div>
        <div><dt><?= $this->te('vehicle.seller') ?></dt><dd><?= $l['seller_type'] === 'system' ? $this->te('vehicle.seller_system') : $this->e($l['seller_name']) ?></dd></div>
        <div><dt><?= $this->te('vehicle.new_value') ?></dt><dd><?= $this->money($veh['new_value_cents']) ?></dd></div>
      </dl>
    </article>
    <article class="card">
      <?php if (!empty($l['description'])): ?><p><?= $this->e($l['description']) ?></p><?php endif ?>
      <?= $this->include('partials/asking', ['sale' => $l['price_cents'], 'rent' => $l['rent_cents'], 'id' => (int) $l['id'], 'to' => '', 'finance' => true, 'system' => $l['seller_type'] === 'system', 'own' => $own, 'tow' => $tow]) ?>
      <?php if ($l['rent_cents'] !== null && $l['seller_type'] !== 'system'): ?><p class="muted small"><?= $this->te('rental.rules') ?></p><?php endif ?>
    </article>
  </div>

  <section class="section">
    <h2 class="section__title"><?= $this->te('listing.log') ?></h2>
    <?= $this->include('partials/vehicle_log', ['log' => $log]) ?>
  </section>
  <section class="section">
    <h2 class="section__title"><?= $this->te('listing.owners') ?></h2>
    <?php if ($history): ?>
    <div class="table-wrap"><table><tbody>
      <?php foreach ($history as $h): ?><tr><td><?= $this->e(substr($h['created_at'], 0, 10)) ?></td><td><?= $this->te('transfer.' . $h['kind']) ?></td><td class="num"><?= $this->num($h['odometer_km']) ?> km</td></tr><?php endforeach ?>
    </tbody></table></div>
    <?php else: ?><p class="muted"><?= $this->te('listing.no_owners') ?></p><?php endif ?>
  </section>
  <section class="section">
    <h2 class="section__title"><?= $this->te('fleet.installed') ?></h2>
    <div class="table-wrap"><table><tbody>
      <?php foreach ($installed as $slot => $p): ?><tr><td class="muted small"><?= $this->e($this->slotName($slot)) ?></td><td><?= $this->e($this->name($p)) ?></td></tr><?php endforeach ?>
    </tbody></table></div>
  </section>
</div>
