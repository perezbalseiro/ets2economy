<?php
/** @var \Ets2Economy\Web\View $this */ /** @var array $owners */ /** @var string $who */ /** @var string $period */ /** @var array $summary */ /** @var array $evolution */
use Ets2Economy\Domain\Finance;

$this->meta = ['title' => $this->t('bk.tab.panel.bank.summary') . ' · ETS2 Economy'];
$result = $summary['total_in'] - $summary['total_out'];
$query = array_filter(['who' => $who === 'all' ? null : $who]);
?>
<div class="wrap panel">
  <div class="panel__main">
    <header class="row-head"><h1><?= $this->icon('panel.ledger') ?><?= $this->te('bk.tab.panel.bank.summary') ?></h1></header>
    <?= $this->include('partials/bank_tabs') ?>
    <div class="bk-filters">
      <?= $this->include('partials/tabs', ['label' => $this->t('bk.period'), 'sub' => true, 'tabs' => array_map(fn (string $k) => ['url' => $this->url('panel.bank.summary') . '?' . http_build_query(['period' => $k] + $query), 'label' => $this->t('bk.period.' . $k), 'on' => $k === $period], array_keys(Finance::PERIODS))]) ?>
      <?= $this->include('partials/bank_who', ['owners' => $owners, 'who' => $who, 'query' => ['period' => $period]]) ?>
    </div>
    <div class="grid grid--kpi">
      <div class="kpi"><span><?= $this->te('bk.income') ?></span><strong class="pos">+<?= $this->money($summary['total_in']) ?></strong></div>
      <div class="kpi"><span><?= $this->te('bk.spending') ?></span><strong class="neg"><?= $this->money(-$summary['total_out']) ?></strong></div>
      <div class="kpi"><span><?= $this->te('bk.result') ?></span><strong class="<?= $result < 0 ? 'neg' : 'pos' ?>"><?= $result > 0 ? '+' : '' ?><?= $this->money($result) ?></strong></div>
    </div>
    <div class="grid grid--2">
      <section class="card"><h2><?= $this->icon('deposit') ?><?= $this->te('bk.income') ?></h2><?= $this->include('partials/bank_breakdown', ['rows' => $summary['in'], 'total' => $summary['total_in'], 'side' => 'in', 'query' => $query]) ?></section>
      <section class="card"><h2><?= $this->icon('withdraw') ?><?= $this->te('bk.spending') ?></h2><?= $this->include('partials/bank_breakdown', ['rows' => $summary['out'], 'total' => $summary['total_out'], 'side' => 'out', 'query' => $query]) ?></section>
    </div>
    <section class="card">
      <h2><?= $this->icon('transfer') ?><?= $this->te('bk.flow_t') ?></h2>
      <?= $this->include('partials/bank_flow', ['months' => $evolution['months']]) ?>
      <div class="table-wrap"><table>
        <thead><tr><th><?= $this->te('bk.month_col') ?></th><th class="num"><?= $this->te('bk.income') ?></th><th class="num"><?= $this->te('bk.spending') ?></th><th class="num"><?= $this->te('bk.result') ?></th></tr></thead>
        <tbody><?php foreach (array_reverse($evolution['months']) as $m): $r = $m['in'] - $m['out']; ?>
          <tr><td><?= $this->te('bk.month', ['n' => $m['n']]) ?></td><td class="num"><?= $this->money($m['in']) ?></td><td class="num"><?= $this->money(-$m['out']) ?></td><td class="num <?= $r < 0 ? 'neg' : 'pos' ?>"><?= $this->money($r) ?></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
    </section>
    <section class="card">
      <h2><?= $this->icon('trend') ?><?= $this->te('bk.evolution_t') ?></h2>
      <?= $this->include('partials/bank_evolution', ['evolution' => $evolution]) ?>
    </section>
    <p class="muted small"><?= $this->te('bk.summary_note') ?></p>
  </div>
</div>
