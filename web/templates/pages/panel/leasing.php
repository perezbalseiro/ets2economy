<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\Lenders;

$this->meta = ['title' => $this->t('leasing.h1') . ' · ETS2 Economy'];
?>
<div class="wrap panel">
  <div class="panel__main">
    <header class="row-head">
      <h1><?= $this->te('leasing.h1') ?></h1>
      <p class="muted"><?= $this->te('leasing.lead') ?> <a href="<?= $this->url('lenders') ?>"><?= $this->te('leasing.know') ?> →</a></p>
    </header>

    <?php if ($asset): ?>
    <section class="card">
      <p class="tag"><?= $this->te($asset['used'] ? 'bank.used' : 'bank.new') ?></p>
      <h2><?= $this->e($this->name($asset)) ?></h2>
      <dl class="kv kv--row">
        <div><dt><?= $this->te('leasing.price') ?></dt><dd><?= $this->money($asset['price']) ?></dd></div>
        <?php if ($asset['used']): ?><div><dt><?= $this->te('vehicle.odometer') ?></dt><dd><?= $this->num($asset['km']) ?> km</dd></div><?php endif ?>
        <div><dt><?= $this->te('leasing.your_cash') ?></dt><dd><?= $this->money($facts['cash']) ?></dd></div>
      </dl>
      <p class="small"><?= $this->te('leasing.sign_note') ?><?= $tow ? ' ' . $this->te('shop.tow_apart') : '' ?></p>
    </section>
    <div class="grid grid--firms">
      <?php foreach ($offers as $code => $o): $l = Lenders::ALL[$code]; ?>
      <article class="card firm firm--<?= $code ?><?= $o['reasons'] ? ' firm--off' : '' ?>">
        <a class="firm__id" href="<?= $this->url('lender', ['slug' => $code]) ?>"><?= $this->include('partials/firm_logo', ['code' => $code]) ?><strong class="firm__name"><?= $this->e($l['name']) ?></strong></a>
        <p class="price"><?= $this->te('rental.month', ['rent' => $this->money($o['rent'])]) ?></p>
        <p class="small"><?= $this->te('lender.of_interest', ['interest' => $this->money($o['interest'])]) ?></p>
        <dl class="kv">
          <div><dt><?= $this->te('lender.deposit') ?></dt><dd><?= $o['deposit'] ? $this->money($o['deposit']) : $this->te('lender.deposit_0') ?></dd></div>
          <div><dt><?= $this->te('lender.today') ?></dt><dd><?= $this->money($o['today']) ?></dd></div>
          <?= $this->include('partials/lender_terms', ['l' => $l, 'which' => ['term', 'exit', 'km', 'late', 'seize']]) ?>
        </dl>
        <?php if ($o['reasons']): ?>
        <p><span class="tag tag--bad"><?= $this->te('leasing.denied') ?></span></p>
        <ul class="small ticks"><?php foreach ($o['reasons'] as $r): ?>
          <li><?= $this->te('leasing.reason.' . $r, [
              'km' => $this->num((int) $l['max_km']), 'debt' => $this->money($facts['debt']), 'have' => $facts[$r] ?? '',
              'need' => $r === 'cash' ? $this->money($o['today'] + $l['reserve'] * $o['rent']) : ($l[$r] ?? ''),
          ]) ?></li>
        <?php endforeach ?></ul>
        <?php else: ?>
        <form method="post"><?= $this->csrf() ?>
          <input type="hidden" name="<?= $asset['type'] ?>" value="<?= (int) $asset['id'] ?>"><?php if ($tow): ?><input type="hidden" name="delivery" value="tow"><?php endif ?><input type="hidden" name="lender" value="<?= $code ?>">
          <button class="btn btn--small" type="submit"><?= $this->icon('document') ?><?= $this->te('leasing.sign', ['name' => $l['name']]) ?></button>
        </form>
        <?php endif ?>
      </article>
      <?php endforeach ?>
    </div>
    <?php endif ?>

    <section>
      <h2><?= $this->te('leasing.contracts_t') ?></h2>
      <?php if ($leases): ?>
      <div class="grid"><?php foreach ($leases as $r): ?>
        <article class="card">
          <h3><?= $this->e($r['model_name'] ? $this->name($r, 'model_name') : $r['model']) ?> <span class="muted small"><?= $this->e($r['plate']) ?></span></h3>
          <?php if ($r['status'] === 'active'): ?><?= $this->include('partials/lease_box', ['lease' => $r, 'odometer' => (int) $r['odometer_km']]) ?>
          <?php else: ?><p><span class="tag tag--bad"><?= $this->te('leasing.finished') ?></span></p>
          <p><strong><?= $this->e(Lenders::ALL[$r['lender']]['name']) ?></strong><br><?= $this->te('lease.debt_left', ['debt' => $this->money($r['debt_cents'])]) ?></p><?php endif ?>
        </article>
      <?php endforeach ?></div>
      <?php else: ?>
      <p class="empty"><?= $this->te('leasing.none') ?> <a href="<?= $this->url('market') ?>"><?= $this->te('lenders.market') ?> →</a></p>
      <?php endif ?>
    </section>
  </div>
</div>
