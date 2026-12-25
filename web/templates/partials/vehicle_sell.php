<?php /** @var \Ets2Economy\Web\View $this */ ?>
<?php if ($loan): ?><p class="muted small"><?= $this->te('bank.lien_note') ?></p><?php else: ?>
<details class="sell">
  <summary class="btn btn--small btn--ghost"><?= $this->te('fleet.list') ?></summary>
  <form class="form" method="post"><?= $this->csrf() ?>
    <input type="hidden" name="action" value="list"><input type="hidden" name="vehicle" value="<?= (int) $v['id'] ?>">
    <label><?= $this->te('fleet.price') ?><input name="price" inputmode="decimal" required placeholder="<?= $this->e($this->num(max(1, (int) round($v['new_value_cents'] * 0.6 / 100)))) ?>"></label>
    <label><?= $this->te('fleet.description') ?><input name="description" maxlength="500"></label>
    <button class="btn btn--small" type="submit"><?= $this->te('fleet.list') ?></button>
  </form>
</details>
<?php endif ?>
<details class="sell">
  <summary class="btn btn--small btn--ghost"><?= $this->te('fleet.sell_dealer') ?></summary>
  <form method="post"><?= $this->csrf() ?>
    <input type="hidden" name="action" value="sell_dealer"><input type="hidden" name="vehicle" value="<?= (int) $v['id'] ?>">
    <p class="muted small"><?= $this->te('fleet.sell_confirm', ['amount' => $this->money($offer)]) ?><?= $loan ? ' ' . $this->te('bank.sale_note') : '' ?></p>
    <button class="btn btn--small btn--danger" type="submit"><?= $this->te('fleet.sell_dealer') ?></button>
  </form>
</details>
