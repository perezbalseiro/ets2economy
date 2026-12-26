<?php
use Ets2Economy\Domain\Economy;
use Ets2Economy\Domain\JobBoard;

/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('panel.home') . ' · ETS2 Economy'];
$p = $this->player;
$owned = array_values(array_filter($licenses, static fn ($l) => $l['owned']));
?>
<div class="wrap panel">
  <div class="panel__main">
    <?php foreach ($loans as $l): if ((int) $l['overdue_n'] === 0) { continue; } ?>
    <p class="notice"><strong><?= $this->e($l['vehicle_name']) ?>:</strong> <?= $this->te('bank.status.overdue', ['n' => (int) $l['overdue_n']]) ?>. <a href="<?= $this->url('panel.loan', ['slug' => $l['id']]) ?>"><?= $this->te('bank.see') ?> →</a></p>
    <?php endforeach ?>
    <div class="grid grid--kpi">
      <div class="kpi"><span><?= $this->te('panel.cash') ?></span><strong class="<?= $cash < 0 ? 'neg' : '' ?>"><?= $this->money($cash) ?></strong></div>
      <div class="kpi"><span><?= $this->te('panel.location') ?></span><strong><?= $this->e($this->name($city)) ?></strong><small class="muted"><?= $this->e($this->name($city, 'country')) ?></small></div>
      <div class="kpi"><span><?= $this->te('panel.km') ?></span><strong><?= $this->num($p['driven_km']) ?> km</strong></div>
      <div class="kpi"><span><?= $this->te('panel.deliveries') ?></span><strong><?= $this->num($p['deliveries']) ?></strong></div>
    </div>

    <?php foreach (['uninsured' => $uninsured, 'claims' => $openClaims] as $what => $n): if ($n > 0): ?>
    <p class="notice"><?= $this->te('ins.notice_' . $what, ['n' => $n]) ?> <a href="<?= $this->url('panel.insurance') ?>"><?= $this->te('ins.go') ?> →</a></p>
    <?php endif; endforeach ?>

    <div class="split">
    <div>
      <section class="card">
        <h2><?= $this->icon('panel.jobs') ?><?= $this->te('panel.current_job') ?></h2>
        <?php if ($job): ?>
          <p class="route"><strong><?= $this->e($this->name($job, 'from_name')) ?></strong> → <strong><?= $this->e($this->name($job, 'to_name')) ?></strong></p>
          <p class="muted"><?= $this->e($this->name($job, 'cargo_name')) ?> · <?= $this->num($job['distance_km']) ?> km · <?= $this->money(Economy::pay((int) $job['reward_cents'], JobBoard::ownTruck($p))) ?></p>
          <p class="muted small"><?= $this->te('jobs.deadline') ?>: <?= $this->e($this->i18n->gameTime((int) $job['deadline_game_time_min'])) ?></p>
          <a class="btn btn--small" href="<?= $this->url('panel.jobs') ?>"><?= $this->te('panel.see_job') ?></a>
        <?php else: ?>
          <p class="muted"><?= $this->te('panel.no_job', ['city' => $this->name($city)]) ?></p>
          <a class="btn btn--small" href="<?= $this->url('panel.jobs') ?>"><?= $this->te('panel.find_jobs') ?></a>
        <?php endif ?>
      </section>

    <section class="card">
      <p class="eyebrow"><?= $this->te('career.eyebrow') ?></p>
      <h2><?= $this->te('career.title', ['stage' => $this->t('stage.' . $p['stage'])]) ?></h2>
      <p class="muted small"><?= $this->te('career.lead') ?></p>
      <div class="tracks">
        <?php $licName = array_column(array_map(fn ($x) => ['c' => $x['code'], 'n' => $this->name($x)], $licenses), 'n', 'c');
        foreach ($licenses as $i => $l): if ($l['code'] === \Ets2Economy\Domain\Licenses::START) { continue; }
            $min = max(1, (int) $l['min_km']);
            $pct = $l['owned'] ? 100 : (int) floor(min(1, (int) $p['driven_km'] / $min) * 100);
            if (!$l['owned'] && (int) $l['min_km'] === 0) { $pct = $l['blocked_by'] ? 0 : 100; } ?>
        <article class="track track--<?= $i % 4 ?>">
          <h3><?= $this->e($this->name($l)) ?></h3>
          <p class="track__state"><?= $l['owned'] ? $this->te('lic.owned') : ($l['blocked_by'] === 'requires' ? $this->te('lic.blocked_requires', ['code' => $licName[$l['requires']] ?? $l['requires']]) : ($pct >= 100 ? $this->te('career.ready') : $this->te('career.in_progress'))) ?></p>
          <div class="bar"><span style="width: <?= $pct ?>%"></span></div>
          <p class="muted small"><?= (int) $l['min_km'] > 0 ? $this->num(min((int) $p['driven_km'], (int) $l['min_km'])) . ' / ' . $this->num($l['min_km']) . ' km' : $this->te('career.no_km') ?><?= (float) $l['price_eur'] > 0 && !$l['owned'] ? ' · ' . $this->money((int) round($l['price_eur'] * 100)) : '' ?></p>
        </article>
        <?php endforeach ?>
      </div>
    </section>

    <?php if ($feed): ?>
    <section>
      <p class="eyebrow"><?= $this->te('feed.mine') ?></p>
      <?= $this->include('partials/feed', ['feed' => $feed]) ?>
    </section>
    <?php endif ?>
    </div>
    <aside>
      <section class="card">
        <h2><?= $this->icon('transfer') ?><?= $this->te('panel.recent') ?></h2>
        <?php if ($statement): ?>
          <ul class="ledger-mini">
          <?php foreach ($statement as $r): ?><li><span><?= $this->e($this->ledgerLabel($r)) ?></span><strong class="<?= $r['amount_cents'] < 0 ? 'neg' : 'pos' ?>"><?= $this->money($r['amount_cents']) ?></strong></li><?php endforeach ?>
          </ul>
        <?php else: ?>
          <p class="muted"><?= $this->te('panel.no_moves') ?></p>
        <?php endif ?>
        <a href="<?= $this->url('panel.ledger') ?>"><?= $this->te('panel.see_ledger') ?> →</a>
      </section>
      <section class="card">
        <h2><?= $this->icon('pin') ?><?= $this->te('panel.home_city') ?></h2>
        <p><strong><?= $this->e($this->name($home)) ?></strong> <span class="muted">· <?= $this->e($this->name($home, 'country')) ?></span></p>
        <?php if ($home['code'] !== $city['code']): ?>
          <p class="muted"><?= $this->te('panel.away_from_home') ?></p>
          <a class="btn btn--small btn--ghost" href="<?= $this->url('panel.travel') ?>"><?= $this->te('travel.go_home') ?></a>
        <?php else: ?>
          <p class="muted"><?= $this->te('panel.at_home') ?></p>
        <?php endif ?>
      </section>
      <section class="card">
        <h2><?= $this->icon('panel.licenses') ?><?= $this->te('panel.licenses') ?></h2>
        <ul class="chips"><?php foreach ($owned as $l): ?><li class="chip chip--on"><?= $this->e($this->name($l)) ?></li><?php endforeach ?></ul>
        <a href="<?= $this->url('panel.licenses') ?>"><?= $this->te('panel.see_licenses') ?> →</a>
      </section>
    <section class="card">
      <h2><?= $this->icon('check') ?><?= $this->te('panel.next_steps') ?></h2>
      <ol class="checklist">
        <li class="<?= $p['driven_km'] > 0 ? 'done' : '' ?>"><?= $this->te('panel.step_intro') ?></li>
        <li class="<?= $p['deliveries'] > 0 ? 'done' : '' ?>"><?= $this->te('panel.step_job') ?></li>
        <li class="<?= in_array('CE', array_column($owned, 'code'), true) ? 'done' : '' ?>"><?= $this->te('panel.step_ce') ?></li>
        <li class="<?= $p['stage'] !== 'employee' ? 'done' : '' ?>"><?= $this->te('panel.step_self') ?></li>
      </ol>
      <p class="muted small"><?= $dlcs ? $this->te('panel.dlcs_synced', ['n' => count($dlcs)]) : $this->te('panel.dlcs_pending') ?></p>
    </section>
    </aside>
    </div>
  </div>
</div>
