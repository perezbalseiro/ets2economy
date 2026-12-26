<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\VehicleMarket;

$title = $veh['model_name'] ? $this->name($veh, 'model_name') : $veh['model'];
$this->meta = ['title' => $title . ' · ' . $this->t('panel.fleet') . ' · ETS2 Economy'];
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main">
    <?= $this->include('partials/player_bar') ?>
    <header class="row-head">
      <p class="muted small"><a href="<?= $this->url('panel.fleet') ?>">← <?= $this->te('panel.fleet') ?></a></p>
      <div class="vhead"><div>
      <h1><?= $this->e($title) ?> <span class="muted small"><?= $this->e($veh['plate']) ?></span></h1>
      <p class="muted"><?= $this->te('market.cash', ['cash' => $this->money($cash)]) ?></p>
      </div><?= $this->vehiclePhoto($veh['model_slug'], $title, false) ?></div>
    </header>

    <div class="grid grid--3">
      <article class="card">
        <dl class="kv">
          <div><dt><?= $this->te('vehicle.odometer') ?></dt><dd><?= $this->num($veh['odometer_km']) ?> km</dd></div>
          <div><dt><?= $this->te('vehicle.wear') ?></dt><dd><?= $this->num(VehicleMarket::wear($veh) * 100) ?> %</dd></div>
          <div><dt><?= $this->te('vehicle.where') ?></dt><dd><?= $this->e($veh['city'] ? $this->name($veh, 'city') : '—') ?></dd></div>
        </dl>
        <p class="small"><a href="<?= $this->url('panel.workshop') ?>#v<?= (int) $veh['id'] ?>"><?= $this->te('fleet.go_workshop') ?> →</a></p>
      </article>
      <article class="card">
        <dl class="kv">
          <div><dt><?= $this->te('vehicle.new_value') ?></dt><dd><?= $this->money($veh['new_value_cents']) ?></dd></div>
          <?php if ($own): ?>
          <div><dt><?= $this->te('fleet.paid') ?></dt><dd><?= $veh['purchase_price_cents'] !== null ? $this->money($veh['purchase_price_cents']) : '—' ?></dd></div>
          <div><dt><?= $this->te('fleet.dealer_offer') ?></dt><dd><?= $this->money($offer) ?></dd></div>
          <?php if ($loan): ?><div><dt><?= $this->te('bank.on_vehicle') ?></dt><dd><a href="<?= $this->url('panel.loan', ['slug' => $loan['id']]) ?>"><?= $this->money($loan['left_cents']) ?></a></dd></div><?php endif ?>
          <?php endif ?>
        </dl>
      </article>
      <article class="card">
        <?php if ($rental): ?><p><?= $this->te($own ? 'rental.to' : 'rental.terms', ['renter' => $rental['renter_name'], 'rent' => $this->money($rental['rent_cents'])]) ?></p>
          <p><a href="<?= $this->url('panel.fleet') ?>"><?= $this->te('panel.fleet') ?> →</a></p>
        <?php elseif ($listed): ?><p class="muted small"><?= $this->te('fleet.listed_lock') ?></p>
          <p><a href="<?= $this->url('panel.fleet') ?>"><?= $this->te('panel.fleet') ?> →</a></p>
        <?php else: ?><?= $this->include('partials/vehicle_sell', ['v' => $veh, 'offer' => $offer, 'loan' => $loan]) ?><?php endif ?>
      </article>
    </div>

    <section class="card">
      <h2><?= $this->te('fleet.installed') ?></h2>
      <?php if ($own && !$rental && $veh['model_code']): ?><p><a href="<?= $this->url('panel.store.vehicle', ['slug' => $veh['id']]) ?>"><?= $this->te('fleet.upgrades') ?> →</a></p><?php endif ?>
      <div class="table-wrap"><table>
        <tbody><?php foreach ($installed as $slot => $p): ?>
          <tr><td class="muted small"><?= $this->e($this->slotName($slot)) ?></td><td><?= $this->e($this->name($p)) ?></td><td class="num"><?= $this->money($p['price_cents']) ?></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
    </section>

    <section class="card">
      <h2><?= $this->te('workshop.log') ?></h2>
      <?= $this->include('partials/vehicle_log', ['log' => $log]) ?>
    </section>

    <?php if ($history): ?>
    <section class="card">
      <h2><?= $this->te('fleet.history') ?></h2>
      <div class="table-wrap"><table><tbody>
        <?php foreach ($history as $h): ?>
        <tr><td><?= $this->e(substr($h['created_at'], 0, 10)) ?></td><td><?= $this->te('transfer.' . $h['kind']) ?></td><td class="num"><?= $this->num($h['odometer_km']) ?> km</td><td class="num"><?= $this->money($h['price_cents']) ?></td></tr>
        <?php endforeach ?>
      </tbody></table></div>
    </section>
    <?php endif ?>
  </div>
</div>
