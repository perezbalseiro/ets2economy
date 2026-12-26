<?php /** @var \Ets2Economy\Web\View $this */ /** @var list<array> $log de VehicleState::history() */ ?>
<?php if (!$log): ?><p class="muted small"><?= $this->te('workshop.log_empty') ?></p><?php else: ?>
<div class="table-wrap"><table><tbody>
  <?php foreach ($log as $l): ?>
  <tr>
    <td class="small"><?= $this->e(substr($l['created_at'], 0, 10)) ?></td>
    <td class="<?= in_array($l['kind'], ['damage', 'fine'], true) ? 'neg' : '' ?>"><?= $this->te('vlog.' . $l['kind']) ?></td>
    <td class="small"><?= $this->e($this->vehicleLog($l)) ?></td>
    <td class="small muted"><?= $this->e((string) $l['driver_name']) ?></td>
    <td class="num small"><?= $this->num($l['odometer_km']) ?> km</td>
    <td class="num"><?= $l['cost_cents'] === null ? '' : $this->money($l['cost_cents']) ?></td>
  </tr>
  <?php endforeach ?>
</tbody></table></div>
<?php endif ?>
