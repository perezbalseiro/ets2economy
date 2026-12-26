<?php /** Una cuenta con su tarjeta dibujada. @var \Ets2Economy\Web\View $this */
/** @var string $kind */ /** @var array $o */ /** @var int $amount */ /** @var string $note */ /** @var list<array{0:string,1:string,2:string}> $links [url, icono, texto] */
$tones = ['cash' => 'blue', 'savings' => 'accent', 'card' => 'purple']; ?>
<article class="card bk-acc tone--<?= $tones[$kind] ?>">
  <div class="bk-plastic" aria-hidden="true">
    <span class="bk-plastic__bank"><?= $this->e($o['terms']['name'] ?? 'ETS2 Economy') ?></span><span class="bk-plastic__chip"></span>
    <span class="bk-plastic__num">•••• <?= sprintf('%04d', ($o['account'] * 7919 + strlen($kind) * 31) % 10000) ?></span><span class="bk-plastic__who"><?= $this->e($o['name']) ?></span>
  </div>
  <div class="bk-acc__body">
    <h3><?= $this->te('bk.kind.' . $kind) ?></h3>
    <strong class="bk-acc__sum"><?= $this->money($amount) ?></strong>
    <p class="small"><?= $this->e($note) ?></p>
    <div class="actions"><?php foreach ($links as [$href, $icon, $label]): ?><a class="btn btn--small btn--ghost" href="<?= $this->e($href) ?>"><?= $this->icon($icon) ?><span><?= $this->e($label) ?></span></a><?php endforeach ?></div>
  </div>
</article>
