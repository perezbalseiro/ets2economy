<?php
use Ets2Economy\Domain\Economy;

/** @var \Ets2Economy\Web\View $this */ /** @var array $company */ /** @var array $hq */ /** @var array $wallets */ /** @var array $month */ /** @var list<array> $months */ /** @var list<array> $statement */
$this->meta = ['title' => $this->t('panel.company') . ' · ETS2 Economy'];
$sign = static fn (int $cents): string => $cents < 0 ? 'neg' : 'pos';
$due = intdiv(max(0, $month['result']) * (int) $company['profit_share_pct'], 100);
?>
<div class="wrap panel">
  <div class="panel__main">
    <header class="row-head">
      <h1><?= $this->e($company['name']) ?></h1>
      <p class="muted"><?= $this->te('co.lead', ['city' => $this->name($hq), 'date' => $this->i18n->gameTime((int) $company['founded_game_min'])]) ?>
        <a href="<?= $this->url('company', ['slug' => $company['slug']]) ?>"><?= $this->te('co.public') ?></a> · <a href="<?= $this->url('companies') ?>"><?= $this->te('co.ranking') ?></a></p>
    </header>
    <div class="grid grid--kpi">
      <?php foreach (['company', 'personal'] as $scope): $balance = $wallets[$scope]['balance']; ?>
      <div class="kpi"><span><?= $this->te('wallet.' . $scope) ?></span><strong class="<?= $balance < 0 ? 'neg' : '' ?>"><?= $this->money($balance) ?></strong></div>
      <?php endforeach ?>
      <div class="kpi"><span><?= $this->te('co.month_result') ?></span><strong class="<?= $sign($month['result']) ?>"><?= $this->money($month['result']) ?></strong></div>
    </div>
    <section class="card">
      <h2><?= $this->icon('trend') ?><?= $this->te('co.month_t') ?></h2>
      <dl class="kv kv--row">
        <div><dt><?= $this->te('co.month_in') ?></dt><dd class="pos"><?= $this->money($month['in']) ?></dd></div>
        <div><dt><?= $this->te('co.month_out') ?></dt><dd class="neg"><?= $this->money($month['out']) ?></dd></div>
      </dl>
      <p><?= $this->te('co.month_next', ['date' => $this->i18n->gameTime((int) $company['month_start_min'] + Economy::MONTH_MIN), 'amount' => $this->money($due)]) ?></p>
    </section>
    <div class="grid grid--2">
      <form class="card form" method="post"><?= $this->csrf() ?>
        <h2><?= $this->icon('percent') ?><?= $this->te('co.shares_t') ?></h2>
        <input type="hidden" name="action" value="shares">
        <?= $this->include('partials/company_shares', ['driver' => $company['driver_share_pct'], 'profit' => $company['profit_share_pct']]) ?>
        <button class="btn btn--small" type="submit"><?= $this->te('settings.save') ?></button>
      </form>
      <form class="card form" method="post"><?= $this->csrf() ?>
        <h2><?= $this->icon('transfer') ?><?= $this->te('co.transfer_t') ?></h2>
        <p><?= $this->te('co.transfer_help') ?></p>
        <input type="hidden" name="action" value="transfer">
        <label><?= $this->te('co.transfer_dir') ?>
          <select name="direction">
            <?php foreach (['company', 'personal'] as $scope): ?><option value="<?= $scope ?>"<?= $this->old('direction') === $scope ? ' selected' : '' ?>><?= $this->te('wallet.' . $scope) ?></option><?php endforeach ?>
          </select>
        </label>
        <label><?= $this->te('co.amount') ?>
          <input name="amount" value="<?= $this->old('amount') ?>" required inputmode="decimal" maxlength="15">
        </label>
        <button class="btn btn--small" type="submit"><?= $this->te('co.transfer') ?></button>
      </form>
    </div>
    <section class="card">
      <h2><?= $this->icon('list') ?><?= $this->te('co.months_t') ?></h2>
      <?php if ($months): ?>
      <div class="table-wrap"><table>
        <thead><tr><th><?= $this->te('co.months_end') ?></th><th class="num"><?= $this->te('co.months_result') ?></th><th class="num"><?= $this->te('co.months_paid') ?></th></tr></thead>
        <tbody><?php foreach ($months as $m): ?>
          <tr><td class="muted small"><?= $this->e($this->i18n->gameTime((int) $m['ends_min'])) ?></td><td class="num <?= $sign((int) $m['result_cents']) ?>"><?= $this->money($m['result_cents']) ?></td><td class="num"><?= $this->money($m['paid_cents']) ?></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
      <?php else: ?><p class="empty"><?= $this->te('co.months_empty') ?></p><?php endif ?>
    </section>
    <section class="card">
      <h2><?= $this->icon('coins') ?><?= $this->te('co.moves_t') ?></h2>
      <div class="table-wrap"><table>
        <thead><tr><th><?= $this->te('ledger.date') ?></th><th><?= $this->te('ledger.concept') ?></th><th class="num"><?= $this->te('ledger.amount') ?></th></tr></thead>
        <tbody><?php foreach ($statement as $r): ?>
          <tr><td class="muted small"><?= $this->e($this->i18n->gameTime((int) $r['game_time_min'])) ?></td><td><?= $this->e($this->ledgerLabel($r)) ?></td><td class="num <?= $sign((int) $r['amount_cents']) ?>"><?= $this->money($r['amount_cents']) ?></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
    </section>
  </div>
</div>
