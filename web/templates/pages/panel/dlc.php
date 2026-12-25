<?php
/** @var \Ets2Economy\Web\View $this */
/** @var array $dlcs */ /** @var bool $reported */ /** @var ?string $syncedAt */
$this->meta = ['title' => $this->t('panel.dlc') . ' · ETS2 Economy'];
$groups = [];
foreach ($syncedAt ? ['map', 'other', 'vehicle'] : ['map', 'other'] as $g) {
    $groups[$g] = array_filter($dlcs, fn ($d) => $d['group'] === $g);
}
?>
<div class="wrap panel">
  <?= $this->include('partials/panel_nav') ?>
  <div class="panel__main">
    <?= $this->include('partials/player_bar') ?>
    <header class="row-head">
      <h1><?= $this->te('panel.dlc') ?></h1>
      <p class="muted"><?= $this->te('dlc.lead') ?></p>
    </header>
    <?php if ($syncedAt): ?><p class="notice"><?= $this->te('dlc.auto', ['when' => $syncedAt]) ?></p>
    <?php elseif (!$reported): ?><p class="notice"><?= $this->te('dlc.none') ?></p><?php endif ?>
    <form method="post" class="dlc-form"><?= $this->csrf() ?>
      <?php foreach ($groups as $g => $list): if (!$list) continue; ?>
      <h2 class="dlc-group"><?= $this->te('dlc.group_' . $g) ?></h2>
      <ul class="dlc-list">
        <?php foreach ($list as $d): ?>
        <li class="dlc<?= $d['owned'] ? ' dlc--on' : ' dlc--off' ?>">
          <span class="dlc__mark" aria-hidden="true"></span>
          <span class="dlc__name"><strong><?= $this->e($d['name']) ?></strong>
            <span class="muted small"><?= isset($d['cities']) ? $this->te('dlc.cities', ['n' => $this->num((int) $d['cities'])]) . ' · ' : '' ?><?= $this->te($d['owned'] ? 'dlc.owned' : 'dlc.missing') ?></span></span>
          <?php if (!$syncedAt): ?><label class="dlc__check"><input type="checkbox" name="dlc[]" value="<?= $this->e($d['code']) ?>"<?= $d['owned'] ? ' checked' : '' ?>> <?= $this->te('dlc.have') ?></label><?php endif ?>
        </li>
        <?php endforeach ?>
      </ul>
      <?php endforeach ?>
      <?php if (!$syncedAt): ?>
      <p class="muted small"><?= $this->te('dlc.manual_help') ?></p>
      <button class="btn btn--small" type="submit"><?= $this->te('settings.save') ?></button>
      <?php endif ?>
    </form>
  </div>
</div>
