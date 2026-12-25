<?php /** @var \Ets2Economy\Web\View $this */
$tag = ['delivered' => ' tag--done', 'in_progress' => ' tag--now', 'cancelled' => ' tag--bad', 'abandoned' => ''][$trip['status']];
?>
<span class="tag<?= $tag ?>"><?= $this->te('trips.status.' . $trip['status']) ?></span>
<?php if ($trip['exam']): ?><span class="tag<?= $trip['exam'] === 'passed' ? ' tag--done' : ' tag--bad' ?>"><?= $this->te('trips.exam_' . $trip['exam']) ?></span><?php endif ?>
