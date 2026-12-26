<?php /** @var \Ets2Economy\Web\View $this */
// Tarjeta de una financiera. $code: clave de Lenders::ALL; $city: fila de cities de su sede.
$name = \Ets2Economy\Domain\Lenders::ALL[$code]['name'];
?>
<a class="card firm firm--<?= $code ?>" href="<?= $this->url('lender', ['slug' => $code]) ?>">
  <span class="firm__id"><?= $this->include('partials/firm_logo', ['code' => $code]) ?><span><strong class="firm__name"><?= $this->e($name) ?></strong><span class="muted small"><?= $this->e($this->name($city)) ?></span></span></span>
  <span class="firm__motto"><?= $this->te("lender.{$code}.motto") ?></span>
  <span class="muted"><?= $this->te("lender.{$code}.short") ?></span>
  <span class="firm__more"><?= $this->te('lenders.see', ['name' => $name]) ?> →</span>
</a>
