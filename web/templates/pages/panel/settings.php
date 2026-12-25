<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = ['title' => $this->t('settings.tab.panel.settings') . ' · ' . $this->t('panel.settings') . ' · ETS2 Economy'];
$p = $this->player;
$home = $this->old['residence_city'] ?? $p['residence_city'];
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main settings">
    <?= $this->include('partials/settings_tabs') ?>

    <section class="card form" id="avatar">
      <h2><?= $this->te('settings.avatar_t') ?></h2>
      <div class="avatar-row">
        <?= $this->avatar($p, 'avatar avatar--xl') ?>
        <form method="post" enctype="multipart/form-data" class="avatar-form"><?= $this->csrf() ?>
          <input type="hidden" name="action" value="avatar">
          <label><?= $this->te('settings.avatar_file') ?>
            <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required>
          </label>
          <p class="muted small"><?= $this->te('settings.avatar_help') ?></p>
          <div class="actions">
            <button class="btn btn--small" type="submit"><?= $this->te('settings.avatar_upload') ?></button>
          </div>
        </form>
        <?php if ($p['avatar']): ?>
        <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="avatar_remove">
          <button class="link" type="submit"><?= $this->te('settings.avatar_remove') ?></button>
        </form>
        <?php endif ?>
      </div>
    </section>

    <form class="card form" method="post"><?= $this->csrf() ?>
      <h2><?= $this->te('settings.profile_t') ?></h2>
      <input type="hidden" name="action" value="profile">
      <label><?= $this->te('form.display_name') ?>
        <input name="display_name" value="<?= $this->old('display_name', $p['display_name']) ?>" required minlength="3" maxlength="40" autocomplete="nickname">
        <span class="muted small"><?= $this->te('form.display_name_help') ?></span>
      </label>
      <label><?= $this->te('form.email') ?>
        <input type="email" name="email" value="<?= $this->old('email', $p['email']) ?>" required autocomplete="email">
      </label>
      <label><?= $this->te('settings.language') ?>
        <select name="locale"><option value="es"<?= $p['locale'] === 'es' ? ' selected' : '' ?>>Español</option><option value="en"<?= $p['locale'] === 'en' ? ' selected' : '' ?>>English</option></select>
      </label>
      <label><?= $this->te('settings.password_current') ?>
        <input type="password" name="password" autocomplete="current-password">
        <span class="muted small"><?= $this->te('settings.email_help') ?></span>
      </label>
      <button class="btn btn--small" type="submit"><?= $this->te('settings.save') ?></button>
    </form>

    <form class="card form" method="post" id="game-path"><?= $this->csrf() ?>
      <h2><?= $this->te('settings.game_path_t') ?></h2>
      <input type="hidden" name="action" value="game_path">
      <label><?= $this->te('settings.game_path') ?>
        <input name="game_profile_path" value="<?= $this->old('game_profile_path', (string) ($p['game_profile_path'] ?? '')) ?>" maxlength="400" spellcheck="false" autocomplete="off" placeholder="C:\Users\…\Documents\Euro Truck Simulator 2\profiles">
        <span class="muted small"><?= $this->te('settings.game_path_help') ?></span>
      </label>
      <button class="btn btn--small" type="submit"><?= $this->te('settings.save') ?></button>
    </form>
    <form class="card form card--danger" method="post" id="restart"><?= $this->csrf() ?>
      <h2><?= $this->te('settings.restart_t') ?></h2>
      <input type="hidden" name="action" value="restart">
      <p class="muted"><?= $this->te('settings.restart_help') ?></p>
      <p class="muted"><?= $this->te('settings.restart_keep') ?></p>
      <p class="muted"><?= $this->te('settings.restart_game') ?></p>
      <label><?= $this->te('form.residence') ?>
        <select name="residence_city" required>
          <?php foreach ($cities as $country => $list): ?>
          <optgroup label="<?= $this->e($country) ?>">
            <?php foreach ($list as $c): ?><option value="<?= $this->e($c['code']) ?>"<?= $home === $c['code'] ? ' selected' : '' ?>><?= $this->e($this->name($c)) ?></option><?php endforeach ?>
          </optgroup>
          <?php endforeach ?>
        </select>
        <small><?= $this->te('form.residence_help') ?></small>
      </label>
      <label><?= $this->te('settings.password_current') ?>
        <input type="password" name="password" required autocomplete="current-password">
      </label>
      <label class="check"><input type="checkbox" name="confirm" value="1" required> <?= $this->te('settings.delete_check') ?></label>
      <button class="btn btn--small btn--danger" type="submit" data-confirm="<?= $this->te('settings.restart_confirm_js') ?>"><?= $this->te('settings.restart_btn') ?></button>
    </form>
    <form class="card form card--danger" method="post"><?= $this->csrf() ?>
      <h2><?= $this->te('settings.delete_t') ?></h2>
      <input type="hidden" name="action" value="delete">
      <p class="muted"><?= $this->te('settings.delete_help') ?></p>
      <label><?= $this->te('settings.password_current') ?>
        <input type="password" name="password" required autocomplete="current-password">
      </label>
      <?php if (!empty($p['totp_enabled_at'])): ?>
      <label><?= $this->te('security.code') ?>
        <input name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="20">
      </label>
      <?php endif ?>
      <label class="check"><input type="checkbox" name="confirm" value="1" required> <?= $this->te('settings.delete_check') ?></label>
      <button class="btn btn--small btn--danger" type="submit" data-confirm="<?= $this->te('settings.delete_confirm_js') ?>"><?= $this->te('settings.delete_btn') ?></button>
    </form>
  </div>
</div>
