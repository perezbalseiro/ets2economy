<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('forgot.title'), 'description' => $this->t('site.description')];
?>
<div class="wrap narrow">
  <header class="page-head">
    <h1><?= $this->te('forgot.title') ?></h1>
    <p class="lead"><?= $this->te('forgot.lead') ?></p>
  </header>
  <form class="form card" method="post" action="<?= $this->url('password.forgot') ?>">
    <?= $this->csrf() ?>
    <label><?= $this->te('form.email') ?><input type="email" name="email" required value="<?= $this->old('email') ?>" autocomplete="email"></label>
    <button class="btn" type="submit"><?= $this->te('forgot.submit') ?></button>
    <p class="muted small"><a href="<?= $this->url('login') ?>"><?= $this->te('forgot.back') ?></a></p>
  </form>
</div>
