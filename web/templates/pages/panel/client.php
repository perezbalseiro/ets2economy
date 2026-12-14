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
      <h2><?= $this->te('client.download_t') ?> <span class="tag"><?= $this->te('client.soon') ?></span></h2>
      <p class="muted"><?= $this->te('client.download') ?></p>
      <button class="btn btn--small" type="button" disabled><?= $this->te('client.download_btn') ?></button>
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
