<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\VehicleCatalog;

$name = $this->name($model);
$from = $configs ? (int) $configs[0]['price_cents'] : 0;
$count = array_sum(array_map('count', $parts));
$this->meta = [
    'title' => $this->t('catalog.model_title', ['model' => $name]),
    'description' => $this->t('catalog.model_description', ['model' => $name, 'parts' => $this->num($count),
        'price' => $from ? $this->money($from) : '—']),
    'jsonld' => [
        ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $name, 'brand' => ['@type' => 'Brand', 'name' => $model['brand']],
         'category' => $this->t('vehicle.' . $model['kind'])],
        $this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('nav.vehicles'), $this->url('vehicles')],
            [$name, $this->url('vehicle', ['slug' => $model['slug']])]]),
    ],
];
$groups = ['main' => [], 'accessory' => [], 'paint' => [], 'wheel' => []];
foreach ($parts as $slot => $list) {
    $groups[VehicleCatalog::slotGroup($slot)][$slot] = $list;
}
$specs = static fn (array $p) => $p['specs'] ? json_decode((string) $p['specs'], true) : [];
?>
<div class="wrap">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <a href="<?= $this->url('vehicles') ?>"><?= $this->te('nav.vehicles') ?></a> / <span><?= $this->e($name) ?></span></nav>
    <div class="vhead"><div>
    <h1><?= $this->e($name) ?></h1>
    <p class="lead"><?= $this->te('vehicle.' . $model['kind']) ?> · <?= $model['dlc_name'] ? 'DLC ' . $this->e($model['dlc_name']) : $this->te('catalog.base_game') ?>
      <?= $model['electric'] ? ' · ' . $this->te('catalog.electric') : '' ?></p>
    <?php if ($model['kind'] === 'bus'): ?><p class="muted"><?= $this->te('catalog.bus_note') ?></p><?php endif ?>
    <?php if (!$model['sold_new'] && $model['kind'] !== 'bus'): ?><p class="muted"><?= $this->te('catalog.used_only_long') ?></p><?php endif ?>
    <?php if ($cash !== null): ?><p class="muted"><?= $this->te('market.cash', ['cash' => $this->money($cash)]) ?></p><?php endif ?>
    </div><?= $this->vehiclePhoto($model['slug'], $name, false) ?></div>
  </header>

  <?php if ($configs): ?>
  <section class="section">
    <h2 class="section__title"><?= $this->te($model['sold_new'] ? 'catalog.configs_t' : 'catalog.configs_ref_t') ?></h2>
    <div class="grid grid--3">
      <?php foreach ($configs as $c): $main = array_filter($c['part_rows'], static fn ($p) => in_array($p['slot'], ['chassis', 'cabin', 'engine', 'transmission', 'body'], true)); ?>
      <article class="card">
        <p class="tag"><?= $this->e($this->name($c)) ?><?= $c['dlc'] && $c['dlc'] !== $model['dlc'] ? ' · DLC' : '' ?></p>
        <ul class="plain small">
          <?php foreach ($main as $p): ?><li><span class="muted"><?= $this->te('slot.' . $p['slot']) ?>:</span> <?= $this->e($this->name($p)) ?></li><?php endforeach ?>
        </ul>
        <p class="price"><?= $this->money($c['price_cents']) ?></p>
        <?php if ($model['sold_new']): ?><p class="muted"><?= $this->te('rental.or_from', ['rent' => $this->money(\Ets2Economy\Domain\Lenders::from((int) $c['price_cents'], false, 0))]) ?></p><?php endif ?>
        <?php if ($model['sold_new'] && $this->player): ?>
        <form method="post"><?= $this->csrf() ?><input type="hidden" name="config" value="<?= (int) $c['id'] ?>">
          <button class="btn btn--small" type="submit" name="action" value="buy_new"<?= $cash < (int) $c['price_cents'] ? ' disabled' : '' ?>><?= $this->te('catalog.buy_new') ?></button>
          <a class="btn btn--small btn--ghost" href="<?= $this->url('panel.bank') ?>?config=<?= (int) $c['id'] ?>"><?= $this->te('bank.finance') ?></a>
          <a class="btn btn--small btn--ghost" href="<?= $this->url('panel.leasing') ?>?config=<?= (int) $c['id'] ?>"><?= $this->te('rental.rent') ?></a>
          <?php if ($cash < (int) $c['price_cents']): ?><span class="muted small"><?= $this->te('err.no_money') ?></span><?php endif ?>
        </form>
        <?php endif ?>
      </article>
      <?php endforeach ?>
    </div>
    <?php if ($model['sold_new'] && $this->player): ?><p class="muted small"><?= $this->te('catalog.buy_where') ?></p><?php endif ?>
  </section>
  <?php endif ?>

  <?php if ($used): ?>
  <section class="section">
    <h2 class="section__title"><?= $this->te('catalog.used_t') ?></h2>
    <?= $this->include('partials/listings', ['listings' => $used]) ?>
  </section>
  <?php endif ?>

  <?php if ($parts): ?>
  <section class="section">
    <h2 class="section__title"><?= $this->te('catalog.parts_t', ['n' => $this->num($count)]) ?></h2>
    <p class="muted"><?= $this->te('catalog.parts_lead') ?></p>
    <?php foreach ($groups as $group => $slots): if (!$slots) continue; ?>
    <h3><?= $this->te('catalog.group_' . $group) ?></h3>
    <?php foreach ($slots as $slot => $list): ?>
    <details class="card parts"<?= $group === 'main' && in_array($slot, ['engine', 'transmission', 'chassis', 'cabin', 'body'], true) ? ' open' : '' ?>>
      <summary><strong><?= $this->e($this->slotName($slot)) ?></strong> <span class="muted small">· <?= count($list) ?></span></summary>
      <div class="table-wrap"><table>
        <thead><tr><th><?= $this->te('catalog.part') ?></th><th><?= $this->te('catalog.details') ?></th><th><?= $this->te('catalog.type') ?></th><th class="num"><?= $this->te('catalog.price') ?></th></tr></thead>
        <tbody>
        <?php foreach ($list as $p): $s = $specs($p); ?>
          <tr>
            <td><?= $this->e($this->name($p)) ?><?= $p['dlc'] && $p['dlc'] !== $model['dlc'] ? ' <span class="chip">DLC</span>' : '' ?></td>
            <td class="muted small"><?= $this->e(implode(' · ', ($this->i18n->lang === 'en' ? ($s['info_en'] ?? []) : ($s['info'] ?? []))) ?: (isset($s['kerb_kg']) ? $this->num($s['kerb_kg']) . ' kg' : '')) ?></td>
            <td class="small"><?= $this->te('part_type.' . $p['part_type']) ?></td>
            <td class="num"><?= $this->money($p['price_cents']) ?></td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table></div>
    </details>
    <?php endforeach ?>
    <?php endforeach ?>
  </section>
  <?php endif ?>
</div>
