<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\MapProjection;
use Ets2Economy\Domain\Trips;

$t = $trip;
$title = $this->t('trips.title', ['n' => $t['number']]);
$this->meta = ['title' => $title . ' · ETS2 Economy'];
$clock = fn (int|string|null $min): string => !$min ? '—' : $this->i18n->gameTime((int) $min);
$late = $t['due_game_min'] !== null && $t['finished_game_min'] !== null && (int) $t['finished_game_min'] > (int) $t['due_game_min'];

// Mapa: el recorrido real o, si no lo hay, la recta entre las dos ciudades
$ends = [];
foreach (['from', 'to'] as $end) {
    if ($t[$end . '_lat'] !== null) { $ends[$end] = MapProjection::point((float) $t[$end . '_lat'], (float) $t[$end . '_lon']); }
}
$driven = count($track) > 1;
$line = $driven ? $track : ($t['from_city'] !== $t['to_city'] ? array_values($ends) : []);
if (count($line) > 1) {
    $all = array_merge($line, array_values($ends));
    [$x0, $x1, $y0, $y1] = [min(array_column($all, 0)), max(array_column($all, 0)), min(array_column($all, 1)), max(array_column($all, 1))];
    $w = max(40, ($x1 - $x0) * 1.25, ($y1 - $y0) * 1.35 * 2);
    $h = $w / 2;
    $vx = ($x0 + $x1 - $w) / 2;
    $vy = ($y0 + $y1 - $h) / 2;
    $k = $w / 860; // unidades del mapa por píxel, para que textos y puntos midan lo mismo en cualquier viaje
    $near = array_filter($cities, static fn ($c) => $c['x'] > $vx && $c['x'] < $vx + $w && $c['y'] > $vy && $c['y'] < $vy + $h);
    $spot = static function (int $time) use ($track): array {
        $best = $track[0];
        foreach ($track as $p) { if (abs($p[2] - $time) < abs($best[2] - $time)) { $best = $p; } }
        return $best;
    };
}
?>
<div class="wrap panel">
  <div class="panel__main">
    <header class="row-head">
      <p><a href="<?= $this->url('panel.trips') ?>">← <?= $this->te('trips.back') ?></a></p>
      <h1><?= $this->e($title) ?>: <?= $this->e($this->tripCity($t, 'from')) ?> → <?= $this->e($this->tripCity($t, 'to')) ?></h1>
      <p><?= $this->include('partials/trip_tags', ['trip' => $t]) ?></p>
    </header>

    <div class="grid grid--trip">
      <div class="kpi"><span><?= $this->te('trips.distance') ?></span><strong><?= $this->num($t['distance_km']) ?> km</strong><?php if ($t['planned_km']): ?><small class="muted"><?= $this->te('trips.planned', ['km' => $this->num($t['planned_km'])]) ?></small><?php endif ?></div>
      <div class="kpi"><span><?= $this->te('trips.time') ?></span><strong><?= $this->e($this->tripDuration($t) ?? '—') ?></strong><small class="muted"><?= $this->te('trips.kpi_drive_note') ?></small></div>
      <?php foreach (['cargo', 'truck', 'trailer'] as $what): $dmg = $t[$what . '_damage']; ?>
      <div class="kpi"><span><?= $this->te('trips.damage_' . $what) ?></span><strong class="<?= $dmg >= 0.1 ? 'neg' : '' ?>"><?= $dmg === null ? '—' : ($what === 'cargo' ? '' : '+') . $this->num($dmg * 100, 1) . ' %' ?></strong><?php if ($dmg === null): ?><small class="muted"><?= $this->te('trips.no_data') ?></small><?php endif ?></div>
      <?php endforeach ?>
      <?php if ($t['paid_cents'] !== null): ?>
      <div class="kpi"><span><?= $this->te('trips.pay_web') ?></span><strong class="<?= $t['paid_cents'] < 0 ? 'neg' : 'pos' ?>"><?= $this->money($t['paid_cents']) ?></strong><?php if ($t['fuel_cents'] || $t['toll_cents']): ?><small class="muted"><?= $this->te('trips.expenses', ['fuel' => $this->money($t['fuel_cents']), 'toll' => $this->money($t['toll_cents'])]) ?></small><?php endif ?></div>
      <?php if ($t['wage_cents'] !== null): ?>
      <div class="kpi"><span><?= $this->te('trips.wage') ?></span><strong class="pos"><?= $this->money($t['wage_cents']) ?></strong><small class="muted"><?= $this->te('trips.wage_note') ?></small></div>
      <?php endif ?>
      <?php if ($t['damage_charge_cents'] > 0): ?>
      <div class="kpi"><span><?= $this->te('trips.damage_charge') ?></span><strong class="neg"><?= $this->money(-$t['damage_charge_cents']) ?></strong><small class="muted"><?= $this->te('trips.damage_charge_note') ?></small></div>
      <?php endif ?>
      <?php elseif ($t['game_revenue'] !== null): ?>
      <div class="kpi"><span><?= $this->te($t['game_revenue'] < 0 ? 'trips.penalty_game' : 'trips.pay_game') ?></span><strong><?= $this->num(abs((int) $t['game_revenue'])) ?> €</strong></div>
      <?php endif ?>
    </div>
    <?php if ($t['paid_cents'] === null && $t['game_revenue'] !== null): ?><p class="muted small"><?= $this->te('trips.pay_note') ?></p><?php endif ?>

    <?php if ($t['truck_damage'] === null): ?><p class="muted small"><?= $this->te('trips.no_truck_damage') ?></p><?php endif ?>

    <section class="card">
      <h2><?= $this->e($this->tripCargo($t)) ?></h2>
      <dl class="kv kv--row">
        <div><dt><?= $this->te('trips.start') ?></dt><dd><?= $this->e($clock($t['started_game_min'])) ?><br><span class="muted small"><?= $this->e($t['from_company_name']) ?></span></dd></div>
        <div><dt><?= $this->te('trips.end') ?></dt><dd><?= $this->e($clock($t['finished_game_min'])) ?><br><span class="muted small"><?= $this->e($t['to_company_name']) ?></span></dd></div>
        <?php if ($t['due_game_min'] !== null): ?><div><dt><?= $this->te('trips.due') ?></dt><dd class="<?= $late ? 'neg' : '' ?>"><?= $this->e($clock($t['due_game_min'])) ?></dd></div><?php endif ?>
        <?php if ($t['mass_kg']): ?><div><dt><?= $this->te('trips.mass') ?></dt><dd><?= $this->num($t['mass_kg'] / 1000, 1) ?> t</dd></div><?php endif ?>
        <?php if ($t['truck'] !== ''): ?><div><dt><?= $this->te('trips.truck') ?></dt><dd><?= $this->e($t['truck']) ?></dd></div><?php endif ?>
        <?php if ($t['max_speed_kmh'] > 0): ?><div><dt><?= $this->te('trips.speed') ?></dt><dd><?= $this->num($t['max_speed_kmh']) ?> km/h</dd></div><?php endif ?>
        <?php if ($t['fuel_used_l'] > 0): ?><div><dt><?= $this->te('trips.fuel') ?></dt><dd><?= $this->num($t['fuel_used_l']) ?> l</dd></div><?php endif ?>
        <?php foreach (['drive', 'work', 'rest'] as $m): if ($t[$m . '_min'] !== null): ?><div><dt><?= $this->te('trips.' . $m) ?></dt><dd><?= $this->e($this->i18n->duration((int) $t[$m . '_min'])) ?></dd></div><?php endif; endforeach ?>
        <?php if ($t['xp'] !== null): ?><div><dt><?= $this->te('trips.xp') ?></dt><dd><?= $this->num($t['xp']) ?></dd></div><?php endif ?>
      </dl>
    </section>

    <?php if (count($line) > 1): ?>
    <section class="card">
      <h2><?= $this->te('trips.map') ?></h2>
      <div class="trip-map__box"><svg class="trip-map" viewBox="<?= round($vx, 2) ?> <?= round($vy, 2) ?> <?= round($w, 2) ?> <?= round($h, 2) ?>" role="img" aria-label="<?= $this->e($this->t('trips.map') . ': ' . $this->tripCity($t, 'from') . ' → ' . $this->tripCity($t, 'to')) ?>">
        <image href="<?= $this->asset('europe.svg') ?>" x="<?= -MapProjection::PAD ?>" y="0" width="<?= MapProjection::W + 2 * MapProjection::PAD ?>" height="<?= MapProjection::H ?>"/>
        <image href="<?= $w < 350 ? MapProjection::ROADS_DETAIL : MapProjection::ROADS ?>" x="<?= -MapProjection::PAD ?>" y="0" width="<?= MapProjection::W + 2 * MapProjection::PAD ?>" height="<?= MapProjection::H ?>"/>
        <?php foreach ($near as $c): if (in_array([$c['x'], $c['y']], array_values($ends), true)) { continue; } ?>
        <circle class="trip-map__city" cx="<?= $c['x'] ?>" cy="<?= $c['y'] ?>" r="<?= round(2.5 * $k, 3) ?>"/>
        <?php if (count($near) <= 25): ?><text class="trip-map__name" x="<?= round($c['x'] + 6 * $k, 2) ?>" y="<?= round($c['y'] + 4 * $k, 2) ?>" font-size="<?= round(11 * $k, 3) ?>" stroke-width="<?= round(3 * $k, 3) ?>"><?= $this->e($this->name($c)) ?></text><?php endif ?>
        <?php endforeach ?>
        <polyline class="<?= $driven ? 'live-trail' : 'live-route' ?>" points="<?= implode(' ', array_map(static fn ($p) => $p[0] . ',' . $p[1], $line)) ?>"/>
        <?php foreach ($ends as $end => [$x, $y]): ?>
        <circle class="trip-map__end" cx="<?= $x ?>" cy="<?= $y ?>" r="<?= round(5 * $k, 3) ?>"/>
        <text class="trip-map__name trip-map__name--end" x="<?= round($x, 2) ?>" y="<?= round($y - 11 * $k, 2) ?>" font-size="<?= round(14 * $k, 3) ?>" stroke-width="<?= round(4 * $k, 3) ?>"><?= $this->e($this->tripCity($t, $end)) ?></text>
        <?php endforeach ?>
        <?php if ($driven): foreach ($log as $i => $ev): [$x, $y] = $spot($ev['game_time']); ?>
        <g class="trip-map__mark<?= in_array($ev['type'], Trips::INCIDENTS, true) ? ' trip-map__mark--bad' : '' ?>"><title><?= $this->te('trips.ev.' . $ev['type']) ?></title>
          <circle cx="<?= $x ?>" cy="<?= $y ?>" r="<?= round(8 * $k, 3) ?>"/><text x="<?= $x ?>" y="<?= round($y + 3.5 * $k, 2) ?>" font-size="<?= round(10 * $k, 3) ?>"><?= $i + 1 ?></text></g>
        <?php endforeach; endif ?>
      </svg></div>
      <?php if (!$driven): ?><p class="muted small"><?= $this->te('trips.map_none') ?></p><?php elseif ($log): ?><p class="muted small"><?= $this->te('trips.map_note') ?></p><?php endif ?>
    </section>
    <?php endif ?>

    <section>
      <h2><?= $this->te('trips.log') ?></h2>
      <div class="table-wrap"><table>
        <thead><tr><th class="num">#</th><th><?= $this->te('trips.log_time') ?></th><th><?= $this->te('trips.log_what') ?></th><th><?= $this->te('trips.log_detail') ?></th></tr></thead>
        <tbody>
          <tr><td></td><td class="small"><?= $this->e($clock($t['started_game_min'])) ?></td><td><?= $this->te('trips.ev.start') ?></td><td class="small"><?= $this->e(implode(' · ', array_filter([$this->tripCity($t, 'from'), $t['from_company_name']]))) ?></td></tr>
          <?php foreach ($log as $i => $ev): $bad = in_array($ev['type'], Trips::INCIDENTS, true); ?>
          <tr><td class="num muted"><?= $i + 1 ?></td><td class="small"><?= $this->e($clock($ev['game_time'])) ?></td><td class="<?= $bad ? 'neg' : '' ?>"><?= $this->te('trips.ev.' . $ev['type']) ?></td><td class="small"><?= $this->e($this->tripEvent($ev['type'], $ev['data'], $ev['charged'])) ?></td></tr>
          <?php endforeach ?>
          <?php if ($t['status'] !== 'in_progress'): ?>
          <tr><td></td><td class="small"><?= $this->e($clock($t['finished_game_min'])) ?></td><td class="<?= $t['status'] === 'delivered' ? 'pos' : 'neg' ?>"><?= $this->te('trips.ev.' . $t['status']) ?></td><td class="small"><?= $t['status'] === 'delivered' ? $this->e(implode(' · ', array_filter([$this->tripCity($t, 'to'), $t['to_company_name'], $late ? $this->t('trips.late') : '']))) : '' ?></td></tr>
          <?php endif ?>
        </tbody>
      </table></div>
      <p class="muted small"><?= $this->te('trips.log_note') ?></p>
    </section>
  </div>
</div>
