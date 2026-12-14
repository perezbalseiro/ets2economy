<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = [
    'title' => $this->t('company.meta_title', ['name' => $company['name']]),
    'description' => $this->t('company.meta_description', ['name' => $company['name'], 'city' => $this->name($company, 'city')]),
    'jsonld' => [
        ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $company['name'],
         'url' => $this->abs($this->url('company', ['slug' => $company['slug']])),
         'address' => ['@type' => 'PostalAddress', 'addressLocality' => $this->name($company, 'city')]],
        $this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('nav.companies'), $this->url('companies')],
            [$company['name'], $this->url('company', ['slug' => $company['slug']])]]),
    ],
];
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <a href="<?= $this->url('companies') ?>"><?= $this->te('nav.companies') ?></a> / <span><?= $this->e($company['name']) ?></span></nav>
    <h1><?= $this->e($company['name']) ?></h1>
    <p class="lead"><?= $this->te('company.hq') ?>: <a href="<?= $this->url('city', ['slug' => $company['city_slug']]) ?>"><?= $this->e($this->name($company, 'city')) ?></a> · <?= $this->te('company.owner') ?>: <?= $this->e($company['owner']) ?></p>
  </header>
  <section class="section">
    <h2 class="section__title"><?= $this->te('companies.garages') ?></h2>
    <?php if ($garages): ?>
      <ul class="near"><?php foreach ($garages as $g): ?><li><a href="<?= $this->url('city', ['slug' => $g['slug']]) ?>"><?= $this->e($this->name($g)) ?></a></li><?php endforeach ?></ul>
    <?php else: ?><p class="muted"><?= $this->te('company.no_garages') ?></p><?php endif ?>
  </section>
</div>
