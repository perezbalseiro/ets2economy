<?php /** @var \Ets2Economy\Web\View $this */
// $shops: filas de Dealerships. Las más cercanas al jugador en tarjetas y todas por país, con buscador.
$route = $shops[0]['kind'] === 'used' ? 'market.shop' : 'market.dealer';
$countries = [];
foreach ($shops as $s) {
    $countries[$this->name($s, 'country')][] = $s;
}
$sort = new \Collator($this->i18n->lang);
uksort($countries, [$sort, 'compare']);
?>
<?php if ($this->player): ?>
<section class="section">
  <h2 class="section__title"><?= $this->te('shop.near') ?></h2>
  <div class="grid grid--3">
    <?php foreach (array_slice($shops, 0, 3) as $s): ?>
    <a class="card shop" href="<?= $this->url($route, ['slug' => $s['slug']]) ?>">
      <h3><?= $this->icon('pin') ?><?= $this->e($this->shopName($s)) ?></h3>
      <p><?= $this->e($this->name($s, 'city')) ?>, <?= $this->e($this->name($s, 'country')) ?></p>
      <p><?php if ($s['km'] === 0): ?><span class="tag tag--done"><?= $this->te('shop.here') ?></span><?php else: ?><?= $this->te('shop.km', ['km' => $this->num($s['km'])]) ?><?php endif ?></p>
    </a>
    <?php endforeach ?>
  </div>
</section>
<?php endif ?>
<section class="section">
  <div class="catalog__head">
    <h2 class="section__title"><?= $this->te('shop.all', ['n' => count($shops)]) ?></h2>
    <label class="catalog__pick"><?= $this->te('shop.search') ?><input type="search" data-filter="#shops" placeholder="<?= $this->te('shop.search_ph') ?>"></label>
  </div>
  <div class="shop-list" id="shops">
    <?php foreach ($countries as $country => $list): ?>
    <div data-filter-group>
      <h3><?= $this->e($country) ?></h3>
      <ul>
        <?php foreach ($list as $s): ?>
        <li data-filter-item="<?= $this->e($country . ' ' . $this->shopName($s) . ' ' . $this->name($s, 'city')) ?>"><a href="<?= $this->url($route, ['slug' => $s['slug']]) ?>"><?= $this->e($s['kind'] === 'used' ? $this->shopName($s) : $this->name($s, 'city')) ?></a>
          <?php if (isset($s['km'])): ?><span class="muted small"><?= $s['km'] === 0 ? $this->te('shop.here') : $this->num($s['km']) . ' km' ?></span><?php endif ?></li>
        <?php endforeach ?>
      </ul>
    </div>
    <?php endforeach ?>
  </div>
</section>
