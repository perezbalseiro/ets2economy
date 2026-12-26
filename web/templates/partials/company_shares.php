<?php /** @var \Ets2Economy\Web\View $this */ /** @var int $driver */ /** @var int $profit */ ?>
<label><?= $this->te('co.driver_share') ?>
  <input type="number" name="driver_share" value="<?= $this->old('driver_share', (string) $driver) ?>" required min="0" max="100" step="1">
  <small><?= $this->te('co.driver_share_help') ?></small>
</label>
<label><?= $this->te('co.profit_share') ?>
  <input type="number" name="profit_share" value="<?= $this->old('profit_share', (string) $profit) ?>" required min="0" max="100" step="1">
  <small><?= $this->te('co.profit_share_help') ?></small>
</label>
