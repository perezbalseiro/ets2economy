<?php /** @var \Ets2Economy\Web\View $this */
$issues = [];
if ($trip['status'] === 'delivered' && $trip['due_game_min'] !== null && (int) $trip['finished_game_min'] > (int) $trip['due_game_min']) { $issues[] = $this->t('trips.late'); }
if ($n = (int) $trip['fines']) { $issues[] = $this->t($n === 1 ? 'trips.n_fine' : 'trips.n_fines', ['n' => $n]); }
foreach (['cargo', 'truck', 'trailer'] as $what) { if ($trip[$what . '_hits']) { $issues[] = $this->t('trips.hit_' . $what); } }
if ($n = (int) $trip['infringements']) { $issues[] = $this->t($n === 1 ? 'trips.n_infringement' : 'trips.n_infringements', ['n' => $n]); }
?>
<?php if ($issues): ?><span class="chips"><?php foreach ($issues as $i): ?><span class="chip chip--bad"><?= $this->e($i) ?></span><?php endforeach ?></span>
<?php else: ?><span class="muted small"><?= $this->te('trips.no_issues') ?></span><?php endif ?>
