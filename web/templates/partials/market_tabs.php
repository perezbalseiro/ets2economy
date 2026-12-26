<?php /** @var \Ets2Economy\Web\View $this */
// Pestañas del mercado: cada una es una página. La marcada es la de la ruta actual.
$tabs = ['market' => ['new', ['market', 'market.brand', 'market.dealer']], 'market.used' => ['used', ['market.used', 'market.shop']],
    'market.players' => ['users', ['market.players']], 'market.garages' => ['panel.garages', ['market.garages']],
    'lenders' => ['key', ['lenders', 'lender']]];
echo $this->include('partials/tabs', ['label' => $this->t('nav.market'), 'tabs' => array_map(fn (string $r): array => [
    'url' => $this->url($r), 'icon' => $tabs[$r][0], 'label' => $this->t('shop.tab.' . $r), 'on' => in_array($this->route, $tabs[$r][1], true)], array_keys($tabs))]);
