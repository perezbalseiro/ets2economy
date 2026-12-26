<?php
use Ets2Economy\Domain\Economy;
use Ets2Economy\Game\Freight;

/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('panel.jobs') . ' · ETS2 Economy'];
?>
<div class="wrap panel panel--full">
  <div class="panel__main">
    <?= $this->include('partials/player_bar') ?>
    <?php if ($job): ?>
    <section class="card card--accent">
      <h2><?= $this->te('panel.current_job') ?></h2>
      <p class="route"><strong><?= $this->e($this->name($job, 'from_name')) ?></strong> → <strong><?= $this->e($this->name($job, 'to_name')) ?></strong></p>
      <dl class="kv kv--row">
        <div><dt><?= $this->te('jobs.cargo') ?></dt><dd><?= $this->e($this->name($job, 'cargo_name')) ?> · <?= $this->num($job['mass_kg'] / 1000, 1) ?> t</dd></div>
        <div><dt><?= $this->te('jobs.distance') ?></dt><dd><?= $this->num($job['distance_km']) ?> km</dd></div>
        <div><dt><?= $this->te('jobs.pay') ?></dt><dd><?= $this->money(Economy::pay((int) $job['reward_cents'], $own)) ?></dd></div>
        <div><dt><?= $this->te('jobs.deadline') ?></dt><dd><?= $this->e($this->i18n->gameTime((int) $job['deadline_game_time_min'])) ?></dd></div>
      </dl>
      <?php $from = Freight::companyName($job['from_company']); $to = Freight::companyName($job['to_company']) ?>
      <?php if ($from && $to): ?><p class="muted"><?= $this->te('jobs.companies', ['from' => $from, 'to' => $to]) ?></p><?php endif ?>
      <p class="muted"><?= $this->te($job['status'] === 'in_progress' ? 'jobs.in_game' : ($own ? 'jobs.drive_own_truck' : 'jobs.drive_in_game')) ?></p>
      <div class="actions">
        <?php if ($simulate): ?>
        <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="simulate">
          <button class="btn" type="submit"><?= $this->te('jobs.simulate') ?></button></form>
        <?php endif ?>
        <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="abandon">
          <button class="btn btn--ghost" type="submit" data-confirm="<?= $this->te('jobs.abandon_confirm') ?>"><?= $this->te('jobs.abandon') ?></button></form>
      </div>
      <?php if ($simulate): ?><p class="muted small"><?= $this->te('jobs.simulate_help', ['time' => $this->i18n->duration($eta)]) ?></p><?php endif ?>
    </section>
    <?php endif ?>

    <header class="row-head">
      <h1><?= $this->te('jobs.h1', ['city' => $this->name($city)]) ?></h1>
      <p class="muted"><?= $this->te('jobs.lead') ?></p>
      <p class="muted small"><?= $this->te($own ? 'jobs.pay_owner' : 'jobs.pay_driver', ['pct' => $this->num(Economy::DRIVER_SHARE * 100)]) ?></p>
    </header>

    <div class="offers">
      <?php foreach ($offers as $o): ?>
      <article class="offer<?= $o['locked'] ? ' offer--locked' : '' ?>">
        <div class="offer__route">
          <strong><?= $this->e($this->name($o, 'to_name')) ?></strong>
          <span class="muted small"><?= $this->num($o['distance_km']) ?> km · <?= $this->e($this->i18n->duration((int) $o['time_allowed_min'])) ?></span>
        </div>
        <div class="offer__cargo">
          <span><?= $this->e($this->name($o, 'cargo_name')) ?></span>
          <span class="muted small"><?= $this->num($o['mass_kg'] / 1000, 1) ?> t · <span class="tag"><?= $this->e($this->name($o, 'license_name')) ?></span> · <?= $this->te('jobs.issuer_' . $o['issuer_type']) ?></span>
        </div>
        <div class="offer__pay">
          <?php $pay = Economy::pay((int) $o['reward_cents'], $own) ?>
          <strong><?= $this->money($pay) ?></strong>
          <span class="muted small"><?= $this->money((int) round($pay / max(1, $o['distance_km']))) ?>/km</span>
        </div>
        <div class="offer__act">
          <?php if ($o['locked']): ?>
            <span class="muted small"><?= $this->te('jobs.locked_' . $o['locked'], ['code' => $this->name($o, 'license_name')]) ?></span>
          <?php elseif (!$job): ?>
            <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="accept"><input type="hidden" name="job" value="<?= (int) $o['id'] ?>">
              <button class="btn btn--small" type="submit"><?= $this->te('jobs.accept') ?></button></form>
          <?php endif ?>
        </div>
      </article>
      <?php endforeach ?>
    </div>
    <p class="muted small"><?= $this->te('jobs.note') ?></p>
  </div>
</div>
