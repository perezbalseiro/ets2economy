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
  <?php foreach (['truck', 'trailer', 'bus'] as $kind): if (empty($byKind[$kind])) continue; ?>
  <section class="section">
    <h2 class="section__title"><?= $this->te('vehicle.' . $kind . 's') ?></h2>
    <?php if ($kind === 'bus'): ?><p class="muted"><?= $this->te('catalog.bus_note') ?></p><?php endif ?>
    <?php foreach ($byKind[$kind] as $brand => $models): ?>
    <h3 class="small muted"><?= $this->e($kind === 'trailer' && $brand === 'Genérico' ? $this->t('catalog.generic') : $brand) ?></h3>
    <div class="grid grid--3">
      <?php foreach ($models as $m): ?>
      <a class="card tile" href="<?= $this->url('vehicle', ['slug' => $m['slug']]) ?>">
        <p class="tag"><?= $m['dlc_name'] ? 'DLC ' . $this->e($m['dlc_name']) : $this->te('catalog.base_game') ?><?= $m['electric'] ? ' · ' . $this->te('catalog.electric') : '' ?></p>
        <h3><?= $this->e($this->name($m)) ?></h3>
        <p class="muted small"><?= $kind === 'bus' ? $this->te('catalog.pending') : $this->te('catalog.parts_n', ['n' => $this->num($m['parts'])]) ?></p>
        <?php if ($m['from_cents']): ?>
        <p class="price"><?= $this->te($m['sold_new'] ? 'catalog.from' : 'catalog.new_value_from', ['price' => $this->money((int) $m['from_cents'])]) ?></p>
        <?php endif ?>
        <?php if (!$m['sold_new'] && $kind !== 'bus'): ?><p class="muted small"><?= $this->te('catalog.used_only') ?></p><?php endif ?>
      </a>
      <?php endforeach ?>
    </div>
    <?php endforeach ?>
  </section>
  <?php endforeach ?>
</div>
