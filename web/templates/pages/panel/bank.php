<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\Economy;
use Ets2Economy\Domain\Loans;

$this->meta = ['title' => $this->t('panel.bank') . ' · ETS2 Economy'];
$pct = fn (float $x, int $dec = 1): string => $this->num($x * 100, $dec) . ' %';
$open = array_filter($loans, static fn ($l) => $l['status'] !== 'paid');
$closed = array_filter($loans, static fn ($l) => $l['status'] === 'paid');
?>
<div class="wrap panel">
  <div class="panel__main">
    <header class="row-head">
      <h1><?= $this->te('panel.bank') ?></h1>
      <p class="muted"><?= $this->te('bank.lead') ?></p>
    </header>

    <?php if ($offer): $a = $offer['asset']; $s = $offer['study']; ?>
    <section class="card" id="offer">
      <p class="tag"><?= $this->te($a['used'] ? 'bank.used' : 'bank.new') ?></p>
      <h2><?= $this->e($this->name($a)) ?></h2>
      <dl class="kv kv--row">
        <div><dt><?= $this->te('catalog.price') ?></dt><dd><?= $this->money($a['price']) ?></dd></div>
        <?php if ($a['used'] && $a['value'] < $a['price']): ?><div><dt><?= $this->te('bank.appraisal') ?></dt><dd><?= $this->money($a['value']) ?></dd></div><?php endif ?>
        <div><dt><?= $this->te('bank.min_down') ?></dt><dd><?= $this->money($s['min_down']) ?></dd></div>
        <div><dt><?= $this->te('bank.your_cash') ?></dt><dd><?= $this->money($history['cash']) ?></dd></div>
      </dl>
      <form class="row-card" method="get" action="#offer">
        <input type="hidden" name="<?= $a['type'] ?>" value="<?= (int) $a['id'] ?>"><?php if ($tow): ?><input type="hidden" name="delivery" value="tow"><?php endif ?>
        <label class="small"><strong><?= $this->te('bank.down') ?></strong><input name="down" inputmode="decimal" value="<?= $this->e(number_format($s['down'] / 100, 2, ',', '')) ?>"></label>
        <label class="small"><strong><?= $this->te('bank.term') ?></strong>
          <select name="term"><?php foreach ($offer['studies'] as $m => $x): ?><option value="<?= $m ?>"<?= $m === $s['months'] ? ' selected' : '' ?>><?= $this->te('bank.months', ['n' => $m]) ?></option><?php endforeach ?></select></label>
        <button class="btn btn--small btn--ghost" type="submit"><?= $this->te('bank.recalc') ?></button>
      </form>
      <div class="table-wrap"><table>
        <thead><tr><th><?= $this->te('bank.term') ?></th><th class="num"><?= $this->te('bank.quota') ?></th><th class="num"><?= $this->te('bank.apr') ?></th><th class="num"><?= $this->te('bank.interest_total') ?></th><th></th></tr></thead>
        <tbody><?php foreach ($offer['studies'] as $m => $x): ?>
          <tr<?= $m === $s['months'] ? ' aria-current="true"' : '' ?>><td><?= $m === $s['months'] ? '<strong>' . $this->te('bank.months', ['n' => $m]) . '</strong>' : $this->te('bank.months', ['n' => $m]) ?></td><td class="num"><?= $this->money($x['quota']) ?></td><td class="num"><?= $pct($x['apr'], 2) ?></td><td class="num"><?= $this->money($x['interest']) ?></td>
            <td><span class="tag <?= $x['reasons'] ? 'tag--bad' : 'tag--done' ?>"><?= $this->te($x['reasons'] ? 'bank.denied' : 'bank.approved') ?></span></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
    </section>

    <div class="grid grid--2">
      <section class="card">
        <h2><?= $this->te($s['reasons'] ? 'bank.denied_t' : 'bank.approved_t', ['n' => $s['months']]) ?></h2>
        <?php if ($s['reasons']): ?>
        <ul>
          <?php foreach ($s['reasons'] as $r): ?>
          <li><?= $this->te('bank.reason.' . $r, ['min' => $this->money($r === 'min' ? Loans::MIN_PRINCIPAL_CENTS : $s['min_down']), 'n' => Loans::MIN_DELIVERIES, 'have' => $history['deliveries'],
              'km' => $this->num(Loans::MAX_KM), 'ratio' => $pct($s['ratio'], 0), 'max' => $pct(Loans::MAX_DEBT_RATIO, 0), 'need' => $this->money($s['down'] + $s['fee']), 'score' => $s['score']['total'],
              'min_score' => min(array_keys(Loans::RATES))]) ?></li>
          <?php endforeach ?>
        </ul>
        <?php endif ?>
        <dl class="kv">
          <div><dt><?= $this->te('bank.principal') ?></dt><dd><?= $this->money($s['principal']) ?></dd></div>
          <div><dt><?= $this->te('bank.rate') ?></dt><dd><?= $this->num($s['rate'] / 100, 2) ?> %</dd></div>
          <div><dt><?= $this->te('bank.quota') ?></dt><dd><?= $this->money($s['quota']) ?></dd></div>
          <div><dt><?= $this->te('bank.fee') ?></dt><dd><?= $this->money($s['fee']) ?></dd></div>
          <div><dt><?= $this->te('bank.today') ?></dt><dd><strong><?= $this->money($s['down'] + $s['fee']) ?></strong></dd></div>
        </dl>
        <?php if (!$s['reasons']): ?>
        <p class="muted small"><?= $this->te('bank.sign_note') ?><?= $tow ? ' ' . $this->te('shop.tow_apart') : '' ?></p>
        <form method="post"><?= $this->csrf() ?>
          <input type="hidden" name="<?= $a['type'] ?>" value="<?= (int) $a['id'] ?>"><?php if ($tow): ?><input type="hidden" name="delivery" value="tow"><?php endif ?>
          <input type="hidden" name="down" value="<?= $this->e(number_format($s['down'] / 100, 2, ',', '')) ?>"><input type="hidden" name="term" value="<?= (int) $s['months'] ?>">
          <button class="btn" type="submit"><?= $this->te('bank.sign') ?></button>
        </form>
        <?php endif ?>
      </section>
      <section class="card">
        <h2><?= $this->te('bank.study_t') ?></h2>
        <dl class="kv">
          <div><dt><?= $this->te('bank.income') ?></dt><dd><?= $this->money($history['income']) ?></dd></div>
          <div><dt><?= $this->te('bank.ratio') ?></dt><dd class="<?= $s['ratio'] > Loans::MAX_DEBT_RATIO ? 'neg' : '' ?>"><?= $pct($s['ratio'], 0) ?> / <?= $pct(Loans::MAX_DEBT_RATIO, 0) ?></dd></div>
          <?php foreach ($s['score']['parts'] as $k => $n): ?><div><dt><?= $this->te('bank.score.' . $k) ?></dt><dd class="<?= $n < 0 ? 'neg' : '' ?>"><?= $n > 0 ? '+' : '' ?><?= $n ?></dd></div><?php endforeach ?>
          <div><dt><strong><?= $this->te('bank.score') ?></strong></dt><dd><strong><?= $s['score']['total'] ?> / 100</strong></dd></div>
        </dl>
        <?php if ($history['novice']): ?><p class="muted small"><?= $this->te('bank.novice') ?></p><?php endif ?>
      </section>
    </div>
    <?php endif ?>

    <section class="card">
      <h2><?= $this->te('bank.loans_t') ?></h2>
      <?php if ($open): ?>
      <div class="table-wrap"><table>
        <thead><tr><th><?= $this->te('bank.vehicle') ?></th><th class="num"><?= $this->te('bank.left') ?></th><th class="num"><?= $this->te('bank.quota') ?></th><th><?= $this->te('bank.next') ?></th><th></th></tr></thead>
        <tbody><?php foreach ($open as $l): ?>
          <tr><td><a href="<?= $this->url('panel.loan', ['slug' => $l['id']]) ?>"><?= $this->e($l['vehicle_name']) ?></a></td><td class="num"><?= $this->money($l['left_cents']) ?></td><td class="num"><?= $this->money($l['quota_cents']) ?></td>
            <td><?= $l['next_due'] !== null ? $this->e($this->i18n->gameTime((int) $l['next_due'])) : '—' ?></td><td><?= $this->include('partials/loan_status', ['loan' => $l]) ?></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
      <?php else: ?>
      <p class="muted"><?= $this->te('bank.none') ?></p>
      <a class="btn btn--small" href="<?= $this->url('market') ?>"><?= $this->te('fleet.go_market') ?></a>
      <?php endif ?>
    </section>

    <section class="card">
      <h2><?= $this->te('bank.terms_t') ?></h2>
      <ul>
        <?php foreach (['down', 'term', 'rate', 'approve', 'charge', 'late', 'lien', 'early'] as $k): ?>
        <li><strong><?= $this->te("bank.terms.{$k}_t") ?></strong> <?= $this->te("bank.terms.{$k}", ['new' => $pct(Loans::DOWN_NEW, 0), 'used' => $pct(Loans::DOWN_USED, 0), 'min' => min(Loans::TERMS), 'max' => max(Loans::TERMS), 'max_used' => Loans::USED_MAX_MONTHS,
            'from' => $this->num(min(Loans::RATES) / 100, 2), 'to' => $this->num(max(Loans::RATES) / 100, 2), 'fee' => $pct(Loans::OPENING_FEE, 0), 'ratio' => $pct(Loans::MAX_DEBT_RATIO, 0), 'n' => Loans::MIN_DELIVERIES,
            'km' => $this->num(Loans::MAX_KM), 'days' => Economy::MONTH_MIN / 1440, 'missed' => $this->money(Loans::MISSED_FEE_CENTS), 'extra' => Loans::LATE_EXTRA_BP / 100, 'seize' => Loans::SEIZE_AFTER, 'claim' => Loans::CLAIM_MONTHS, 'early' => $pct(Loans::EARLY_FEE, 0)]) ?></li>
        <?php endforeach ?>
      </ul>
    </section>

    <?php if ($closed): ?>
    <section class="card">
      <h2><?= $this->te('bank.closed_t') ?></h2>
      <div class="table-wrap"><table><tbody><?php foreach ($closed as $l): ?>
        <tr><td><a href="<?= $this->url('panel.loan', ['slug' => $l['id']]) ?>"><?= $this->e($l['vehicle_name']) ?></a></td><td class="num"><?= $this->money($l['principal_cents']) ?></td><td><?= $this->include('partials/loan_status', ['loan' => $l]) ?></td></tr>
      <?php endforeach ?></tbody></table></div>
    </section>
    <?php endif ?>
  </div>
</div>
