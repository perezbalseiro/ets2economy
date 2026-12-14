<?php
/** @var \Ets2Economy\Web\View $this */
/** @var array $user */ /** @var bool $totp */ /** @var ?array $setup */ /** @var ?array $codes */
/** @var int $codesLeft */ /** @var array $events */
$this->meta = ['title' => $this->t('panel.security') . ' · ' . $this->t('panel.settings') . ' · ETS2 Economy'];
$pw = fn () => '<label>' . $this->te('settings.password_current')
    . '<input type="password" name="password" required autocomplete="current-password"></label>';
$code = fn () => '<label>' . $this->te('security.code')
    . '<input name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="20" spellcheck="false">'
    . '<span class="muted small">' . $this->te('security.code_help') . '</span></label>';
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main settings">
    <?= $this->include('partials/settings_tabs') ?>
    <p class="muted"><?= $this->te('security.lead') ?></p>

    <?php if ($codes): ?>
    <section class="card card--accent" id="codes">
      <h2><?= $this->te('security.codes_t') ?></h2>
      <p><?= $this->te('security.codes_once') ?></p>
      <ol class="recovery-codes"><?php foreach ($codes as $c): ?><li><code><?= $this->e($c) ?></code></li><?php endforeach ?></ol>
      <p><code class="token" data-copy><?= $this->e(implode("\n", $codes)) ?></code></p>
    </section>
    <?php endif ?>

    <form class="card form" method="post" id="password"><?= $this->csrf() ?>
      <h2><?= $this->te('settings.password_t') ?></h2>
      <input type="hidden" name="action" value="password">
      <label><?= $this->te('settings.password_current') ?>
        <input type="password" name="current" required autocomplete="current-password">
      </label>
      <label><?= $this->te('settings.password_new') ?>
        <input type="password" name="new" required minlength="10" autocomplete="new-password">
        <span class="muted small"><?= $this->te('form.password_help') ?></span>
      </label>
      <label><?= $this->te('settings.password_repeat') ?>
        <input type="password" name="repeat" required minlength="10" autocomplete="new-password">
      </label>
      <button class="btn btn--small" type="submit"><?= $this->te('settings.password_save') ?></button>
    </form>

    <section class="card form" id="2fa">
      <h2><?= $this->te('security.2fa_t') ?>
        <span class="tag <?= $totp ? 'tag--done' : '' ?>"><?= $this->te($totp ? 'security.on' : 'security.off') ?></span></h2>
      <?php if ($totp): ?>
        <p class="muted"><?= $this->te('security.2fa_on_help', ['date' => (string) $user['totp_enabled_at']]) ?></p>
        <p><?= $this->te('security.codes_left', ['n' => $codesLeft]) ?></p>
        <details>
          <summary><?= $this->te('security.codes_regen') ?></summary>
          <form method="post" class="form"><?= $this->csrf() ?><input type="hidden" name="action" value="recovery">
            <?= $pw() ?><?= $code() ?>
            <button class="btn btn--small" type="submit"><?= $this->te('security.codes_regen_btn') ?></button>
          </form>
        </details>
        <details>
          <summary><?= $this->te('security.2fa_disable') ?></summary>
          <form method="post" class="form"><?= $this->csrf() ?><input type="hidden" name="action" value="totp_disable">
            <p class="muted small"><?= $this->te('security.2fa_disable_help') ?></p>
            <?= $pw() ?><?= $code() ?>
            <button class="btn btn--small btn--danger" type="submit"><?= $this->te('security.2fa_disable_btn') ?></button>
          </form>
        </details>
      <?php elseif ($setup): ?>
        <ol class="steps-plain">
          <li><?= $this->te('security.setup_1') ?></li>
          <li><?= $this->te('security.setup_2') ?></li>
        </ol>
        <div class="qr-row">
          <div class="qr"><?= $setup['qr'] ?></div>
          <div>
            <p class="muted small"><?= $this->te('security.manual') ?></p>
            <p><code class="token" data-copy><?= $this->e($setup['secret']) ?></code></p>
            <p class="muted small"><?= $this->te('security.manual_help') ?></p>
          </div>
        </div>
        <form method="post" class="form"><?= $this->csrf() ?><input type="hidden" name="action" value="totp_enable">
          <p><?= $this->te('security.setup_3') ?></p>
          <label><?= $this->te('security.code_app') ?>
            <input name="code" required inputmode="numeric" pattern="[0-9 ]{6,7}" autocomplete="one-time-code" maxlength="7">
          </label>
          <?= $pw() ?>
          <div class="actions">
            <button class="btn btn--small" type="submit"><?= $this->te('security.2fa_enable_btn') ?></button>
          </div>
        </form>
        <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="totp_cancel">
          <button class="link" type="submit"><?= $this->te('security.cancel') ?></button></form>
      <?php else: ?>
        <p><?= $this->te('security.2fa_off_help') ?></p>
        <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="totp_start">
          <button class="btn btn--small" type="submit"><?= $this->te('security.2fa_start') ?></button></form>
      <?php endif ?>
    </section>

    <section class="card form">
      <h2><?= $this->te('security.email_t') ?></h2>
      <?php if ($user['email_verified_at']): ?>
        <p><span class="tag tag--done"><?= $this->te('security.verified') ?></span> <?= $this->e($user['email']) ?></p>
      <?php else: ?>
        <p><span class="tag"><?= $this->te('security.unverified') ?></span> <?= $this->e($user['email']) ?></p>
        <p class="muted small"><?= $this->te('security.verify_help') ?></p>
        <form method="post"><?= $this->csrf() ?><input type="hidden" name="action" value="verify_email">
          <button class="btn btn--small" type="submit"><?= $this->te('security.verify_send') ?></button></form>
      <?php endif ?>
    </section>

    <form class="card form" method="post"><?= $this->csrf() ?>
      <h2><?= $this->te('security.sessions_t') ?></h2>
      <input type="hidden" name="action" value="logout_all">
      <p class="muted"><?= $this->te('security.sessions_help') ?></p>
      <?= $pw() ?>
      <button class="btn btn--small" type="submit"><?= $this->te('security.sessions_btn') ?></button>
    </form>

    <section class="card">
      <h2><?= $this->te('security.activity_t') ?></h2>
      <?php if (!$events): ?><p class="muted"><?= $this->te('security.activity_none') ?></p><?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th><?= $this->te('security.when') ?></th><th><?= $this->te('security.what') ?></th><th><?= $this->te('security.device') ?></th></tr></thead>
        <tbody><?php foreach ($events as $e): ?>
          <tr>
            <td class="small"><?= $this->e($e['created_at']) ?></td>
            <td><?= $this->i18n->has('security.ev.' . $e['event']) ? $this->te('security.ev.' . $e['event']) : $this->e($e['event']) ?></td>
            <td class="small"><?= $this->e($e['user_agent'] ?: '—') ?><?= $e['this_ip'] ? ' · ' . $this->te('security.this_network') : '' ?></td>
          </tr>
        <?php endforeach ?></tbody>
      </table></div>
      <?php endif ?>
    </section>
  </div>
</div>
