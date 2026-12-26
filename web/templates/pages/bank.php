<?php
/** @var \Ets2Economy\Web\View $this */ /** @var string $code */ /** @var array $terms */ /** @var array $base */ /** @var array $city */ /** @var array $mine */ /** @var array $owners */
use Ets2Economy\Domain\Banks;
use Ets2Economy\Domain\Loans;

$name = $terms['player']['name'];
$this->meta = ['title' => $this->t('bk.bank_title', ['name' => $name]), 'description' => $this->t("bank.{$code}.best"),
    'jsonld' => [$this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('bk.tab.banks'), $this->url('banks')], [$name, $this->url('bank', ['slug' => $code])]])]];
$rate = fn (int $bp): string => $this->num($bp / 100, 2) . ' %';
$demand = $terms['player']['demand'];
$rows = [
    'checking' => fn (array $t) => $rate($t['checking']), 'savings' => fn (array $t) => $rate($t['savings']), 'savings_cap' => fn (array $t) => $this->money($t['savings_cap']),
    'deposit3' => fn (array $t) => $rate($t['deposits'][3]), 'deposit6' => fn (array $t) => $rate($t['deposits'][6]), 'deposit12' => fn (array $t) => $rate($t['deposits'][12]),
    'loan' => fn (array $t) => $rate(Banks::loanRange($t)[0]) . ' – ' . $rate(Banks::loanRange($t)[1]), 'debt' => fn (array $t) => $this->money($t['debt']),
    'down' => fn (array $t) => $this->num(Loans::downRate(false, $t) * 100) . ' % / ' . $this->num(Loans::downRate(true, $t) * 100) . ' %', 'max_months' => fn (array $t) => $this->t('bank.months', ['n' => $t['max_months']]),
    'opening' => fn (array $t) => $this->num($t['opening'] * 100, 2) . ' %', 'early' => fn (array $t) => $this->num($t['early'] * 100, 1) . ' %', 'card' => fn (array $t) => $this->money($t['card']), 'card_rate' => fn (array $t) => $rate($t['card_rate']),
    'fee' => fn (array $t) => $this->money($t['fee']), 'fund_fee' => fn (array $t) => $rate($t['fund_fee']), 'deliveries' => fn (array $t) => (string) $t['deliveries'],
];
?>
<div class="wrap" style="--bank:<?= $terms['player']['colour'] ?>">
  <?php if ($this->player): ?><div class="bk-top"><?= $this->include('partials/bank_tabs') ?></div><?php endif ?>
  <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <a href="<?= $this->url('banks') ?>"><?= $this->te('bk.tab.banks') ?></a> / <span><?= $this->e($name) ?></span></nav>
  <header class="bk-hero">
    <?= $this->include('partials/bank_logo', ['code' => $code]) ?>
    <div><h1><?= $this->e($name) ?></h1><p class="bk-bank__motto"><?= $this->te("bank.{$code}.motto") ?></p>
      <p><?= $this->te('bk.based', ['year' => $terms['player']['founded']]) ?> <a href="<?= $this->url('city', ['slug' => $city['slug']]) ?>"><?= $this->e($this->name($city)) ?></a>, <?= $this->e($this->name($city, 'country')) ?> · <?= $this->te('bk.clients_n', ['n' => $this->num($terms['player']['clients'])]) ?></p></div>
  </header>
  <div class="split">
    <div>
      <section class="card"><h2><?= $this->te('bk.about') ?></h2><p><?= $this->te("bank.{$code}.about") ?></p></section>
      <section class="card">
        <h2><?= $this->icon('percent') ?><?= $this->te('bk.conditions') ?></h2>
        <div class="table-wrap bk-table"><table>
          <thead><tr><th></th><th class="num"><?= $this->te('bk.seg.player') ?></th><th class="num"><?= $this->te('bk.seg.company') ?></th></tr></thead>
          <tbody><?php foreach ($rows as $k => $cell): ?><tr><td><?= $this->te('bk.t.' . $k) ?></td><?php foreach (['player', 'company'] as $seg): $now = $cell($terms[$seg]); $was = $cell($base[$seg]); ?><td class="num bk-cell"><?= $this->e($now) ?><?php if ($now !== $was): ?><small class="muted"><?= $this->te('bk.usual', ['v' => $was]) ?></small><?php endif ?></td><?php endforeach ?></tr><?php endforeach ?></tbody>
        </table></div>
        <p class="small"><?= $this->te('bk.conditions_note') ?></p>
      </section>
    </div>
    <aside>
      <section class="card">
        <h2><?= $this->icon('star') ?><?= $this->te('bk.best_t') ?></h2><p><?= $this->te("bank.{$code}.best") ?></p>
        <ul class="chips"><?php foreach ($terms['player']['funds'] as $f): ?><li class="chip"><?= $this->te('bk.product.' . $f) ?></li><?php endforeach ?></ul>
      </section>
      <section class="card">
        <h2><?= $this->icon('users') ?><?= $this->te('bk.demand_t') ?></h2>
        <p><?= $this->te($demand > 0.05 ? 'bk.demand_high' : ($demand < -0.05 ? 'bk.demand_low' : 'bk.demand_mid')) ?></p>
      </section>
      <section class="card">
        <h2><?= $this->icon('panel.bank') ?><?= $this->te('bk.join_t') ?></h2>
        <?php if (!$owners): ?><a class="btn" href="<?= $this->url('register') ?>"><?= $this->te('nav.register') ?></a><?php endif ?>
        <?php foreach ($owners as $scope => $o): ?>
        <?php if (($mine[$scope] ?? null) === $code): ?><p><span class="tag tag--done"><?= $this->te('bk.is_yours.' . $scope) ?></span></p>
        <?php else: ?><form method="post" action="<?= $this->url('panel.bank.accounts') ?>"><?= $this->csrf() ?><input type="hidden" name="who" value="<?= $scope ?>"><input type="hidden" name="bank" value="<?= $code ?>">
          <button class="btn btn--small" name="action" value="join"><?= $this->icon(isset($mine[$scope]) ? 'transfer' : 'check') ?><span><?= $this->te((isset($mine[$scope]) ? 'bk.move.' : 'bk.join.') . $scope) ?></span></button></form><?php endif ?>
        <?php endforeach ?>
        <p class="small"><?= $this->te('bk.join_note') ?></p>
      </section>
    </aside>
  </div>
  <p class="muted small bk-foot"><?= $this->te('bk.fiction') ?></p>
</div>
