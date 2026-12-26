<?php /** @var \Ets2Economy\Web\View $this */
// Contrato en vigor con una financiera. $lease: fila de rentals; $odometer: km actuales del vehículo.
use Ets2Economy\Domain\Economy;
use Ets2Economy\Domain\Lenders;
use Ets2Economy\Domain\Rentals;

$t = Rentals::terms($lease);
$cost = Rentals::exitCost($lease, $odometer);
$name = Lenders::ALL[$lease['lender']]['name'];
$used = max(0, $odometer - (int) $lease['billed_km']);
$end = (int) $lease['started_game_min'] + $t['term'] * Economy::MONTH_MIN;
?>
<div class="rental firm--<?= $this->e($lease['lender']) ?>">
  <p class="firm__id"><?= $this->include('partials/firm_logo', ['code' => $lease['lender']]) ?><span><strong><a href="<?= $this->url('lender', ['slug' => $lease['lender']]) ?>"><?= $this->e($name) ?></a></strong><span><?= $this->te('rental.terms', ['rent' => $this->money($lease['rent_cents'])]) ?></span></span></p>
  <?php if ((int) $lease['debt_cents'] > 0): ?>
  <p class="neg"><?= $this->te('lease.unpaid', ['name' => $name, 'debt' => $this->money($lease['debt_cents']), 'n' => $lease['missed'], 'max' => $t['seize']]) ?></p>
  <?php else: ?>
  <p class="muted small"><?= $this->te('lease.renews', ['date' => $this->i18n->gameTime((int) $lease['paid_until_game_min'])]) ?></p>
  <?php endif ?>
  <dl class="kv">
    <div><dt><?= $this->te('lease.km') ?></dt><dd class="<?= $used > $t['km'] ? 'neg' : '' ?>"><?= $this->te('lease.km_of', ['used' => $this->num($used), 'km' => $this->num($t['km'])]) ?></dd></div>
    <?php if ($t['term'] > 1): ?><div><dt><?= $this->te('lease.until') ?></dt><dd><?= $cost['months'] > 0 ? $this->e($this->i18n->gameTime($end)) : $this->te('lease.free') ?></dd></div><?php endif ?>
    <?php if ($cost['deposit'] > 0): ?><div><dt><?= $this->te('lender.deposit') ?></dt><dd><?= $this->money($cost['deposit']) ?></dd></div><?php endif ?>
  </dl>
  <details class="sell">
    <summary class="btn btn--small btn--ghost"><?= $this->te('rental.return') ?></summary>
    <form method="post" action="<?= $this->url('panel.fleet') ?>"><?= $this->csrf() ?>
      <input type="hidden" name="action" value="rental_return"><input type="hidden" name="rental" value="<?= (int) ($lease['rental_id'] ?? $lease['id']) ?>">
      <p class="small"><strong><?= $this->te('lease.return_t') ?></strong></p>
      <dl class="kv">
        <?php foreach (['debt' => 'lease.debt', 'penalty' => 'lease.penalty', 'km_cost' => 'lease.over_km'] as $k => $label): if ($cost[$k] > 0): ?><div><dt><?= $this->te($label) ?></dt><dd><?= $this->money($cost[$k]) ?></dd></div><?php endif; endforeach ?>
        <?php if ($cost['deposit'] > 0): ?><div><dt><?= $this->te('lender.deposit') ?></dt><dd><?= $this->money(-$cost['deposit']) ?></dd></div><?php endif ?>
        <div><dt><?= $this->te($cost['total'] < 0 ? 'lease.back' : 'lease.pay') ?></dt><dd><strong><?= $this->money(abs($cost['total'])) ?></strong></dd></div>
      </dl>
      <p class="muted small"><?= $this->te('lease.return_note') ?></p>
      <button class="btn btn--small btn--danger" type="submit"><?= $this->te('rental.return') ?></button>
    </form>
  </details>
</div>
