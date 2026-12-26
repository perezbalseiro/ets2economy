<?php /** @var \Ets2Economy\Web\View $this */ ?>
<dl class="kv">
  <div><dt><?= $this->te('panel.clock') ?></dt><dd><?= $this->e($this->i18n->gameTime((int) $this->player['game_time_min'])) ?></dd></div>
  <div><dt><?= $this->te('panel.reputation') ?></dt><dd><?= (int) $this->player['reputation'] ?></dd></div>
</dl>
