<?php

declare(strict_types=1);

/**
 * Shared visual shell for SchoolCare account-recovery pages.
 * Uses the same authentication design system and appearance controls as login.php.
 */
function sc_recovery_render_start(string $pageTitle): void
{
    $baseUrl = SCHOOL_CARE_BASE_URL;
    $loginUrl = SCHOOL_CARE_LOGIN_URL;
    $logoUrl = $baseUrl . '/assets/image/school-care-logo.png';
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#F4F7F9" id="scThemeColorMeta">
    <meta name="color-scheme" content="light dark">
    <meta name="description" content="Pemulihan akun SchoolCare">
    <meta name="referrer" content="no-referrer">
    <title><?= e($pageTitle) ?> | School Care</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700;800&family=Open+Sans:wght@400;500;600;700;800&family=Poppins:wght@400;500;600;700;800&family=Roboto:wght@400;500;700;900&display=swap" rel="stylesheet">
    <script src="<?= e($baseUrl) ?>/assets/js/tampilan.js?v=3.1.0"></script>
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/tampilan.css?v=3.1.0">
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/auth.css?v=3.2.0">
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/password-recovery.css?v=1.0.0">
</head>
<body class="auth-page auth-login-page auth-recovery-page">
<svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>
    <symbol id="i-home" viewBox="0 0 24 24"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/></symbol>
    <symbol id="i-help" viewBox="0 0 24 24"><path d="M12 2a10 10 0 100 20 10 10 0 000-20zm0 15v-1m0-2c0-2 3-2 3-5a3 3 0 00-6 0"/></symbol>
    <symbol id="i-info" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 11v6m0-10v1"/></symbol>
    <symbol id="i-gear" viewBox="0 0 24 24"><path d="M12 8a4 4 0 100 8 4 4 0 000-8zm0-6v3m0 14v3M2 12h3m14 0h3M4.9 4.9L7 7m10 10l2.1 2.1m0-14.2L17 7M7 17l-2.1 2.1"/></symbol>
    <symbol id="i-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M4.9 4.9l1.4 1.4m11.4 11.4l1.4 1.4m0-14.2l-1.4 1.4M6.3 17.7l-1.4 1.4"/></symbol>
    <symbol id="i-moon" viewBox="0 0 24 24"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></symbol>
    <symbol id="i-chevron" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></symbol>
    <symbol id="i-close" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></symbol>
    <symbol id="i-reset" viewBox="0 0 24 24"><path d="M3 12a9 9 0 109-9 9 9 0 00-6.4 2.6L3 8M3 3v5h5"/></symbol>
    <symbol id="i-lock" viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 018 0v3"/></symbol>
    <symbol id="i-user" viewBox="0 0 24 24"><path d="M12 12a5 5 0 100-10 5 5 0 000 10zm0 2c-4 0-8 2-8 5v3h16v-3c0-3-4-5-8-5z"/></symbol>
    <symbol id="i-brain" viewBox="0 0 24 24"><path d="M12 5a4 4 0 00-7 2 4 4 0 00-1 7 4 4 0 004 6h4zm0 0a4 4 0 017 2 4 4 0 011 7 4 4 0 01-4 6h-4M8 9v2m8-2v2M8 15h2m4 0h2M12 5v14"/></symbol>
    <symbol id="i-bolt" viewBox="0 0 24 24"><path d="M13 2L4 14h6l-1 8 9-12h-6z"/></symbol>
    <symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 2l8 3v6c0 5-3.4 9.4-8 11-4.6-1.6-8-6-8-11V5zM8.5 12l2.5 2.5 4.5-5"/></symbol>
</defs></svg>

<header class="site-header">
    <a class="header-brand" href="<?= e($loginUrl) ?>" aria-label="School Care">
        <img src="<?= e($logoUrl) ?>" alt="School Care - School IT Support & Helpdesk" class="header-logo" width="230" height="70">
    </a>
    <nav class="header-nav" aria-label="Navigasi utama">
        <a href="<?= e($loginUrl) ?>"><svg class="ic ic-fill" aria-hidden="true"><use href="#i-home"/></svg>Beranda</a>
        <a href="<?= e($loginUrl) ?>#help"><svg class="ic ic-fill" aria-hidden="true"><use href="#i-help"/></svg>Pusat Bantuan</a>
        <a href="<?= e($loginUrl) ?>#about"><svg class="ic ic-fill" aria-hidden="true"><use href="#i-info"/></svg>Tentang</a>
    </nav>
    <div class="header-actions">
        <div class="theme-switch" role="group" aria-label="Mode tampilan">
            <button type="button" class="theme-option" data-sc-theme-option="light" aria-pressed="true" aria-label="Gunakan Light Mode" title="Light Mode"><svg class="ic"><use href="#i-sun"/></svg></button>
            <button type="button" class="theme-option" data-sc-theme-option="dark" aria-pressed="false" aria-label="Gunakan Dark Mode" title="Dark Mode"><svg class="ic"><use href="#i-moon"/></svg></button>
        </div>
        <button type="button" class="header-pill pill-font" data-sc-appearance-toggle aria-expanded="false" aria-controls="scAppearancePanel" aria-label="Pengaturan font"><span>Aa</span><svg class="ic ic-sm"><use href="#i-chevron"/></svg></button>
        <button type="button" class="header-pill pill-gear" data-sc-appearance-toggle aria-expanded="false" aria-controls="scAppearancePanel" aria-label="Pengaturan tampilan"><svg class="ic ic-fill"><use href="#i-gear"/></svg></button>
    </div>
</header>

<section class="appearance-panel" id="scAppearancePanel" aria-labelledby="scAppearanceTitle" hidden>
    <div class="appearance-panel-heading">
        <svg class="ic ic-fill"><use href="#i-gear"/></svg><h2 id="scAppearanceTitle">Pengaturan Tampilan</h2>
        <button type="button" class="panel-close" id="scAppearanceClose" aria-label="Tutup pengaturan"><svg class="ic"><use href="#i-close"/></svg></button>
    </div>
    <p class="panel-label">Mode Tampilan</p>
    <div class="mode-segment" role="group" aria-label="Mode tampilan">
        <button type="button" data-sc-theme-option="light"><svg class="ic"><use href="#i-sun"/></svg>Terang</button>
        <button type="button" data-sc-theme-option="dark"><svg class="ic"><use href="#i-moon"/></svg>Gelap</button>
    </div>
    <hr>
    <fieldset class="font-options">
        <legend class="panel-label">Jenis Font</legend>
        <label class="font-option"><input type="radio" name="scFont" value="Inter"><span><strong>Inter</strong><small>Modern dan profesional</small></span></label>
        <label class="font-option"><input type="radio" name="scFont" value="Roboto"><span><strong>Roboto</strong><small>Netral dan mudah dibaca</small></span></label>
        <label class="font-option"><input type="radio" name="scFont" value="Poppins"><span><strong>Poppins</strong><small>Geometris dan modern</small></span></label>
        <label class="font-option"><input type="radio" name="scFont" value="Open Sans"><span><strong>Open Sans</strong><small>Nyaman untuk teks panjang</small></span></label>
        <label class="font-option"><input type="radio" name="scFont" value="System UI"><span><strong>System Default</strong><small>Mengikuti perangkat</small></span></label>
    </fieldset>
    <hr>
    <div class="scale-label-row"><label class="panel-label" for="scFontScale">Ukuran Teks</label><output id="scFontScaleValue" for="scFontScale">100%</output></div>
    <div class="scale-row"><button type="button" class="scale-step" id="scFontScaleMinus" aria-label="Kecilkan teks">&minus;</button><input type="range" id="scFontScale" name="fontScale" min="80" max="130" step="5" value="100"><button type="button" class="scale-step" id="scFontScalePlus" aria-label="Besarkan teks">+</button></div>
    <div class="scale-range-labels" aria-hidden="true"><span>80%</span><span>100%</span><span>130%</span></div>
    <div class="appearance-preview" aria-live="polite"><p class="preview-label">LIVE PREVIEW</p><p class="preview-title">School<span>Care</span></p><p class="preview-copy">Solusi cepat, sekolah lebih baik.</p><p class="preview-text">Platform pelaporan dan penanganan kendala teknologi di lingkungan sekolah.</p><p class="preview-meta" id="scAppearanceSummary">Font: Inter &bull; Ukuran: 100%</p></div>
    <button type="button" class="appearance-reset" id="scAppearanceReset"><svg class="ic"><use href="#i-reset"/></svg>Reset Pengaturan</button>
</section>

<main class="auth-container recovery-container">
    <section class="brand-section" aria-label="Informasi School Care">
        <div class="brand-content">
            <p class="brand-wordmark" aria-hidden="true">School<span>Care</span></p>
            <p class="brand-kicker">SCHOOL IT SUPPORT &amp; HELPDESK</p>
            <span class="brand-rule" aria-hidden="true"></span>
            <h2 class="brand-title">Solusi cepat, sekolah <span>lebih baik.</span></h2>
            <p class="brand-description">Platform pelaporan dan penanganan kendala teknologi di lingkungan sekolah.</p>
            <div class="brand-features" aria-label="Keunggulan layanan">
                <div class="brand-feature"><svg class="ic"><use href="#i-help"/></svg><span>Laporan<br>kendala</span></div>
                <div class="brand-feature"><svg class="ic"><use href="#i-bolt"/></svg><span>Solusi<br>lebih cepat</span></div>
                <div class="brand-feature"><svg class="ic"><use href="#i-shield"/></svg><span>Dukungan<br>profesional</span></div>
            </div>
        </div>
        <div class="brand-footer"><img class="footer-seal" src="<?= e($logoUrl) ?>" alt=""><span>SMKN 1 Depok</span><span>&copy; <?= date('Y') ?> School Care</span></div>
    </section>
    <section class="login-section" aria-label="Pemulihan akun">
        <div class="login-card recovery-card">
    <?php
}

function sc_recovery_render_end(): void
{
    ?>
        </div>
    </section>
</main>
<script src="<?= e(SCHOOL_CARE_BASE_URL) ?>/assets/js/password-recovery.js?v=1.0.0" defer></script>
</body>
</html>
    <?php
}
