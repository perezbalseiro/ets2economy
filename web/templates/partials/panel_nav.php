<?php /** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Web\Routes;
$items = [
    'panel' => ['panel'], 'panel.jobs' => ['panel.jobs'], 'panel.trips' => ['panel.trips', 'panel.trip'], 'panel.travel' => ['panel.travel'],
    'panel.fleet' => ['panel.fleet', 'panel.vehicle'], 'panel.licenses' => ['panel.licenses'], 'panel.ledger' => ['panel.ledger'],
    'panel.dlc' => ['panel.dlc'], 'panel.settings' => Routes::SETTINGS_TABS,
];
?>
<nav class="side" aria-label="<?= $this->te('panel.nav') ?>">
  <?php foreach ($items as $route => $active): ?>
  <a href="<?= $this->url($route) ?>"<?= $this->active(...$active) ?>><?= $this->icon($route) ?><span><?= $this->te($route === 'panel' ? 'panel.home' : $route) ?></span></a>
  <?php endforeach ?>
  <form method="post" action="<?= $this->url('logout') ?>"><?= $this->csrf() ?><button class="link" type="submit"><?= $this->icon('logout') ?><span><?= $this->te('nav.logout') ?></span></button></form>
</nav>
