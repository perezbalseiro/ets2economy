<?php /** @var \Ets2Economy\Web\View $this */
// $listings: anuncios de Garages::listings()
?>
<div class="grid">
<?php foreach ($listings as $l): $own = $this->player && (int) $l['owner_player_id'] === (int) $this->player['id']; ?>
  <article class="card listing">
    <p class="tag"><?= $this->te('garage.places', ['n' => (int) $l['places']]) ?></p>
    <h3><a href="<?= $this->url('city', ['slug' => $l['city_slug']]) ?>"><?= $this->e($this->name($l, 'city')) ?></a></h3>
    <dl class="kv">
      <div><dt><?= $this->te('vehicle.seller') ?></dt><dd><?= $this->e($l['owner_name']) ?></dd></div>
      <div><dt><?= $this->te('garage.value') ?></dt><dd><?= $this->money(\Ets2Economy\Domain\Garages::value((int) $l['garage_price_cents'], (int) $l['places'])) ?></dd></div>
    </dl>
    <?php if ($l['description']): ?><p class="muted small"><?= $this->e($l['description']) ?></p><?php endif ?>
    <?= $this->include('partials/asking', ['sale' => $l['sale_cents'], 'rent' => $l['rent_cents'], 'id' => (int) $l['listing_id'], 'to' => $this->url('panel.garages'), 'own' => $own]) ?>
  </article>
<?php endforeach ?>
</div>
