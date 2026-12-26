<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\Lenders;

$this->meta = [
    'title' => $this->t('lenders.meta_title'),
    'description' => $this->t('lenders.meta_description'),
    'jsonld' => [$this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('lenders.h1'), $this->url('lenders')]])],
];
$n = fn (string $k, int $v): string => $this->te("lender.{$k}_" . ($this->i18n->has("lender.{$k}_{$v}") ? $v : 'n'), ['n' => $v]);
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <span><?= $this->te('lenders.h1') ?></span></nav>
    <h1><?= $this->te('lenders.h1') ?></h1>
    <p class="lead"><?= $this->te('lenders.lead') ?></p>
  </header>
  <?= $this->include('partials/market_tabs') ?>
  <div class="grid grid--five">
    <?php foreach (Lenders::ALL as $code => $l): ?><?= $this->include('partials/firm_card', ['code' => $code, 'city' => $cities[$l['city']]]) ?><?php endforeach ?>
  </div>
  <section class="section">
    <h2 class="section__title"><?= $this->te('lenders.compare_t') ?></h2>
    <div class="table-wrap"><table>
      <thead><tr><th><?= $this->te('lender.firm') ?></th><th class="num"><?= $this->te('lender.price_part') ?></th><th class="num"><?= $this->te('lender.rate') ?></th><th><?= $this->te('lender.deposit') ?></th><th><?= $this->te('lender.term') ?></th><th class="num"><?= $this->te('lender.km') ?></th><th><?= $this->te('lender.stock') ?></th></tr></thead>
      <tbody><?php foreach (Lenders::ALL as $code => $l): ?>
        <tr><td><a href="<?= $this->url('lender', ['slug' => $code]) ?>"><?= $this->e($l['name']) ?></a></td><td class="num"><?= $this->num($l['price_bp'] / 100, 2) ?> %</td><td class="num"><?= $this->num($l['rate_bp'] / 100, 2) ?> %</td>
          <td><?= $n('deposit', $l['deposit']) ?></td><td><?= $n('term', $l['term']) ?></td><td class="num"><?= $this->num($l['km']) ?></td><td><?= $this->te('lender.stock.' . $l['stock']) ?></td></tr>
      <?php endforeach ?></tbody>
    </table></div>
    <p class="muted small"><?= $this->te('lenders.month_note') ?></p>
  </section>
  <p class="section"><a class="btn" href="<?= $this->url('market') ?>"><?= $this->te('lenders.market') ?></a></p>
</div>
