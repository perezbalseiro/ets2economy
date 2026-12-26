<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('panel.trips') . ' · ETS2 Economy'];
$c = $career;
$ended = (int) $c['delivered'] + (int) $c['undelivered'];
$clean = max(0, (int) $c['trips'] - (int) $c['trips_with']);
$link = fn (?string $f, int $p = 1): string => $this->url('panel.trips') . (($q = http_build_query(array_filter(['show' => $f, 'page' => $p > 1 ? $p : null]))) ? '?' . $q : '');
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main">
    <?= $this->include('partials/player_bar') ?>
    <header class="row-head">
      <h1><?= $this->te('panel.trips') ?></h1>
      <p class="muted"><?= $this->te('trips.lead') ?></p>
    </header>
    <?php if ($c['trips'] > 0): ?>
    <?php if ($ended > 0): ?>
    <div class="grid grid--career">
      <div class="kpi"><span><?= $this->te('trips.kpi_delivered') ?></span><strong><?= $this->num($c['delivered']) ?></strong><small class="muted"><?= $this->te('trips.kpi_undelivered', ['n' => $this->num($c['undelivered'])]) ?></small></div>
      <div class="kpi"><span><?= $this->te('trips.kpi_km') ?></span><strong><?= $this->num($c['km']) ?> km</strong><small class="muted"><?= $this->te('trips.kpi_longest', ['km' => $this->num($c['longest_km'])]) ?></small></div>
      <div class="kpi"><span><?= $this->te('trips.kpi_drive') ?></span><strong><?= $c['drive_min'] === null ? '—' : $this->e($this->i18n->duration((int) $c['drive_min'])) ?></strong><small class="muted"><?= $this->te($c['drive_min'] === null ? 'trips.no_data' : 'trips.kpi_drive_note') ?></small></div>
      <div class="kpi"><span><?= $this->te('trips.kpi_cities') ?></span><strong><?= $this->num($c['cities']) ?></strong></div>
      <div class="kpi"><span><?= $this->te('trips.kpi_on_time') ?></span><strong><?= $c['timed'] ? $this->num(100 * $c['on_time'] / $c['timed']) . ' %' : '—' ?></strong><small class="muted"><?= $this->te('trips.kpi_on_time_note', ['n' => (int) $c['on_time'], 'total' => (int) $c['timed']]) ?></small></div>
      <div class="kpi"><span><?= $this->te('trips.kpi_damage') ?></span><strong><?= $c['damage'] === null ? '—' : $this->num($c['damage'] * 100, 1) . ' %' ?></strong><small class="muted"><?= $c['truck_damage'] === null ? $this->te('trips.kpi_damage_no_truck') : $this->te('trips.kpi_damage_truck', ['n' => $this->num($c['truck_damage'] * 100, 1)]) ?></small></div>
      <div class="kpi"><span><?= $this->te('trips.kpi_fines') ?></span><strong><?= $this->num($c['fines']) ?></strong><small class="muted"><?= $this->te('trips.kpi_fines_note', ['amount' => $this->money($c['fines_cents'])]) ?></small></div>
      <div class="kpi"><span><?= $this->te('trips.kpi_clean') ?></span><strong><?= $this->num(100 * $clean / $c['trips']) ?> %</strong><small class="muted"><?= $this->te('trips.kpi_clean_note', ['n' => $clean, 'total' => (int) $c['trips']]) ?></small></div>
    </div>
    <?php endif ?>
    <?php if (count($series) > 2):
        $n = count($series) - 1; $max = max(1, end($series)); $pts = [];
        foreach ($series as $i => $km) { $pts[] = round($i / $n * 600, 1) . ',' . round(145 - $km / $max * 135, 1); } ?>
    <section class="card">
      <h2><?= $this->te('trips.chart') ?></h2>
      <svg class="chart" viewBox="0 0 600 150" preserveAspectRatio="none" role="img" aria-label="<?= $this->te('trips.chart') ?>">
        <polyline points="0,150 <?= implode(' ', $pts) ?> 600,150" class="chart__area"/>
        <polyline points="<?= implode(' ', $pts) ?>" class="chart__line"/>
      </svg>
      <p class="muted small"><?= $this->te('trips.chart_note', ['n' => $this->num($n), 'km' => $this->num(end($series))]) ?></p>
    </section>
    <?php endif ?>
    <nav class="actions" aria-label="<?= $this->te('trips.filter') ?>">
      <?php foreach ([null => 'trips.all', 'incidents' => 'trips.incidents', 'cancelled' => 'trips.cancelled'] as $f => $key): $f = $f ?: null; ?>
      <a class="btn btn--small<?= $filter === $f ? '' : ' btn--ghost' ?>" href="<?= $this->e($link($f)) ?>"<?= $filter === $f ? ' aria-current="true"' : '' ?>><?= $this->te($key) ?></a>
      <?php endforeach ?>
    </nav>
    <?php endif ?>
    <?php if ($rows): ?>
    <div class="table-wrap trips"><table>
      <thead><tr><th><?= $this->te('trips.trip') ?></th><th><?= $this->te('trips.route') ?></th><th class="num"><?= $this->te('trips.distance') ?></th><th class="num"><?= $this->te('trips.time') ?></th><th><?= $this->te('trips.status') ?></th><th><?= $this->te('trips.issues') ?></th></tr></thead>
      <tbody><?php foreach ($rows as $t): $url = $this->url('panel.trip', ['slug' => $t['id']]); ?>
        <tr>
          <td><a href="<?= $url ?>"><?= $this->te('trips.title', ['n' => $t['number']]) ?></a><br><span class="muted small"><?= $t['started_game_min'] ? $this->e($this->i18n->gameTime((int) $t['started_game_min'])) : '' ?></span></td>
          <td><strong><?= $this->e($this->tripCity($t, 'from')) ?> → <?= $this->e($this->tripCity($t, 'to')) ?></strong><br><span class="muted small"><?= $this->e($this->tripCargo($t)) ?></span></td>
          <td class="num"><?= $this->num($t['distance_km']) ?> km</td>
          <td class="num"><?= $this->e($this->tripDuration($t) ?? '—') ?></td>
          <td><?= $this->include('partials/trip_tags', ['trip' => $t]) ?></td>
          <td><?= $this->include('partials/trip_issues', ['trip' => $t]) ?></td>
        </tr>
      <?php endforeach ?></tbody>
    </table></div>
    <?php if ($pages > 1): ?>
    <nav class="actions" aria-label="<?= $this->te('trips.pages') ?>">
      <?php if ($page > 1): ?><a class="btn btn--small btn--ghost" href="<?= $this->e($link($filter, $page - 1)) ?>"><?= $this->te('trips.newer') ?></a><?php endif ?>
      <span class="muted small"><?= $this->te('trips.page', ['n' => $page, 'total' => $pages]) ?></span>
      <?php if ($page < $pages): ?><a class="btn btn--small btn--ghost" href="<?= $this->e($link($filter, $page + 1)) ?>"><?= $this->te('trips.older') ?></a><?php endif ?>
    </nav>
    <?php endif ?>
    <?php else: ?><p class="empty"><?= $this->te($c['trips'] > 0 ? 'trips.none_filter' : 'trips.none') ?></p><?php endif ?>
  </div>
</div>
