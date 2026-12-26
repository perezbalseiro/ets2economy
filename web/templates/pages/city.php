<?php
/** @var \Ets2Economy\Web\View $this */
$name = $this->name($city);
$country = $this->name($city, 'country');
$this->meta = [
    'title' => $this->t('city.meta_title', ['city' => $name, 'country' => $country]),
    'description' => $this->t('city.meta_description', ['city' => $name, 'country' => $country]),
    'jsonld' => [
        ['@context' => 'https://schema.org', '@type' => 'City', 'name' => $name,
         'containedInPlace' => ['@type' => 'Country', 'name' => $country],
         'geo' => ['@type' => 'GeoCoordinates', 'latitude' => (float) $city['lat'], 'longitude' => (float) $city['lon']]],
        $this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('nav.cities'), $this->url('cities')],
            [$name, $this->url('city', ['slug' => $city['slug']])]]),
    ],
];
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <a href="<?= $this->url('cities') ?>"><?= $this->te('nav.cities') ?></a> / <span><?= $this->e($name) ?></span></nav>
    <h1><?= $this->e($name) ?></h1>
    <p class="lead"><?= $this->e($country) ?> · <?= $city['dlc_name'] ? $this->te('city.in_dlc', ['dlc' => $city['dlc_name']]) : $this->te('city.base_map') ?></p>
  </header>

  <div class="grid grid--3">
    <article class="card">
      <h2><?= $this->te('city.garages') ?></h2>
      <p class="big"><?= $this->num($city['garages']) ?> <span class="muted">/ <?= $this->num($city['garage_slots']) ?></span></p>
      <?php if (!$city['has_garage']): ?><p class="muted"><?= $this->te('garage.none_in_game') ?></p>
      <?php else: ?>
      <p class="muted"><?= $city['garages'] < $city['garage_slots']
          ? $this->te('city.garages_free', ['n' => $this->num($city['garage_slots'] - $city['garages']), 'price' => $this->money($city['garage_price_cents'])])
          : $this->te('city.garages_full') ?></p>
      <?php if ($city['garages'] < $city['garage_slots']): ?>
      <p class="muted"><?= $this->te('garage.rent_from', ['rent' => $this->money(\Ets2Economy\Domain\Rentals::garageRent((int) $city['garage_price_cents']))]) ?></p>
      <?php if ($this->player): ?>
      <form class="actions" method="post" action="<?= $this->url('panel.garages') ?>"><?= $this->csrf() ?><input type="hidden" name="city" value="<?= $this->e($city['code']) ?>">
        <button class="btn btn--small" type="submit" name="action" value="buy"><?= $this->te('market.buy') ?></button>
        <button class="btn btn--small btn--ghost" type="submit" name="action" value="rent"><?= $this->te('rental.rent') ?></button></form>
      <?php endif ?>
      <?php endif ?>
      <?php endif ?>
    </article>
    <article class="card">
      <h2><?= $this->te('city.residents') ?></h2>
      <p class="big"><?= $this->num($residents) ?></p>
      <p class="muted"><?= $this->te('city.residents_help') ?></p>
    </article>
    <article class="card">
      <h2><?= $this->te('city.companies') ?></h2>
      <?php if ($companies): ?>
        <ul class="plain"><?php foreach ($companies as $co): ?><li><a href="<?= $this->url('company', ['slug' => $co['slug']]) ?>"><?= $this->e($co['name']) ?></a><?= $co['hq'] ? ' <span class="muted small">· ' . $this->te('city.hq') . '</span>' : '' ?></li><?php endforeach ?></ul>
      <?php else: ?>
        <p class="muted"><?= $this->te('city.no_companies') ?></p>
      <?php endif ?>
    </article>
  </div>

  <section class="section">
    <h2 class="section__title"><?= $this->te('city.near') ?></h2>
    <ul class="near">
      <?php foreach ($near as $n): ?>
      <li><a href="<?= $this->url('city', ['slug' => $n['slug']]) ?>"><?= $this->e($this->name($n)) ?></a> <span class="muted"><?= $this->num($n['km']) ?> km</span></li>
      <?php endforeach ?>
    </ul>
    <p class="muted small"><?= $this->te('city.distance_note') ?></p>
  </section>

  <?php if ($shops): ?>
  <section class="section">
    <h2 class="section__title"><?= $this->te('shop.in_city', ['city' => $name]) ?></h2>
    <ul class="chips">
      <?php foreach ($shops as $s): ?><li><a class="btn btn--small btn--ghost" href="<?= $this->url($s['kind'] === 'used' ? 'market.shop' : 'market.dealer', ['slug' => $s['slug']]) ?>"><?= $this->icon($s['kind'] === 'used' ? 'used' : 'new') ?><?= $this->e($this->shopName($s)) ?></a></li><?php endforeach ?>
    </ul>
  </section>
  <?php endif ?>

  <?php if ($garageListings): ?>
  <section class="section">
    <h2 class="section__title"><?= $this->te('garage.market_t') ?></h2>
    <?= $this->include('partials/garage_listings', ['listings' => $garageListings]) ?>
  </section>
  <?php endif ?>

  <?php if ($listings): ?>
  <section class="section">
    <h2 class="section__title"><?= $this->te('city.market') ?></h2>
    <?= $this->include('partials/listings', ['listings' => $listings]) ?>
  </section>
  <?php endif ?>

  <?php if (!$this->player): ?>
  <section class="section cta-band">
    <div><h2><?= $this->te('city.cta_t', ['city' => $name]) ?></h2><p class="muted"><?= $this->te('city.cta') ?></p></div>
    <a class="btn" href="<?= $this->url('register') ?>?city=<?= $this->e($city['code']) ?>"><?= $this->te('home.cta') ?></a>
  </section>
  <?php endif ?>
</div>
