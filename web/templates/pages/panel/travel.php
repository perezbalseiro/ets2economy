<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('panel.travel') . ' · ETS2 Economy'];
$modes = \Ets2Economy\Domain\Travel::MODES;
$fmt = ['lang' => $this->i18n->lang, 'modes' => $modes, 'cash' => $cash];
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main">
    <?= $this->include('partials/player_bar') ?>
    <header class="row-head">
      <h1><?= $this->te('travel.h1') ?></h1>
      <p class="muted"><?= $this->te('travel.lead', ['city' => $this->name($from)]) ?></p>
    </header>

    <?php if ($homeKm > 0):
        $hq = \Ets2Economy\Domain\Travel::quote('train', $homeKm); ?>
    <form class="card row-card" method="post"><?= $this->csrf() ?>
      <input type="hidden" name="action" value="home"><input type="hidden" name="mode" value="train">
      <div><strong><?= $this->te('travel.go_home') ?>: <?= $this->e($this->name($home)) ?></strong>
        <p class="muted small"><?= $this->te('travel.mode_train') ?> · <?= $this->num($homeKm) ?> km · <?= $this->money($hq['cost_cents']) ?> · <?= $this->e($this->i18n->duration($hq['duration_min'])) ?></p></div>
      <button class="btn btn--small" type="submit"><?= $this->te('travel.buy') ?></button>
    </form>
    <?php endif ?>

    <form class="card form travel" method="post" data-travel='<?= $this->e(json_encode($fmt)) ?>'>
      <?= $this->csrf() ?>
      <label><?= $this->te('travel.to') ?>
        <select name="to" required>
          <option value=""><?= $this->te('form.choose') ?></option>
          <?php foreach ($dest as $country => $list): ?>
          <optgroup label="<?= $this->e($country) ?>">
            <?php foreach ($list as $c): ?><option value="<?= $this->e($c['code']) ?>" data-km="<?= (int) $c['km'] ?>"<?= $selected === $c['code'] ? ' selected' : '' ?>><?= $this->e($this->name($c)) ?> · <?= $this->num($c['km']) ?> km</option><?php endforeach ?>
          </optgroup>
          <?php endforeach ?>
        </select>
      </label>
      <fieldset class="modes">
        <legend><?= $this->te('travel.mode') ?></legend>
        <?php foreach ($modes as $mode => $r): ?>
        <label class="mode">
          <input type="radio" name="mode" value="<?= $mode ?>"<?= $mode === 'train' ? ' checked' : '' ?>>
          <span class="mode__box">
            <strong><?= $this->te("travel.mode_{$mode}") ?></strong>
            <span class="muted small" data-quote="<?= $mode ?>"><?= $this->money($r['fixed']) ?> + <?= $this->money($r['per_km']) ?>/km</span>
          </span>
        </label>
        <?php endforeach ?>
      </fieldset>
      <p class="muted small"><?= $this->te('travel.cash', ['cash' => $this->money($cash)]) ?></p>
      <button class="btn" type="submit"><?= $this->te('travel.buy') ?></button>
    </form>

    <section class="card">
      <h2><?= $this->te('travel.history') ?></h2>
      <?php if ($trips): ?>
      <div class="table-wrap"><table>
        <thead><tr><th><?= $this->te('travel.route') ?></th><th><?= $this->te('travel.mode') ?></th><th class="num">km</th><th class="num"><?= $this->te('travel.price') ?></th><th class="num"><?= $this->te('travel.duration') ?></th></tr></thead>
        <tbody><?php foreach ($trips as $t): ?>
          <tr><td><?= $this->e($this->name($t, 'from_name')) ?> → <?= $this->e($this->name($t, 'to_name')) ?></td><td><?= $this->te('travel.mode_' . $t['mode']) ?></td><td class="num"><?= $this->num($t['distance_km']) ?></td><td class="num"><?= $this->money($t['cost_cents']) ?></td><td class="num"><?= $this->e($this->i18n->duration((int) $t['duration_min'])) ?></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
      <?php else: ?><p class="muted"><?= $this->te('travel.no_trips') ?></p><?php endif ?>
    </section>
  </div>
</div>
