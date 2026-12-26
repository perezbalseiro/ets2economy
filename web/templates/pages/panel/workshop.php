<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\Damages;
use Ets2Economy\Domain\VehicleState;
use Ets2Economy\Domain\Workshop;

$this->meta = ['title' => $this->t('panel.workshop') . ' · ETS2 Economy'];
/** Botón que manda un trabajo al taller. */
$button = function (array $v, string $action, string $label, string $part = '', bool $main = false, int $price = 0) use ($cash): string {
    return '<form method="post">' . $this->csrf() . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="vehicle" value="' . (int) $v['id'] . '">'
        . ($part === '' ? '' : '<input type="hidden" name="part" value="' . $part . '">')
        . '<button class="btn btn--small' . ($main ? '' : ' btn--ghost') . '" type="submit"' . ($cash < $price ? ' disabled' : '') . '>' . $this->e($label) . '</button></form>';
};
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main">
    <?= $this->include('partials/player_bar') ?>
    <header class="row-head">
      <h1><?= $this->te('panel.workshop') ?></h1>
      <p class="muted"><?= $this->te('workshop.lead') ?></p>
      <p class="muted"><?= $this->te('market.cash', ['cash' => $this->money($cash)]) ?></p>
    </header>

    <?php if (!$vehicles): ?>
      <p class="empty"><?= $this->te('workshop.empty') ?> <a href="<?= $this->url('market') ?>"><?= $this->te('fleet.go_market') ?> →</a></p>
    <?php endif ?>
    <?php if (!array_filter($vehicles, static fn ($v) => $v['driving'] && $v['kind'] === 'truck')): ?>
      <p class="muted"><?= $this->te('workshop.borrowed', ['cap' => $this->num(Damages::CAP * 100)]) ?></p>
    <?php endif ?>

    <?php foreach ($vehicles as $v): $quote = $v['quote']; $km = $quote['service_in']; ?>
    <section class="card workshop" id="v<?= (int) $v['id'] ?>">
      <div class="workshop__head">
        <div>
          <p><span class="tag"><?= $this->te('vehicle.' . $v['kind']) ?> · <?= $this->e($v['plate']) ?></span><?php if ($v['driving']): ?> <span class="tag tag--done"><?= $this->te('fleet.driving') ?></span><?php endif ?></p>
          <h2><?= $this->e($v['model_name'] ? $this->name($v, 'model_name') : $v['model']) ?></h2>
          <p class="small"><?= $this->num($v['odometer_km']) ?> km</p>
        </div>
        <?php if ($quote['repair'] > 0): ?>
        <div><?= $button($v, 'repair', $this->t('workshop.repair_all', ['price' => $this->money($quote['repair'])]), '', true, $quote['repair']) ?>
          <?php if ($cash < $quote['repair']): ?><p class="small"><?= $this->te('workshop.short', ['amount' => $this->money($quote['repair'] - $cash)]) ?></p><?php endif ?></div>
        <?php else: ?><p class="ok"><?= $this->te('workshop.nothing') ?></p><?php endif ?>
      </div>

      <div class="table-wrap"><table>
        <thead><tr><th><?= $this->te('workshop.part') ?></th><th><?= $this->te('workshop.wear') ?></th><th></th><th></th></tr></thead>
        <tbody class="workshop__parts">
        <?php foreach ($quote['parts'] as $part => $p): $pct = $p['wear'] * 100; ?>
          <tr>
            <td><strong><?= $this->te('part.' . $part) ?></strong><br><span class="small"><?= $this->num($pct, 1) ?> %<?php if ($p['unfixable'] >= 0.0005): ?> <span class="muted">· <?= $this->te('workshop.permanent', ['n' => $this->num($p['unfixable'] * 100, 1)]) ?></span><?php endif ?></span></td>
            <td><svg class="wear<?= $pct >= 40 ? ' wear--high' : ($pct >= 15 ? ' wear--mid' : '') ?>" viewBox="0 0 100 8" preserveAspectRatio="none" role="img" aria-label="<?= $this->te('workshop.wear') ?>: <?= $this->num($pct, 1) ?> %"><rect width="<?= round($pct, 2) ?>" height="8"/><rect class="wear__fixed" width="<?= round($p['unfixable'] * 100, 2) ?>" height="8"/></svg></td>
            <td><?= $p['repair'] > 0 ? $button($v, 'repair', $this->t('workshop.repair_for', ['price' => $this->money($p['repair'])]), $part, false, $p['repair']) : '' ?></td>
            <td><?= $p['wear'] >= Workshop::MIN_WEAR ? $button($v, 'renew', $this->t('workshop.renew_for', ['price' => $this->money($p['renew'])]), $part, false, $p['renew']) : '' ?></td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table></div>

      <div class="workshop__head">
        <div><h3><?= $this->te('workshop.service') ?></h3>
          <p class="<?= $km < 0 ? 'neg' : 'small' ?>"><?= $km < 0
              ? $this->te('workshop.service_due', ['km' => $this->num(-$km), 'parts' => implode(', ', array_map(fn ($x) => mb_strtolower($this->t('part.' . $x)), $v['kind'] === 'trailer' ? ['chassis'] : ['engine', 'transmission']))])
              : $this->te('workshop.service_in', ['km' => $this->num($km)]) ?></p></div>
        <?php if ($km < VehicleState::SERVICE_KM): ?><?= $button($v, 'service', $this->t('workshop.service_for', ['price' => $this->money($quote['service'])]), '', $km < 0, $quote['service']) ?><?php endif ?>
      </div>

      <details><summary><?= $this->te('workshop.log') ?></summary><?= $this->include('partials/vehicle_log', ['log' => $v['log']]) ?></details>
    </section>
    <?php endforeach ?>

    <section class="card">
      <h2><?= $this->te('workshop.how_t') ?></h2>
      <ul>
        <li><?= $this->te('workshop.how_1') ?></li>
        <li><?= $this->te('workshop.how_2', ['km' => $this->num(VehicleState::KM_LIFE['truck']['wheels'])]) ?></li>
        <li><?= $this->te('workshop.how_3', ['km' => $this->num(VehicleState::SERVICE_KM)]) ?></li>
        <li><?= $this->te('workshop.how_4') ?></li>
      </ul>
    </section>
  </div>
</div>
