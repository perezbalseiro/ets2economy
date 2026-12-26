<?php
/** @var \Ets2Economy\Web\View $this */
/** @var array $owners */ /** @var array $assets */ /** @var array $evolution */ /** @var array $summary */ /** @var array $moves */ /** @var array $investments */ /** @var array $loans */
$this->meta = ['title' => $this->t('panel.bank') . ' · ETS2 Economy'];
$sum = static fn (string ...$kinds): int => array_sum(array_map(static fn (array $o) => array_sum(array_intersect_key($o['balances'], array_flip($kinds))), $owners));
$money = $sum('cash', 'savings', 'deposit', 'fund');
$debt = -$sum('card', 'loan');
$worth = $money + array_sum($assets) - $debt;
$accounts = $this->url('panel.bank.accounts');
$both = count($owners) > 1;
$without = array_filter($owners, static fn (array $o) => !$o['terms']);
?>
<div class="wrap panel">
  <div class="panel__main">
    <header class="row-head"><h1><?= $this->icon('panel.bank') ?><?= $this->te('panel.bank') ?></h1></header>
    <?= $this->include('partials/bank_tabs') ?>
    <?php if ($without): ?>
    <p class="notice"><?= $this->te('bk.choose_note') ?> <a href="<?= $this->url('banks') ?>"><?= $this->te('bk.choose') ?> →</a></p>
    <?php endif ?>
    <div class="grid grid--kpi">
      <div class="kpi"><span><?= $this->te('bk.worth') ?></span><strong><?= $this->money($worth) ?></strong><small class="muted"><?= $this->te('bk.worth_help') ?></small></div>
      <div class="kpi"><span><?= $this->te('bk.money') ?></span><strong><?= $this->money($money) ?></strong><small class="muted"><?= $this->te('bk.money_help') ?></small></div>
      <div class="kpi"><span><?= $this->te('bk.assets') ?></span><strong><?= $this->money(array_sum($assets)) ?></strong><small class="muted"><?= $this->te('bk.assets_help') ?></small></div>
      <div class="kpi"><span><?= $this->te('bk.debt') ?></span><strong><?= $this->money($debt) ?></strong><small class="muted"><?= $this->te('bk.debt_help') ?></small></div>
    </div>
    <div class="bk-grid">
      <div class="bk-col">
        <?php foreach ($owners as $scope => $o): $t = $o['terms']; ?>
        <section class="card">
          <h2><?= $this->icon($scope === 'company' ? 'panel.garages' : 'wallet') ?><?= $this->te('bk.accounts_of.' . $scope) ?></h2>
          <p class="small"><?= $this->e($o['name']) ?> · <?php if ($t): ?><a href="<?= $this->url('bank', ['slug' => $t['code']]) ?>"><?= $this->e($t['name']) ?></a><?php else: ?><a href="<?= $this->url('banks') ?>"><?= $this->te('bk.choose') ?></a><?php endif ?></p>
          <?= $this->include('partials/bank_card', ['kind' => 'cash', 'o' => $o, 'amount' => $o['balances']['cash'], 'note' => $t && $t['checking'] > 0 ? $this->t('bk.earns', ['n' => $this->num($t['checking'] / 100, 2)]) : $this->t('bk.earns_nothing'),
              'links' => $both ? [[$accounts . '#transfer', 'transfer', $this->t('bk.transfer')]] : []]) ?>
          <?php if ($t): ?>
          <?= $this->include('partials/bank_card', ['kind' => 'savings', 'o' => $o, 'amount' => $o['balances']['savings'], 'note' => $this->t('bk.earns', ['n' => $this->num($t['savings'] / 100, 2)]),
              'links' => [["{$accounts}#{$scope}-savings", 'deposit', $this->t('bk.save')], ["{$accounts}#{$scope}-savings", 'withdraw', $this->t('bk.unsave')]]]) ?>
          <?php if ($o['card']): ?>
          <?= $this->include('partials/bank_card', ['kind' => 'card', 'o' => $o, 'amount' => (int) $o['card']['limit_cents'] - $o['card']['debt'],
              'note' => $o['card']['missed'] ? $this->t('bk.card_blocked') : $this->t('bk.card_used', ['used' => $this->money($o['card']['debt']), 'limit' => $this->money($o['card']['limit_cents'])]),
              'links' => [["{$accounts}#{$scope}-card", 'card', $this->t('bk.card_manage')]]]) ?>
          <?php else: ?>
          <a class="btn btn--small btn--ghost" href="<?= "{$accounts}#{$scope}-card" ?>"><?= $this->icon('card') ?><span><?= $this->te('bk.card_ask') ?></span></a>
          <?php endif; endif ?>
        </section>
        <?php endforeach ?>
      </div>
      <div class="bk-col">
        <section class="card">
          <h2><?= $this->icon('trend') ?><?= $this->te('bk.evolution_t') ?></h2>
          <?= $this->include('partials/bank_evolution', ['evolution' => $evolution]) ?>
        </section>
        <section class="card">
          <h2><?= $this->icon('transfer') ?><?= $this->te('bk.flow_t') ?></h2>
          <div class="bk-inout"><p><strong class="pos">+<?= $this->money($summary['total_in']) ?></strong><small class="muted"><?= $this->te('bk.income_month') ?></small></p><p><strong class="neg"><?= $this->money(-$summary['total_out']) ?></strong><small class="muted"><?= $this->te('bk.spending_month') ?></small></p></div>
          <?= $this->include('partials/bank_flow', ['months' => $evolution['months']]) ?>
          <h3><?= $this->te('bk.top_spending') ?></h3>
          <?= $this->include('partials/bank_breakdown', ['rows' => array_slice($summary['out'], 0, 5, true), 'total' => $summary['total_out'], 'side' => 'out', 'query' => null]) ?>
          <a class="btn btn--small btn--ghost" href="<?= $this->url('panel.bank.summary') ?>"><?= $this->icon('panel.ledger') ?><span><?= $this->te('bk.see_summary') ?></span></a>
        </section>
        <section class="card">
          <h2><?= $this->icon('star') ?><?= $this->te('bk.quick') ?></h2>
          <div class="actions-grid">
            <a class="action tone--ok" href="<?= $accounts ?>"><?= $this->icon('deposit') ?><span><?= $this->te('bk.save') ?></span></a>
            <a class="action tone--blue" href="<?= $this->url('panel.bank.loans') ?>#simulator"><?= $this->icon('calculator') ?><span><?= $this->te('bk.ask_loan') ?></span></a>
            <a class="action tone--purple" href="<?= $this->url('panel.bank.invest') ?>"><?= $this->icon('trend') ?><span><?= $this->te('bk.invest') ?></span></a>
            <a class="action tone--accent" href="<?= $this->url('banks') ?>"><?= $this->icon('panel.bank') ?><span><?= $this->te('bk.compare') ?></span></a>
          </div>
        </section>
      </div>
      <div class="bk-col">
        <section class="card">
          <h2><?= $this->icon('handshake') ?><?= $this->te('bk.loans_t') ?></h2>
          <?php foreach ($loans as $l): ?><?= $this->include('partials/loan_bar', ['loan' => $l]) ?><?php endforeach ?>
          <?php if (!$loans): ?><p class="muted"><?= $this->te('bk.no_loans') ?></p><?php endif ?>
          <a class="btn btn--small btn--ghost" href="<?= $this->url('panel.bank.loans') ?>#simulator"><?= $this->icon('plus') ?><span><?= $this->te('bk.ask_loan') ?></span></a>
        </section>
        <section class="card">
          <h2><?= $this->icon('coins') ?><?= $this->te('bk.invest_t') ?></h2>
          <?php if ($investments): ?><ul class="bk-cats"><?php foreach ($investments as $i): $gain = $i['value_cents'] - $i['amount_cents']; ?>
            <li><span class="bk-ico"><?= $this->icon($i['product'] === 'deposit' ? 'lock' : 'trend') ?></span><span><?= $this->te('bk.product.' . $i['product']) ?></span><strong><?= $this->money($i['value_cents']) ?></strong>
              <small class="<?= $gain < 0 ? 'neg' : 'pos' ?>"><?= $i['product'] === 'deposit' ? $this->num($i['rate_bp'] / 100, 2) . ' %' : ($gain >= 0 ? '+' : '') . $this->num($gain / max(1, $i['amount_cents']) * 100, 1) . ' %' ?></small></li>
          <?php endforeach ?></ul><?php else: ?><p class="muted"><?= $this->te('bk.no_invest') ?></p><?php endif ?>
          <a class="btn btn--small btn--ghost" href="<?= $this->url('panel.bank.invest') ?>"><?= $this->icon('plus') ?><span><?= $this->te('bk.invest') ?></span></a>
        </section>
        <section class="card">
          <h2><?= $this->icon('list') ?><?= $this->te('bk.moves_t') ?></h2>
          <?php if ($moves): ?><?= $this->include('partials/bank_moves', ['rows' => $moves, 'both' => $both]) ?><?php else: ?><p class="muted"><?= $this->te('panel.no_moves') ?></p><?php endif ?>
          <div class="actions"><a class="btn btn--small btn--ghost" href="<?= $this->url('panel.ledger') ?>"><?= $this->icon('list') ?><span><?= $this->te('bk.see_all') ?></span></a>
            <a class="btn btn--small btn--ghost" href="<?= $this->url('panel.ledger') ?>?export=csv"><?= $this->icon('download') ?><span><?= $this->te('bk.export') ?></span></a></div>
        </section>
      </div>
    </div>
  </div>
</div>
