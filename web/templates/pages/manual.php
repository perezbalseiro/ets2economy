<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = [
    'title' => $this->t('manual.meta_title'),
    'description' => $this->t('manual.meta_description'),
    'jsonld' => [$this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('nav.manual'), $this->url('manual')]])],
];
$steps = ['install' => 3, 'play' => 4, 'jobs' => 3];
?>
<div class="wrap doc">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <span><?= $this->te('nav.manual') ?></span></nav>
    <h1><?= $this->te('manual.h1') ?></h1>
    <p class="lead"><?= $this->te('manual.lead') ?></p>
  </header>

  <div class="doc__grid">
    <nav class="toc" aria-label="<?= $this->te('guide.toc') ?>">
      <p class="toc__title"><?= $this->te('guide.toc') ?></p>
      <ol>
        <?php foreach (['need', 'install', 'play', 'jobs', 'tracker', 'normal', 'limits', 'help'] as $id): ?><li><a href="#<?= $id ?>"><?= $this->te("manual.{$id}_t") ?></a></li><?php endforeach ?>
      </ol>
    </nav>

    <article class="prose">
      <section id="need">
        <h2><?= $this->te('manual.need_t') ?></h2>
        <ul class="ticks">
          <?php foreach ([1, 2, 3] as $i): ?><li><?= $this->te("manual.need{$i}") ?></li><?php endforeach ?>
        </ul>
      </section>

      <?php foreach ($steps as $s => $count): ?>
      <section id="<?= $s ?>">
        <h2><?= $this->te("manual.{$s}_t") ?></h2>
        <ol class="timeline">
          <?php for ($i = 1; $i <= $count; $i++): ?>
          <li>
            <span class="timeline__n"><?= $i ?></span>
            <div>
              <h3><?= $this->te("manual.{$s}{$i}_t") ?></h3>
              <p><?= $this->te("manual.{$s}{$i}") ?></p>
            </div>
          </li>
          <?php endfor ?>
        </ol>
        <?php if ($s === 'play'): ?><h3><?= $this->te('manual.only_t') ?></h3><p><?= $this->te('manual.only') ?></p><h3><?= $this->te('manual.aids_t') ?></h3><p><?= $this->te('manual.aids') ?></p><?php endif ?>
        <?php if ($s === 'install'): ?><h3><?= $this->te('manual.update_t') ?></h3><p><?= $this->te('manual.update') ?></p><p><a href="<?= $this->url('panel.client') ?>"><?= $this->te('client.download_t') ?> →</a></p><?php endif ?>
      </section>
      <?php endforeach ?>

      <section id="tracker">
        <h2><?= $this->te('manual.tracker_t') ?></h2>
        <p><?= $this->te('manual.tracker') ?></p>
        <ul class="ticks">
          <?php foreach ([1, 2, 3] as $i): ?><li><strong><?= $this->te("manual.tracker{$i}_t") ?></strong> <?= $this->te("manual.tracker{$i}") ?></li><?php endforeach ?>
        </ul>
        <h3><?= $this->te('manual.tacho_t') ?></h3>
        <p><?= $this->te('manual.tacho') ?></p>
        <ul class="ticks">
          <?php foreach ([4, 1, 2, 3, 5] as $i): ?><li><strong><?= $this->te("manual.tacho{$i}_t") ?></strong> <?= $this->te("manual.tacho{$i}") ?></li><?php endforeach ?>
        </ul>
      </section>

      <section id="normal">
        <h2><?= $this->te('manual.normal_t') ?></h2>
        <p><?= $this->te('manual.normal') ?></p>
        <ul class="ticks">
          <?php foreach ([1, 2, 3] as $i): ?><li><strong><?= $this->te("manual.normal{$i}_t") ?></strong> <?= $this->te("manual.normal{$i}") ?></li><?php endforeach ?>
        </ul>
        <h3><?= $this->te('manual.old_t') ?></h3>
        <p><?= $this->te('manual.old') ?></p>
      </section>

      <section id="limits">
        <h2><?= $this->te('manual.limits_t') ?></h2>
        <ul class="ticks">
          <?php foreach ([1, 2, 3] as $i): ?><li><?= $this->te("manual.limits{$i}") ?></li><?php endforeach ?>
        </ul>
      </section>

      <section id="help">
        <h2><?= $this->te('manual.help_t') ?></h2>
        <div class="table-wrap">
          <table>
            <thead><tr><th><?= $this->te('manual.problem') ?></th><th><?= $this->te('manual.solution') ?></th></tr></thead>
            <tbody>
            <?php foreach ([1, 2, 3, 4, 5, 6, 7, 8] as $i): ?>
              <tr><td><?= $this->te("manual.help{$i}_t") ?></td><td><?= $this->te("manual.help{$i}") ?></td></tr>
            <?php endforeach ?>
            </tbody>
          </table>
        </div>
      </section>
    </article>
  </div>
</div>
