<?php
use Ets2Economy\Domain\Companies;

/** @var \Ets2Economy\Web\View $this */ /** @var array $cities */ /** @var int $cash */
$this->meta = ['title' => $this->t('panel.company') . ' · ETS2 Economy'];
$need = Companies::MIN_CAPITAL_CENTS + Companies::FEE_CENTS;
$home = $this->old('city', $this->player['residence_city']);
?>
<div class="wrap panel">
  <div class="panel__main">
    <header class="row-head">
      <h1><?= $this->te('co.new_h1') ?></h1>
      <p class="muted"><?= $this->te('co.new_lead') ?> <a href="<?= $this->url('companies') ?>"><?= $this->te('co.ranking') ?></a></p>
    </header>
    <section class="card">
      <h2><?= $this->icon('coins') ?><?= $this->te('co.how_t') ?></h2>
      <ul>
        <?php foreach ([1, 2, 3, 4] as $i): ?><li><?= $this->te('co.how_' . $i) ?></li><?php endforeach ?>
      </ul>
    </section>
    <form class="card form" method="post"><?= $this->csrf() ?>
      <input type="hidden" name="action" value="create">
      <label><?= $this->te('co.name') ?>
        <input name="name" value="<?= $this->old('name') ?>" required minlength="3" maxlength="60" autocomplete="organization">
        <small><?= $this->te('co.name_help') ?></small>
      </label>
      <label><?= $this->te('co.city') ?>
        <select name="city" required>
          <?php foreach ($cities as $country => $list): ?>
          <optgroup label="<?= $this->e($country) ?>">
            <?php foreach ($list as $c): ?><option value="<?= $this->e($c['code']) ?>"<?= $home === $c['code'] ? ' selected' : '' ?>><?= $this->e($this->name($c)) ?></option><?php endforeach ?>
          </optgroup>
          <?php endforeach ?>
        </select>
      </label>
      <label><?= $this->te('co.capital') ?>
        <input name="capital" value="<?= $this->old('capital', (string) intdiv(Companies::MIN_CAPITAL_CENTS, 100)) ?>" required inputmode="decimal" maxlength="15">
        <small><?= $this->te('co.capital_help', ['min' => $this->money(Companies::MIN_CAPITAL_CENTS), 'fee' => $this->money(Companies::FEE_CENTS), 'cash' => $this->money($cash)]) ?></small>
      </label>
      <?= $this->include('partials/company_shares', ['driver' => Companies::DRIVER_SHARE, 'profit' => Companies::PROFIT_SHARE]) ?>
      <button class="btn" type="submit"<?= $cash < $need ? ' disabled' : '' ?>><?= $this->te('co.create') ?></button>
      <?php if ($cash < $need): ?><p class="neg"><?= $this->te('co.short', ['amount' => $this->money($need - $cash)]) ?></p><?php endif ?>
    </form>
  </div>
</div>
