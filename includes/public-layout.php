<?php

declare(strict_types=1);

require_once __DIR__ . '/queries.php';

function public_nav_items(bool $onHome = false): array
{
    $base = $onHome ? '' : 'index.php';
    $items = [
        'home' => ['label' => t('nav.home'), 'href' => $base . '#home'],
    ];
    if (function_exists('has_visible_content') && has_visible_content('events')) {
        $items['events'] = ['label' => t('nav.events'), 'href' => $base . '#events'];
    }
    if (function_exists('has_visible_content') && has_visible_content('gallery')) {
        $items['gallery'] = ['label' => t('nav.gallery'), 'href' => $base . '#gallery'];
    }
    if (function_exists('videos_has_public') && videos_has_public()) {
        $items['videos'] = ['label' => t('nav.videos'), 'href' => $base . '#videos'];
    }
    $items['journey'] = ['label' => t('nav.about'), 'href' => $base . '#journey'];
    if (setting_bool('graduation_public')) {
        $items['graduation'] = ['label' => t('nav.graduation'), 'href' => $base . '#graduation'];
    }
    $items['contact'] = ['label' => t('nav.contact'), 'href' => $base . '#contact'];
    return $items;
}

function public_header(string $title, string $active = 'home', string $description = '', bool $onePage = false): void
{
    $desc = $description !== '' ? $description : setting('hero_message');
    $ogImage = setting('hero_image');
    ?>
<!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= csrf_meta() ?>
    <title><?= e($title) ?></title>
    <meta name="description" content="<?= e($desc) ?>">
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:description" content="<?= e($desc) ?>">
    <meta property="og:type" content="website">
    <?php if ($ogImage): ?>
    <meta property="og:image" content="<?= e(url($ogImage)) ?>">
    <?php endif; ?>
    <link rel="icon" href="<?= e(url('assets/images/favicon.svg')) ?>" type="image/svg+xml">
    <?php site_font_links(); ?>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>?v=100">
</head>
<body class="<?= $onePage ? 'onepage is-preloading' : '' ?>">
    <?php if ($onePage) {
        public_preloader();
    } ?>
    <a class="skip-link" href="#main"><?= e(t('skip')) ?></a>
    <header class="site-header">
        <div class="container header-inner">
            <a class="brand" href="<?= e($onePage ? '#home' : url('index.php#home')) ?>">
                <span class="brand-text">
                    <strong><?= e(class_name()) ?></strong>
                    <span><?= e(t('grade', ['grade' => class_grade()])) ?></span>
                </span>
            </a>
            <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="site-nav" data-nav-toggle>
                <span class="sr-only"><?= e(t('nav.open_menu')) ?></span>
                <?= icon('menu') ?>
            </button>
            <nav class="site-nav" id="site-nav" data-nav>
                <div class="nav-drawer-head">
                    <span><?= e(t('nav.menu')) ?></span>
                    <button type="button" class="icon-btn" data-nav-close aria-label="<?= e(t('nav.close_menu')) ?>"><?= icon('x') ?></button>
                </div>
                <?php foreach (public_nav_items($onePage) as $key => $item): ?>
                    <a href="<?= e($onePage ? $item['href'] : url($item['href'])) ?>" <?= $active === $key ? 'aria-current="page"' : '' ?>><?= e($item['label']) ?></a>
                <?php endforeach; ?>
                <?php
                if (is_logged_in()) {
                    $portalHref = post_login_path(current_user());
                    $portalLabel = is_student() ? t('nav.class_home') : t('nav.dashboard');
                    echo '<a class="nav-login" href="' . e(url($portalHref)) . '">' . e($portalLabel) . '</a>';
                } else {
                    echo '<a class="nav-login" href="' . e(url('login.php')) . '">' . e(t('nav.sign_in')) . '</a>';
                }
                ?>
            </nav>
            <div class="header-tools">
                <?php render_language_switcher(); ?>
                <?php render_notification_bell('public'); ?>
            </div>
        </div>
    </header>
    <div class="nav-backdrop" data-nav-backdrop></div>
    <main id="main">
    <?php
}

