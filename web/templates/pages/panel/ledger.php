<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('panel.ledger') . ' · ETS2 Economy'];
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main">
    <?= $this->include('partials/player_bar') ?>
    <header class="row-head">
      <h1><?= $this->te('panel.ledger') ?></h1>
      <p class="muted"><?= $this->te('ledger.lead') ?></p>
    </header>
    <div class="grid grid--kpi">
      <div class="kpi"><span><?= $this->te('panel.cash') ?></span><strong class="<?= $cash < 0 ? 'neg' : 'pos' ?>"><?= $this->money($cash) ?></strong></div>
      <div class="kpi"><span><?= $this->te('ledger.in7') ?></span><strong class="pos">+<?= $this->money($in7) ?></strong></div>
      <div class="kpi"><span><?= $this->te('ledger.out7') ?></span><strong class="neg"><?= $this->money($out7) ?></strong></div>
    </div>
    <?php if (count($series) > 1):
        $min = min($series); $max = max($series); $span = max(1, $max - $min); $n = count($series) - 1;
        $pts = [];
        foreach ($series as $i => $val) { $pts[] = round($i / $n * 600, 1) . ',' . round(150 - ($val - $min) / $span * 130 - 10, 1); } ?>
    <section class="card">
      <h2><?= $this->te('ledger.chart') ?></h2>
      <svg class="chart" viewBox="0 0 600 150" preserveAspectRatio="none" role="img" aria-label="<?= $this->te('ledger.chart') ?>">
        <polyline points="0,150 <?= implode(' ', $pts) ?> 600,150" class="chart__area"/>
        <polyline points="<?= implode(' ', $pts) ?>" class="chart__line"/>
      </svg>
      <p class="muted small"><?= $this->te('ledger.chart_range', ['min' => $this->money($min), 'max' => $this->money($max)]) ?></p>
    </section>
    <?php endif ?>
    <?php if ($rows): ?>
    <div class="table-wrap"><table>
      <thead><tr><th><?= $this->te('ledger.date') ?></th><th><?= $this->te('ledger.concept') ?></th><th class="num"><?= $this->te('ledger.amount') ?></th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?>
        <tr><td class="muted small"><?= $r['game_time_min'] !== null ? $this->e($this->i18n->gameTime((int) $r['game_time_min'])) : '—' ?></td><td><?= $this->e($this->ledgerLabel($r)) ?></td><td class="num <?= $r['amount_cents'] < 0 ? 'neg' : 'pos' ?>"><?= $this->money($r['amount_cents']) ?></td></tr>
      <?php endforeach ?></tbody>
    </table></div>
    <?php else: ?><p class="empty"><?= $this->te('panel.no_moves') ?></p><?php endif ?>
  </div>
</div>
