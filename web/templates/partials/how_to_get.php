<?php /** @var \Ets2Economy\Web\View $this */
// Cómo recoger algo que está en otra ciudad. $city: su código; $point: fila con lat, lon, city y city_en; $tow: lo que cobra la grúa.
use Ets2Economy\Domain\Dealerships;
use Ets2Economy\Domain\Geo;
use Ets2Economy\Domain\Travel;

if (!$this->player) {
    return;
}
$where = $this->name($point, 'city');
if ($city === $this->player['current_city']): ?>
<p class="flash flash--ok"><?= $this->te('shop.you_are_here', ['city' => $where]) ?></p>
<?php return; endif;
$km = Geo::between(Dealerships::where($this->player), $point);
$modes = array_filter(Travel::MODES, fn (string $m): bool => $m !== 'truck' || $this->player['active_truck_id'] !== null, ARRAY_FILTER_USE_KEY);
?>
<section class="card get">
  <h2><?= $this->icon('pin') ?><?= $this->te('shop.get_t', ['city' => $where, 'km' => $this->num($km)]) ?></h2>
  <p><?= $this->te('shop.get_lead') ?></p>
  <?php if ($this->player['active_job_id']): ?><p class="neg"><?= $this->te('err.travel_busy') ?></p>
  <?php elseif ($this->player['empty_trip_to'] === $city): ?><p><a href="<?= $this->url('panel.travel') ?>"><?= $this->te('shop.on_the_way') ?> →</a></p>
  <?php else: ?>
  <form class="actions-grid" method="post" action="<?= $this->url('panel.travel') ?>"><?= $this->csrf() ?>
    <input type="hidden" name="to" value="<?= $this->e($city) ?>"><input type="hidden" name="back" value="<?= $this->e($this->url($this->route, $this->routeParams)) ?>">
    <?php foreach ($modes as $mode => $_): $q = Travel::quote($mode, $km); if (!$q['available']) { continue; } ?>
    <button class="action <?= $mode === 'truck' ? 'tone--ok' : 'tone--blue' ?>" type="submit" name="mode" value="<?= $mode ?>"<?= $q['cost_cents'] > (int) $this->player['cash_cents'] ? ' disabled' : '' ?>>
      <?= $this->icon($mode) ?><span><?= $this->te('travel.mode_' . $mode) ?></span><strong><?= $this->money($q['cost_cents']) ?></strong><small class="muted"><?= $this->e($this->i18n->duration($q['duration_min'])) ?></small>
    </button>
    <?php endforeach ?>
  </form>
  <?php endif ?>
  <p class="muted small"><?= $this->icon('crane') ?> <?= $this->te('shop.tow_note', ['price' => $this->money($tow)]) ?></p>
</section>
