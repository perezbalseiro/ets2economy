<?php
/** @var \Ets2Economy\Web\View $this */
$name = $this->brand($brand);
$this->meta = [
    'title' => $this->t('shop.brand_title', ['brand' => $name]),
    'description' => $this->t('shop.brand_description', ['brand' => $name, 'n' => count($dealers)]),
    'jsonld' => [$this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('nav.market'), $this->url('market')], [$name, $this->url('market.brand', $this->routeParams)]])],
];
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <a href="<?= $this->url('market') ?>"><?= $this->te('nav.market') ?></a> / <span><?= $this->e($name) ?></span></nav>
    <h1><?= $this->e($name) ?></h1>
    <p class="lead"><?= $this->te('shop.brand_lead') ?></p>
  </header>
  <?= $this->include('partials/market_tabs') ?>
  <?= $this->include('partials/shop_cards', ['shops' => $dealers]) ?>
  <section class="section">
    <h2 class="section__title"><?= $this->te('shop.models') ?></h2>
    <div class="grid">
      <?php foreach ($models as $m): ?>
      <a class="card shop" href="<?= $this->url('vehicle', ['slug' => $m['slug']]) ?>">
        <?= $this->vehiclePhoto($m['slug'], $this->name($m)) ?>
        <h3><?= $this->e($this->name($m)) ?></h3>
        <?php if ($m['dlc_name']): ?><p class="tag">DLC <?= $this->e($m['dlc_name']) ?></p><?php endif ?>
        <p class="price"><?= $this->te('catalog.from', ['price' => $this->money((int) $m['from_cents'])]) ?></p>
      </a>
      <?php endforeach ?>
    </div>
  </section>
</div>
