<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Web\Routes;

$icons = ['panel.settings' => 'user', 'panel.security' => 'lock', 'panel.client' => 'plug', 'panel.dlc' => 'puzzle'];
?>
<header class="row-head">
  <h1><?= $this->te('panel.settings') ?></h1>
</header>
<?= $this->include('partials/tabs', ['label' => $this->t('panel.settings'), 'tabs' => array_map(fn (string $r): array => [
    'url' => $this->url($r), 'icon' => $icons[$r], 'label' => $this->t('settings.tab.' . $r), 'on' => $this->route === $r,
], Routes::SETTINGS_TABS)]) ?>
