<?php
/** @var \Ets2Economy\Web\View $this */
$p = $this->player;
?>
<div class="pbar">
  <div><span class="muted"><?= $this->te('panel.driver') ?></span><strong><?= $this->e($p['display_name']) ?></strong></div>
  <div><span class="muted"><?= $this->te('panel.stage') ?></span><strong><?= $this->te('stage.' . $p['stage']) ?></strong></div>
  <div><span class="muted"><?= $this->te('panel.clock') ?></span><strong><?= $this->e($this->i18n->gameTime((int) $p['game_time_min'])) ?></strong></div>
  <div><span class="muted"><?= $this->te('panel.reputation') ?></span><strong><?= (int) $p['reputation'] ?></strong></div>
</div>
