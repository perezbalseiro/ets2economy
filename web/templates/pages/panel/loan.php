<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\Loans;

$this->meta = ['title' => $loan['vehicle_name'] . ' · ' . $this->t('panel.bank') . ' · ETS2 Economy'];
$cash = (int) $loan['cash_cents'];
?>
<div class="wrap panel">
  <div class="panel__main">
    <header class="row-head">
      <p class="muted small"><a href="<?= $this->url('panel.bank.loans') ?>">← <?= $this->te('bk.tab.panel.bank.loans') ?></a></p>
      <h1><?= $this->e($loan['vehicle_name']) ?></h1>
      <p><?= $this->include('partials/loan_status', ['loan' => $loan]) ?></p>
    </header>
    <?php if ($loan['status'] === 'claim'): ?><p class="notice"><?= $this->te('bank.claim_note', ['value' => $this->money($loan['seized_cents'])]) ?></p>
    <?php elseif ($loan['held_game_min'] !== null && $loan['status'] === 'active'): ?><p class="notice"><?= $this->te('bank.held_note', ['n' => Loans::SEIZE_AFTER]) ?></p>
    <?php elseif ((int) $loan['overdue_n'] > 0): ?><p class="notice"><?= $this->te('bank.overdue_note', ['n' => Loans::SEIZE_AFTER]) ?></p><?php endif ?>
    <div class="grid grid--kpi">
      <div class="kpi"><span><?= $this->te('bank.left') ?></span><strong><?= $this->money($loan['left_cents']) ?></strong></div>
      <div class="kpi"><span><?= $this->te('bank.quota') ?></span><strong><?= $loan['status'] === 'paid' ? '—' : $this->money($loan['quota_cents']) ?></strong></div>
      <div class="kpi"><span><?= $this->te('bank.next') ?></span><strong><?= $loan['next_due'] !== null ? $this->e($this->i18n->gameTime((int) $loan['next_due'])) : '—' ?></strong></div>
      <div class="kpi"><span><?= $this->te('bank.left_n') ?></span><strong><?= (int) $loan['left_n'] ?></strong></div>
    </div>
    <div class="grid grid--2">
      <section class="card">
        <h2><?= $this->te('bank.contract_t') ?></h2>
        <dl class="kv">
          <?php if ($loan['bank_code']): ?><div><dt><?= $this->te('bk.bank') ?></dt><dd><a href="<?= $this->url('bank', ['slug' => $loan['bank_code']]) ?>"><?= $this->e(\Ets2Economy\Domain\Banks::ALL[$loan['bank_code']]['name']) ?></a></dd></div><?php endif ?>
          <div><dt><?= $this->te('bk.account') ?></dt><dd><?= $this->te('wallet.' . ($loan['owner_type'] === 'company' ? 'company' : 'personal')) ?></dd></div>
          <div><dt><?= $this->te($loan['purpose'] === 'pledge' ? 'bk.collateral_value' : 'catalog.price') ?></dt><dd><?= $this->money($loan['price_cents']) ?></dd></div>
          <?php if ($loan['purpose'] === 'purchase'): ?><div><dt><?= $this->te('bank.down') ?></dt><dd><?= $this->money($loan['price_cents'] - $loan['principal_cents']) ?></dd></div><?php endif ?>
          <div><dt><?= $this->te('bank.principal') ?></dt><dd><?= $this->money($loan['principal_cents']) ?></dd></div>
          <div><dt><?= $this->te('bank.rate') ?></dt><dd><?= $this->num($loan['rate_bp'] / 100, 2) ?> %</dd></div>
          <div><dt><?= $this->te('bank.apr') ?></dt><dd><?= $this->num(Loans::apr((int) $loan['principal_cents'], (int) $loan['fee_cents'], (int) $loan['rate_bp'], (int) $loan['months']) * 100, 2) ?> %</dd></div>
          <div><dt><?= $this->te('bank.term') ?></dt><dd><?= $this->te('bank.months', ['n' => $loan['months']]) ?></dd></div>
          <div><dt><?= $this->te('bank.fee') ?></dt><dd><?= $this->money($loan['fee_cents']) ?></dd></div>
          <div><dt><?= $this->te('bank.signed') ?></dt><dd><?= $this->e($this->i18n->gameTime((int) $loan['started_game_min'])) ?></dd></div>
        </dl>
      </section>
      <?php if ($payoff): ?>
      <section class="card">
        <h2><?= $this->te('bank.early_t') ?></h2>
        <dl class="kv">
          <?php foreach (['principal', 'interest', 'late', 'fee'] as $k): if ($payoff[$k] === 0) { continue; } ?><div><dt><?= $this->te('bank.payoff.' . $k) ?></dt><dd><?= $this->money($payoff[$k]) ?></dd></div><?php endforeach ?>
          <div><dt><strong><?= $this->te('bank.payoff.total') ?></strong></dt><dd><strong><?= $this->money($payoff['total']) ?></strong></dd></div>
        </dl>
        <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="cancel">
          <button class="btn btn--small" type="submit"<?= $cash < $payoff['total'] ? ' disabled' : '' ?>><?= $this->te('bank.cancel') ?></button>
          <?php if ($cash < $payoff['total']): ?><span class="muted small"><?= $this->te('market.cash', ['cash' => $this->money($cash)]) ?></span><?php endif ?>
        </form>
        <?php if ($loan['status'] === 'active' && (int) $loan['overdue_n'] === 0): ?>
        <details class="sell">
          <summary class="btn btn--small btn--ghost"><?= $this->te('bank.amortize') ?></summary>
          <form class="form" method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="amortize">
            <label><?= $this->te('bank.amount') ?><input name="amount" inputmode="decimal" required><small><?= $this->te('bank.amount_help', ['min' => $this->money(Loans::MIN_EARLY_CENTS)]) ?></small></label>
            <label><?= $this->te('bank.mode') ?><select name="mode"><option value="quota"><?= $this->te('bank.mode_quota') ?></option><option value="term"><?= $this->te('bank.mode_term') ?></option></select></label>
            <button class="btn btn--small" type="submit"><?= $this->te('bank.amortize') ?></button>
          </form>
        </details>
        <?php endif ?>
      </section>
      <?php endif ?>
    </div>
    <section class="card">
      <h2><?= $this->te('bank.schedule_t') ?></h2>
      <div class="table-wrap"><table>
        <thead><tr><th>#</th><th><?= $this->te('bank.due') ?></th><th class="num"><?= $this->te('bank.capital') ?></th><th class="num"><?= $this->te('bank.interest') ?></th><th class="num"><?= $this->te('bank.quota') ?></th><th></th></tr></thead>
        <tbody><?php foreach ($rows as $r): ?>
          <tr><td><?= (int) $r['n'] ?></td><td class="muted small"><?= $this->e($this->i18n->gameTime((int) $r['due_game_min'])) ?></td><td class="num"><?= $this->money($r['principal_cents']) ?></td><td class="num"><?= $this->money($r['interest_cents']) ?></td><td class="num"><?= $this->money($r['principal_cents'] + $r['interest_cents']) ?></td>
            <td><?php if ($r['missed']): ?><span class="tag tag--bad"><?= $this->te($r['paid_game_min'] === null ? 'bank.row.missed' : 'bank.row.late') ?></span><?php elseif ($r['paid_game_min'] !== null): ?><span class="tag tag--done"><?= $this->te('bank.row.paid') ?></span><?php endif ?></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
    </section>
  </div>
</div>
