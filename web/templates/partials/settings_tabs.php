<?php /** @var \Ets2Economy\Web\View $this */ ?>
<header class="row-head">
  <h1><?= $this->te('panel.settings') ?></h1>
</header>
<nav class="tabs" aria-label="<?= $this->te('panel.settings') ?>">
  <?php foreach (\Ets2Economy\Web\Routes::SETTINGS_TABS as $tab): ?>
  <a href="<?= $this->url($tab) ?>"<?= $this->active($tab) ?>><?= $this->te('settings.tab.' . $tab) ?></a>
  <?php endforeach ?>
</nav>
