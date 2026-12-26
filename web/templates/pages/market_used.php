<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('shop.used_title'), 'description' => $this->t('shop.used_description', ['n' => count($shops)])];
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <a href="<?= $this->url('market') ?>"><?= $this->te('nav.market') ?></a> / <span><?= $this->te('shop.tab.market.used') ?></span></nav>
    <h1><?= $this->te('shop.used_h1') ?></h1>
    <p class="lead"><?= $this->te('shop.used_lead') ?></p>
  </header>
  <?= $this->include('partials/market_tabs') ?>
  <?= $this->include('partials/shop_cards', ['shops' => $shops]) ?>
</div>
