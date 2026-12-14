<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('panel.licenses') . ' · ETS2 Economy'];
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main">
    <?= $this->include('partials/player_bar') ?>
    <header class="row-head">
      <h1><?= $this->te('panel.licenses') ?></h1>
      <p class="muted"><?= $this->te('lic.lead', ['km' => $this->num($this->player['driven_km']), 'cash' => $this->money($cash)]) ?></p>
    </header>
    <?php if ($exam): ?>
    <section class="card card--accent exam">
      <p class="tag"><?= $this->te('exam.in_progress') ?></p>
      <h2><?= $this->te('exam.title', ['code' => $exam['license_code']]) ?></h2>
      <p class="route"><strong><?= $this->e($this->name($exam, 'from_name')) ?></strong> → <strong><?= $this->e($this->name($exam, 'to_name')) ?></strong> · <?= $this->num($exam['distance_km']) ?> km</p>
      <p class="muted"><?= $this->te('exam.drive') ?></p>
      <?php if ($simulate): ?>
      <div class="actions">
        <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="exam_pass">
          <button class="btn" type="submit"><?= $this->te('exam.simulate_pass') ?></button></form>
        <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="exam_fail">
          <button class="btn btn--ghost" type="submit"><?= $this->te('exam.simulate_fail') ?></button></form>
      </div>
      <p class="muted small"><?= $this->te('exam.simulate_help') ?></p>
      <?php endif ?>
    </section>
    <?php endif ?>
    <div class="grid">
      <?php $licName = array_column(array_map(fn ($x) => ['c' => $x['code'], 'n' => $this->name($x)], $licenses), 'n', 'c');
      foreach ($licenses as $l): $price = (int) round($l['price_eur'] * 100); ?>
      <article class="card lic<?= $l['owned'] ? ' lic--owned' : ($l['blocked_by'] ? ' lic--blocked' : '') ?>">
        <p class="tag"><?= $this->e($l['code']) ?></p>
        <h3><?= $this->e($this->name($l)) ?></h3>
        <p class="muted small"><?= $this->te('lic.desc.' . $l['code']) ?></p>
        <dl class="kv">
          <div><dt><?= $this->te('lic.requires') ?></dt><dd><?= $l['requires'] ? $this->e($l['requires']) : '—' ?></dd></div>
          <div><dt><?= $this->te('lic.min_km') ?></dt><dd><?= $this->num($l['min_km']) ?> km</dd></div>
          <div><dt><?= $this->te('lic.price') ?></dt><dd><?= $price > 0 ? $this->money($price) : $this->te('lic.free') ?></dd></div>
        </dl>
        <?php if ($l['exam']): $h = $exam_history[$l['code']] ?? ['attempts' => 0, 'failed' => 0]; ?>
          <p class="small"><?= $this->te('exam.rules', ['min' => $this->num($exam_km[0]), 'max' => $this->num($exam_km[1])]) ?></p>
          <?php if ($h['attempts'] > 0): ?><p class="muted small"><?= $this->te('exam.history', ['n' => $h['attempts'], 'f' => $h['failed']]) ?></p><?php endif ?>
        <?php endif ?>
        <?php if ($l['owned']): ?>
          <p class="ok"><?= $this->te('lic.owned') ?></p>
        <?php elseif ($l['exam'] && $exam && $exam['license_code'] === $l['code']): ?>
          <p class="muted small"><?= $this->te('exam.in_progress') ?></p>
        <?php elseif ($l['blocked_by']): ?>
          <p class="muted small"><?= $this->te('lic.blocked_' . $l['blocked_by'], ['code' => $licName[$l['requires']] ?? $l['requires'], 'km' => $this->num($l['min_km'])]) ?></p>
        <?php else: ?>
          <form method="post"><?= $this->csrf() ?><input type="hidden" name="code" value="<?= $this->e($l['code']) ?>">
            <button class="btn btn--small" type="submit"<?= $cash < $price ? ' disabled' : '' ?>><?= $this->te($l['exam'] ? 'exam.buy' : 'lic.buy') ?></button>
            <?php if ($cash < $price): ?><span class="muted small"><?= $this->te('err.no_money') ?></span><?php endif ?>
          </form>
        <?php endif ?>
      </article>
      <?php endforeach ?>
    </div>
  </div>
</div>
