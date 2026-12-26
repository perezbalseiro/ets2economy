<?php /** @var \Ets2Economy\Web\View $this */
// Todo, camiones o remolques de la página actual (?kind=). $kind: el elegido o null; $url: la página; $all: con «Todo»; $count: cuántos hay de cada uno (opcional).
$options = empty($all) ? ['truck', 'trailer'] : [null, 'truck', 'trailer'];
echo $this->include('partials/tabs', ['sub' => true, 'label' => $this->t('shop.kind'), 'tabs' => array_map(fn (?string $k): array => [
    'url' => $url . ($k ? '?kind=' . $k : ''), 'icon' => $k ?? 'list', 'label' => $this->t($k ? "vehicle.{$k}s" : 'market.all'), 'on' => $k === $kind]
    + (isset($count) ? ['n' => $k ? $count[$k] ?? 0 : array_sum($count)] : []), $options)]);
