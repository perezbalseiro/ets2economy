<?php /** @var \Ets2Economy\Web\View $this */ $this->meta = ['title' => $this->t('nav.logout')]; ?>
<div class="wrap narrow">
  <form class="form card" method="post" action="<?= $this->url('logout') ?>"><?= $this->csrf() ?>
    <p><?= $this->te('logout.confirm') ?></p>
    <button class="btn" type="submit"><?= $this->te('nav.logout') ?></button>
  </form>
</div>
