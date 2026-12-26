<?php /** Un préstamo vivo con lo que lleva pagado. @var \Ets2Economy\Web\View $this */ /** @var array $loan */
use Ets2Economy\Domain\Banks;
$paid = max(0, (int) $loan['principal_cents'] - (int) $loan['left_cents']);
$pct = (int) $loan['principal_cents'] > 0 ? (int) floor(min(1, $paid / (int) $loan['principal_cents']) * 100) : 100; ?>
<article class="bk-loan">
  <header><strong><a href="<?= $this->url('panel.loan', ['slug' => $loan['id']]) ?>"><?= $this->e($loan['vehicle_name']) ?></a></strong><?= $this->include('partials/loan_status', ['loan' => $loan]) ?></header>
  <p class="small muted"><?= $this->te('bk.loan.' . $loan['purpose']) ?> · <?= $this->te('wallet.' . ($loan['owner_type'] === 'company' ? 'company' : 'personal')) ?><?= $loan['bank_code'] ? ' · ' . $this->e(Banks::ALL[$loan['bank_code']]['name']) : '' ?></p>
  <p><strong><?= $this->money($loan['left_cents']) ?></strong> <span class="muted"><?= $this->te('bk.loan.left_of', ['total' => $this->money($loan['principal_cents'])]) ?></span></p>
  <div class="bar" role="img" aria-label="<?= $this->te('bk.loan.paid', ['n' => $pct]) ?>"><span style="width:<?= $pct ?>%"></span></div>
  <p class="small muted"><?= $this->te('bk.loan.paid', ['n' => $pct]) ?> · <?= $this->te('bank.quota') ?>: <?= $this->money($loan['quota_cents']) ?> · <?= $this->num($loan['rate_bp'] / 100, 2) ?> %<?= $loan['next_due'] !== null ? ' · ' . $this->te('bank.next') . ': ' . $this->e($this->i18n->gameTime((int) $loan['next_due'])) : '' ?></p>
  <div class="actions"><a class="btn btn--small btn--ghost" href="<?= $this->url('panel.loan', ['slug' => $loan['id']]) ?>"><?= $this->icon('unlock') ?><span><?= $this->te('bk.loan.manage') ?></span></a></div>
</article>
