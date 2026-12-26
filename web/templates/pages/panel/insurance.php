<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\Insurance;

$this->meta = ['title' => $this->t('panel.insurance') . ' · ETS2 Economy'];
$coef = fn (int|string $b): string => $this->num($b / 100, 2);
$open = array_filter($claims, static fn (array $c) => $c['status'] === 'open');
$total = array_sum(array_column($insured, 'premium_cents'));
$extra = (int) round($total * ($nextIfFiled['bonus'] - $next['bonus']) / max(1, $driver['bonus']) / 100) * 100;

$buy = function (string $product, int $price, string $label, ?int $vehicle = null) use ($cash): void { ?>
  <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="buy"><input type="hidden" name="product" value="<?= $product ?>">
    <?php if ($vehicle): ?><input type="hidden" name="vehicle" value="<?= $vehicle ?>"><?php endif ?>
    <button class="btn btn--small" type="submit"<?= $cash < $price ? ' disabled' : '' ?>><?= $this->e($label) ?> · <?= $this->money($price) ?></button>
    <?php if ($cash < $price): ?><span class="muted small"><?= $this->te('err.no_money') ?></span><?php endif ?>
  </form>
<?php };
$policyBox = function (array $p, int $excess): void { ?>
  <p class="ok"><?= $this->te('ins.active', ['product' => $this->t('ins.product.' . $p['product'])]) ?></p>
  <dl class="kv">
    <div><dt><?= $this->te('ins.premium') ?></dt><dd><?= $this->money($p['premium_cents']) ?></dd></div>
    <?php if ($p['product'] !== 'third'): ?><div><dt><?= $this->te('ins.excess') ?></dt><dd><?= $this->money($excess) ?></dd></div><?php endif ?>
    <div><dt><?= $this->te('ins.until') ?></dt><dd><?= $this->e($this->i18n->gameTime((int) $p['ends_min'])) ?></dd></div>
  </dl>
  <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="renew"><input type="hidden" name="policy" value="<?= (int) $p['id'] ?>">
    <input type="hidden" name="on" value="<?= $p['auto_renew'] ? '' : '1' ?>">
    <span class="muted small"><?= $this->te($p['auto_renew'] ? 'ins.renew_on' : 'ins.renew_off') ?></span>
    <button class="link" type="submit"><?= $this->te($p['auto_renew'] ? 'ins.renew_stop' : 'ins.renew_start') ?></button>
  </form>
<?php };
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main">
    <?= $this->include('partials/player_bar') ?>
    <header class="row-head">
      <h1><?= $this->te('panel.insurance') ?></h1>
      <p class="muted"><?= $this->te('ins.lead', ['cash' => $this->money($cash)]) ?></p>
    </header>
    <?php if ($uninsured): ?><p class="notice"><?= $this->te('ins.notice_uninsured', ['n' => $uninsured]) ?></p><?php endif ?>

    <div class="grid grid--kpi">
      <div class="kpi"><span><?= $this->te('ins.kpi_bonus') ?></span><strong class="<?= $driver['bonus'] > 100 ? 'neg' : ($driver['bonus'] < 100 ? 'pos' : '') ?>"><?= $coef($driver['bonus']) ?></strong><small class="muted"><?= $this->te('ins.kpi_bonus_note') ?></small></div>
      <div class="kpi"><span><?= $this->te('ins.kpi_total') ?></span><strong><?= $this->money($total) ?></strong><small class="muted"><?= $this->te('ins.kpi_total_note', ['n' => count($insured)]) ?></small></div>
      <div class="kpi"><span><?= $this->te('ins.kpi_surcharge') ?></span><strong class="<?= $driver['surcharge'] > 0 ? 'neg' : '' ?>"><?= (int) $driver['surcharge'] ?> %</strong><small class="muted"><?= $this->te('ins.kpi_surcharge_note', ['n' => (int) $driver['offences']]) ?></small></div>
      <div class="kpi"><span><?= $this->te('ins.kpi_review') ?></span><strong><?= $driver['review_min'] === null ? '—' : $this->e($this->i18n->gameTime((int) $driver['review_min'])) ?></strong><small class="muted"><?= $driver['review_min'] === null ? $this->te('ins.kpi_review_none') : $this->te('ins.kpi_review_note', ['bonus' => $coef($next['bonus'])]) ?></small></div>
    </div>

    <?php if ($open): ?>
    <section class="card card--accent">
      <h2><?= $this->te('ins.open_claims') ?></h2>
      <p class="small"><?= $this->te('ins.open_lead', ['days' => Insurance::CLAIM_DAYS]) ?></p>
      <p class="small"><?= $extra > 0 ? $this->te('ins.file_cost', ['before' => $coef($next['bonus']), 'after' => $coef($nextIfFiled['bonus']), 'cost' => $this->money($extra)]) : $this->te('ins.file_free') ?></p>
      <?php foreach ($open as $c): ?>
      <div class="ins-claim">
        <div><strong><?= $this->te('ins.kind.' . $c['kind']) ?></strong><?= $c['vehicle_label'] ? ' · ' . $this->e($c['vehicle_label']) : '' ?>
          <br><span class="muted small"><?= $this->te('ins.col_loss') ?>: <?= $this->money($c['loss_cents']) ?> · <?= $this->te('ins.excess') ?>: <?= $this->money($c['excess_cents']) ?></span></div>
        <form method="post"><?= $this->csrf() ?><input type="hidden" name="claim" value="<?= (int) $c['id'] ?>">
          <button class="btn btn--small" type="submit" name="action" value="file"><?= $this->te('ins.file', ['amount' => $this->money($c['payout_cents'])]) ?></button>
          <button class="btn btn--small btn--ghost" type="submit" name="action" value="waive"><?= $this->te('ins.waive') ?></button>
        </form>
      </div>
      <?php endforeach ?>
    </section>
    <?php endif ?>

    <section>
      <h2><?= $this->te('ins.vehicles') ?></h2>
      <?php if (!$vehicles): ?><p class="empty"><?= $this->te('ins.no_vehicles') ?></p><?php endif ?>
      <div class="grid grid--2">
        <?php foreach ($vehicles as $v): $trailer = $v['kind'] === 'trailer'; ?>
        <article class="card">
          <p class="tag"><?= $this->te('vehicle.' . $v['kind']) ?> · <?= $this->e($v['plate']) ?></p>
          <h3><a href="<?= $this->url('panel.vehicle', ['slug' => $v['id']]) ?>"><?= $this->e($v['model_name'] ? $this->name($v, 'model_name') : $v['model']) ?></a></h3>
          <?php if ($v['policy']): $policyBox($v['policy'], $v['excess']); ?>
            <?php if ($v['policy']['product'] === 'third'): $buy('full', $v['full'], $this->t('ins.upgrade'), (int) $v['id']); ?>
            <p class="small"><?= $this->te('ins.upgrade_note') ?></p><?php endif ?>
          <?php else: ?>
            <p class="<?= $trailer ? 'muted small' : 'neg' ?>"><?= $this->te($trailer ? 'ins.none' : 'ins.missing') ?></p>
            <?php foreach (['third', 'full'] as $product): if ($v[$product] === null) { continue; } ?>
            <div class="ins-option">
              <p class="small"><strong><?= $this->te('ins.product.' . $product) ?>.</strong> <?= $this->te('ins.desc.' . $product . ($trailer ? '_trailer' : '')) ?><?php if ($product === 'full'): ?> <?= $this->te('ins.excess') ?>: <?= $this->money($v['excess']) ?>.<?php endif ?></p>
              <?php $buy($product, $v[$product], $this->t('ins.buy_product', ['product' => mb_strtolower($this->t('ins.product.' . $product))]), (int) $v['id']) ?>
            </div>
            <?php endforeach ?>
          <?php endif ?>
        </article>
        <?php endforeach ?>
      </div>
    </section>

    <section>
      <h2><?= $this->te('ins.driver_policies') ?></h2>
      <div class="grid grid--2">
        <?php foreach ($personal as $product => $o): ?>
        <article class="card">
          <h3><?= $this->te('ins.product.' . $product) ?></h3>
          <p class="small"><?= $this->te('ins.desc.' . $product) ?></p>
          <?php if ($o['policy']): $policyBox($o['policy'], $o['excess']); else: ?>
          <p class="small"><?= $this->te('ins.excess') ?>: <?= $this->money($o['excess']) ?></p>
          <?php $buy($product, $o['price'], $this->t('ins.buy')); endif ?>
        </article>
        <?php endforeach ?>
      </div>
    </section>

    <section>
      <h2><?= $this->te('ins.history') ?></h2>
      <?php if (!$claims): ?><p class="empty"><?= $this->te('ins.history_none') ?></p><?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th><?= $this->te('ins.col_date') ?></th><th><?= $this->te('ins.col_what') ?></th><th class="num"><?= $this->te('ins.col_loss') ?></th><th class="num"><?= $this->te('ins.col_paid') ?></th><th><?= $this->te('ins.col_status') ?></th></tr></thead>
        <tbody><?php foreach ($claims as $c): ?>
          <tr><td class="muted small"><?= $this->e($this->i18n->gameTime((int) $c['game_time_min'])) ?></td>
            <td><?= $this->te('ins.kind.' . $c['kind']) ?><?php if ($c['vehicle_label']): ?> <span class="muted small"><?= $this->e($c['vehicle_label']) ?></span><?php endif ?><?php if ($c['trip_id']): ?> <a class="small" href="<?= $this->url('panel.trip', ['slug' => $c['trip_id']]) ?>"><?= $this->te('ins.trip') ?></a><?php endif ?></td>
            <td class="num"><?= $this->money($c['loss_cents']) ?></td>
            <td class="num"><?= in_array($c['status'], ['paid', 'open'], true) ? $this->money($c['payout_cents']) : '—' ?></td>
            <td><span class="tag<?= ['paid' => ' tag--done', 'open' => ' tag--now', 'uninsured' => ' tag--bad'][$c['status']] ?? '' ?>"><?= $this->te('ins.status.' . $c['status']) ?></span></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
      <?php endif ?>
    </section>

    <section class="card">
      <h2><?= $this->te('ins.rules') ?></h2>
      <ul class="ticks">
        <?php foreach ([1 => [], 2 => [], 3 => ['max' => Insurance::SURCHARGE_MAX], 4 => ['crash' => $this->money(Insurance::CRASH_CENTS), 'fine' => $this->money(Insurance::UNINSURED_FINE_CENTS)],
            5 => ['tolerance' => $this->num(Insurance::CARGO_TOLERANCE * 100), 'max' => Insurance::CARGO_MAX_FREIGHTS], 6 => []] as $i => $params): ?>
        <li><?= $this->te('ins.rule' . $i, $params) ?></li>
        <?php endforeach ?>
      </ul>
    </section>
  </div>
</div>
