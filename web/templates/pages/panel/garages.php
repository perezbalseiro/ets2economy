<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\Garages;
use Ets2Economy\Domain\Rentals;

$this->meta = ['title' => $this->t('panel.garages') . ' · ETS2 Economy'];
$me = (int) $this->player['id'];
$atHome = in_array($home['code'], array_column($garages, 'city_code'), true);
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main">
    <?= $this->include('partials/player_bar') ?>
    <header class="row-head">
      <h1><?= $this->te('panel.garages') ?></h1>
      <p class="muted"><?= $this->te('garage.lead') ?></p>
      <p class="muted"><?= $this->te('garage.usage', ['used' => $places['used'], 'total' => $places['total']]) ?> <?= $this->te('market.cash', ['cash' => $this->money($cash)]) ?></p>
      <?php if ($places['used'] > $places['total']): ?><p class="flash flash--info"><?= $this->te('garage.over') ?></p><?php endif ?>
    </header>
    <div class="grid">
      <?php if (!$atHome): ?>
      <article class="card">
        <p class="tag"><?= $this->te('garage.lent') ?></p>
        <h3><a href="<?= $this->url('city', ['slug' => $home['slug']]) ?>"><?= $this->e($this->name($home)) ?></a></h3>
        <p><?= $this->te('garage.one_place') ?></p>
        <p class="muted small"><?= $this->te('garage.lent_note') ?></p>
      </article>
      <?php endif ?>
      <?php foreach ($garages as $g):
          $mine = (int) $g['owner_player_id'] === $me;
          $value = Garages::value((int) $g['garage_price_cents'], (int) $g['places']); ?>
      <article class="card">
        <p class="tag"><?= $this->te($mine ? 'garage.owned' : 'garage.rented') ?></p>
        <h3><a href="<?= $this->url('city', ['slug' => $g['city_slug']]) ?>"><?= $this->e($this->name($g, 'city')) ?></a></h3>
        <dl class="kv">
          <div><dt><?= $this->te('garage.size') ?></dt><dd><?= (int) $g['places'] ?></dd></div>
          <?php if ($mine): ?><div><dt><?= $this->te('garage.value') ?></dt><dd><?= $this->money($value) ?></dd></div><?php endif ?>
        </dl>
        <?php if ($g['rental']): ?>
          <?= $this->include('partials/rental_box', ['asset' => 'garage', 'rental' => $g['rental'], 'mine' => !$mine, 'owner' => $g['owner_name']]) ?>
        <?php elseif ($g['listing_id']): ?>
          <p class="ok"><?= $this->te('rental.listed') ?></p>
          <?= $this->include('partials/asking', ['sale' => $g['sale_cents'], 'rent' => $g['rent_cents'], 'id' => (int) $g['listing_id'], 'to' => '', 'own' => true]) ?>
          <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="withdraw"><input type="hidden" name="listing" value="<?= (int) $g['listing_id'] ?>">
            <button class="btn btn--small btn--ghost" type="submit"><?= $this->te('fleet.withdraw') ?></button></form>
        <?php else: ?>
          <?php if ((int) $g['places'] < Garages::LARGE): ?>
          <details class="sell">
            <summary class="btn btn--small"><?= $this->te('garage.upgrade') ?></summary>
            <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="upgrade"><input type="hidden" name="garage" value="<?= (int) $g['id'] ?>">
              <p class="muted small"><?= $this->te('garage.upgrade_note', ['price' => $this->money(Garages::upgradePrice((int) $g['garage_price_cents']))]) ?></p>
              <button class="btn btn--small" type="submit"><?= $this->te('garage.upgrade') ?></button></form>
          </details>
          <?php endif ?>
          <?= $this->include('partials/ask_form', ['field' => 'garage', 'id' => (int) $g['id'], 'sale' => $value, 'rent' => Rentals::garageRent($value)]) ?>
          <details class="sell">
            <summary class="btn btn--small btn--ghost"><?= $this->te('garage.sell') ?></summary>
            <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="sell_system"><input type="hidden" name="garage" value="<?= (int) $g['id'] ?>">
              <p class="muted small"><?= $this->te('fleet.sell_confirm', ['amount' => $this->money(Garages::buyback((int) $g['garage_price_cents'], (int) $g['places']))]) ?></p>
              <button class="btn btn--small btn--danger" type="submit"><?= $this->te('garage.sell') ?></button></form>
          </details>
        <?php endif ?>
      </article>
      <?php endforeach ?>
    </div>

    <section class="card">
      <h2><?= $this->te('garage.get_t') ?></h2>
      <p class="muted"><?= $this->te('garage.get') ?></p>
      <form class="form" method="post"><?= $this->csrf() ?>
        <label><?= $this->te('garage.city') ?>
          <select name="city" required>
            <option value=""><?= $this->te('garage.choose') ?></option>
            <?php foreach ($cities as $country => $list): ?><optgroup label="<?= $this->e($country) ?>"><?php foreach ($list as $c): ?>
            <option value="<?= $this->e($c['code']) ?>"<?= $c['code'] === $this->player['current_city'] ? ' selected' : '' ?>><?= $this->te('garage.option', ['city' => $this->name($c), 'price' => $this->money($c['garage_price_cents']), 'rent' => $this->money(Rentals::garageRent((int) $c['garage_price_cents']))]) ?></option>
            <?php endforeach ?></optgroup><?php endforeach ?>
          </select></label>
        <p class="actions"><button class="btn btn--small" type="submit" name="action" value="buy"><?= $this->te('market.buy') ?></button>
          <button class="btn btn--small btn--ghost" type="submit" name="action" value="rent"><?= $this->te('rental.rent') ?></button></p>
      </form>
    </section>

    <section class="section">
      <h2 class="section__title"><?= $this->te('garage.market_t') ?></h2>
      <?php if ($listings): ?><?= $this->include('partials/garage_listings', ['listings' => $listings]) ?>
      <?php else: ?><p class="empty"><?= $this->te('garage.market_empty') ?></p><?php endif ?>
    </section>
  </div>
</div>
