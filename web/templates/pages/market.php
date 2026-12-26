<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = [
    'title' => $this->t('market.meta_title'),
    'description' => $this->t('market.meta_description'),
    'jsonld' => [$this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('nav.market'), $this->url('market')]])],
];
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <span><?= $this->te('nav.market') ?></span></nav>
    <h1><?= $this->te('market.h1') ?></h1>
    <p class="lead"><?= $this->te('shop.lead') ?></p>
  </header>
  <?= $this->include('partials/market_tabs') ?>
  <?= $this->include('partials/kind_tabs', ['kind' => $kind, 'url' => $this->url('market')]) ?>
  <p class="muted"><?= $this->te('shop.official_lead') ?> <a href="<?= $this->url('vehicles') ?>"><?= $this->te('shop.see_catalog') ?> →</a></p>
  <div class="grid grid--3 section">
    <?php foreach ($brands as $brand => $models): $d = $dealers[$brand]; $from = min(array_filter(array_column($models, 'from_cents')) ?: [0]); ?>
    <a class="card shop" href="<?= $this->url('market.brand', ['slug' => $d[0]['brand_slug']]) ?>">
      <?= $this->vehiclePhoto(end($models)['slug'], $this->name(end($models))) ?>
      <h2><?= $this->e($this->brand($brand)) ?></h2>
      <p><?= $this->te('shop.brand_n', ['models' => count($models), 'dealers' => count($d)]) ?></p>
      <?php if (isset($d[0]['km'])): ?><p><?= $this->icon('pin') ?> <?= $d[0]['km'] === 0 ? $this->te('shop.here_in', ['city' => $this->name($d[0], 'city')]) : $this->te('shop.nearest', ['city' => $this->name($d[0], 'city'), 'km' => $this->num($d[0]['km'])]) ?></p><?php endif ?>
      <p class="price"><?= $this->te('catalog.from', ['price' => $this->money((int) $from)]) ?></p>
    </a>
    <?php endforeach ?>
  </div>
  <p class="muted small shop-end"><?= $this->te('market.note') ?></p>
</div>
