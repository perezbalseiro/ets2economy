<?php
/** @var \Ets2Economy\Web\View $this */ /** @var array $owners */ /** @var string $who */ /** @var ?string $cat */ /** @var int $page */ /** @var bool $more */ /** @var array $rows */
use Ets2Economy\Web\BankPages;

$this->meta = ['title' => $this->t('bk.tab.panel.ledger') . ' · ETS2 Economy'];
$query = array_filter(['who' => $who === 'all' ? null : $who, 'cat' => $cat]);
$link = fn (array $q): string => $this->e($this->url('panel.ledger') . '?' . http_build_query($q + $query));
?>
<div class="wrap panel">
  <div class="panel__main">
    <header class="row-head"><h1><?= $this->icon('list') ?><?= $this->te('bk.tab.panel.ledger') ?></h1></header>
    <?= $this->include('partials/bank_tabs') ?>
    <?= $this->include('partials/bank_who', ['owners' => $owners, 'who' => $who, 'query' => array_filter(['cat' => $cat])]) ?>
    <form class="bk-sim" method="get"><?php if ($who !== 'all'): ?><input type="hidden" name="who" value="<?= $who ?>"><?php endif ?>
      <label><?= $this->te('bk.category') ?><select name="cat"><option value=""><?= $this->te('bk.all_categories') ?></option><?php foreach (array_keys(BankPages::ICONS) as $c): ?><option value="<?= $c ?>"<?= $c === $cat ? ' selected' : '' ?>><?= $this->te('bk.cat.' . $c) ?></option><?php endforeach ?></select></label>
      <button class="btn btn--small btn--ghost"><?= $this->icon('search') ?><span><?= $this->te('bk.filter') ?></span></button>
      <a class="btn btn--small btn--ghost" href="<?= $link(['export' => 'csv']) ?>"><?= $this->icon('download') ?><span><?= $this->te('bk.export') ?></span></a>
    </form>
    <section class="card">
      <?php if ($rows): ?><?= $this->include('partials/bank_moves', ['rows' => $rows, 'both' => count($owners) > 1]) ?><?php else: ?><p class="empty"><?= $this->te('panel.no_moves') ?></p><?php endif ?>
      <?php if ($page > 1 || $more): ?>
      <nav class="actions" aria-label="<?= $this->te('bk.pages') ?>">
        <?php if ($page > 1): ?><a class="btn btn--small btn--ghost" href="<?= $link(['page' => $page - 1]) ?>">← <?= $this->te('bk.newer') ?></a><?php endif ?>
        <?php if ($more): ?><a class="btn btn--small btn--ghost" href="<?= $link(['page' => $page + 1]) ?>"><?= $this->te('bk.older') ?> →</a><?php endif ?>
      </nav>
      <?php endif ?>
    </section>
  </div>
</div>
