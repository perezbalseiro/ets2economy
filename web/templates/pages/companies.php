<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = [
    'title' => $this->t('companies.meta_title'),
    'description' => $this->t('companies.meta_description'),
    'jsonld' => [$this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('nav.companies'), $this->url('companies')]])],
];
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <span><?= $this->te('nav.companies') ?></span></nav>
    <h1><?= $this->te('companies.h1') ?></h1>
    <p class="lead"><?= $this->te('companies.lead') ?></p>
  </header>
  <?php if ($companies): ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>#</th><th><?= $this->te('companies.name') ?></th><th><?= $this->te('companies.hq') ?></th><th class="num"><?= $this->te('companies.garages') ?></th><th class="num"><?= $this->te('companies.vehicles') ?></th></tr></thead>
      <tbody>
      <?php foreach ($companies as $i => $co): ?>
        <tr>
          <td><?= $i + 1 ?></td>
          <td><a href="<?= $this->url('company', ['slug' => $co['slug']]) ?>"><?= $this->e($co['name']) ?></a></td>
          <td><a href="<?= $this->url('city', ['slug' => $co['city_slug']]) ?>"><?= $this->e($this->name($co, 'city')) ?></a></td>
          <td class="num"><?= (int) $co['garages'] ?></td>
          <td class="num"><?= (int) $co['vehicles'] ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <p class="empty"><?= $this->te('companies.empty') ?></p>
  <?php endif ?>
</div>
