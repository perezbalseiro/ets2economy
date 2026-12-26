<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('shop.garages_title'), 'description' => $this->t('shop.garages_description')];
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <a href="<?= $this->url('market') ?>"><?= $this->te('nav.market') ?></a> / <span><?= $this->te('shop.tab.market.garages') ?></span></nav>
    <h1><?= $this->te('garage.market_t') ?></h1>
    <?php if ($cash !== null): ?><p class="muted"><?= $this->te('market.cash', ['cash' => $this->money($cash)]) ?></p><?php endif ?>
  </header>
  <?= $this->include('partials/market_tabs') ?>
  <?php if ($listings): ?><?= $this->include('partials/garage_listings', ['listings' => $listings]) ?>
  <?php else: ?><p class="empty"><?= $this->te('shop.garages_empty') ?></p><?php endif ?>
  <p class="muted section"><?= $this->te('shop.garages_system') ?> <a href="<?= $this->url('panel.garages') ?>"><?= $this->te('panel.garages') ?> →</a></p>
</div>
