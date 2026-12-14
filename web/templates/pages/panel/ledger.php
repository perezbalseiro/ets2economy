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
    <div class="kpi kpi--wide"><span><?= $this->te('panel.cash') ?></span><strong class="<?= $cash < 0 ? 'neg' : '' ?>"><?= $this->money($cash) ?></strong></div>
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
