<?php
/** @var \Ets2Economy\Web\View $this */ /** @var array $banks */ /** @var array $cities */ /** @var array $mine */
use Ets2Economy\Domain\Banks;

$this->meta = ['title' => $this->t('bk.banks_title'), 'description' => $this->t('bk.banks_description'),
    'jsonld' => [$this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('bk.tab.banks'), $this->url('banks')]])]];
$rate = fn (int $bp): string => $this->num($bp / 100, 2) . ' %';
?>
<div class="wrap">
  <header class="page-head">
    <h1><?= $this->te('bk.banks_h1') ?></h1>
    <p class="lead"><?= $this->te('bk.banks_lead') ?></p>
  </header>
  <?php if ($this->player): ?><?= $this->include('partials/bank_tabs') ?><?php endif ?>
  <div class="bk-banks">
    <?php foreach ($banks as $code => $b): $t = $b['player']; ?>
    <article class="card bk-bank" style="--bank:<?= $t['colour'] ?>">
      <header><?= $this->include('partials/bank_logo', ['code' => $code]) ?><div><h2><a href="<?= $this->url('bank', ['slug' => $code]) ?>"><?= $this->e($t['name']) ?></a></h2><p class="small"><?= $this->e($this->name($cities[$code])) ?>, <?= $this->e($this->name($cities[$code], 'country')) ?></p></div>
        <?php foreach (array_keys(array_intersect($mine, [$code])) as $scope): ?><span class="tag tag--now"><?= $this->te('bk.who.' . $scope) ?></span><?php endforeach ?></header>
      <p class="bk-bank__motto"><?= $this->te("bank.{$code}.motto") ?></p>
      <p class="small"><?= $this->te("bank.{$code}.best") ?></p>
      <dl class="kv">
        <div><dt><?= $this->te('bk.kind.savings') ?></dt><dd><?= $rate($t['savings']) ?></dd></div>
        <div><dt><?= $this->te('bk.t.loan') ?></dt><dd><?= $this->te('bk.from', ['n' => $rate(Banks::loanRange($t)[0])]) ?></dd></div>
        <div><dt><?= $this->te('bk.t.clients') ?></dt><dd><?= $this->num($t['clients']) ?></dd></div>
      </dl>
      <a class="btn btn--small btn--ghost" href="<?= $this->url('bank', ['slug' => $code]) ?>"><?= $this->icon('panel.bank') ?><span><?= $this->te('bk.see_bank') ?></span></a>
    </article>
    <?php endforeach ?>
  </div>
  <?php foreach (['player', 'company'] as $segment): ?>
  <section class="section">
    <h2 class="section__title"><?= $this->te('bk.table_' . $segment) ?></h2>
    <div class="table-wrap bk-table"><table>
      <thead><tr><th><?= $this->te('bk.bank') ?></th><?php foreach (['checking', 'savings', 'deposit12', 'loan', 'debt', 'opening', 'card_rate', 'fee', 'deliveries'] as $k): ?><th class="num"><?= $this->te('bk.t.' . $k) ?></th><?php endforeach ?></tr></thead>
      <tbody><?php foreach ($banks as $code => $b): $t = $b[$segment]; $r = Banks::loanRange($t); ?>
        <tr><td><a href="<?= $this->url('bank', ['slug' => $code]) ?>"><?= $this->e($t['name']) ?></a></td><td class="num"><?= $rate($t['checking']) ?></td><td class="num"><?= $rate($t['savings']) ?></td><td class="num"><?= $rate($t['deposits'][12]) ?></td>
          <td class="num"><?= $this->num($r[0] / 100, 2) ?>–<?= $rate($r[1]) ?></td><td class="num"><?= $this->money($t['debt']) ?></td><td class="num"><?= $this->num($t['opening'] * 100, 2) ?> %</td><td class="num"><?= $rate($t['card_rate']) ?></td><td class="num"><?= $this->money($t['fee']) ?></td><td class="num"><?= $t['deliveries'] ?></td></tr>
      <?php endforeach ?></tbody>
    </table></div>
  </section>
  <?php endforeach ?>
  <p class="muted small"><?= $this->te('bk.fiction') ?></p>
</div>
