<?php
/** Menú lateral del jugador. Lo pone layout.php en las páginas de Routes::WITH_SIDE_MENU: las páginas no lo incluyen. */
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Web\Routes;

$p = $this->player;
?>
<aside class="side">
  <nav class="side__nav" aria-label="<?= $this->te('panel.nav') ?>">
    <?php foreach (Routes::PANEL_MENU as $route => $active): ?>
    <a href="<?= $this->url($route) ?>"<?= $this->active(...$active) ?>><?= $this->icon($route) ?><span><?= $this->menuLabel($route) ?></span></a>
    <?php endforeach ?>
  </nav>
  <div class="side__me">
    <p class="side__who"><?= $this->avatar($p) ?><span><strong><?= $this->e($p['display_name']) ?></strong><span class="muted small"><?= $this->te('stage.' . $p['stage']) ?></span></span></p>
    <?= $this->include('partials/player_facts') ?>
  </div>
</aside>
