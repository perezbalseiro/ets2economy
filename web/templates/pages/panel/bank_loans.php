<?php
/** @var \Ets2Economy\Web\View $this */
/** @var array $loans */ /** @var array $owners */ /** @var string $who */ /** @var array $history */ /** @var array $collateral */ /** @var ?array $offer */ /** @var ?array $terms */
use Ets2Economy\Domain\Banks;
use Ets2Economy\Domain\Economy;
use Ets2Economy\Domain\Loans;

$this->meta = ['title' => $this->t('bk.tab.panel.bank.loans') . ' · ETS2 Economy'];
$pct = fn (float $x, int $dec = 1): string => $this->num($x * 100, $dec) . ' %';
$plain = static fn (int $cents): string => number_format($cents / 100, 2, ',', '');
$open = array_filter($loans, static fn ($l) => $l['status'] !== 'paid');
$closed = array_filter($loans, static fn ($l) => $l['status'] === 'paid');
$a = $offer['asset'] ?? null;
$s = $offer['study'] ?? null;
$buy = $offer['buy'] ?? false;
// Lo que identifica la operación, para el formulario de recalcular y el de firmar
$fields = $a ? ($buy ? [$a['type'] => $a['id'], 'delivery' => $offer['delivery']] : ['who' => $who, 'asset' => $a['type'] . '-' . $a['id']]) : [];
$hidden = fn (array $f): string => implode('', array_map(fn (string $k, mixed $v) => '<input type="hidden" name="' . $k . '" value="' . $this->e($v) . '">', array_keys($f), $f));
?>
<div class="wrap panel">
  <div class="panel__main">
    <header class="row-head"><h1><?= $this->icon('handshake') ?><?= $this->te('bk.tab.panel.bank.loans') ?></h1></header>
    <?= $this->include('partials/bank_tabs') ?>

    <?php if (!$buy): ?>
    <section class="card">
      <h2><?= $this->icon('list') ?><?= $this->te('bank.loans_t') ?></h2>
      <?php if ($open): ?><div class="grid grid--2"><?php foreach ($open as $l): ?><?= $this->include('partials/loan_bar', ['loan' => $l]) ?><?php endforeach ?></div>
      <?php else: ?><p class="muted"><?= $this->te('bank.none') ?></p><?php endif ?>
    </section>
    <?php endif ?>

    <section class="card" id="simulator">
      <h2><?= $this->icon('calculator') ?><?= $this->te($buy ? 'bk.sim_buy' : 'bk.sim_t') ?></h2>
      <?php if (!$buy): ?>
      <p><?= $this->te('bk.sim_lead') ?></p>
      <?php if (count($owners) > 1): ?>
      <?= $this->include('partials/tabs', ['label' => $this->t('bk.account'), 'sub' => true, 'tabs' => array_map(fn (string $k) => ['url' => $this->url('panel.bank.loans') . '?who=' . $k . '#simulator', 'label' => $this->t('bk.who.' . $k), 'on' => $k === $who], array_keys($owners))]) ?>
      <?php endif; endif ?>
      <?php if (!$terms): ?><p class="notice"><?= $this->te('bk.sim_no_bank') ?> <a href="<?= $this->url('banks') ?>"><?= $this->te('bk.choose') ?> →</a></p><?php endif ?>
      <?php if (!$a): ?><p class="empty"><?= $this->te('bk.sim_nothing') ?></p><?php else: ?>
      <?php if ($buy): ?><p><span class="tag"><?= $this->te($a['used'] ? 'bank.used' : 'bank.new') ?></span> <strong><?= $this->e($this->name($a)) ?></strong></p><?php endif ?>
      <form class="bk-sim" method="get" action="#simulator">
        <?php if ($buy): ?>
        <?= $hidden($fields) ?>
        <label><?= $this->te('bank.down') ?><input name="down" inputmode="decimal" value="<?= $plain($s['down']) ?>"></label>
        <?php else: ?>
        <?= $hidden(['who' => $who]) ?>
        <label><?= $this->te('bk.collateral') ?><select name="asset"><?php foreach ($collateral as $key => $c): ?><option value="<?= $key ?>"<?= $key === $a['type'] . '-' . $a['id'] ? ' selected' : '' ?>><?= $this->e($this->name($c)) ?> · <?= $this->money($c['value']) ?></option><?php endforeach ?></select></label>
        <label><?= $this->te('bk.amount') ?><input name="amount" inputmode="decimal" value="<?= $plain($s['principal']) ?>"></label>
        <?php endif ?>
        <label><?= $this->te('bank.term') ?><select name="term"><?php foreach ($offer['studies'] as $m => $x): ?><option value="<?= $m ?>"<?= $m === $s['months'] ? ' selected' : '' ?>><?= $this->te('bank.months', ['n' => $m]) ?></option><?php endforeach ?></select></label>
        <button class="btn btn--small btn--ghost" type="submit"><?= $this->icon('calculator') ?><span><?= $this->te('bank.recalc') ?></span></button>
      </form>
      <div class="grid grid--kpi">
        <div class="kpi"><span><?= $this->te('bank.quota') ?></span><strong><?= $this->money($s['quota']) ?></strong></div>
        <div class="kpi"><span><?= $this->te('bank.rate') ?></span><strong><?= $this->num($s['rate'] / 100, 2) ?> %</strong></div>
        <div class="kpi"><span><?= $this->te('bank.apr') ?></span><strong><?= $pct($s['apr'], 2) ?></strong></div>
        <div class="kpi"><span><?= $this->te('bank.interest_total') ?></span><strong><?= $this->money($s['interest']) ?></strong></div>
      </div>
      <div class="grid grid--2">
        <div class="bk-box">
          <h3><?= $this->te($s['reasons'] ? 'bank.denied_t' : 'bank.approved_t', ['n' => $s['months']]) ?></h3>
          <?php if ($s['reasons']): ?>
          <ul>
            <?php foreach ($s['reasons'] as $r): ?>
            <li><?= $this->te('bank.reason.' . $r, ['min' => $this->money($r === 'min' ? Loans::MIN_PRINCIPAL_CENTS : $s['min_down']), 'n' => $s['deliveries'], 'have' => $history['deliveries'],
                'km' => $this->num(Loans::MAX_KM), 'ratio' => $pct($s['ratio'], 0), 'max' => $r === 'ltv' ? $this->money($s['max']) : $pct(Loans::MAX_DEBT_RATIO, 0), 'need' => $this->money($s['down'] + $s['fee']), 'score' => $s['score']['total'],
                'min_score' => min(array_keys(Loans::RATES)), 'debt' => $this->money((int) $s['debt'])]) ?></li>
            <?php endforeach ?>
          </ul>
          <?php endif ?>
          <dl class="kv">
            <?php if ($buy): ?><div><dt><?= $this->te('catalog.price') ?></dt><dd><?= $this->money($a['price']) ?></dd></div><?php endif ?>
            <?php if ($buy && $a['value'] < $a['price']): ?><div><dt><?= $this->te('bank.appraisal') ?></dt><dd><?= $this->money($a['value']) ?></dd></div><?php endif ?>
            <?php if ($buy): ?><div><dt><?= $this->te('bank.min_down') ?></dt><dd><?= $this->money($s['min_down']) ?></dd></div>
            <?php else: ?><div><dt><?= $this->te('bk.max_loan') ?></dt><dd><?= $this->money($s['max']) ?></dd></div><?php endif ?>
            <div><dt><?= $this->te('bank.principal') ?></dt><dd><?= $this->money($s['principal']) ?></dd></div>
            <div><dt><?= $this->te('bank.fee') ?></dt><dd><?= $this->money($s['fee']) ?></dd></div>
            <div><dt><?= $this->te($buy ? 'bank.today' : 'bk.you_get') ?></dt><dd><strong><?= $this->money($buy ? $s['down'] + $s['fee'] : $s['principal'] - $s['fee']) ?></strong></dd></div>
          </dl>
          <?php if (!$s['reasons'] && $terms): ?>
          <p class="muted small"><?= $this->te($buy ? 'bank.sign_note' : 'bk.pledge_note', ['hold' => Loans::HOLD_AFTER, 'seize' => Loans::SEIZE_AFTER]) ?></p>
          <form method="post"><?= $this->csrf() ?><?= $hidden($fields + ['action' => $buy ? 'buy' : 'pledge', $buy ? 'down' : 'amount' => $plain($buy ? $s['down'] : $s['principal']), 'term' => $s['months']]) ?>
            <button class="btn" type="submit"><?= $this->icon('check') ?><span><?= $this->te($buy ? 'bank.sign' : 'bk.pledge_sign') ?></span></button>
          </form>
          <?php endif ?>
        </div>
        <div class="bk-box">
          <h3><?= $this->te('bank.study_t') ?></h3>
          <dl class="kv">
            <div><dt><?= $this->te('bank.income') ?></dt><dd><?= $this->money($history['income']) ?></dd></div>
            <div><dt><?= $this->te('bank.ratio') ?></dt><dd class="<?= $s['ratio'] > Loans::MAX_DEBT_RATIO ? 'neg' : '' ?>"><?= $pct($s['ratio'], 0) ?> / <?= $pct(Loans::MAX_DEBT_RATIO, 0) ?></dd></div>
            <?php foreach ($s['score']['parts'] as $k => $n): ?><div><dt><?= $this->te('bank.score.' . $k) ?></dt><dd class="<?= $n < 0 ? 'neg' : '' ?>"><?= $n > 0 ? '+' : '' ?><?= $n ?></dd></div><?php endforeach ?>
            <div><dt><strong><?= $this->te('bank.score') ?></strong></dt><dd><strong><?= $s['score']['total'] ?> / 100</strong></dd></div>
          </dl>
          <?php if ($history['novice']): ?><p class="muted small"><?= $this->te('bank.novice') ?></p><?php endif ?>
        </div>
      </div>
      <h3><?= $this->te('bk.others_t') ?></h3>
      <div class="table-wrap"><table>
        <thead><tr><th><?= $this->te('bk.bank') ?></th><th class="num"><?= $this->te('bank.term') ?></th><th class="num"><?= $this->te('bank.quota') ?></th><th class="num"><?= $this->te('bank.apr') ?></th><th class="num"><?= $this->te('bank.interest_total') ?></th><th></th></tr></thead>
        <tbody><?php foreach ($offer['others'] as $x): $st = $x['study']; ?>
          <tr<?= $x['mine'] ? ' aria-current="true"' : '' ?>><td><a href="<?= $this->url('bank', ['slug' => $x['code']]) ?>"><?= $this->e(Banks::ALL[$x['code']]['name']) ?></a><?= $x['mine'] ? ' <span class="tag tag--now">' . $this->te('bk.yours') . '</span>' : '' ?></td>
            <td class="num"><?= $st['months'] ?></td><td class="num"><?= $this->money($st['quota']) ?></td><td class="num"><?= $pct($st['apr'], 2) ?></td><td class="num"><?= $this->money($st['interest']) ?></td>
            <td><span class="tag <?= $st['reasons'] ? 'tag--bad' : 'tag--done' ?>"><?= $this->te($st['reasons'] ? 'bank.denied' : 'bank.approved') ?></span></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
      <?php endif ?>
    </section>

    <details class="card">
      <summary><strong><?= $this->te('bank.terms_t') ?></strong></summary>
      <ul>
        <?php $range = $terms ? Banks::loanRange($terms) : [min(Loans::RATES), max(Loans::RATES)];
        foreach (['down', 'term', 'rate', 'approve', 'charge', 'late', 'lien', 'early'] as $k): ?>
        <li><strong><?= $this->te("bank.terms.{$k}_t") ?></strong> <?= $this->te("bank.terms.{$k}", ['new' => $pct(Loans::downRate(false, $terms), 0), 'used' => $pct(Loans::downRate(true, $terms), 0), 'min' => min(Loans::TERMS), 'max' => max(Loans::terms(false, $terms)),
            'max_used' => max(Loans::terms(true, $terms)), 'max_garage' => max(Loans::GARAGE_TERMS), 'from' => $this->num($range[0] / 100, 2), 'to' => $this->num($range[1] / 100, 2), 'fee' => $pct($terms['opening'] ?? Loans::OPENING_FEE, 2), 'ratio' => $pct(Loans::MAX_DEBT_RATIO, 0),
            'n' => $terms['deliveries'] ?? Loans::MIN_DELIVERIES, 'km' => $this->num(Loans::MAX_KM), 'days' => Economy::MONTH_MIN / 1440, 'missed' => $this->money(Loans::MISSED_FEE_CENTS), 'extra' => Loans::LATE_EXTRA_BP / 100, 'hold' => Loans::HOLD_AFTER, 'seize' => Loans::SEIZE_AFTER,
            'claim' => Loans::CLAIM_MONTHS, 'early' => $pct($terms['early'] ?? Loans::EARLY_FEE, 1)]) ?></li>
        <?php endforeach ?>
      </ul>
    </details>

    <?php if ($closed && !$buy): ?>
    <details class="card">
      <summary><strong><?= $this->te('bank.closed_t') ?></strong> (<?= count($closed) ?>)</summary>
      <div class="table-wrap"><table><tbody><?php foreach ($closed as $l): ?>
        <tr><td><a href="<?= $this->url('panel.loan', ['slug' => $l['id']]) ?>"><?= $this->e($l['vehicle_name']) ?></a></td><td class="num"><?= $this->money($l['principal_cents']) ?></td><td><?= $this->include('partials/loan_status', ['loan' => $l]) ?></td></tr>
      <?php endforeach ?></tbody></table></div>
    </details>
    <?php endif ?>
  </div>
</div>
