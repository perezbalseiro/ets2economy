<?php
/** @var \Ets2Economy\Web\View $this */
$this->meta = [
    'title' => $this->t('guide.meta_title'),
    'description' => $this->t('guide.meta_description'),
    'jsonld' => [
        ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $this->t('guide.h1'), 'inLanguage' => $this->i18n->lang,
         'mainEntityOfPage' => $this->abs($this->url('guide')), 'author' => ['@type' => 'Organization', 'name' => 'ETS2 Economy']],
        $this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('nav.guide'), $this->url('guide')]]),
    ],
];
$toc = ['pillars', 'stages', 'licenses', 'world', 'jobs', 'money', 'time', 'multiplayer', 'tech', 'roadmap'];
?>
<div class="wrap doc">
  <header class="page-head">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <span><?= $this->te('nav.guide') ?></span></nav>
    <h1><?= $this->te('guide.h1') ?></h1>
    <p class="lead"><?= $this->te('guide.lead') ?></p>
  </header>

  <div class="doc__grid">
    <nav class="toc" aria-label="<?= $this->te('guide.toc') ?>">
      <p class="toc__title"><?= $this->te('guide.toc') ?></p>
      <ol>
        <?php foreach ($toc as $id): ?><li><a href="#<?= $id ?>"><?= $this->te("guide.{$id}_t") ?></a></li><?php endforeach ?>
      </ol>
    </nav>

    <article class="prose">
      <section id="pillars">
        <h2><?= $this->te('guide.pillars_t') ?></h2>
        <p><?= $this->te('guide.pillars') ?></p>
        <ul class="ticks">
          <?php foreach ([1, 2, 3, 4, 5] as $i): ?><li><strong><?= $this->te("guide.pillar{$i}_t") ?></strong> <?= $this->te("guide.pillar{$i}") ?></li><?php endforeach ?>
        </ul>
      </section>

      <section id="stages">
        <h2><?= $this->te('guide.stages_t') ?></h2>
        <p><?= $this->te('guide.stages') ?></p>
        <ol class="timeline">
          <?php foreach (['employee', 'self_employed', 'company', 'group'] as $i => $s): ?>
          <li>
            <span class="timeline__n"><?= $i + 1 ?></span>
            <div>
              <h3><?= $this->te("stage.{$s}") ?></h3>
              <p><?= $this->te("guide.stage_{$s}") ?></p>
              <p class="muted small"><strong><?= $this->te('guide.next') ?>:</strong> <?= $this->te("guide.stage_{$s}_next") ?></p>
            </div>
          </li>
          <?php endforeach ?>
        </ol>
      </section>

      <section id="licenses">
        <h2><?= $this->te('guide.licenses_t') ?></h2>
        <p><?= $this->te('guide.licenses') ?></p>
        <div class="table-wrap">
          <table>
            <thead><tr><th><?= $this->te('lic.name') ?></th><th><?= $this->te('lic.requires') ?></th><th class="num"><?= $this->te('lic.min_km') ?></th><th class="num"><?= $this->te('lic.price') ?></th></tr></thead>
            <tbody>
            <?php $licName = array_column(array_map(fn ($x) => ['c' => $x['code'], 'n' => $this->name($x)], $licenses), 'n', 'c');
            foreach ($licenses as $l): ?>
              <tr>
                <td><strong><?= $this->e($this->name($l)) ?></strong><br><span class="muted small"><?= $this->te('lic.desc.' . $l['code']) ?></span></td>
                <td><?= $l['requires'] ? $this->e($licName[$l['requires']] ?? $l['requires']) : '—' ?></td>
                <td class="num"><?= $this->num($l['min_km']) ?> km</td>
                <td class="num"><?= (float) $l['price_eur'] > 0 ? $this->money((int) round($l['price_eur'] * 100)) : $this->te('lic.free') ?></td>
              </tr>
            <?php endforeach ?>
            </tbody>
          </table>
        </div>
      </section>

      <section id="world">
        <h2><?= $this->te('guide.world_t') ?></h2>
        <p><?= $this->te('guide.world') ?></p>
        <p><?= $this->te('guide.world_travel') ?></p>
        <div class="table-wrap">
          <table>
            <thead><tr><th><?= $this->te('travel.mode') ?></th><th><?= $this->te('travel.price') ?></th><th class="num"><?= $this->te('travel.speed') ?></th></tr></thead>
            <tbody>
            <?php foreach (\Ets2Economy\Domain\Travel::MODES as $mode => $r): ?>
              <tr>
                <td><?= $this->te("travel.mode_{$mode}") ?><?= $r['min_km'] ? ' <span class="muted small">(' . $this->te('travel.min_km', ['km' => $r['min_km']]) . ')</span>' : '' ?></td>
                <td><?= $this->money($r['fixed']) ?> + <?= $this->money((int) round($r['per_km'])) ?>/km</td>
                <td class="num"><?= (int) $r['kmh'] ?> km/h</td>
              </tr>
            <?php endforeach ?>
            </tbody>
          </table>
        </div>
        <h3><?= $this->te('guide.dlcs_t') ?></h3>
        <p><?= $this->te('guide.dlcs') ?></p>
        <ul class="chips">
          <li class="chip"><?= $this->te('city.base_map') ?></li>
          <?php foreach ($dlcs as $d): ?><li class="chip"><?= $this->e($d['name']) ?> <span class="muted">· <?= (int) $d['cities'] ?></span></li><?php endforeach ?>
        </ul>
        <p><a href="<?= $this->url('cities') ?>"><?= $this->te('guide.see_cities') ?> →</a></p>
      </section>

      <section id="jobs">
        <h2><?= $this->te('guide.jobs_t') ?></h2>
        <p><?= $this->te('guide.jobs') ?></p>
        <div class="table-wrap">
          <table>
            <thead><tr><th><?= $this->te('jobs.cargo') ?></th><th><?= $this->te('jobs.license') ?></th><th class="num"><?= $this->te('guide.rate') ?></th></tr></thead>
            <tbody>
            <?php foreach ($cargos as $c): ?>
              <tr><td><?= $this->te('guide.cargo_group', ['n' => $c['n'], 'list' => $this->name($c)]) ?></td><td><?= $this->e($c['required_license']) ?></td><td class="num"><?= $this->money($c['rate_min']) ?> - <?= $this->money($c['rate_max']) ?>/km</td></tr>
            <?php endforeach ?>
            </tbody>
          </table>
        </div>
      </section>

      <section id="money">
        <h2><?= $this->te('guide.money_t') ?></h2>
        <p><?= $this->te('guide.money') ?></p>
        <ul class="ticks">
          <?php foreach (['fuel', 'damage', 'bank', 'insurance', 'market', 'garages'] as $k): ?><li><strong><?= $this->te("guide.money_{$k}_t") ?></strong> <?= $this->te("guide.money_{$k}") ?></li><?php endforeach ?>
        </ul>
      </section>

      <section id="time">
        <h2><?= $this->te('guide.time_t') ?></h2>
        <p><?= $this->te('guide.time') ?></p>
        <div class="table-wrap">
          <table>
            <tbody>
            <?php foreach (['daily', 'break', 'rest', 'weekly', 'fortnight', 'weekly_rest'] as $k): ?>
              <tr><th scope="row"><?= $this->te("tacho.{$k}_t") ?></th><td><?= $this->te("tacho.{$k}") ?></td></tr>
            <?php endforeach ?>
            </tbody>
          </table>
        </div>
      </section>

      <section id="multiplayer">
        <h2><?= $this->te('guide.multiplayer_t') ?></h2>
        <p><?= $this->te('guide.multiplayer') ?></p>
        <ul class="ticks">
          <?php foreach (['sub', 'alliance', 'relay'] as $k): ?><li><strong><?= $this->te("guide.mp_{$k}_t") ?></strong> <?= $this->te("guide.mp_{$k}") ?></li><?php endforeach ?>
        </ul>
      </section>

      <section id="tech">
        <h2><?= $this->te('guide.tech_t') ?></h2>
        <p><?= $this->te('guide.tech') ?></p>
        <ol class="flow">
          <?php foreach ([1, 2, 3, 4] as $i): ?><li><?= $this->te("guide.tech{$i}") ?></li><?php endforeach ?>
        </ol>
        <p><a href="<?= $this->url('manual') ?>"><?= $this->te('nav.manual') ?> →</a></p>
      </section>

      <section id="roadmap">
        <h2><?= $this->te('guide.roadmap_t') ?></h2>
        <div class="table-wrap">
          <table>
            <thead><tr><th><?= $this->te('guide.phase') ?></th><th><?= $this->te('guide.contents') ?></th><th><?= $this->te('guide.status') ?></th></tr></thead>
            <tbody>
            <?php foreach (['0' => 'done', '1' => 'now', '2' => 'now', '3' => 'next', '4' => 'next'] as $n => $st): ?>
              <tr><td><strong><?= $n ?>. <?= $this->te("phase{$n}_t") ?></strong></td><td><?= $this->te("phase{$n}") ?></td><td><span class="tag tag--<?= $st ?>"><?= $this->te("phase.{$st}") ?></span></td></tr>
            <?php endforeach ?>
            </tbody>
          </table>
        </div>
      </section>
    </article>
  </div>
</div>
