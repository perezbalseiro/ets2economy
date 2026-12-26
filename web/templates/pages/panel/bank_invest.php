<?php
/** @var \Ets2Economy\Web\View $this */ /** @var array $owners */
use Ets2Economy\Domain\Banking;
use Ets2Economy\Domain\Banks;

$this->meta = ['title' => $this->t('bk.tab.panel.bank.invest') . ' · ETS2 Economy'];
$rate = fn (int $bp): string => $this->num($bp / 100, 2) . ' %';
$spark = static function (array $v): string {
    $lo = min($v);
    $span = max(1, max($v) - $lo);
    return implode(' ', array_map(static fn (int $i, $x) => round($i / max(1, count($v) - 1) * 100, 1) . ',' . round(28 - ($x - $lo) / $span * 26, 1), array_keys($v), $v));
};
?>
<div class="wrap panel">
  <div class="panel__main">
    <header class="row-head"><h1><?= $this->icon('trend') ?><?= $this->te('bk.tab.panel.bank.invest') ?></h1></header>
    <?= $this->include('partials/bank_tabs') ?>
    <?php foreach ($owners as $scope => $o): $t = $o['terms']; ?>
    <section class="bk-owner">
      <header class="bk-owner__head"><?php if ($t): ?><?= $this->include('partials/bank_logo', ['code' => $t['code']]) ?><?php endif ?><div><h2><?= $this->te('wallet.' . $scope) ?> · <?= $this->e($o['name']) ?></h2><p class="muted"><?= $this->te('bk.available', ['amount' => $this->money($o['balances']['cash'])]) ?></p></div></header>
      <?php if ($o['investments']): ?>
      <div class="table-wrap"><table>
        <thead><tr><th><?= $this->te('bk.product') ?></th><th class="num"><?= $this->te('bk.put') ?></th><th class="num"><?= $this->te('bk.value') ?></th><th><?= $this->te('bk.progress') ?></th><th></th></tr></thead>
        <tbody><?php foreach ($o['investments'] as $i): $gain = $i['value_cents'] - $i['amount_cents']; $live = $i['closed_game_min'] === null; ?>
          <tr><td><strong><?= $this->te('bk.product.' . $i['product']) ?></strong><br><small class="muted"><?= $this->e(Banks::ALL[$i['bank_code']]['name']) ?></small></td>
            <td class="num"><?= $this->money($i['amount_cents']) ?></td>
            <td class="num"><?= $this->money($i['value_cents']) ?><?php if ($i['product'] !== 'deposit'): ?><br><small class="<?= $gain < 0 ? 'neg' : 'pos' ?>"><?= $gain >= 0 ? '+' : '' ?><?= $this->num($gain / max(1, $i['amount_cents']) * 100, 1) ?> %</small><?php endif ?></td>
            <td><?php if ($i['product'] === 'deposit'): ?><small><?= $this->te('bk.deposit_end', ['rate' => $rate((int) $i['rate_bp']), 'date' => $this->i18n->gameTime((int) $i['next_game_min']), 'amount' => $this->money(Banking::depositInterest((int) $i['amount_cents'], (int) $i['rate_bp'], (int) $i['months']))]) ?></small>
              <?php elseif (count($i['history']) > 1): ?><svg class="bk-spark <?= $gain < 0 ? 'neg' : 'pos' ?>" viewBox="0 0 100 30" preserveAspectRatio="none" aria-hidden="true"><polyline points="<?= $spark($i['history']) ?>"/></svg>
              <?php else: ?><small class="muted"><?= $this->te('bk.fund_wait', ['date' => $this->i18n->gameTime((int) $i['next_game_min'])]) ?></small><?php endif ?></td>
            <td><?php if ($live): ?><form method="post"><?= $this->csrf() ?><input type="hidden" name="who" value="<?= $scope ?>"><input type="hidden" name="id" value="<?= (int) $i['id'] ?>">
              <button class="btn btn--small btn--ghost" name="action" value="withdraw"<?= $i['product'] === 'deposit' ? ' data-confirm="' . $this->te('bk.deposit_break_confirm') . '"' : '' ?>><?= $this->icon($i['product'] === 'deposit' ? 'unlock' : 'withdraw') ?><span><?= $this->te($i['product'] === 'deposit' ? 'bk.deposit_break' : 'bk.sell') ?></span></button></form>
              <?php else: ?><span class="tag tag--done"><?= $this->te('bk.closed') ?></span><?php endif ?></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
      <?php endif ?>
      <?php if (!$t): ?><p class="notice"><?= $this->te('bk.no_bank') ?> <a href="<?= $this->url('banks') ?>"><?= $this->te('bk.choose') ?> →</a></p><?php else: ?>
      <div class="grid grid--2">
        <form class="card form" method="post"><?= $this->csrf() ?><input type="hidden" name="who" value="<?= $scope ?>"><input type="hidden" name="action" value="invest"><input type="hidden" name="product" value="deposit">
          <h3><?= $this->icon('lock') ?> <?= $this->te('bk.product.deposit') ?></h3>
          <p><?= $this->te('bk.deposit_help') ?></p>
          <label><?= $this->te('bank.term') ?><select name="months"><?php foreach ($t['deposits'] as $m => $bp): ?><option value="<?= $m ?>"><?= $this->te('bank.months', ['n' => $m]) ?> · <?= $rate($bp) ?></option><?php endforeach ?></select></label>
          <label><?= $this->te('bk.amount') ?><input name="amount" inputmode="decimal" maxlength="15" required><small><?= $this->te('bk.min', ['min' => $this->money(Banking::MIN_INVEST_CENTS)]) ?></small></label>
          <button class="btn btn--small"><?= $this->icon('deposit') ?><span><?= $this->te('bk.deposit_open') ?></span></button>
        </form>
        <form class="card form" method="post"><?= $this->csrf() ?><input type="hidden" name="who" value="<?= $scope ?>"><input type="hidden" name="action" value="invest">
          <h3><?= $this->icon('trend') ?> <?= $this->te('bk.funds_t') ?></h3>
          <p><?= $this->te('bk.funds_help', ['fee' => $rate($t['fund_fee'])]) ?></p>
          <div class="modes"><?php foreach ($t['funds'] as $k => $f): ?>
            <label class="mode"><input type="radio" name="product" value="<?= $f ?>"<?= $k === 0 ? ' checked' : '' ?>><span class="mode__box"><strong><?= $this->te('bk.product.' . $f) ?></strong><small><?= $this->te('bk.fund.' . $f) ?></small><small class="muted"><?= $this->te('bk.fund_mean', ['n' => $this->num(Banks::FUNDS[$f]['mean'] * 100, 1), 'risk' => $this->num(Banks::FUNDS[$f]['risk'] * 100, 1)]) ?></small></span></label>
          <?php endforeach ?></div>
          <label><?= $this->te('bk.amount') ?><input name="amount" inputmode="decimal" maxlength="15" required><small><?= $this->te('bk.min', ['min' => $this->money(Banking::MIN_INVEST_CENTS)]) ?></small></label>
          <button class="btn btn--small"><?= $this->icon('trend') ?><span><?= $this->te('bk.invest') ?></span></button>
        </form>
      </div>
      <?php endif ?>
    </section>
    <?php endforeach ?>
  </div>
</div>
