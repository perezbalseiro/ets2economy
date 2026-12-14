<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('login.title'), 'description' => $this->t('site.description')];
?>
<div class="wrap narrow">
  <header class="page-head"><h1><?= $this->te('login.title') ?></h1></header>
  <form class="form card" method="post" action="<?= $this->url('login') ?>">
    <?= $this->csrf() ?>
    <label><?= $this->te('form.email') ?><input type="email" name="email" required value="<?= $this->old('email') ?>" autocomplete="email"></label>
    <label><?= $this->te('form.password') ?><input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn" type="submit"><?= $this->te('nav.login') ?></button>
    <p class="muted small"><a href="<?= $this->url('password.forgot') ?>"><?= $this->te('login.forgot') ?></a></p>
    <p class="muted small"><?= $this->te('login.no_account') ?> <a href="<?= $this->url('register') ?>"><?= $this->te('nav.register') ?></a></p>
  </form>
</div>
