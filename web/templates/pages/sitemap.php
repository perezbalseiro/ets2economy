<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = [
    'title' => $this->t('sitemap.title') . ' · ETS2 Economy',
    'description' => $this->t('sitemap.meta_description'),
    'jsonld' => [$this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('sitemap.title'), $this->url('sitemap')]])],
];
?>
<div class="wrap sitemap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <span><?= $this->te('sitemap.title') ?></span></nav>
    <h1><?= $this->te('sitemap.title') ?></h1>
    <p class="lead"><?= $this->te('sitemap.lead') ?></p>
  </header>

  <?php // Cada sección es una pestaña; dentro, cada grupo de fichas (las ciudades de un país, los camiones...) es otra
  $icons = ['explore' => 'compass', 'world' => 'world', 'economy' => 'coins', 'vehicles' => 'truck', 'account' => 'user', 'panel' => 'panel'];
  $first = array_key_first($sections);
  echo $this->include('partials/tabs', ['label' => $this->t('sitemap.title'), 'tabs' => array_map(fn (string $cat): array => [
      'url' => '#' . $cat, 'icon' => $icons[$cat], 'label' => $this->t('sitemap.cat.' . $cat), 'on' => $cat === $first,
  ], array_keys($sections))]) ?>

  <?php foreach ($sections as $cat => $items): ?>
  <section class="tabpanel" id="<?= $cat ?>"<?= $cat === $first ? ' data-on' : '' ?>>
    <h2 class="sr"><?= $this->te('sitemap.cat.' . $cat) ?></h2>
    <?php if ($cat === 'panel'): ?><p class="muted small"><?= $this->te('sitemap.panel_note') ?></p><?php endif ?>
    <?php if ($pages = array_filter($items, static fn (array $it): bool => !$it['groups'])): ?>
    <ul class="link-cols section__title">
      <?php foreach ($pages as $it): ?><li><a href="<?= $this->url($it['route']) ?>"><?= $this->te('sitemap.route.' . $it['route']) ?></a></li><?php endforeach ?>
    </ul>
    <?php endif ?>
    <?php foreach ($items as $it): if (!$it['groups']) { continue; }
      $ids = [];
      foreach (array_keys($it['groups']) as $i => $group) { $ids[$group] = $it['route'] . '-' . ($i + 1); } ?>
    <h3 class="section__title"><?= $this->te('sitemap.route.' . $it['route']) ?></h3>
    <?php if (count($ids) > 1): ?>
    <?= $this->include('partials/tabs', ['sub' => true, 'label' => $this->t('sitemap.route.' . $it['route']), 'tabs' => array_map(fn (string $group): array => [
        'url' => '#' . $ids[$group], 'label' => $group, 'n' => count($it['groups'][$group]), 'on' => $group === array_key_first($ids),
    ], array_keys($ids))]) ?>
    <?php endif ?>
    <?php foreach ($it['groups'] as $group => $rows): ?>
    <div class="tabpanel" id="<?= $ids[$group] ?>"<?= $group === array_key_first($ids) ? ' data-on' : '' ?>>
      <?php if ($group !== ''): ?><h4 class="muted"><?= $this->e($group) ?></h4><?php endif ?>
      <ul class="link-cols">
        <?php foreach ($rows as $row): ?><li><a href="<?= $this->url($it['route'], ['slug' => $row['slug']]) ?>"><?= $this->e($this->name($row)) ?></a></li><?php endforeach ?>
      </ul>
    </div>
    <?php endforeach ?>
    <?php endforeach ?>
  </section>
  <?php endforeach ?>
</div>
