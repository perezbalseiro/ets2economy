<?php /** @var \Ets2Economy\Web\View $this */
$tag = ['delivered' => ' tag--done', 'in_progress' => ' tag--now', 'cancelled' => ' tag--bad', 'abandoned' => ''][$trip['status']];
?>
<span class="tag<?= $tag ?>"><?= $this->te('trips.status.' . $trip['status']) ?></span>
