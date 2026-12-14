<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('login2fa.title'), 'description' => $this->t('site.description')];
?>
<div class="wrap narrow">
  <header class="page-head">
    <h1><?= $this->te('login2fa.title') ?></h1>
    <p class="lead"><?= $this->te('login2fa.lead') ?></p>
  </header>
  <form class="form card" method="post" action="<?= $this->url('login') ?>">
    <?= $this->csrf() ?>
    <input type="hidden" name="action" value="2fa">
    <label><?= $this->te('security.code') ?>
      <input name="code" required autofocus inputmode="numeric" autocomplete="one-time-code" maxlength="20" spellcheck="false">
      <small><?= $this->te('login2fa.help') ?></small>
    </label>
    <button class="btn" type="submit"><?= $this->te('login2fa.submit') ?></button>
  </form>
  <form method="post" action="<?= $this->url('login') ?>"><?= $this->csrf() ?><input type="hidden" name="action" value="cancel">
    <button class="link" type="submit"><?= $this->te('login2fa.cancel') ?></button>
  </form>
</div>
