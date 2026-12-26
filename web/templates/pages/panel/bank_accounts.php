<?php
/** @var \Ets2Economy\Web\View $this */ /** @var array $owners */
use Ets2Economy\Domain\Banking;

$this->meta = ['title' => $this->t('bk.tab.panel.bank.accounts') . ' · ETS2 Economy'];
$rate = fn (int $bp): string => $this->num($bp / 100, 2) . ' %';
$form = fn (string $scope, string $action): string => $this->csrf() . '<input type="hidden" name="who" value="' . $scope . '"><input type="hidden" name="action" value="' . $action . '">';
?>
<div class="wrap panel">
  <div class="panel__main">
    <header class="row-head"><h1><?= $this->icon('wallet') ?><?= $this->te('bk.tab.panel.bank.accounts') ?></h1></header>
    <?= $this->include('partials/bank_tabs') ?>
    <?php foreach ($owners as $scope => $o): $t = $o['terms']; $card = $o['card']; ?>
    <section class="bk-owner" id="<?= $scope ?>">
      <header class="bk-owner__head"><?php if ($t): ?><?= $this->include('partials/bank_logo', ['code' => $t['code']]) ?><?php endif ?>
        <div><h2><?= $this->te('wallet.' . $scope) ?> · <?= $this->e($o['name']) ?></h2>
          <p class="muted"><?php if ($t): ?><a href="<?= $this->url('bank', ['slug' => $t['code']]) ?>"><?= $this->e($t['name']) ?></a> · <?= $this->te('bk.next_close', ['date' => $this->i18n->gameTime((int) $t['next_close_min'])]) ?><?php else: ?><?= $this->te('bk.no_bank') ?><?php endif ?></p></div>
        <a class="btn btn--small btn--ghost" href="<?= $this->url('banks') ?>"><?= $this->icon('transfer') ?><span><?= $this->te($t ? 'bk.change' : 'bk.choose') ?></span></a>
      </header>
      <?php if ($t): ?>
      <div class="grid grid--2">
        <section class="card" id="<?= $scope ?>-savings">
          <h3><?= $this->te('bk.kind.savings') ?></h3>
          <dl class="kv">
            <div><dt><?= $this->te('bk.kind.cash') ?> (<?= $rate($t['checking']) ?>)</dt><dd><?= $this->money($o['balances']['cash']) ?></dd></div>
            <div><dt><?= $this->te('bk.kind.savings') ?> (<?= $rate($t['savings']) ?>)</dt><dd><?= $this->money($o['balances']['savings']) ?></dd></div>
            <div><dt><?= $this->te('bk.t.fee') ?></dt><dd><?= $this->money($t['fee']) ?></dd></div>
          </dl>
          <p class="small"><?= $this->te('bk.savings_help', ['cap' => $this->money($t['savings_cap'])]) ?></p>
          <form class="form" method="post"><?= $this->csrf() ?><input type="hidden" name="who" value="<?= $scope ?>">
            <label><?= $this->te('bk.amount') ?><input name="amount" inputmode="decimal" maxlength="15" required></label>
            <div class="actions"><button class="btn btn--small" name="action" value="save"><?= $this->icon('deposit') ?><span><?= $this->te('bk.save') ?></span></button>
              <button class="btn btn--small btn--ghost" name="action" value="unsave"><?= $this->icon('withdraw') ?><span><?= $this->te('bk.unsave') ?></span></button></div>
          </form>
        </section>
        <section class="card" id="<?= $scope ?>-card">
          <h3><?= $this->te('bk.kind.card') ?></h3>
          <?php if ($card): ?>
          <?php if ($card['missed']): ?><p class="notice"><?= $this->te('bk.card_blocked_note') ?></p><?php endif ?>
          <dl class="kv">
            <div><dt><?= $this->te('bk.card_debt') ?></dt><dd><?= $this->money($card['debt']) ?></dd></div>
            <div><dt><?= $this->te('bk.card_limit') ?></dt><dd><?= $this->money($card['limit_cents']) ?></dd></div>
            <div><dt><?= $this->te('bk.card_rate') ?></dt><dd><?= $rate((int) $card['rate_bp']) ?></dd></div>
          </dl>
          <form class="form" method="post"><?= $form($scope, 'card_config') ?>
            <label><?= $this->te('bk.card_pay_mode') ?><select name="pay"><option value="all"><?= $this->te('bk.card_all') ?></option><option value="min"<?= $card['pay_all'] ? '' : ' selected' ?>><?= $this->te('bk.card_min', ['n' => $this->num(Banking::CARD_MIN_RATE * 100), 'min' => $this->money(Banking::CARD_MIN_CENTS)]) ?></option></select></label>
            <label class="bk-check"><input type="checkbox" name="expenses" value="1"<?= $card['use_expenses'] ? ' checked' : '' ?>><span><?= $this->te('bk.card_expenses') ?></span></label>
            <button class="btn btn--small btn--ghost"><?= $this->icon('check') ?><span><?= $this->te('settings.save') ?></span></button>
          </form>
          <form class="form" method="post"><?= $this->csrf() ?><input type="hidden" name="who" value="<?= $scope ?>">
            <label><?= $this->te('bk.amount') ?><input name="amount" inputmode="decimal" maxlength="15" required<?= $card['debt'] > 0 ? ' value="' . $this->e(number_format($card['debt'] / 100, 2, ',', '')) . '"' : '' ?>></label>
            <div class="actions"><button class="btn btn--small" name="action" value="card_pay"<?= $card['debt'] > 0 ? '' : ' disabled' ?>><?= $this->icon('coins') ?><span><?= $this->te('bk.card_pay') ?></span></button>
              <button class="btn btn--small btn--ghost" name="action" value="card_cash"<?= $card['missed'] ? ' disabled' : '' ?>><?= $this->icon('withdraw') ?><span><?= $this->te('bk.card_cash', ['n' => $this->num(Banking::CASH_ADVANCE_FEE * 100)]) ?></span></button></div>
          </form>
          <div class="actions">
            <?php if ($o['card_offer'] > (int) $card['limit_cents']): ?><form method="post"><?= $form($scope, 'card_request') ?><button class="btn btn--small btn--ghost"><?= $this->icon('plus') ?><span><?= $this->te('bk.card_raise', ['limit' => $this->money($o['card_offer'])]) ?></span></button></form><?php endif ?>
            <?php if ($card['debt'] <= 0): ?><form method="post"><?= $form($scope, 'card_cancel') ?><button class="btn btn--small btn--ghost"><?= $this->icon('close') ?><span><?= $this->te('bk.card_cancel') ?></span></button></form><?php endif ?>
          </div>
          <?php elseif ($o['card_offer'] > 0): ?>
          <p><?= $this->te('bk.card_offer', ['limit' => $this->money($o['card_offer']), 'rate' => $rate($t['card_rate'])]) ?></p>
          <form method="post"><?= $form($scope, 'card_request') ?><button class="btn btn--small"><?= $this->icon('card') ?><span><?= $this->te('bk.card_ask') ?></span></button></form>
          <?php else: ?>
          <p><?= $this->te('bk.card_no', ['n' => $t['deliveries']]) ?></p>
          <?php endif ?>
        </section>
      </div>
      <?php endif ?>
    </section>
    <?php endforeach ?>
    <?php if (count($owners) > 1): ?>
    <form class="card form" method="post" id="transfer"><?= $this->csrf() ?><input type="hidden" name="action" value="transfer">
      <h2><?= $this->icon('transfer') ?><?= $this->te('bk.transfer_t') ?></h2>
      <div class="grid grid--2">
        <label><?= $this->te('bk.transfer_to') ?><select name="to"><?php foreach (['company', 'personal'] as $s): ?><option value="<?= $s ?>"><?= $this->te('wallet.' . $s) ?></option><?php endforeach ?></select></label>
        <label><?= $this->te('bk.amount') ?><input name="amount" inputmode="decimal" maxlength="15" required></label>
      </div>
      <button class="btn btn--small"><?= $this->icon('transfer') ?><span><?= $this->te('bk.transfer') ?></span></button>
    </form>
    <?php endif ?>
  </div>
</div>
