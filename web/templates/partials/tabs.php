<?php
/**
 * Pestañas con icono, las mismas en toda la web.
 *
 *   $this->include('partials/tabs', ['label' => 'Mercado', 'tabs' => [
 *       ['url' => $this->url('market'), 'icon' => 'truck', 'label' => 'Camiones', 'n' => 12, 'on' => true], ...]])
 *
 * - 'icon' (clave de View::ICONS) y 'n' (un número al lado) son opcionales. 'sub' => true las pinta como segundo nivel.
 * - Cada una lleva a una página, o a un bloque de la misma si su 'url' es '#id'. En ese caso el bloque es
 *   <section id="id" class="tabpanel">, y el de la pestaña marcada lleva además data-on: sin JavaScript se ven todos.
 *
 * @var \Ets2Economy\Web\View $this
 * @var string $label
 * @var list<array{url:string, label:string, icon?:string, n?:int, on?:bool}> $tabs
 */
$local = str_starts_with($tabs[0]['url'] ?? '', '#');
?>
<nav class="tabs<?= empty($sub) ? '' : ' tabs--sub' ?>" aria-label="<?= $this->e($label) ?>"<?= $local ? ' data-tabs' : '' ?>>
  <?php foreach ($tabs as $t): ?>
  <a href="<?= $this->e($t['url']) ?>"<?= empty($t['on']) ? '' : ' aria-current="' . ($local ? 'true' : 'page') . '"' ?>><?= empty($t['icon']) ? '' : $this->icon($t['icon']) ?><span><?= $this->e($t['label']) ?></span><?php if (isset($t['n'])): ?> <small><?= $this->num($t['n']) ?></small><?php endif ?></a>
  <?php endforeach ?>
</nav>
