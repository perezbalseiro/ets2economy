<?php /** @var \Ets2Economy\Web\View $this */ ?>
<div class="grid">
<?php foreach ($listings as $l):
    $wear = max((float) $l['wear_engine'], (float) $l['wear_cabin'], (float) $l['wear_chassis']); ?>
  <article class="card listing">
    <p class="tag"><?= $this->te('vehicle.' . $l['kind']) ?></p>
    <h3><?= $this->e($l['model']) ?></h3>
    <dl class="kv">
      <div><dt><?= $this->te('vehicle.odometer') ?></dt><dd><?= $this->num($l['odometer_km']) ?> km</dd></div>
      <div><dt><?= $this->te('vehicle.wear') ?></dt><dd><?= $this->num($wear * 100, 0) ?> %</dd></div>
      <div><dt><?= $this->te('vehicle.where') ?></dt><dd><a href="<?= $this->url('city', ['slug' => $l['city_slug']]) ?>"><?= $this->e($this->name($l, 'city')) ?></a></dd></div>
      <div><dt><?= $this->te('vehicle.seller') ?></dt><dd><?= $this->te('vehicle.seller_' . $l['seller_type']) ?></dd></div>
    </dl>
    <p class="price"><?= $this->money($l['price_cents']) ?></p>
  </article>
<?php endforeach ?>
</div>
