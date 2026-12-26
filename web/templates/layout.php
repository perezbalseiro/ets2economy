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
$side = $p && \Ets2Economy\Web\Routes::hasSideMenu($this->route);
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
<meta name="theme-color" content="#0a1418">
<link rel="icon" href="<?= $this->asset('icon.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= $this->asset('app.css') ?>">
<script src="<?= $this->asset('app.js') ?>" defer></script>
<?php foreach ($m['jsonld'] as $ld) {
    echo $this->jsonLd($ld), "\n";
} ?>
</head>
<body class="page-<?= $this->e(str_replace('.', '-', $this->route)) ?><?= $p ? ' has-player' : '' ?>">
<a class="skip" href="#main"><?= $this->te('nav.skip') ?></a>
<header class="top">
  <div class="top__bar">
    <a class="brand" href="<?= $this->url('home') ?>" title="<?= $this->te('site.alpha') ?>"><img src="<?= $this->asset('icon.svg') ?>" alt="" width="40" height="40"><span class="brand__name">ETS2 Economy<small>Alpha</small></span></a>
    <button class="menu-btn" type="button" aria-expanded="false" aria-controls="nav"><span class="sr"><?= $this->te('nav.menu') ?></span><span aria-hidden="true"></span></button>
    <nav id="nav" class="nav" aria-label="<?= $this->te('nav.main') ?>">
      <a href="<?= $this->url('map') ?>"<?= $this->active('map') ?>><?= $this->te('nav.map') ?></a>
      <a href="<?= $this->url('panel') ?>"<?= $side ? ' aria-current="true"' : '' ?>><?= $this->te('nav.panel') ?></a>
      <a class="nav__guide" href="<?= $this->url('guide') ?>"<?= $this->active('guide') ?>><?= $this->te('nav.guide') ?></a>
    </nav>
    <div class="top__right">
      <?php if ($p): ?>
        <a class="cash" href="<?= $this->url('panel.ledger') ?>" title="<?= $this->te('wallet.personal') ?>"><?= $this->icon('wallet') ?><span><?= $this->money($p['cash_cents'] ?? 0) ?></span></a>
        <?php if ($p['company_cash_cents'] !== null): ?>
        <a class="cash cash--company" href="<?= $this->url('panel.company') ?>" title="<?= $this->te('wallet.company') ?>"><?= $this->icon('panel.company') ?><span><?= $this->money($p['company_cash_cents']) ?></span></a>
        <?php endif ?>
      <?php endif ?>
      <?php if ($p): ?>
        <details class="me">
          <summary><?= $this->avatar($p) ?><span class="me__name"><?= $this->e($p['display_name']) ?></span></summary>
          <div class="me__menu">
            <div class="me__head">
              <a class="me__photo" href="<?= $this->url('panel.settings') ?>#avatar" title="<?= $this->te('settings.avatar_change') ?>"><?= $this->avatar($p, 'avatar avatar--big') ?><span><?= $this->te($p['avatar'] ? 'settings.avatar_change' : 'settings.avatar_add') ?></span></a>
              <strong><?= $this->e($p['display_name']) ?></strong><span class="muted small"><?= $this->te('stage.' . $p['stage']) ?></span>
              <?= $this->include('partials/player_facts') ?>
            </div>
            <?php foreach (array_keys(\Ets2Economy\Web\Routes::PANEL_MENU) as $r): ?>
            <a href="<?= $this->url($r) ?>"><?= $this->icon($r) ?><span><?= $this->menuLabel($r) ?></span></a>
            <?php endforeach ?>
            <form method="post" action="<?= $this->url('logout') ?>"><?= $this->csrf() ?><button class="link" type="submit"><?= $this->icon('logout') ?><span><?= $this->te('nav.logout') ?></span></button></form>
          </div>
        </details>
      <?php else: ?>
        <a class="top__link" href="<?= $this->url('login') ?>"><?= $this->te('nav.login') ?></a>
        <a class="btn btn--small" href="<?= $this->url('register') ?>"><?= $this->te('nav.register') ?></a>
      <?php endif ?>
      <a class="lang" href="<?= $this->e($switchUrl) ?>" hreflang="<?= $otherLang ?>" lang="<?= $otherLang ?>" title="<?= $this->te('nav.lang') ?>"><?= strtoupper($otherLang) ?></a>
    </div>
  </div>
</header>

<?php if ($side): ?>
<div class="shell">
<?= $this->include('partials/side') ?>
<?php endif ?>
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
<?php if ($side): ?>
</div>
<?php endif ?>

<footer class="foot">
  <p class="wrap foot__legal"><?= $this->te('foot.legal') ?> · <?= $this->te('foot.by') ?> Jorge Pérez Balseiro · <a href="https://perezbalseiro.com" rel="author noopener" target="_blank">perezbalseiro.com</a> · <a href="<?= $this->url('sitemap') ?>"><?= $this->te('foot.sitemap') ?></a></p>
</footer>
</body>
</html>
