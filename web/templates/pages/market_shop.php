<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\Dealerships;

$name = $this->shopName($shop);
$city = $this->name($shop, 'city');
$this->meta = ['title' => $this->t('shop.shop_title', ['name' => $name, 'city' => $city]), 'description' => $this->t('shop.shop_description', ['name' => $name, 'city' => $city])];
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <a href="<?= $this->url('market') ?>"><?= $this->te('nav.market') ?></a> / <a href="<?= $this->url('market.used') ?>"><?= $this->te('shop.tab.market.used') ?></a> / <span><?= $this->e($city) ?></span></nav>
    <h1><?= $this->e($name) ?></h1>
    <p class="lead"><?= $this->te('shop.used_one') ?> · <a href="<?= $this->url('city', ['slug' => $shop['city_slug']]) ?>"><?= $this->e($city) ?></a>, <?= $this->e($this->name($shop, 'country')) ?></p>
    <?php if ($cash !== null): ?><p class="muted"><?= $this->te('market.cash', ['cash' => $this->money($cash)]) ?></p><?php endif ?>
  </header>
  <?= $this->include('partials/market_tabs') ?>
  <?= $this->include('partials/how_to_get', ['city' => $shop['city_code'], 'point' => $shop, 'tow' => $this->player ? Dealerships::towTo($this->player, $shop['city_code'], $shop) : 0]) ?>
  <section class="section">
    <?= $this->include('partials/kind_tabs', ['kind' => $kind, 'all' => true, 'count' => $count, 'url' => $this->url('market.shop', ['slug' => $shop['slug']])]) ?>
    <?php if ($listings): ?><?= $this->include('partials/listings', ['listings' => $listings]) ?>
    <?php else: ?><p class="empty"><?= $this->te('market.empty') ?></p><?php endif ?>
  </section>
  <p class="muted small shop-end"><?= $this->te('rental.rules') ?></p>
  <p class="muted small"><?= $this->te('market.note') ?></p>
</div>
