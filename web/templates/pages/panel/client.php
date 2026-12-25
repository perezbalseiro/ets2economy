<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('panel.client') . ' · ' . $this->t('panel.settings') . ' · ETS2 Economy'];
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main settings">
    <?= $this->include('partials/settings_tabs') ?>
    <p class="muted"><?= $this->te('client.lead') ?></p>
    <section class="card">
      <h2><?= $this->te('client.download_t') ?> <span class="tag"><?= $this->te($download ? 'client.test_version' : 'client.soon') ?></span></h2>
      <?php if ($download): ?>
      <ol>
        <li><?= $this->te('client.step1') ?></li>
        <li><?= $this->te('client.step2') ?></li>
        <li><?= $this->te('client.step3', ['city' => $this->name($home)]) ?></li>
        <li><?= $this->te('client.step4') ?></li>
      </ol>
      <p><a class="btn btn--small" href="<?= $this->e($download['url']) ?>" download><?= $this->te('client.download_btn') ?></a> <a href="<?= $this->url('manual') ?>"><?= $this->te('nav.manual') ?></a> <span class="muted small"><?= $this->te('client.version') ?> <?= $this->e($download['version']) ?> · <?= $this->num($download['kb']) ?> KB · Windows 10/11</span></p>
      <p class="muted small"><?= $this->te('client.smartscreen') ?></p>
      <?php else: ?>
      <p class="muted"><?= $this->te('client.download') ?></p>
      <?php endif ?>
    </section>
    <section class="card">
      <h2><?= $this->te('link.title') ?> <span class="tag<?= $link['online'] ? ' tag--done' : '' ?>"><?= $this->te($link['online'] ? 'link.online' : 'link.offline') ?></span></h2>
      <?php if (!$link['sync'] && !$link['live']): ?>
      <p class="muted"><?= $this->te('link.none') ?></p>
      <?php endif ?>
      <?php if ($link['live']): $l = $link['live']; ?>
      <div class="tiles">
        <div class="tile"><span><?= $this->te('link.truck') ?></span><strong><?= $this->e($l['truck'] ?: '—') ?></strong></div>
        <div class="tile"><span><?= $this->te('map.speed') ?></span><strong><?= $link['online'] ? $this->num($l['speed_kmh']) . ' km/h' : '—' ?></strong></div>
        <div class="tile"><span><?= $this->te('link.odometer') ?></span><strong><?= $this->num($l['odometer_km']) ?> km</strong></div>
        <div class="tile"><span><?= $this->te('link.fuel') ?></span><strong><?= $this->num($l['fuel_l']) ?> l</strong></div>
        <div class="tile"><span><?= $this->te('link.job') ?></span><strong><?= $l['from'] ? $this->e($l['from'] . ' → ' . $l['to']) : '—' ?></strong></div>
        <div class="tile"><span><?= $this->te('link.clock') ?></span><strong><?= $this->e($this->i18n->gameTime($l['game_time'])) ?></strong></div>
      </div>
      <p><a class="btn btn--small btn--ghost" href="<?= $this->url('map') ?>"><?= $this->te('home.cta_map') ?></a></p>
      <?php endif ?>
      <?php if ($link['sync']): $s = $link['sync']; ?>
      <p><?= $this->te('link.last_sync', ['when' => $s['when'], 'money' => $this->num($s['money']), 'xp' => $this->num($s['experience'])]) ?></p>
      <?php endif ?>
      <?php if ($link['events']): ?>
      <div class="table-wrap"><table>
        <thead><tr><th><?= $this->te('link.event') ?></th><th><?= $this->te('link.detail') ?></th><th><?= $this->te('link.clock') ?></th></tr></thead>
        <tbody><?php foreach ($link['events'] as $ev): ?>
          <tr><td><?= $this->te('link.ev.' . $ev['type']) ?></td><td class="small"><?= $this->e($ev['detail']) ?></td><td class="small"><?= $this->e($this->i18n->gameTime($ev['game_time'])) ?></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
      <?php endif ?>
      <p class="muted small"><?= $this->te('link.note') ?></p>
    </section>
    <h2><?= $this->te('client.keys_t') ?></h2>
    <?php if ($newToken): ?>
    <section class="card card--accent">
      <h2><?= $this->te('client.new_token') ?></h2>
      <p class="muted"><?= $this->te('client.copy_now') ?></p>
      <p><code class="token" data-copy><?= $this->e($newToken) ?></code></p>
    </section>
    <?php endif ?>
    <form class="card form row-card" method="post"><?= $this->csrf() ?>
      <label><?= $this->te('client.label') ?><input name="label" maxlength="60" placeholder="<?= $this->te('client.label_ph') ?>"></label>
      <button class="btn btn--small" type="submit"><?= $this->te('client.create') ?></button>
    </form>
    <?php if ($tokens): ?>
    <div class="table-wrap"><table>
      <thead><tr><th><?= $this->te('client.label') ?></th><th><?= $this->te('client.created') ?></th><th><?= $this->te('client.last_used') ?></th><th></th></tr></thead>
      <tbody><?php foreach ($tokens as $t): ?>
        <tr>
          <td><?= $this->e($t['label']) ?></td><td class="small"><?= $this->e($t['created_at']) ?></td><td class="small"><?= $this->e($t['last_used_at'] ?? '—') ?></td>
          <td><?php if ($t['revoked_at']): ?><span class="muted small"><?= $this->te('client.revoked') ?></span><?php else: ?>
            <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><button class="link" type="submit"><?= $this->te('client.revoke') ?></button></form>
          <?php endif ?></td>
        </tr>
      <?php endforeach ?></tbody>
    </table></div>
    <?php endif ?>
  </div>
</div>
