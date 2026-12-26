<?php /** Filtro por cuenta. Con una sola no hay nada que elegir. @var \Ets2Economy\Web\View $this */ /** @var array $owners */ /** @var string $who */ /** @var array $query */
if (count($owners) > 1): ?>
<?= $this->include('partials/tabs', ['label' => $this->t('bk.account'), 'sub' => true, 'tabs' => array_map(
    fn (string $k) => ['url' => $this->url($this->route) . '?' . http_build_query(['who' => $k] + $query), 'icon' => ['all' => 'users', 'personal' => 'user', 'company' => 'panel.garages'][$k], 'label' => $this->t('bk.who.' . $k), 'on' => $k === $who],
    ['all', ...array_keys($owners)])]) ?>
<?php endif ?>
