<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\MapProjection;

$this->meta = [
    'title' => $this->t('home.meta_title'),
    'description' => $this->t('home.meta_description'),
    'jsonld' => [
        ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'ETS2 Economy', 'url' => $this->abs('/'),
         'inLanguage' => ['es', 'en']],
        ['@context' => 'https://schema.org', '@type' => 'VideoGame', 'name' => 'ETS2 Economy', 'url' => $this->abs($this->url('home')),
         'description' => $this->t('home.meta_description'), 'genre' => [$this->t('home.genre')], 'gamePlatform' => 'PC',
         'playMode' => 'MultiPlayer', 'inLanguage' => $this->i18n->lang, 'isAccessibleForFree' => true],
    ],
];
?>
<section class="hero-band">
<svg class="hero-map" viewBox="-460 270 1600 620" preserveAspectRatio="xMaxYMid slice" data-live="/api/v1/live/<?= $this->i18n->lang ?>" data-live-link="<?= $this->url('map') ?>" role="group" aria-label="<?= $this->te('map.h1') ?>">
  <image href="<?= $this->asset('europe.svg') ?>" x="<?= -MapProjection::PAD ?>" y="0" width="<?= MapProjection::W + 2 * MapProjection::PAD ?>" height="<?= MapProjection::H ?>"/>
  <image href="<?= MapProjection::ROADS ?>" x="<?= -MapProjection::PAD ?>" y="0" width="<?= MapProjection::W + 2 * MapProjection::PAD ?>" height="<?= MapProjection::H ?>"/>
  <g data-live-routes></g>
  <g data-live-trucks></g>
</svg>
<div class="hero wrap">
  <p class="hero__brand" aria-hidden="true"><img src="<?= $this->asset('icon.svg') ?>" alt="" width="72" height="72"><span>ETS2 Economy</span><span class="alpha-tag">Alpha</span></p>
  <p class="eyebrow"><?= $this->te('home.eyebrow') ?></p>
  <h1><?= $this->te('home.h1') ?></h1>
  <p class="lead"><?= $this->te('home.lead') ?></p>
  <div class="actions">
    <a class="btn" href="<?= $this->url($this->player ? 'panel' : 'register') ?>"><?= $this->te($this->player ? 'nav.panel' : 'home.cta') ?></a>
    <a class="btn btn--ghost" href="<?= $this->url('map') ?>"><?= $this->te('home.cta_map') ?></a>
  </div>
  <p class="hero__live" data-live-badge hidden><i class="dot dot--live"></i><strong data-live-count>0</strong> <?= $this->te('live.now') ?></p>
</div>
</section>

<section class="wrap stats" aria-label="<?= $this->te('home.stats') ?>">
  <div class="stat"><strong><?= $this->num($stats['players']) ?></strong><span><?= $this->te('home.stat_players') ?></span></div>
  <div class="stat"><strong><?= $this->num($stats['companies']) ?></strong><span><?= $this->te('home.stat_companies') ?></span></div>
  <div class="stat"><strong><?= $this->num($stats['cities']) ?></strong><span><?= $this->te('home.stat_cities') ?></span></div>
  <div class="stat"><strong><?= $this->num($stats['free_garages']) ?></strong><span><?= $this->te('home.stat_garages') ?></span></div>
</section>

<section class="wrap section">
  <p class="eyebrow"><?= $this->te('home.how_eyebrow') ?></p>
  <h2 class="section__title"><?= $this->te('home.how') ?></h2>
  <ol class="steps">
    <?php foreach ([1, 2, 3, 4] as $i): ?>
    <li class="step"><span class="step__n"><?= $i ?></span><h3><?= $this->te("home.step{$i}_t") ?></h3><p><?= $this->te("home.step{$i}") ?></p></li>
    <?php endforeach ?>
  </ol>
  <p class="section__more"><a class="btn btn--ghost" href="<?= $this->url('guide') ?>"><?= $this->te('home.cta_guide') ?> →</a></p>
</section>

<section class="wrap section">
  <p class="eyebrow"><?= $this->te('home.features_eyebrow') ?></p>
  <h2 class="section__title"><?= $this->te('home.features') ?></h2>
  <div class="grid">
    <?php foreach (['start' => null, 'licenses' => null, 'economy' => null, 'garages' => 'cities', 'alliances' => 'companies', 'market' => 'market'] as $f => $link): ?>
    <article class="card">
      <h3><?php if ($link): ?><a href="<?= $this->url($link) ?>"><?= $this->te("feat.{$f}_t") ?></a><?php else: ?><?= $this->te("feat.{$f}_t") ?><?php endif ?></h3>
      <p><?= $this->te("feat.{$f}") ?></p>
    </article>
    <?php endforeach ?>
  </div>
</section>

<?php if ($feed): ?>
<section class="wrap section">
  <p class="eyebrow"><?= $this->te('feed.eyebrow') ?></p>
  <h2 class="section__title"><?= $this->te('feed.title') ?></h2>
  <?= $this->include('partials/feed', ['feed' => $feed]) ?>
</section>
<?php endif ?>

<section class="wrap section cta-band">
  <div>
    <h2><?= $this->te('home.band_t') ?></h2>
    <p class="muted"><?= $this->te('home.band') ?></p>
  </div>
  <a class="btn" href="<?= $this->url('register') ?>"><?= $this->te('home.cta') ?></a>
</section>
