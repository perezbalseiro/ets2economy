<?php /** Movimientos. @var \Ets2Economy\Web\View $this */ /** @var list<array> $rows */ /** @var bool $both */
use Ets2Economy\Domain\Finance;
use Ets2Economy\Web\BankPages; ?>
<ul class="bk-moves">
  <?php foreach ($rows as $r): $cat = Finance::category($r['reference_type']); $in = $r['amount_cents'] > 0; ?>
  <li><span class="bk-ico <?= $in ? 'tone--ok' : 'tone--bad' ?>" title="<?= $this->te('bk.cat.' . $cat) ?>"><?= $this->icon(BankPages::ICONS[$cat]) ?></span>
    <span class="bk-moves__what"><?= $this->e($this->ledgerLabel($r)) ?><small><?= $r['game_time_min'] !== null ? $this->e($this->i18n->gameTime((int) $r['game_time_min'])) . ' · ' : '' ?><?= $this->te('bk.kind.' . $r['kind']) ?><?= $both ? ' · ' . $this->te('bk.who.' . ($r['owner_type'] === 'company' ? 'company' : 'personal')) : '' ?></small></span>
    <strong class="<?= $in ? 'pos' : 'neg' ?>"><?= $in ? '+' : '' ?><?= $this->money($r['amount_cents']) ?></strong></li>
  <?php endforeach ?>
</ul>
