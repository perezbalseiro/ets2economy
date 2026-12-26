<?php /** @var \Ets2Economy\Web\View $this */
[$key, $class] = match (true) {
    $loan['status'] === 'claim' => ['claim', 'tag--bad'],
    $loan['seized_game_min'] !== null => ['seized', 'tag--bad'],
    $loan['status'] === 'paid' => ['paid', 'tag--done'],
    $loan['held_game_min'] !== null => ['held', 'tag--bad'],
    (int) $loan['overdue_n'] > 0 => ['overdue', 'tag--bad'],
    default => ['active', 'tag--now'],
}; ?>
<span class="tag <?= $class ?>"><?= $this->te('bank.status.' . $key, ['n' => (int) $loan['overdue_n']]) ?></span>
