<?php
/** @var \Ets2Economy\Web\View $this */
// $rental: contrato en vigor (id, rent_cents, paid_until_game_min, notice, renter_name). $mine: lo alquila este jugador. $owner: nombre del dueño o null si es del sistema. $asset: vehicle o garage.
$until = $this->i18n->gameTime((int) $rental['paid_until_game_min']);
?>
<div class="rental">
  <?php if ($mine): ?>
  <p><strong><?= $owner === null ? $this->te('rental.of_' . $asset) : $this->te('rental.of', ['owner' => $owner]) ?></strong><br>
    <?= $this->te('rental.terms', ['rent' => $this->money($rental['rent_cents'])]) ?></p>
  <p class="muted small"><?= $this->te($rental['notice'] ? 'rental.ends' : 'rental.renews', ['date' => $until]) ?></p>
  <details class="sell">
    <summary class="btn btn--small btn--ghost"><?= $this->te('rental.return') ?></summary>
    <form method="post"><?= $this->csrf() ?>
      <input type="hidden" name="action" value="rental_return"><input type="hidden" name="rental" value="<?= (int) $rental['id'] ?>">
      <p class="muted small"><?= $this->te('rental.return_note') ?></p>
      <button class="btn btn--small btn--danger" type="submit"><?= $this->te('rental.return') ?></button>
    </form>
  </details>
  <?php else: ?>
  <p><strong><?= $this->te('rental.to', ['renter' => $rental['renter_name']]) ?></strong><br>
    <?= $this->te('rental.income', ['rent' => $this->money($rental['rent_cents'])]) ?></p>
  <p class="muted small"><?= $this->te($rental['notice'] ? 'rental.owner_ends' : 'rental.owner_renews') ?></p>
  <form method="post"><?= $this->csrf() ?>
    <input type="hidden" name="action" value="<?= $rental['notice'] ? 'rental_renew' : 'rental_notice' ?>"><input type="hidden" name="rental" value="<?= (int) $rental['id'] ?>">
    <button class="btn btn--small btn--ghost" type="submit"><?= $this->te($rental['notice'] ? 'rental.renew' : 'rental.stop') ?></button>
  </form>
  <?php endif ?>
</div>
