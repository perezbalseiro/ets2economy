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

  <div class="sitemap__grid">
  <?php foreach ($sections as $cat => $items): ?>
    <section class="card sitemap__section">
      <h2><?= $this->te('sitemap.cat.' . $cat) ?></h2>
      <?php if ($cat === 'panel'): ?><p class="muted small"><?= $this->te('sitemap.panel_note') ?></p><?php endif ?>
      <ul class="plain sitemap__list">
        <?php foreach ($items as $it): ?>
          <?php if (!$it['groups']): ?>
          <li><a href="<?= $this->url($it['route']) ?>"><?= $this->te('sitemap.route.' . $it['route']) ?></a></li>
          <?php else: ?>
          <li class="sitemap__dyn">
            <span class="muted small"><?= $this->te('sitemap.route.' . $it['route']) ?></span>
            <?php foreach ($it['groups'] as $group => $rows): ?>
            <details>
              <summary><?= $group !== '' ? $this->e($group) : $this->te('sitemap.route.' . $it['route']) ?> <span class="muted small"><?= count($rows) ?></span></summary>
              <ul class="plain sitemap__sub">
                <?php foreach ($rows as $row): ?>
                <li><a href="<?= $this->url($it['route'], ['slug' => $row['slug']]) ?>"><?= $this->e($this->name($row)) ?></a></li>
                <?php endforeach ?>
              </ul>
            </details>
            <?php endforeach ?>
          </li>
          <?php endif ?>
        <?php endforeach ?>
      </ul>
    </section>
  <?php endforeach ?>
  </div>
</div>
