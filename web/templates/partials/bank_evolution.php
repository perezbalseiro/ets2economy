<?php /** Gráfico del dinero a lo largo del tiempo. @var \Ets2Economy\Web\View $this */ /** @var array $evolution */
$points = $evolution['points'];
$values = array_column($points, 'cents');
// Escala con números redondos: tres o cuatro líneas
$max = max(1, ...$values);
$min = min(0, ...$values);
$raw = ($max - $min) / 100 / 4;
$pow = 10 ** floor(log10(max(1, $raw)));
$tick = current(array_filter([1, 2, 2.5, 5, 10], static fn ($f) => $f * $pow >= $raw)) * $pow * 100;
$lo = floor($min / $tick) * $tick;
$hi = ceil($max / $tick) * $tick;
$n = max(1, count($points) - 1);
$x = static fn (int $i): float => round($i / $n * 600, 1);
$y = static fn (float $v): float => round(200 - ($v - $lo) / ($hi - $lo) * 200, 1);
$line = implode(' ', array_map(static fn (int $i, int $v) => $x($i) . ',' . $y($v), array_keys($values), $values));
$label = fn (array $p): string => $this->t('bk.' . $evolution['step'], ['n' => $p['n']]); ?>
<?php if (count($points) < 2): ?><p class="empty"><?= $this->te('bk.chart_empty') ?></p><?php else: ?>
<figure class="bk-chart">
  <div class="bk-chart__y" aria-hidden="true"><?php for ($v = $hi; $v >= $lo; $v -= $tick): ?><span><?= $this->e($this->compact((int) $v)) ?></span><?php endfor ?></div>
  <svg viewBox="0 0 600 200" preserveAspectRatio="none" role="img" aria-label="<?= $this->te('bk.chart_label', ['from' => $this->money($values[0]), 'to' => $this->money(end($values))]) ?>">
    <?php for ($v = $hi; $v >= $lo; $v -= $tick): ?><line class="bk-chart__grid" x1="0" x2="600" y1="<?= $y($v) ?>" y2="<?= $y($v) ?>"/><?php endfor ?>
    <polygon class="bk-chart__area" points="0,<?= $y(0) ?> <?= $line ?> 600,<?= $y(0) ?>"/>
    <polyline class="bk-chart__line" points="<?= $line ?>"/>
    <?php foreach ($points as $i => $p): $w = 600 / $n; ?><g class="bk-hit" data-tip="<?= $this->e($label($p) . ': ' . $this->money($p['cents'])) ?>"><rect x="<?= round($x($i) - $w / 2, 1) ?>" y="0" width="<?= round($w, 1) ?>" height="200"/><line x1="<?= $x($i) ?>" x2="<?= $x($i) ?>" y1="0" y2="200"/></g><?php endforeach ?>
  </svg>
  <div class="bk-chart__x" aria-hidden="true"><span><?= $this->e($label($points[0])) ?></span><?php if ($n > 3): ?><span><?= $this->e($label($points[intdiv($n, 2)])) ?></span><?php endif ?><span><?= $this->e($label(end($points))) ?></span></div>
</figure>
<?php endif ?>
