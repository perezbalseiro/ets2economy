<?php /** Ingresos y gastos de cada mes. @var \Ets2Economy\Web\View $this */ /** @var list<array{n:int, in:int, out:int}> $months */
// La misma escala arriba y abajo; la línea del cero se coloca donde deja sitio a las dos
$in = max(0, ...array_column($months, 'in'));
$out = max(0, ...array_column($months, 'out'));
$scale = 156 / max(1, $in + $out);
$zero = round($in + $out > 0 ? 2 + $in * $scale : 80, 1);
$w = 600 / max(6, count($months)); ?>
<figure class="bk-flow">
  <svg viewBox="0 0 600 160" preserveAspectRatio="none" role="img" aria-label="<?= $this->te('bk.flow_t') ?>">
    <?php foreach ($months as $i => $m): $cx = $i * $w; $up = $m['in'] * $scale; $down = $m['out'] * $scale; ?>
    <g class="bk-hit" data-tip="<?= $this->e($this->t('bk.month', ['n' => $m['n']]) . ': +' . $this->money($m['in']) . ' / ' . $this->money(-$m['out'])) ?>"><rect x="<?= round($cx, 1) ?>" y="0" width="<?= round($w, 1) ?>" height="160"/>
      <?php if ($up > 0): ?><rect class="bk-in" x="<?= round($cx + $w * .2, 1) ?>" y="<?= round($zero - max(1, $up), 1) ?>" width="<?= round($w * .6, 1) ?>" height="<?= round(max(1, $up), 1) ?>"/><?php endif ?>
      <?php if ($down > 0): ?><rect class="bk-out" x="<?= round($cx + $w * .2, 1) ?>" y="<?= $zero ?>" width="<?= round($w * .6, 1) ?>" height="<?= round(max(1, $down), 1) ?>"/><?php endif ?></g>
    <?php endforeach ?>
    <line class="bk-chart__axis" x1="0" x2="600" y1="<?= $zero ?>" y2="<?= $zero ?>"/>
  </svg>
  <figcaption><span class="bk-key bk-key--in"><?= $this->te('bk.income') ?></span><span class="bk-key bk-key--out"><?= $this->te('bk.spending') ?></span><span class="muted"><?= $this->te('bk.month', ['n' => $months[0]['n']]) ?><?= count($months) > 1 ? ' – ' . (int) end($months)['n'] : '' ?></span></figcaption>
</figure>
