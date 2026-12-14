<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('panel.home') . ' · ETS2 Economy'];
$p = $this->player;
$owned = array_values(array_filter($licenses, static fn ($l) => $l['owned']));
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main">
    <?= $this->include('partials/player_bar') ?>
    <div class="grid grid--kpi">
      <div class="kpi"><span><?= $this->te('panel.cash') ?></span><strong class="<?= $cash < 0 ? 'neg' : '' ?>"><?= $this->money($cash) ?></strong></div>
      <div class="kpi"><span><?= $this->te('panel.location') ?></span><strong><?= $this->e($this->name($city)) ?></strong><small class="muted"><?= $this->e($this->name($city, 'country')) ?></small></div>
      <div class="kpi"><span><?= $this->te('panel.km') ?></span><strong><?= $this->num($p['driven_km']) ?> km</strong></div>
      <div class="kpi"><span><?= $this->te('panel.deliveries') ?></span><strong><?= $this->num($p['deliveries']) ?></strong></div>
    </div>

    <div class="grid grid--2">
      <section class="card">
        <h2><?= $this->te('panel.current_job') ?></h2>
        <?php if ($job): ?>
          <p class="route"><strong><?= $this->e($this->name($job, 'from_name')) ?></strong> → <strong><?= $this->e($this->name($job, 'to_name')) ?></strong></p>
          <p class="muted"><?= $this->e($this->name($job, 'cargo_name')) ?> · <?= $this->num($job['distance_km']) ?> km · <?= $this->money($job['reward_cents']) ?></p>
          <p class="muted small"><?= $this->te('jobs.deadline') ?>: <?= $this->e($this->i18n->gameTime((int) $job['deadline_game_time_min'])) ?></p>
          <a class="btn btn--small" href="<?= $this->url('panel.jobs') ?>"><?= $this->te('panel.see_job') ?></a>
        <?php else: ?>
          <p class="muted"><?= $this->te('panel.no_job', ['city' => $this->name($city)]) ?></p>
          <a class="btn btn--small" href="<?= $this->url('panel.jobs') ?>"><?= $this->te('panel.find_jobs') ?></a>
        <?php endif ?>
      </section>

      <section class="card">
        <h2><?= $this->te('panel.home_city') ?></h2>
        <p><strong><?= $this->e($this->name($home)) ?></strong> <span class="muted">· <?= $this->e($this->name($home, 'country')) ?></span></p>
        <?php if ($home['code'] !== $city['code']): ?>
          <p class="muted"><?= $this->te('panel.away_from_home') ?></p>
          <a class="btn btn--small btn--ghost" href="<?= $this->url('panel.travel') ?>"><?= $this->te('travel.go_home') ?></a>
        <?php else: ?>
          <p class="muted"><?= $this->te('panel.at_home') ?></p>
        <?php endif ?>
      </section>

      <section class="card">
        <h2><?= $this->te('panel.licenses') ?></h2>
        <ul class="chips"><?php foreach ($owned as $l): ?><li class="chip chip--on"><?= $this->e($this->name($l)) ?></li><?php endforeach ?></ul>
        <a href="<?= $this->url('panel.licenses') ?>"><?= $this->te('panel.see_licenses') ?> →</a>
      </section>

      <section class="card">
        <h2><?= $this->te('panel.recent') ?></h2>
        <?php if ($statement): ?>
          <ul class="ledger-mini">
          <?php foreach ($statement as $r): ?><li><span><?= $this->e($this->ledgerLabel($r)) ?></span><strong class="<?= $r['amount_cents'] < 0 ? 'neg' : 'pos' ?>"><?= $this->money($r['amount_cents']) ?></strong></li><?php endforeach ?>
          </ul>
        <?php else: ?>
          <p class="muted"><?= $this->te('panel.no_moves') ?></p>
        <?php endif ?>
        <a href="<?= $this->url('panel.ledger') ?>"><?= $this->te('panel.see_ledger') ?> →</a>
      </section>
    </div>

    <section class="card">
      <h2><?= $this->te('panel.next_steps') ?></h2>
      <ol class="checklist">
        <li class="<?= $p['deliveries'] > 0 ? 'done' : '' ?>"><?= $this->te('panel.step_job') ?></li>
        <li class="<?= in_array('CE', array_column($owned, 'code'), true) ? 'done' : '' ?>"><?= $this->te('panel.step_ce') ?></li>
        <li class="<?= in_array('CAP', array_column($owned, 'code'), true) ? 'done' : '' ?>"><?= $this->te('panel.step_cap') ?></li>
        <li class="<?= $p['stage'] !== 'employee' ? 'done' : '' ?>"><?= $this->te('panel.step_self') ?></li>
      </ol>
      <p class="muted small"><?= $dlcs ? $this->te('panel.dlcs_synced', ['n' => count($dlcs)]) : $this->te('panel.dlcs_pending') ?></p>
    </section>
  </div>
</div>
