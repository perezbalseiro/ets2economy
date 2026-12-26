<?php /** Categorías de ingresos o de gastos, con su parte del total. @var \Ets2Economy\Web\View $this */ /** @var array<string,int> $rows */ /** @var int $total */ /** @var string $side in|out */ /** @var ?array $query */
use Ets2Economy\Web\BankPages; ?>
<?php if (!$rows): ?><p class="muted"><?= $this->te('bk.no_' . $side) ?></p><?php else: ?>
<ul class="bk-cats">
  <?php foreach ($rows as $cat => $cents): $pct = $cents / max(1, $total) * 100; ?>
  <li><span class="bk-ico"><?= $this->icon(BankPages::ICONS[$cat]) ?></span>
    <a href="<?= $this->url('panel.ledger') ?>?<?= $this->e(http_build_query(['cat' => $cat] + ($query ?? []))) ?>"><?= $this->te('bk.cat.' . $cat) ?></a>
    <strong><?= $this->money($cents) ?></strong><small class="muted"><?= $this->num($pct, $pct < 10 ? 1 : 0) ?> %</small>
    <svg class="bk-cats__bar bk-cats__bar--<?= $side ?>" viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true"><rect width="<?= round(max(.5, $cents / max($rows) * 100), 1) ?>" height="6"/></svg></li>
  <?php endforeach ?>
</ul>
<?php endif ?>
