<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('shop.players_title'), 'description' => $this->t('shop.players_description')];
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <a href="<?= $this->url('market') ?>"><?= $this->te('nav.market') ?></a> / <span><?= $this->te('market.private_t') ?></span></nav>
    <h1><?= $this->te('shop.players_h1') ?></h1>
    <p class="lead"><?= $this->te('market.private_lead') ?></p>
    <?php if ($cash !== null): ?><p class="muted"><?= $this->te('market.cash', ['cash' => $this->money($cash)]) ?></p><?php endif ?>
  </header>
  <?= $this->include('partials/market_tabs') ?>
  <?= $this->include('partials/kind_tabs', ['kind' => $kind, 'all' => true, 'url' => $this->url('market.players')]) ?>
  <?php if ($listings): ?><?= $this->include('partials/listings', ['listings' => $listings]) ?>
  <?php else: ?><p class="empty"><?= $this->te('market.private_empty') ?></p><?php endif ?>
  <p class="muted small section"><?= $this->te('shop.pickup_rule') ?></p>
</div>
