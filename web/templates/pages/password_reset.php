<?php
/** @var \Ets2Economy\Web\View $this */
/** @var bool $valid */
$this->meta = ['title' => $this->t('reset.title'), 'description' => $this->t('site.description')];
?>
<div class="wrap narrow">
  <header class="page-head"><h1><?= $this->te('reset.title') ?></h1></header>
  <?php if (!$valid): ?>
  <div class="card">
    <p><?= $this->te('err.token') ?></p>
    <p><a class="btn btn--small" href="<?= $this->url('password.forgot') ?>"><?= $this->te('reset.again') ?></a></p>
  </div>
  <?php else: ?>
  <form class="form card" method="post" action="<?= $this->url('password.reset', ['slug' => $this->routeParams['slug']]) ?>">
    <?= $this->csrf() ?>
    <label><?= $this->te('settings.password_new') ?>
      <input type="password" name="new" required minlength="10" maxlength="200" autocomplete="new-password">
      <small><?= $this->te('form.password_help') ?></small>
    </label>
    <label><?= $this->te('settings.password_repeat') ?>
      <input type="password" name="repeat" required minlength="10" maxlength="200" autocomplete="new-password">
    </label>
    <p class="muted small"><?= $this->te('reset.note') ?></p>
    <button class="btn" type="submit"><?= $this->te('reset.submit') ?></button>
  </form>
  <?php endif ?>
</div>
