<?php /** @var \Ets2Economy\Web\View $this */ ?>
<nav class="side" aria-label="<?= $this->te('panel.nav') ?>">
  <a href="<?= $this->url('panel') ?>"<?= $this->active('panel') ?>><?= $this->te('panel.home') ?></a>
  <a href="<?= $this->url('panel.jobs') ?>"<?= $this->active('panel.jobs') ?>><?= $this->te('panel.jobs') ?></a>
  <a href="<?= $this->url('panel.travel') ?>"<?= $this->active('panel.travel') ?>><?= $this->te('panel.travel') ?></a>
  <a href="<?= $this->url('panel.fleet') ?>"<?= $this->active('panel.fleet', 'panel.vehicle') ?>><?= $this->te('panel.fleet') ?></a>
  <a href="<?= $this->url('panel.licenses') ?>"<?= $this->active('panel.licenses') ?>><?= $this->te('panel.licenses') ?></a>
  <a href="<?= $this->url('panel.ledger') ?>"<?= $this->active('panel.ledger') ?>><?= $this->te('panel.ledger') ?></a>
  <a href="<?= $this->url('panel.client') ?>"<?= $this->active('panel.client') ?>><?= $this->te('panel.client') ?></a>
  <a href="<?= $this->url('panel.settings') ?>"<?= $this->active('panel.settings') ?>><?= $this->te('panel.settings') ?></a>
  <a href="<?= $this->url('panel.security') ?>"<?= $this->active('panel.security') ?>><?= $this->te('panel.security') ?></a>
  <form method="post" action="<?= $this->url('logout') ?>"><?= $this->csrf() ?><button class="link" type="submit"><?= $this->te('nav.logout') ?></button></form>
</nav>
