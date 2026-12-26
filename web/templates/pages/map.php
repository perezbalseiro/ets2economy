<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\MapProjection;

$this->meta = [
    'title' => $this->t('map.meta_title'),
    'description' => $this->t('map.meta_description', ['n' => count($cities)]),
    'jsonld' => [$this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('nav.map'), $this->url('map')]])],
];
// Datos de cada porte para el panel lateral (lo pinta app.js; sin JS se ve la lista)
$panel = [];
foreach ($jobs as $j) {
    $panel[$j['id']] = [
        'kind' => $this->t('map.on_route'), 'driver' => $j['driver'],
        'from' => $this->name($j, 'from_name'), 'from_code' => (string) $j['from_country'],
        'to' => $this->name($j, 'to_name'), 'to_code' => (string) $j['to_country'],
        'cargo' => $this->name($j, 'cargo_name'), 'mass' => $this->num($j['mass_kg'] / 1000, 1) . ' t',
        'distance' => $this->num($j['distance_km']) . ' km', 'pay' => $this->money($j['reward_cents']),
        'deadline' => $this->i18n->gameTime((int) $j['deadline_game_time_min']),
        'left' => $this->i18n->duration(max(0, (int) $j['deadline_game_time_min'] - (int) $j['player_time'])),
        'status' => $this->t('map.status_assigned'),
        'license' => $this->name($j, 'license_name'), 'license_code' => $j['required_license'],
        'to_url' => $this->url('city', ['slug' => $j['to_slug']]), 'from_url' => $this->url('city', ['slug' => $j['from_slug']]),
        'progress' => 0,
    ];
}
?>
<section class="map" aria-label="<?= $this->te('map.h1') ?>">
  <h1 class="sr"><?= $this->te('map.h1') ?></h1>
  <svg class="map__svg" viewBox="0 0 <?= MapProjection::W ?> <?= MapProjection::H ?>" data-pad="<?= MapProjection::PAD ?>" data-live="/api/v1/live/<?= $this->i18n->lang ?>" preserveAspectRatio="xMidYMid slice" role="img" aria-labelledby="map-title" data-map>
    <title id="map-title"><?= $this->te('map.h1') ?></title>
    <image href="<?= $this->asset('europe.svg') ?>" x="<?= -MapProjection::PAD ?>" y="0" width="<?= MapProjection::W + 2 * MapProjection::PAD ?>" height="<?= MapProjection::H ?>"/>
    <image href="<?= MapProjection::ROADS ?>" data-roads="<?= MapProjection::ROADS_DETAIL ?>" x="<?= -MapProjection::PAD ?>" y="0" width="<?= MapProjection::W + 2 * MapProjection::PAD ?>" height="<?= MapProjection::H ?>"/>
    <g class="map__routes">
      <?php foreach ($jobs as $j): ?>
      <line x1="<?= $j['x1'] ?>" y1="<?= $j['y1'] ?>" x2="<?= $j['x2'] ?>" y2="<?= $j['y2'] ?>" data-job="<?= (int) $j['id'] ?>"/>
      <?php endforeach ?>
    </g>
    <g class="map__cities">
      <?php foreach ($cities as $c): ?>
      <a href="<?= $this->url('city', ['slug' => $c['slug']]) ?>" class="city<?= $c['garages'] ? ' city--owned' : '' ?><?= $c['drivers'] ? ' city--drivers' : '' ?>"
         aria-label="<?= $this->e($this->name($c)) ?>" data-tip="<?= $this->e($this->name($c)) ?>" data-tip-sub="<?= $this->te('city.garages_short', ['n' => $c['garages'], 'max' => $c['garage_slots']]) ?> · <?= $this->te('city.companies_short', ['n' => $c['companies']]) ?><?= $c['drivers'] ? ' · ' . $this->te('map.drivers_here', ['n' => $c['drivers']]) : '' ?>">
        <circle cx="<?= $c['x'] ?>" cy="<?= $c['y'] ?>" r="<?= $r = $c['drivers'] ? 4 + min(6, $c['drivers']) : 2.6 ?>" style="--r: <?= $r ?>"/>
        <text x="<?= $c['x'] + 6 ?>" y="<?= $c['y'] + 3 ?>"><?= $this->e($this->name($c)) ?></text>
      </a>
      <?php endforeach ?>
    </g>
    <g data-live-routes></g>
    <g class="map__trucks" data-live-trucks>
      <?php foreach ($jobs as $j): ?>
      <g class="truck" data-job="<?= (int) $j['id'] ?>" tabindex="0" role="button" aria-label="<?= $this->e($j['driver'] . ': ' . $this->name($j, 'from_name') . ' → ' . $this->name($j, 'to_name')) ?>"
         transform="translate(<?= $j['x1'] ?> <?= $j['y1'] ?>)">
        <g class="truck__icon"><circle r="11" class="truck__halo"/>
        <path d="M-7.5,-4.5 h9 v7 h-9 z M2.5,-2.5 h2.6 l2.4,2.6 v2.4 h-5 z"/><circle cx="-4.5" cy="4" r="1.6"/><circle cx="4.5" cy="4" r="1.6"/></g>
      </g>
      <?php endforeach ?>
    </g>
  </svg>

  <aside class="map-panel" hidden data-map-panel aria-live="polite">
    <button class="map-panel__close" type="button" data-close aria-label="<?= $this->te('map.close') ?>">×</button>
    <p class="eyebrow" data-f="kind"></p>
    <h2 data-f="driver"></h2>
    <div class="leg" data-trip>
      <div><span class="muted small"><?= $this->te('map.origin') ?></span><strong data-f="from"></strong><span class="tag" data-f="from_code"></span></div>
      <span class="leg__status" data-f="status"></span>
      <div class="right"><span class="muted small"><?= $this->te('map.destination') ?></span><strong data-f="to"></strong><span class="tag" data-f="to_code"></span></div>
    </div>
    <div class="bar" data-trip><span data-progress></span></div>
    <p class="muted small" data-f="distance"></p>
    <div class="tiles">
      <div class="tile"><span><?= $this->te('jobs.cargo') ?></span><strong data-f="cargo"></strong></div>
      <div class="tile"><span><?= $this->te('map.mass') ?></span><strong data-f="mass"></strong></div>
      <div class="tile"><span><?= $this->te('jobs.freight') ?></span><strong data-f="pay"></strong></div>
      <div class="tile"><span><?= $this->te('map.speed') ?></span><strong data-f="speed"></strong></div>
      <div class="tile"><span><?= $this->te('jobs.deadline') ?></span><strong data-f="deadline"></strong></div>
      <div class="tile"><span><?= $this->te('map.time_left') ?></span><strong data-f="left"></strong></div>
    </div>
    <div class="tile tile--wide"><span><?= $this->te('link.truck') ?></span><strong data-f="truck"></strong></div>
    <div class="tile tile--wide"><span><?= $this->te('map.license_used') ?></span><strong data-f="license"></strong></div>
    <p class="muted small"><?= $this->te('map.telemetry_note') ?></p>
    <div class="actions" data-trip>
      <a class="btn btn--small" data-href="to_url" href="#"><?= $this->te('map.see_destination') ?></a>
      <a class="btn btn--small btn--ghost" data-href="from_url" href="#"><?= $this->te('map.see_origin') ?></a>
    </div>
  </aside>
  <script type="application/json" id="map-jobs"><?= json_encode($panel, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

  <div class="map-card">
    <p class="eyebrow"><?= $this->te('map.live') ?></p>
    <p><strong data-live-count>0</strong> <?= $this->te('live.now') ?> · <strong><?= count($jobs) ?></strong> <?= $this->te('map.jobs_on_route') ?> · <strong><?= (int) $driversTotal ?></strong> <?= $this->te('home.stat_players') ?></p>
    <ul class="map-card__list" data-live-list></ul>
    <?php if ($jobs): ?>
    <ul class="map-card__list">
      <?php foreach (array_slice($jobs, 0, 6) as $j): ?>
      <li><button type="button" class="link" data-open-job="<?= (int) $j['id'] ?>"><?= $this->e($j['driver']) ?></button>
        <span class="muted small"><?= $this->e($this->name($j, 'from_name')) ?> → <?= $this->e($this->name($j, 'to_name')) ?></span></li>
      <?php endforeach ?>
    </ul>
    <?php else: ?>
    <p class="muted small" data-live-empty><?= $this->te('live.none') ?></p>
    <?php endif ?>
  </div>

  <div class="map-legend" aria-hidden="true">
    <span><i class="dot dot--city"></i><?= $this->te('map.legend_city') ?></span>
    <span><i class="dot dot--owned"></i><?= $this->te('map.legend_garages') ?></span>
    <span><i class="dot dot--drivers"></i><?= $this->te('map.legend_drivers') ?></span>
    <span><i class="road"></i><?= $this->te('map.legend_road') ?></span>
    <span><i class="done"></i><?= $this->te('live.legend_trail') ?></span>
    <span><i class="dash"></i><?= $this->te('live.legend_route') ?></span>
  </div>
  <div class="map-tip" data-tip-box hidden><strong></strong><span></span></div>
  <div class="map-zoom">
    <button type="button" data-zoom="1" aria-label="<?= $this->te('map.zoom_in') ?>">+</button>
    <button type="button" data-zoom="-1" aria-label="<?= $this->te('map.zoom_out') ?>">−</button>
  </div>
</section>
