<?php /** @var \Ets2Economy\Web\View $this */ ?>
<?php if ($loan): ?><p class="muted small"><?= $this->te('bank.lien_note') ?></p><?php endif ?>
<?= $this->include('partials/ask_form', ['field' => 'vehicle', 'id' => (int) $v['id'], 'sale' => $loan ? null : (int) round($v['new_value_cents'] * 0.6), 'rent' => \Ets2Economy\Domain\Rentals::vehicleRent($offer)]) ?>
<details class="sell">
  <summary class="btn btn--small btn--ghost"><?= $this->te('fleet.sell_dealer') ?></summary>
  <form method="post"><?= $this->csrf() ?>
    <input type="hidden" name="action" value="sell_dealer"><input type="hidden" name="vehicle" value="<?= (int) $v['id'] ?>">
    <p class="muted small"><?= $this->te('fleet.sell_confirm', ['amount' => $this->money($offer)]) ?><?= $loan ? ' ' . $this->te('bank.sale_note') : '' ?></p>
    <button class="btn btn--small btn--danger" type="submit"><?= $this->te('fleet.sell_dealer') ?></button>
  </form>
</details>
