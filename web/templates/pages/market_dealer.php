<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\Dealerships;

$name = $this->shopName($shop);
// Son casi mil y se parecen mucho entre sí: a los buscadores se les enseñan las marcas
$this->meta = ['title' => $name . ' · ' . $this->t('shop.official') . ' · ETS2 Economy', 'robots' => 'noindex,follow'];
$url = $this->url('market.dealer', ['slug' => $shop['slug']]);
$here = $this->player && $shop['city_code'] === $this->player['current_city'];
$tow = !$this->player || $here ? 0 : Dealerships::towCents((int) $nearest['km']);
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <a href="<?= $this->url('market') ?>"><?= $this->te('nav.market') ?></a> / <a href="<?= $this->url('market.brand', ['slug' => $shop['brand_slug']]) ?>"><?= $this->e($this->brand($shop['brand'])) ?></a> / <span><?= $this->e($this->name($shop, 'city')) ?></span></nav>
    <h1><?= $this->e($name) ?></h1>
    <p class="lead"><?= $this->te('shop.official') ?> · <a href="<?= $this->url('city', ['slug' => $shop['city_slug']]) ?>"><?= $this->e($this->name($shop, 'city')) ?></a>, <?= $this->e($this->name($shop, 'country')) ?></p>
    <?php if ($cash !== null): ?><p class="muted"><?= $this->te('market.cash', ['cash' => $this->money($cash)]) ?></p><?php endif ?>
  </header>
  <?= $this->include('partials/market_tabs') ?>
  <?= $this->include('partials/how_to_get', ['city' => $shop['city_code'], 'point' => $shop, 'tow' => $tow]) ?>
  <?php if ($tow && $nearest['km'] === 0): ?><p class="muted"><a href="<?= $this->url('market.dealer', ['slug' => $nearest['slug']]) ?>"><?= $this->te('shop.closer', ['name' => $this->shopName($nearest)]) ?> →</a></p>
  <?php elseif ($tow && $nearest['slug'] !== $shop['slug']): ?><p class="muted"><a href="<?= $this->url('market.dealer', ['slug' => $nearest['slug']]) ?>"><?= $this->te('shop.closer_km', ['name' => $this->shopName($nearest), 'km' => $this->num($nearest['km'])]) ?> →</a></p><?php endif ?>
  <section class="section" id="models">
    <h2 class="section__title"><?= $this->te('shop.models') ?></h2>
    <?= $this->include('partials/tabs', ['sub' => true, 'label' => $this->t('shop.models'), 'tabs' => array_map(fn (array $m): array => [
        'url' => $url . '?model=' . $m['slug'] . '#models', 'icon' => $m['kind'], 'label' => $this->name($m), 'on' => $m['slug'] === $model['slug']], array_values($models))]) ?>
    <div class="vhead"><div>
      <h3><?= $this->e($this->name($model)) ?></h3>
      <p class="muted"><?= $model['dlc_name'] ? 'DLC ' . $this->e($model['dlc_name']) : $this->te('catalog.base_game') ?> · <?= $this->te('catalog.configs_n', ['n' => count($configs)]) ?></p>
      <p><a href="<?= $this->url('vehicle', ['slug' => $model['slug']]) ?>"><?= $this->te('shop.sheet') ?> →</a></p>
    </div><?= $this->vehiclePhoto($model['slug'], $this->name($model), false) ?></div>
    <div class="grid section">
      <?php foreach ($configs as $c): ?><?= $this->include('partials/config_card', ['c' => $c, 'model' => $model, 'buy' => ['tow' => $tow]]) ?><?php endforeach ?>
    </div>
  </section>
  <p class="muted small shop-end"><?= $this->te('rental.rules') ?></p>
</div>
