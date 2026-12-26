<?php
/** @var \Ets2Economy\Web\View $this */
use Ets2Economy\Domain\Lenders;

$l = Lenders::ALL[$code];
$city = $cities[$l['city']];
$this->meta = [
    'title' => $this->t('lender.meta_title', ['name' => $l['name'], 'city' => $this->name($city)]),
    'description' => $this->t("lender.{$code}.motto") . ' ' . $this->t("lender.{$code}.short"),
    'jsonld' => [$this->breadcrumbs([[$this->t('nav.home'), $this->url('home')], [$this->t('lenders.h1'), $this->url('lenders')], [$l['name'], $this->url('lender', ['slug' => $code])]])],
];
$needs = array_filter([
    $l['deliveries'] ? $this->t('lender.need.deliveries', ['n' => $l['deliveries']]) : null,
    $l['reputation'] !== null ? $this->t('lender.need.reputation', ['n' => $l['reputation']]) : null,
    $l['reserve'] ? $this->t('lender.need.reserve' . ($l['reserve'] === 1 ? '_1' : ''), ['n' => $l['reserve']]) : null,
    $l['clean'] ? $this->t('lender.need.clean') : null,
    $l['max_km'] ? $this->t('lender.need.max_km', ['km' => $this->num($l['max_km'])]) : null,
]) ?: [$this->t('lender.need.none')];
$needs[] = $this->t('lender.need.debt');
$examples = $l['stock'] === 'new' ? ['truck_new' => 12000000, 'trailer_new' => 4500000]
    : ($l['stock'] === 'used' ? ['truck_used' => 5000000, 'trailer_used' => 2500000] : ['truck_used' => 5000000, 'truck_new' => 12000000, 'trailer_new' => 4500000]);
?>
<div class="wrap firm--<?= $code ?>">
  <header class="firm-hero">
    <nav class="crumbs" aria-label="<?= $this->te('nav.crumbs') ?>"><a href="<?= $this->url('home') ?>"><?= $this->te('nav.home') ?></a> / <a href="<?= $this->url('lenders') ?>"><?= $this->te('lenders.h1') ?></a> / <span><?= $this->e($l['name']) ?></span></nav>
    <div class="firm-hero__main">
      <?= $this->include('partials/firm_logo', ['code' => $code]) ?>
      <div>
        <h1><?= $this->e($l['name']) ?></h1>
        <p class="firm__motto"><?= $this->te("lender.{$code}.motto") ?></p>
        <p class="muted"><a href="<?= $this->url('city', ['slug' => $city['slug']]) ?>"><?= $this->te('lender.from_city', ['city' => $this->name($city)]) ?></a></p>
      </div>
    </div>
  </header>
  <div class="grid firm-cols">
    <section class="firm-story">
      <p><?= $this->te("lender.{$code}.p1") ?></p>
      <p><?= $this->te("lender.{$code}.p2") ?></p>
      <p><a class="btn" href="<?= $this->url('market') ?>"><?= $this->te('lenders.market') ?></a></p>
    </section>
    <section class="card">
      <h2><?= $this->icon('calculator') ?><?= $this->te('lender.example_t') ?></h2>
      <dl class="kv">
        <?php foreach ($examples as $k => $price): ?><div><dt><?= $this->te('lender.example', ['what' => $this->t('lender.example.' . $k), 'price' => $this->money($price)]) ?></dt><dd><?= $this->te('rental.month', ['rent' => $this->money(Lenders::offer($code, $price)['rent'])]) ?></dd></div><?php endforeach ?>
      </dl>
      <p class="small"><?= $this->te('lenders.month_note') ?></p>
    </section>
    <section class="card">
      <h2><?= $this->icon('document') ?><?= $this->te('lender.terms_t') ?></h2>
      <dl class="kv"><?= $this->include('partials/lender_terms', ['l' => $l, 'which' => ['stock', 'price_part', 'rate', 'deposit', 'term', 'exit', 'km', 'late', 'seize', 'max']]) ?></dl>
    </section>
    <section class="card">
      <h2><?= $this->icon('check') ?><?= $this->te('lender.asks_t') ?></h2>
      <ul class="ticks"><?php foreach ($needs as $need): ?><li><?= $this->e($need) ?></li><?php endforeach ?></ul>
    </section>
  </div>
  <section class="section">
    <h2 class="section__title"><?= $this->te('lenders.others_t') ?></h2>
    <div class="grid grid--firms">
      <?php foreach (Lenders::ALL as $other => $o): if ($other === $code) continue; ?><?= $this->include('partials/firm_card', ['code' => $other, 'city' => $cities[$o['city']]]) ?><?php endforeach ?>
    </div>
  </section>
</div>
