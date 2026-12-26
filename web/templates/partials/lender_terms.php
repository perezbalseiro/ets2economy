<?php /** @var \Ets2Economy\Web\View $this */
// Condiciones de una financiera como lista de textos: etiqueta => valor. $l: fila de Lenders::ALL. $which: claves que se enseñan, en orden.
$n = fn (string $k, int $v): string => $this->t("lender.{$k}_" . ($this->i18n->has("lender.{$k}_{$v}") ? $v : 'n'), ['n' => $v]);
$all = [
    'price_part' => fn () => $this->num($l['price_bp'] / 100, 2) . ' %',
    'rate' => fn () => $this->num($l['rate_bp'] / 100, 2) . ' %',
    'deposit' => fn () => $n('deposit', $l['deposit']),
    'term' => fn () => $n('term', $l['term']),
    'exit' => fn () => $n('exit', $l['exit']),
    'km' => fn () => $this->t('lender.km_n', ['km' => $this->num($l['km']), 'cost' => $this->money($l['km_cents'])]),
    'late' => fn () => $n('late', $l['late']),
    'seize' => fn () => $n('seize', $l['seize']),
    'stock' => fn () => $this->t('lender.stock.' . $l['stock']),
    'max' => fn () => (string) $l['max'],
];
foreach ($which as $k): ?>
<div><dt><?= $this->te('lender.' . $k) ?></dt><dd><?= $this->e($all[$k]()) ?></dd></div>
<?php endforeach ?>
