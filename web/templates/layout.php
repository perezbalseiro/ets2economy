<?php
/** @var \Ets2Economy\Web\View $this */
/** @var string $content */
$lang = $this->i18n->lang;
$m = $this->meta + ['title' => $this->t('site.title'), 'description' => $this->t('site.description'), 'robots' => 'index,follow', 'jsonld' => []];
$private = str_starts_with($this->route, 'panel') || in_array($this->route, ['login', 'register', 'logout', 'notfound'], true);
if ($private) {
    $m['robots'] = 'noindex,nofollow';
}
$canonical = $this->route !== 'notfound' ? $this->abs($this->url($this->route, $this->routeParams)) : null;
$alts = [];
if (!$private) {
    foreach (\Ets2Economy\Web\Routes::LANGS as $l) {
        $alts[$l] = $this->abs($this->url($this->route, $this->routeParams, $l));
    }
}
$otherLang = $lang === 'es' ? 'en' : 'es';
$switchUrl = $this->route !== 'notfound' ? $this->url($this->route, $this->routeParams, $otherLang) : '/' . $otherLang . '/';
$p = $this->player;
?><!doctype html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $this->e($m['title']) ?></title>
<meta name="description" content="<?= $this->e($m['description']) ?>">
<meta name="robots" content="<?= $m['robots'] ?>">
<?php if ($canonical && !$private): ?>
<link rel="canonical" href="<?= $this->e($canonical) ?>">
<?php foreach ($alts as $l => $href): ?>
<link rel="alternate" hreflang="<?= $l ?>" href="<?= $this->e($href) ?>">
<?php endforeach ?>
<link rel="alternate" hreflang="x-default" href="<?= $this->e($this->route === 'home' ? $this->abs('/') : $alts['es']) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="ETS2 Economy">
<meta property="og:title" content="<?= $this->e($m['title']) ?>">
<meta property="og:description" content="<?= $this->e($m['description']) ?>">
<meta property="og:url" content="<?= $this->e($canonical) ?>">
<meta property="og:locale" content="<?= $lang === 'es' ? 'es_ES' : 'en_GB' ?>">
<meta property="og:locale:alternate" content="<?= $lang === 'es' ? 'en_GB' : 'es_ES' ?>">
<meta name="twitter:card" content="summary">
<?php endif ?>
<meta name="theme-color" content="#0f1720" media="(prefers-color-scheme: dark)">
<meta name="theme-color" content="#f6f7f9" media="(prefers-color-scheme: light)">
<link rel="icon" href="/assets/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/app.css?v=3">
<script src="/assets/app.js?v=3" defer></script>
<?php foreach ($m['jsonld'] as $ld) {
    echo $this->jsonLd($ld), "\n";
} ?>
</head>
<body>
<a class="skip" href="#main"><?= $this->te('nav.skip') ?></a>
<div class="alpha" role="note"><?= $this->te('site.alpha') ?></div>
<header class="top">
  <div class="wrap top__bar">
    <a class="brand" href="<?= $this->url('home') ?>">ETS2<span>Economy</span></a>
    <button class="menu-btn" type="button" aria-expanded="false" aria-controls="nav"><span class="sr"><?= $this->te('nav.menu') ?></span><span aria-hidden="true"></span></button>
    <nav id="nav" class="nav" aria-label="<?= $this->te('nav.main') ?>">
      <a href="<?= $this->url('guide') ?>"<?= $this->active('guide') ?>><?= $this->te('nav.guide') ?></a>
      <a href="<?= $this->url('cities') ?>"<?= $this->active('cities', 'city') ?>><?= $this->te('nav.cities') ?></a>
      <a href="<?= $this->url('companies') ?>"<?= $this->active('companies', 'company') ?>><?= $this->te('nav.companies') ?></a>
      <a href="<?= $this->url('market') ?>"<?= $this->active('market') ?>><?= $this->te('nav.market') ?></a>
      <span class="nav__sep" aria-hidden="true"></span>
      <?php if ($p): ?>
        <a class="btn btn--small" href="<?= $this->url('panel') ?>"><?= $this->te('nav.panel') ?></a>
      <?php else: ?>
        <a href="<?= $this->url('login') ?>"<?= $this->active('login') ?>><?= $this->te('nav.login') ?></a>
        <a class="btn btn--small" href="<?= $this->url('register') ?>"><?= $this->te('nav.register') ?></a>
      <?php endif ?>
      <a class="lang" href="<?= $this->e($switchUrl) ?>" hreflang="<?= $otherLang ?>" lang="<?= $otherLang ?>" title="<?= $this->te('nav.lang') ?>"><?= strtoupper($otherLang) ?></a>
    </nav>
  </div>
</header>

<main id="main">
<?php if ($this->flash): ?>
  <div class="wrap flashes" role="status">
  <?php foreach ($this->flash as [$type, $key, $params]): ?>
    <p class="flash flash--<?= $this->e($type) ?>"><?= $this->te($key, $params) ?></p>
  <?php endforeach ?>
  </div>
<?php endif ?>
<?= $content ?>
</main>

<footer class="foot">
  <div class="wrap foot__grid">
    <div>
      <a class="brand" href="<?= $this->url('home') ?>">ETS2<span>Economy</span></a>
      <p><?= $this->te('foot.about') ?></p>
    </div>
    <nav aria-label="<?= $this->te('foot.nav') ?>">
      <a href="<?= $this->url('guide') ?>"><?= $this->te('nav.guide') ?></a>
      <a href="<?= $this->url('cities') ?>"><?= $this->te('nav.cities') ?></a>
      <a href="<?= $this->url('companies') ?>"><?= $this->te('nav.companies') ?></a>
      <a href="<?= $this->url('market') ?>"><?= $this->te('nav.market') ?></a>
    </nav>
    <p class="foot__legal"><?= $this->te('foot.legal') ?></p>
  </div>
</footer>
</body>
</html>