function public_preloader(): void
{
    $year = trim(setting('academic_year'));
    $yearLabel = $year !== ''
        ? (string) preg_replace('/\s*[-–—\/]\s*/u', ' — ', $year)
        : class_name();
    $statusMid = $year !== ''
        ? t('loader.class_of', ['year' => $yearLabel])
        : t('grade', ['grade' => class_grade()]);
    ?>
<div id="site-preloader" role="dialog" aria-modal="true" aria-label="<?= e(t('loader.label', ['class' => class_name()])) ?>" data-status-mid="<?= e($statusMid) ?>" data-status-ready="<?= e(t('loader.ready')) ?>">
    <div class="preloader-curtain preloader-curtain-top"></div>
    <div class="preloader-curtain preloader-curtain-bottom"></div>
    <div class="preloader-inner">
        <div class="preloader-mark" aria-hidden="true"><?= e(class_grade()) ?></div>
        <div class="preloader-mask">
            <div class="preloader-reveal preloader-pill">
                <span class="preloader-dots" aria-hidden="true">
                    <i></i><i></i><i></i>
                </span>
                <span><?= e($yearLabel) ?></span>
            </div>
        </div>
        <h2 class="preloader-mask">
            <span class="preloader-reveal preloader-title"><?= e(t('home.hero_title', ['grade' => class_grade()])) ?></span>
        </h2>
        <div class="preloader-progress">
            <div class="preloader-meta">
                <span id="site-preloader-status"><?= e(t('loader.memories')) ?></span>
                <span id="site-preloader-percent" aria-hidden="true">00%</span>
            </div>
            <div class="preloader-track">
                <div id="site-preloader-bar"></div>
            </div>
        </div>
    </div>
</div>
<noscript><style>#site-preloader{display:none!important}body.is-preloading .cover-copy>*,body.is-preloading .cover-side{opacity:1!important}</style></noscript>
<script>
(function () {
    var loader = document.getElementById('site-preloader');
    if (!loader) return;
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduce) {
        document.body.classList.remove('is-preloading');
        loader.remove();
        return;
    }

    var bar = document.getElementById('site-preloader-bar');
    var percent = document.getElementById('site-preloader-percent');
    var status = document.getElementById('site-preloader-status');
    var mid = loader.getAttribute('data-status-mid') || '';
    var ready = loader.getAttribute('data-status-ready') || '';
    var minHold = 1650;
    var maxHold = 3200;
    var start = performance.now();
    var pageLoaded = document.readyState === 'complete';
    var closed = false;
    var held = [];

    window.addEventListener('load', function () { pageLoaded = true; });

    function holdPage() {
        if (closed) return;
        held = Array.prototype.slice.call(document.body.children).filter(function (el) {
            return el.id !== 'site-preloader' && el.tagName !== 'SCRIPT' && el.tagName !== 'NOSCRIPT';
        });
        held.forEach(function (el) { el.setAttribute('inert', ''); });
        loader.tabIndex = -1;
        try { loader.focus({ preventScroll: true }); } catch (err) { loader.focus(); }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', holdPage);
    } else {
        holdPage();
    }

    function paint(value) {
        var shown = Math.max(0, Math.min(100, value));
        bar.style.width = shown + '%';
        percent.textContent = (shown < 100 ? String(shown).padStart(2, '0') : '100') + '%';
        if (shown >= 90) status.textContent = ready;
        else if (shown > 42) status.textContent = mid;
    }

    function closeLoader() {
        if (closed) return;
        closed = true;
        paint(100);
        window.setTimeout(function () {
            loader.classList.add('is-done');
            document.body.classList.remove('is-preloading');
            held.forEach(function (el) { el.removeAttribute('inert'); });
            window.setTimeout(function () { loader.remove(); }, 980);
        }, 160);
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeLoader();
    });

    function tick(now) {
        if (closed) return;
        var elapsed = now - start;
        var creep = 1 - Math.pow(1 - Math.min(elapsed / 1800, 1), 3);
        var finished = (pageLoaded && elapsed >= minHold) || elapsed >= maxHold;
        if (finished) {
            closeLoader();
            return;
        }
        paint(Math.floor(Math.min(0.9, creep * 0.9) * 100));
        requestAnimationFrame(tick);
    }
    requestAnimationFrame(tick);
})();
</script>
    <?php
}

function public_footer(bool $onePage = false): void
{
    $base = $onePage ? '' : 'index.php';
    $showLeadership = function_exists('committee_list') && committee_list() !== [];
    ?>
    </main>
    <footer class="site-footer">
        <div class="container footer-simple">
            <p><?= e(class_name()) ?> · <?= e(t('grade', ['grade' => class_grade()])) ?> · <?= e(school_name()) ?></p>
            <p>
                <a href="<?= e($onePage ? '#contact' : url($base . '#contact')) ?>"><?= e(t('nav.contact')) ?></a>
                <?php if ($showLeadership): ?>
                ·
                <a href="<?= e($onePage ? '#committee' : url($base . '#committee')) ?>"><?= e(t('footer.leadership')) ?></a>
                <?php endif; ?>
                ·
                <a href="<?= e(url('login.php')) ?>"><?= e(t('nav.sign_in')) ?></a>
            </p>
            <p class="muted">&copy; <?= current_year() ?> <?= e(class_name()) ?></p>
        </div>
    </footer>
    <script src="<?= e(url('assets/js/app.js')) ?>?v=22"></script>
    <script src="<?= e(url('assets/js/videos.js')) ?>?v=6"></script>
</body>
</html>
    <?php
}

function empty_state(string $title, string $text): void
{
    echo '<div class="empty-state"><h2>' . e($title) . '</h2><p>' . e($text) . '</p></div>';
}

function page_intro(string $eyebrow, string $title, string $lead = ''): void
{
    echo '<section class="page-intro"><div class="container">';
    if ($eyebrow !== '') {
        echo '<p class="eyebrow">' . e($eyebrow) . '</p>';
    }
    echo '<h1>' . e($title) . '</h1>';
    if ($lead !== '') {
        echo '<p class="lead">' . e($lead) . '</p>';
    }
    echo '</div></section>';
}
