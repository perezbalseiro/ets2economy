<?php /** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Web\BankPages;

// Cabecera común de las pantallas del banco. Una ficha de préstamo cuelga de Préstamos y la página de un banco, de Bancos.
$on = ['panel.loan' => 'panel.bank.loans', 'bank' => 'banks'][$this->route] ?? $this->route;
$tabs = [];
foreach (BankPages::TABS as $route => $icon) {
    $tabs[] = ['url' => $this->url($route), 'icon' => $icon, 'label' => $this->t('bk.tab.' . $route), 'on' => $route === $on];
} ?>
<?= $this->include('partials/tabs', ['label' => $this->t('panel.bank'), 'tabs' => $tabs, 'sub' => false]) ?>
