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
    <p class="lead"><?= $this->te('market.lead') ?></p>
  </header>
  <?php if ($listings): ?>
    <?= $this->include('partials/listings', ['listings' => $listings]) ?>
  <?php else: ?>
    <p class="empty"><?= $this->te('market.empty') ?></p>
  <?php endif ?>
  <p class="muted small section"><?= $this->te('market.note') ?></p>
</div>
