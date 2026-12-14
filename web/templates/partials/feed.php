<?php /** @var \Ets2Economy\Web\View $this */ ?>
<ul class="feed">
<?php foreach ($feed as $f):
    $late = $f['delivered_game_time_min'] !== null && (int) $f['delivered_game_time_min'] > (int) $f['deadline_game_time_min']; ?>
  <li class="feed__item<?= $late ? ' feed__item--late' : '' ?>">
    <span class="avatar" aria-hidden="true"><?= $this->e(mb_strtoupper(mb_substr($f['driver'], 0, 1))) ?></span>
    <div class="feed__body">
      <p><strong><?= $this->e($f['driver']) ?></strong> <?= $this->te('feed.delivered', ['cargo' => mb_strtolower($this->name($f, 'cargo_name'))]) ?></p>
      <div class="feed__route">
        <a href="<?= $this->url('city', ['slug' => $f['from_slug']]) ?>"><?= $this->e($this->name($f, 'from_name')) ?></a>
        <span class="feed__line" aria-hidden="true"></span>
        <a href="<?= $this->url('city', ['slug' => $f['to_slug']]) ?>"><?= $this->e($this->name($f, 'to_name')) ?></a>
      </div>
      <p class="chips"><span class="chip"><?= $this->num($f['distance_km']) ?> km</span><span class="chip"><?= $this->num($f['mass_kg'] / 1000, 1) ?> t</span><span class="chip"><?= $this->e($f['required_license']) ?></span><?php if ($late): ?><span class="chip chip--bad"><?= $this->te('feed.late') ?></span><?php endif ?></p>
    </div>
    <div class="feed__pay"><span class="muted small"><?= $this->te('feed.paid') ?></span><strong class="pos">+<?= $this->money((int) round($f['reward_cents'] * ($late ? 0.8 : 1))) ?></strong></div>
  </li>
<?php endforeach ?>
</ul>
