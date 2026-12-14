<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = [
    'title' => $this->t('catalog.meta_title'),
    'description' => $this->t('catalog.meta_description', ['parts' => $this->num($totals['parts'])]),
    'jsonld' => [$this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('nav.vehicles'), $this->url('vehicles')]])],
];
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <span><?= $this->te('nav.vehicles') ?></span></nav>
    <h1><?= $this->te('catalog.h1') ?></h1>
    <p class="lead"><?= $this->te('catalog.lead', ['trucks' => $totals['trucks'], 'trailers' => $totals['trailers'], 'parts' => $this->num($totals['parts'])]) ?></p>
  </header>
  <?php $photoDir = dirname(__DIR__, 2) . '/public/assets/vehicles/';
  $kinds = ['truck', 'trailer', 'bus']; ?>
  <nav class="tabs" aria-label="<?= $this->te('catalog.h1') ?>" data-kind-tabs>
    <?php foreach ($kinds as $kind): ?>
    <a href="#<?= $kind ?>s" data-kind="<?= $kind ?>"><?= $this->te('vehicle.' . $kind . 's') ?> <span class="muted small"><?= array_sum(array_map('count', $byKind[$kind] ?? [])) ?></span></a>
    <?php endforeach ?>
  </nav>
  <?php foreach ($kinds as $kind): $brands = array_keys($byKind[$kind] ?? []); ?>
  <section class="section catalog" id="<?= $kind ?>s" data-catalog data-kind-panel="<?= $kind ?>">
    <?php if (!$brands): ?>
    <h2 class="section__title"><?= $this->te('vehicle.' . $kind . 's') ?></h2>
    <p class="muted"><?= $this->te($kind === 'bus' ? 'catalog.bus_note' : 'catalog.empty') ?></p>
  </section>
    <?php continue; endif ?>
    <div class="catalog__head">
      <h2 class="section__title"><?= $this->te('vehicle.' . $kind . 's') ?></h2>
      <label class="catalog__pick"><?= $this->te('catalog.brand') ?>
        <select data-brand-select>
          <option value="all"><?= $this->te('catalog.all_brands') ?> (<?= array_sum(array_map('count', $byKind[$kind])) ?>)</option>
          <?php foreach ($brands as $i => $brand): ?>
          <option value="<?= $i ?>"><?= $this->e($kind === 'trailer' && $brand === 'Genérico' ? $this->t('catalog.generic') : $brand) ?> (<?= count($byKind[$kind][$brand]) ?>)</option>
          <?php endforeach ?>
        </select>
      </label>
    </div>
    <?php if ($kind === 'bus'): ?><p class="muted"><?= $this->te('catalog.bus_note') ?></p><?php endif ?>
    <?php foreach (array_values($byKind[$kind]) as $i => $models): $brand = $brands[$i]; ?>
    <div class="catalog__brand" data-brand="<?= $i ?>">
      <h3 class="catalog__brand-name"><?= $this->e($kind === 'trailer' && $brand === 'Genérico' ? $this->t('catalog.generic') : $brand) ?></h3>
      <ul class="catalog__list">
        <?php foreach ($models as $m): $photo = is_file($photoDir . $m['slug'] . '.webp') ? '/assets/vehicles/' . $m['slug'] . '.webp' : null; ?>
        <li><a class="card vrow" href="<?= $this->url('vehicle', ['slug' => $m['slug']]) ?>">
          <span class="vrow__photo<?= $photo ? '' : ' vrow__photo--none' ?>">
            <?php if ($photo): ?><img src="<?= $photo ?>" alt="<?= $this->e($this->name($m)) ?>" loading="lazy" width="320" height="180"><?php else: ?><?= $this->icon('panel.fleet') ?><span class="small"><?= $this->te('catalog.photo_soon') ?></span><?php endif ?>
          </span>
          <span class="vrow__body">
            <span class="tag"><?= $m['dlc_name'] ? 'DLC ' . $this->e($m['dlc_name']) : $this->te('catalog.base_game') ?><?= $m['electric'] ? ' · ' . $this->te('catalog.electric') : '' ?></span>
            <strong class="vrow__name"><?= $this->e($this->name($m)) ?></strong>
            <span class="muted small"><?= $this->e($brand) ?> · <?= $kind === 'bus' ? $this->te('catalog.pending') : $this->te('catalog.parts_n', ['n' => $this->num($m['parts'])]) ?></span>
            <?php if (!$m['sold_new'] && $kind !== 'bus'): ?><span class="muted small"><?= $this->te('catalog.used_only') ?></span><?php endif ?>
          </span>
          <span class="vrow__price">
            <?php if ($m['from_cents']): ?><span class="price"><?= $this->te($m['sold_new'] ? 'catalog.from' : 'catalog.new_value_from', ['price' => $this->money((int) $m['from_cents'])]) ?></span><?php endif ?>
            <span class="vrow__more"><?= $this->te('catalog.see') ?> →</span>
          </span>
        </a></li>
        <?php endforeach ?>
      </ul>
    </div>
    <?php endforeach ?>
  </section>
  <?php endforeach ?>
</div>
