<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('panel.settings') . ' · ETS2 Economy'];
$p = $this->player;
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main">
    <header class="row-head"><h1><?= $this->te('panel.settings') ?></h1></header>
    <form class="card form" method="post"><?= $this->csrf() ?>
      <p><span class="muted"><?= $this->te('form.display_name') ?>:</span> <strong><?= $this->e($p['display_name']) ?></strong></p>
      <p><span class="muted"><?= $this->te('form.email') ?>:</span> <?= $this->e($p['email']) ?></p>
      <label><?= $this->te('settings.language') ?>
        <select name="locale"><option value="es"<?= $p['locale'] === 'es' ? ' selected' : '' ?>>Español</option><option value="en"<?= $p['locale'] === 'en' ? ' selected' : '' ?>>English</option></select>
      </label>
      <button class="btn btn--small" type="submit"><?= $this->te('settings.save') ?></button>
    </form>
  </div>
</div>
