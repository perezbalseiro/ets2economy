<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = [
    'title' => $this->t('market.meta_title'),
    'description' => $this->t('market.meta_description'),
    'jsonld' => [$this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('nav.market'), $this->url('market')]])],
];
$q = static fn (?string $k) => $k ? '?kind=' . $k : '';
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <span><?= $this->te('nav.market') ?></span></nav>
    <h1><?= $this->te('market.h1') ?></h1>
    <p class="lead"><?= $this->te('market.lead') ?></p>
    <?php if ($cash !== null): ?><p class="muted"><?= $this->te('market.cash', ['cash' => $this->money($cash)]) ?></p><?php endif ?>
    <ul class="chips">
      <?php foreach ([null => 'market.all', 'truck' => 'vehicle.trucks', 'trailer' => 'vehicle.trailers'] as $k => $label): ?>
      <li><a class="chip<?= ($kind ?? '') === ($k ?: '') ? ' chip--on' : '' ?>" href="<?= $this->url('market') . $q($k ?: null) ?>"><?= $this->te($label) ?></a></li>
      <?php endforeach ?>
    </ul>
    <ul class="chips">
      <li><a class="chip" href="#new"><?= $this->te('market.new_t') ?></a></li>
      <li><a class="chip" href="#dealer"><?= $this->te('market.dealer_t') ?> · <?= count($dealer) ?></a></li>
      <li><a class="chip" href="#players"><?= $this->te('market.private_t') ?> · <?= count($private) ?></a></li>
      <?php if ($garages): ?><li><a class="chip" href="#garages"><?= $this->te('garage.market_t') ?> · <?= count($garages) ?></a></li><?php endif ?>
    </ul>
  </header>

  <section class="section" id="new">
    <h2 class="section__title"><?= $this->te('market.new_t') ?></h2>
    <p class="muted"><?= $this->te('market.new_lead') ?></p>
    <div class="grid grid--3">
      <?php foreach ($models as $m): ?>
      <a class="card tile" href="<?= $this->url('vehicle', ['slug' => $m['slug']]) ?>">
        <?= $this->vehiclePhoto($m['slug'], $this->name($m)) ?>
        <p class="tag"><?= $this->te('vehicle.' . $m['kind']) ?><?= $m['dlc_name'] ? ' · DLC ' . $this->e($m['dlc_name']) : '' ?></p>
        <h3><?= $this->e($this->name($m)) ?></h3>
        <p class="muted small"><?= $this->te('catalog.configs_n', ['n' => (int) $m['configs']]) ?></p>
        <p class="price"><?= $this->te('catalog.from', ['price' => $this->money((int) $m['from_cents'])]) ?></p>
      </a>
      <?php endforeach ?>
    </div>
  </section>

  <section class="section" id="dealer">
    <h2 class="section__title"><?= $this->te('market.dealer_t') ?></h2>
    <p class="muted"><?= $this->te('market.dealer_lead') ?></p>
    <?php if ($dealer): ?><?= $this->include('partials/listings', ['listings' => $dealer]) ?>
    <?php else: ?><p class="empty"><?= $this->te('market.empty') ?></p><?php endif ?>
  </section>

  <section class="section" id="players">
    <h2 class="section__title"><?= $this->te('market.private_t') ?></h2>
    <p class="muted"><?= $this->te('market.private_lead') ?></p>
    <?php if ($private): ?><?= $this->include('partials/listings', ['listings' => $private]) ?>
    <?php else: ?><p class="empty"><?= $this->te('market.private_empty') ?></p><?php endif ?>
  </section>
  <?php if ($garages): ?>
  <section class="section" id="garages">
    <h2 class="section__title"><?= $this->te('garage.market_t') ?></h2>
    <?= $this->include('partials/garage_listings', ['listings' => $garages]) ?>
  </section>
  <?php endif ?>
  <p class="muted small section"><?= $this->te('rental.rules') ?></p>
  <p class="muted small"><?= $this->te('market.note') ?></p>
</div>
