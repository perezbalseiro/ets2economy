<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = [
    'title' => $this->t('cities.meta_title'),
    'description' => $this->t('cities.meta_description', ['n' => $total]),
    'jsonld' => [$this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('nav.cities'), $this->url('cities')]])],
];
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <span><?= $this->te('nav.cities') ?></span></nav>
    <h1><?= $this->te('cities.h1') ?></h1>
    <p class="lead"><?= $this->te('cities.lead', ['n' => $total]) ?></p>
    <label class="filter"><span class="sr"><?= $this->te('cities.search') ?></span>
      <input type="search" placeholder="<?= $this->te('cities.search') ?>" data-filter="#city-list" autocomplete="off">
    </label>
  </header>

  <div id="city-list" class="countries">
  <?php foreach ($byCountry as $country => $cities): ?>
    <section class="country" data-filter-group>
      <h2><?= $this->e($country) ?> <span class="muted small"><?= count($cities) ?></span></h2>
      <ul class="city-grid">
        <?php foreach ($cities as $c): ?>
        <li data-filter-item="<?= $this->e(mb_strtolower($c['name'] . ' ' . $c['name_en'] . ' ' . $country)) ?>">
          <a class="city-card" href="<?= $this->url('city', ['slug' => $c['slug']]) ?>">
            <strong><?= $this->e($this->name($c)) ?></strong>
            <span class="muted small"><?= $c['dlc_name'] ? $this->e($c['dlc_name']) : $this->te('city.base_map') ?></span>
            <span class="muted small"><?= $this->te('city.garages_short', ['n' => $this->num($c['garages']), 'max' => $this->num($c['garage_slots'])]) ?> · <?= $this->te('city.companies_short', ['n' => $this->num($c['companies'])]) ?></span>
            <span class="muted small"><?= $this->te('city.garage_from', ['price' => $this->money($c['garage_price_cents'])]) ?></span>
            <span class="dot dot--<?= $c['garages'] ? 'taken' : 'free' ?>"></span>
          </a>
        </li>
        <?php endforeach ?>
      </ul>
    </section>
  <?php endforeach ?>
  </div>
  <p class="muted small legend"><span class="dot dot--free"></span> <?= $this->te('city.no_garages_yet') ?> &nbsp; <span class="dot dot--taken"></span> <?= $this->te('city.with_garages') ?></p>
</div>
