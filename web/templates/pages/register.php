<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('register.title'), 'description' => $this->t('register.lead')];
$sel = $this->old['residence_city'] ?? ($_GET['city'] ?? '');
?>
<div class="wrap narrow">
  <header class="page-head">
    <h1><?= $this->te('register.title') ?></h1>
    <p class="lead"><?= $this->te('register.lead') ?></p>
  </header>
  <form class="form card" method="post" action="<?= $this->url('register') ?>">
    <?= $this->csrf() ?>
    <label><?= $this->te('form.display_name') ?>
      <input name="display_name" required minlength="3" maxlength="40" value="<?= $this->old('display_name') ?>" autocomplete="nickname">
      <small><?= $this->te('form.display_name_help') ?></small>
    </label>
    <label><?= $this->te('form.email') ?>
      <input type="email" name="email" required value="<?= $this->old('email') ?>" autocomplete="email">
    </label>
    <label><?= $this->te('form.password') ?>
      <input type="password" name="password" required minlength="10" autocomplete="new-password">
      <small><?= $this->te('form.password_help') ?></small>
    </label>
    <label><?= $this->te('form.residence') ?>
      <select name="residence_city" required>
        <option value=""><?= $this->te('form.choose') ?></option>
        <?php foreach ($cities as $country => $list): ?>
        <optgroup label="<?= $this->e($country) ?>">
          <?php foreach ($list as $c): ?><option value="<?= $this->e($c['code']) ?>"<?= $sel === $c['code'] ? ' selected' : '' ?>><?= $this->e($this->name($c)) ?></option><?php endforeach ?>
        </optgroup>
        <?php endforeach ?>
      </select>
      <small><?= $this->te('form.residence_help') ?></small>
    </label>
    <button class="btn" type="submit"><?= $this->te('register.submit') ?></button>
    <p class="muted small"><?= $this->te('register.have_account') ?> <a href="<?= $this->url('login') ?>"><?= $this->te('nav.login') ?></a></p>
  </form>
</div>
