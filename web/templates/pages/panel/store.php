<?php
/** @var \Ets2Economy\Web\View $this */
/** @var list<array> $fleet */
$this->meta = ['title' => $this->t('panel.store') . ' · ETS2 Economy'];
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main">
    <?= $this->include('partials/player_bar') ?>
    <header class="row-head">
      <h1><?= $this->te('panel.store') ?></h1>
      <p class="muted"><?= $this->te('store.lead') ?></p>
    </header>
    <?php if (!$fleet): ?>
      <p class="empty"><?= $this->te('store.no_vehicles') ?> <a href="<?= $this->url('market') ?>"><?= $this->te('fleet.go_market') ?> →</a></p>
    <?php else: ?>
    <h2 class="section__title"><?= $this->te('store.pick') ?></h2>
    <div class="grid">
      <?php foreach ($fleet as $v): if (!$v['model_code']) continue; ?>
      <a class="tile" href="<?= $this->url('panel.store.vehicle', ['slug' => $v['id']]) ?>">
        <span><?= $this->te('vehicle.' . $v['kind']) ?> · <?= $this->e($v['plate']) ?></span>
        <strong><?= $this->e($v['model_name'] ? $this->name($v, 'model_name') : $v['model']) ?></strong>
        <?php if ($v['listing_id'] || $v['rental_id']): ?><em class="muted small"><?= $v['rental_id'] ? $this->te('rental.to', ['renter' => $v['renter_name']]) : $this->te('rental.listed') ?></em><?php endif ?>
      </a>
      <?php endforeach ?>
    </div>
    <?php endif ?>
  </div>
</div>
