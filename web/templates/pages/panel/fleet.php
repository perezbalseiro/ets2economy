<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('panel.fleet') . ' · ETS2 Economy'];
?>
<div class="wrap panel">
  <div class="panel__main">
    <header class="row-head">
      <h1><?= $this->te('panel.fleet') ?></h1>
      <p class="muted"><?= $this->te('fleet.lead') ?></p>
      <p class="muted"><?= $this->te('market.cash', ['cash' => $this->money($cash)]) ?></p>
      <p><a href="<?= $this->url('panel.leasing') ?>"><?= $this->te('fleet.leases') ?> →</a></p>
    </header>
    <?php if (!$fleet): ?>
      <p class="empty"><?= $this->te('fleet.empty') ?> <a href="<?= $this->url('market') ?>"><?= $this->te('fleet.go_market') ?> →</a></p>
    <?php endif ?>
    <?php $away = fn (array $v, int $tow): string => '<p class="small">' . $this->te('fleet.away', ['city' => $this->name($v, 'city')]) . '</p><form class="actions" method="post">' . $this->csrf()
        . '<input type="hidden" name="vehicle" value="' . (int) $v['id'] . '"><button class="btn btn--small" type="submit" name="action" value="tow">' . $this->icon('crane') . $this->te('fleet.tow', ['price' => $this->money($tow)])
        . '</button><a class="btn btn--small btn--ghost" href="' . $this->url('panel.travel') . '?to=' . rawurlencode($v['garage_city']) . '">' . $this->te('fleet.go') . '</a></form>'; ?>
    <div class="grid">
      <?php foreach ($fleet as $v): $wear = \Ets2Economy\Domain\VehicleMarket::wear($v); ?>
      <article class="card">
        <a href="<?= $this->url('panel.vehicle', ['slug' => $v['id']]) ?>" tabindex="-1" aria-hidden="true"><?= $this->vehiclePhoto($v['model_slug'], $v['model']) ?></a>
        <p class="tag"><?= $this->te('vehicle.' . $v['kind']) ?> · <?= $this->e($v['plate']) ?></p>
        <h3><a href="<?= $this->url('panel.vehicle', ['slug' => $v['id']]) ?>"><?= $this->e($v['model_name'] ? $this->name($v, 'model_name') : $v['model']) ?></a></h3>
        <?php $drives = in_array($v['id'], $driving, true); $overdue = \Ets2Economy\Domain\VehicleState::serviceIn($v) < 0;
        if ($drives || $overdue): ?><p><?php if ($drives): ?><span class="tag tag--done"><?= $this->te('fleet.driving') ?></span> <?php endif ?><?php if ($overdue): ?><span class="tag tag--bad"><?= $this->te('fleet.service_due') ?></span><?php endif ?></p><?php endif ?>
        <dl class="kv">
          <div><dt><?= $this->te('vehicle.odometer') ?></dt><dd><?= $this->num($v['odometer_km']) ?> km</dd></div>
          <div><dt><?= $this->te('vehicle.wear') ?></dt><dd><?= $this->num($wear * 100) ?> %</dd></div>
          <div><dt><?= $this->te('vehicle.where') ?></dt><dd><?= $this->e($v['city'] ? $this->name($v, 'city') : '—') ?></dd></div>
          <div><dt><?= $this->te('vehicle.new_value') ?></dt><dd><?= $this->money($v['new_value_cents']) ?></dd></div>
          <?php if (!$v['rental_id']): ?><div><dt><?= $this->te('fleet.dealer_offer') ?></dt><dd><?= $this->money($v['dealer_offer']) ?></dd></div><?php endif ?>
          <?php if ($loan = $loans[$v['id']] ?? null): ?><div><dt><?= $this->te('bank.on_vehicle') ?></dt><dd><a href="<?= $this->url('panel.loan', ['slug' => $loan['id']]) ?>"><?= $this->money($loan['left_cents']) ?></a></dd></div><?php endif ?>
        </dl>
        <?php if ($v['lender']): ?>
          <?= $this->include('partials/lease_box', ['lease' => $v, 'odometer' => (int) $v['odometer_km']]) ?>
        <?php elseif ($v['rental_id']): ?>
          <?= $this->include('partials/rental_box', ['asset' => 'vehicle', 'rental' => ['id' => $v['rental_id']] + $v, 'mine' => (int) $v['renter_player_id'] === (int) $this->player['id'], 'owner' => $v['owner_name']]) ?>
          <?php if ((int) $v['renter_player_id'] === (int) $this->player['id'] && ($tow = \Ets2Economy\Domain\Dealerships::towTo($this->player, $v['garage_city'] ?? $this->player['current_city'], $v))): ?><?= $away($v, $tow) ?><?php endif ?>
        <?php elseif ($v['listing_id']): ?>
          <p class="ok"><?= $this->te('rental.listed') ?></p>
          <?= $this->include('partials/asking', ['sale' => $v['listing_price'], 'rent' => $v['listing_rent'], 'id' => (int) $v['listing_id'], 'to' => '', 'own' => true]) ?>
          <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="withdraw"><input type="hidden" name="listing" value="<?= (int) $v['listing_id'] ?>">
            <button class="btn btn--small btn--ghost" type="submit"><?= $this->te('fleet.withdraw') ?></button></form>
        <?php elseif ($tow = \Ets2Economy\Domain\Dealerships::towTo($this->player, $v['garage_city'] ?? $this->player['current_city'], $v)): ?>
          <?= $away($v, $tow) ?>
          <?= $this->include('partials/vehicle_sell', ['v' => $v, 'offer' => (int) $v['dealer_offer'], 'loan' => $loan]) ?>
        <?php else: ?>
          <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="<?= $drives ? 'park' : 'drive' ?>"><input type="hidden" name="vehicle" value="<?= (int) $v['id'] ?>"><input type="hidden" name="kind" value="<?= $this->e($v['kind']) ?>">
            <button class="btn btn--small<?= $drives ? ' btn--ghost' : '' ?>" type="submit"><?= $this->te($drives ? 'fleet.park' : 'fleet.drive') ?></button></form>
          <?= $this->include('partials/vehicle_sell', ['v' => $v, 'offer' => (int) $v['dealer_offer'], 'loan' => $loan]) ?>
        <?php endif ?>
        <p class="small"><a href="<?= $this->url('panel.vehicle', ['slug' => $v['id']]) ?>"><?= $this->te('fleet.details') ?> →</a> · <a href="<?= $this->url('panel.workshop') ?>#v<?= (int) $v['id'] ?>"><?= $this->te('fleet.go_workshop') ?> →</a></p>
      </article>
      <?php endforeach ?>
    </div>
  </div>
</div>
