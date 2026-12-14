<?php /** @var \Ets2Economy\Web\View $this */ $this->meta = ['title' => $this->t('notfound.title')]; ?>
<div class="wrap narrow hero">
  <p class="eyebrow">404</p>
  <h1><?= $this->te('notfound.title') ?></h1>
  <p class="lead"><?= $this->te('notfound.text') ?></p>
  <div class="actions"><a class="btn" href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> <a class="btn btn--ghost" href="<?= $this->url('cities') ?>"><?= $this->te('nav.cities') ?></a></div>
</div>
