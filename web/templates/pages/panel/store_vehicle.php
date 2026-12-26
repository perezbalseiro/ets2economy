<?php
/** @var \Ets2Economy\Web\View $this */
/** @var array $veh */ /** @var array $garage */ /** @var ?string $slot */ /** @var ?array $quote */ /** @var ?string $locked */ /** @var int $cash */
use Ets2Economy\Domain\Store;

$title = $veh['model_name'] ? $this->name($veh, 'model_name') : $veh['model'];
$this->meta = ['title' => $title . ' · ' . $this->t('panel.store') . ' · ETS2 Economy'];
$here = $this->url('panel.store.vehicle', ['slug' => $veh['id']]);
$installed = $garage['installed'];
$link = fn (array $query): string => $this->e($here . '?' . http_build_query($query));
$details = function (array $p): string {
    $s = $p['specs'] ? (json_decode((string) $p['specs'], true) ?: []) : [];
    $out = $this->i18n->lang === 'en' ? ($s['info_en'] ?? []) : ($s['info'] ?? []);
    if (isset($s['gears'])) {
        $out[] = $this->t('store.gears', ['n' => $s['gears']]) . (empty($s['retarder']) ? '' : ' · ' . $this->t('store.retarder'));
    }
    if (isset($s['kerb_kg'])) {
        $out[] = $this->num($s['kerb_kg']) . ' kg';
    }
    return implode(' · ', $out);
};
$needs = function (array $p) use ($garage): string {
    $out = [];
    foreach (Store::needs($garage, $p) as $s => $list) {
        $names = array_values(array_unique(array_map(fn (array $n): string => $this->name($n), $list)));
        $out[] = $this->slotName($s) . ': ' . implode(', ', array_slice($names, 0, 3)) . (count($names) > 3 ? '…' : '');
    }
    return $out ? $this->t('store.needs', ['what' => implode(' / ', $out)]) : $this->t('fleet.unfit');
};
$row = function (array $p, string $action, string $note = '') use ($details): string {
    $info = $details($p);
    return '<li class="part" data-filter-item="' . $this->e($this->name($p)) . '"><div><strong>' . $this->e($this->name($p)) . '</strong>'
        . ($p['dlc'] ? ' <span class="chip">DLC</span>' : '')
        . ($info !== '' ? '<span class="muted small">' . $this->e($info) . '</span>' : '')
        . ($note !== '' ? '<span class="muted small">' . $this->e($note) . '</span>' : '')
        . '</div><span class="price">' . $this->money(Store::price($p)) . '</span>' . $action . '</li>';
};
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main">
    <?= $this->include('partials/player_bar') ?>
    <header class="row-head">
      <p class="muted small"><a href="<?= $this->url('panel.store') ?>">← <?= $this->te('store.other') ?></a></p>
      <h1><?= $this->e($title) ?> <span class="muted small"><?= $this->e($veh['plate']) ?></span></h1>
      <p class="muted"><?= $this->te('store.vehicle_lead') ?></p>
      <p class="muted"><?= $this->te('market.cash', ['cash' => $this->money($cash)]) ?></p>
    </header>

    <?php if ($locked): ?><p class="notice"><?= $this->e($locked) ?></p><?php endif ?>
    <?php if ($quoteError): ?><p class="notice"><?= $this->e($quoteError) ?></p><?php endif ?>

    <nav class="chips store-cats" aria-label="<?= $this->te('panel.store') ?>">
      <?php foreach ($cats as $c): ?><a class="chip<?= $c === $cat ? ' chip--on' : '' ?>"<?= $c === $cat ? ' aria-current="true"' : '' ?> href="<?= $link(['cat' => $c]) ?>"><?= $this->te('store.cat.' . $c) ?></a><?php endforeach ?>
    </nav>

    <?php if ($quote): $part = $quote['part']; $old = $installed[$part['slot']] ?? null; $short = $cash < $quote['total']; ?>
    <form class="card card--accent form" method="post" action="<?= $this->e($here) ?>"><?= $this->csrf() ?>
      <input type="hidden" name="action" value="buy"><input type="hidden" name="part" value="<?= (int) $part['id'] ?>">
      <input type="hidden" name="slot" value="<?= $this->e($part['slot']) ?>"><input type="hidden" name="total" value="<?= (int) $quote['total'] ?>">
      <h2><?= $this->te('store.confirm') ?></h2>
      <dl class="kv">
        <div><dt><?= $this->e($this->slotName($part['slot'])) ?>: <?= $this->e($this->name($part)) ?><?= $old ? ' (' . $this->te('store.instead', ['part' => $this->name($old)]) . ')' : '' ?></dt><dd><?= $this->money(Store::price($part)) ?></dd></div>
        <?php foreach ($quote['replaced'] as $r): ?>
        <div><dt><?= $this->e($this->slotName($r['new']['slot'])) ?>: <?= $this->e($this->name($r['new'])) ?> (<?= $this->name($r['old']) === $this->name($r['new']) ? $this->te('store.same_name') : $this->te('store.instead', ['part' => $this->name($r['old'])]) ?>)</dt><dd><?= $this->money(Store::price($r['new'])) ?></dd></div>
        <?php endforeach ?>
        <?php foreach ($quote['removed'] as $r): ?>
        <div><dt><?= $this->e($this->slotName($r['slot'])) ?>: <?= $this->e($this->name($r)) ?></dt><dd><?= $this->te('store.goes') ?></dd></div>
        <?php endforeach ?>
        <div><dt><strong><?= $this->te('store.total') ?></strong></dt><dd class="big"><?= $this->money($quote['total']) ?></dd></div>
        <?php if (!$short): ?><div><dt><?= $this->te('store.left') ?></dt><dd><?= $this->money($cash - $quote['total']) ?></dd></div><?php endif ?>
      </dl>
      <?php if ($quote['replaced'] || $quote['removed']): ?><p class="small"><?= $this->te('store.chain') ?></p><?php endif ?>
      <?php if (Store::customColour($part)): ?>
      <label class="store-colour"><?= $this->te('store.colour') ?> <input type="color" name="colour" value="#<?= $this->e(strtolower($veh['paint_color'] ?? 'f5a524')) ?>"></label>
      <?php endif ?>
      <?php if ($short): ?><p class="neg"><?= $this->te('store.short', ['amount' => $this->money($quote['total'] - $cash)]) ?></p><?php endif ?>
      <div class="actions"><button class="btn" type="submit"<?= $short || $locked ? ' disabled' : '' ?>><?= $this->te('store.pay') ?></button>
        <a class="btn btn--ghost" href="<?= $link(['slot' => $part['slot']]) ?>"><?= $this->te('store.cancel') ?></a></div>
    </form>
    <?php endif ?>

    <?php if ($slot === null): ?>
    <div class="grid grid--3">
      <?php foreach ($slots[$cat] ?? [] as $s): $cur = $installed[$s] ?? null; ?>
      <a class="tile" href="<?= $link(['slot' => $s]) ?>">
        <span><?= $this->e($this->slotName($s)) ?></span>
        <strong<?= $cur ? '' : ' class="muted"' ?>><?= $cur ? $this->e($this->name($cur)) : $this->te('store.empty') ?></strong>
        <em class="muted small"><?= $this->te('store.options', ['n' => count(array_filter($garage['options'][$s], static fn ($p) => $p['fits'] && $p['dlc_ok']))]) ?></em>
      </a>
      <?php endforeach ?>
    </div>
    <?php else:
        $cur = $installed[$slot] ?? null;
        $groups = ['ok' => [], 'unfit' => [], 'dlc' => []];
        foreach ($garage['options'][$slot] as $p) {
            if ($cur && (int) $p['id'] === (int) $cur['id']) {
                continue;
            }
            $groups[!$p['dlc_ok'] ? 'dlc' : ($p['fits'] ? 'ok' : 'unfit')][] = $p;
        }
    ?>
    <section class="card" id="parts">
      <div class="store-head">
        <h2><?= $this->e($this->slotName($slot)) ?></h2>
        <a class="small" href="<?= $link(['cat' => $cat]) ?>">← <?= $this->te('store.cat.' . $cat) ?></a>
      </div>
      <div class="part part--on"><div><span class="tag"><?= $this->te('fleet.current') ?></span>
          <strong<?= $cur ? '' : ' class="muted"' ?>><?= $cur ? $this->e($this->name($cur)) : $this->te('store.empty') ?></strong>
          <?php if ($cur && $details($cur) !== ''): ?><span class="muted small"><?= $this->e($details($cur)) ?></span><?php endif ?>
          <?php if ($cur && Store::customColour($cur) && $veh['paint_color']): ?><span class="muted small">#<?= $this->e($veh['paint_color']) ?></span><?php endif ?></div>
        <?php if ($cur): ?><span class="price"><?= $this->money(Store::price($cur)) ?></span><?php endif ?>
        <?php if ($cur && !$locked && Store::customColour($cur)): ?><a class="btn btn--small btn--ghost" href="<?= $link(['part' => $cur['id']]) ?>"><?= $this->te('store.repaint') ?></a><?php endif ?>
        <?php if ($cur && !$locked && !in_array($slot, $garage['essential'], true)): ?>
        <form method="post" action="<?= $this->e($here) ?>"><?= $this->csrf() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="slot" value="<?= $this->e($slot) ?>">
          <button class="btn btn--small btn--ghost" type="submit" data-confirm="<?= $this->te('store.remove_confirm') ?>"><?= $this->te('store.remove') ?></button></form>
        <?php endif ?>
      </div>
      <?php if (count($garage['options'][$slot]) > 12): ?>
      <p class="filter"><input type="search" data-filter="#parts" placeholder="<?= $this->te('store.search') ?>" aria-label="<?= $this->te('store.search') ?>"></p>
      <?php endif ?>
      <?php if (!$groups['ok']): ?><p><?= $this->te('store.none') ?></p><?php endif ?>
      <ul class="part-list" data-filter-group>
        <?php foreach ($groups['ok'] as $p): ?>
        <?= $row($p, $locked ? '' : '<a class="btn btn--small' . ($cash < Store::price($p) ? ' btn--ghost' : '') . '" href="' . $link(['part' => $p['id']]) . '">' . $this->te('fleet.install') . '</a>') ?>
        <?php endforeach ?>
      </ul>
      <?php foreach (['unfit', 'dlc'] as $g): if (!$groups[$g]) continue; ?>
      <details class="parts" data-filter-group>
        <summary><?= $this->te('store.group_' . $g, ['n' => count($groups[$g])]) ?></summary>
        <ul class="part-list"><?php foreach ($groups[$g] as $p): ?><?= $row($p, '', $g === 'unfit' ? $needs($p) : '') ?><?php endforeach ?></ul>
      </details>
      <?php endforeach ?>
    </section>
    <?php endif ?>
  </div>
</div>
