(() => {

    'use strict';

    const STORAGE_KEY = 'schoolCare.appearance.v1';

    const DEFAULTS = Object.freeze({ theme: 'light', font: 'Inter', scale: 100 });

    const ALLOWED_THEMES = ['light', 'dark'];
    const ALLOWED_FONTS  = ['Inter', 'Roboto', 'Poppins', 'Open Sans', 'System UI'];

    const root = document.documentElement;
    const byId = (id) => document.getElementById(id);
    const all  = (selector) => Array.from(document.querySelectorAll(selector));


    /* ---------- NORMALIZE ---------- */

    function normalizeSettings(value) {

        const candidate = value && typeof value === 'object' ? value : {};

        let scale = Number(candidate.scale);

        if (!Number.isFinite(scale)) {
            scale = DEFAULTS.scale;
        }

        scale = Math.round(Math.min(130, Math.max(80, scale)) / 5) * 5;

        return {
            theme: ALLOWED_THEMES.includes(candidate.theme) ? candidate.theme : DEFAULTS.theme,
            font:  ALLOWED_FONTS.includes(candidate.font)   ? candidate.font  : DEFAULTS.font,
            scale
        };

    }


    /* ---------- STORAGE ---------- */

    function readSettings() {

        try {

            const stored = window.localStorage.getItem(STORAGE_KEY);

            return stored ? normalizeSettings(JSON.parse(stored)) : { ...DEFAULTS };

        } catch (error) {

            return { ...DEFAULTS };

        }

    }

    function saveSettings() {

        try {

            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(settings));

        } catch (error) {

            // Tampilan tetap berfungsi meskipun localStorage tidak tersedia.

        }

    }

    let settings = readSettings();


    /* ---------- APPLY ---------- */

    function applySettings() {

        root.dataset.theme = settings.theme;
        root.dataset.font  = settings.font;

        root.style.setProperty('--sc-font-scale', String(settings.scale / 100));

        const themeMeta = byId('scThemeColorMeta');

        if (themeMeta) {
            themeMeta.setAttribute('content', settings.theme === 'dark' ? '#0B1422' : '#F4F7F9');
        }

    }


    /* ---------- SYNC CONTROLS ---------- */

    function updateControls() {

        all('[data-sc-theme-option]').forEach((button) => {

            const isActive = button.dataset.scThemeOption === settings.theme;

            button.classList.toggle('is-active', isActive);
            button.setAttribute('aria-pressed', String(isActive));

        });

        const fontSelect = byId('scFontSelect');

        if (fontSelect) {
            fontSelect.value = settings.font;
        }

        all('input[name="scFont"]').forEach((radio) => {
            radio.checked = radio.value === settings.font;
        });

        const fontScale = byId('scFontScale');

        if (fontScale) {
            fontScale.value = String(settings.scale);
            fontScale.style.setProperty('--sc-fill', `${(settings.scale - 80) * 2}%`);
        }

        const scaleValue = byId('scFontScaleValue');

        if (scaleValue) {
            scaleValue.textContent = `${settings.scale}%`;
        }

        const summary = byId('scAppearanceSummary');

        if (summary) {
            summary.textContent = `Font: ${settings.font} \u2022 Ukuran: ${settings.scale}%`;
        }

    }

    function commitSettings() {

        applySettings();
        saveSettings();
        updateControls();

    }


    /* Terapkan sebelum halaman pertama kali digambar (tanpa kedipan). */
    applySettings();


    /* ---------- INITIALIZE ---------- */

    function initializeControls() {

        applySettings();

        const panel       = byId('scAppearancePanel');
        const closeButton = byId('scAppearanceClose');
        const fontSelect  = byId('scFontSelect');
        const fontScale   = byId('scFontScale');
        const resetButton = byId('scAppearanceReset');
        const triggers    = all('[data-sc-appearance-toggle], #scAppearanceToggle');


        /* Tema (tombol di header dan di panel) */

        all('[data-sc-theme-option]').forEach((button) => {

            button.addEventListener('click', () => {

                const nextTheme = button.dataset.scThemeOption;

                if (!ALLOWED_THEMES.includes(nextTheme)) {
                    return;
                }

                settings.theme = nextTheme;
                commitSettings();

            });

        });


        /* Font: <select> (halaman lain) atau radio (halaman login) */

        function setFont(value) {

            settings.font = ALLOWED_FONTS.includes(value) ? value : DEFAULTS.font;
            commitSettings();

        }

        if (fontSelect) {
            fontSelect.addEventListener('change', () => setFont(fontSelect.value));
        }

        all('input[name="scFont"]').forEach((radio) => {
            radio.addEventListener('change', () => {
                if (radio.checked) {
                    setFont(radio.value);
                }
            });
        });


        /* Ukuran teks: slider dan tombol - / + */

        function setScale(value) {

            settings = normalizeSettings({ ...settings, scale: value });
            commitSettings();

        }

        if (fontScale) {
            fontScale.addEventListener('input', () => setScale(fontScale.value));
        }

        const minus = byId('scFontScaleMinus');
        const plus  = byId('scFontScalePlus');

        if (minus) {
            minus.addEventListener('click', () => setScale(settings.scale - 5));
        }

        if (plus) {
            plus.addEventListener('click', () => setScale(settings.scale + 5));
        }


        /* Panel: buka, tutup, klik di luar, tombol Escape */

        function setPanelOpen(open) {

            if (!panel) {
                return;
            }

            panel.hidden = !open;

            triggers.forEach((trigger) => {
                trigger.setAttribute('aria-expanded', String(open));
            });

        }

        if (panel) {

            setPanelOpen(!panel.hidden);

            triggers.forEach((trigger) => {

                trigger.addEventListener('click', () => {

                    const willOpen = panel.hidden;

                    setPanelOpen(willOpen);

                    if (willOpen) {
                        (fontSelect || panel.querySelector('input[name="scFont"]:checked') || panel).focus?.();
                    }

                });

            });

            document.addEventListener('click', (event) => {

                const target = event.target;

                if (
                    !panel.hidden &&
                    target instanceof Node &&
                    !panel.contains(target) &&
                    !triggers.some((trigger) => trigger.contains(target))
                ) {
                    setPanelOpen(false);
                }

            });

            document.addEventListener('keydown', (event) => {

                if (event.key === 'Escape' && !panel.hidden) {

                    setPanelOpen(false);

                    if (triggers[0]) {
                        triggers[0].focus();
                    }

                }

            });

        }

        if (closeButton) {
            closeButton.addEventListener('click', () => setPanelOpen(false));
        }


        /* Reset */

        if (resetButton) {

            resetButton.addEventListener('click', () => {

                settings = { ...DEFAULTS };
                commitSettings();

            });

        }


        /* Sinkronkan tab browser lain */

        window.addEventListener('storage', (event) => {

            if (event.key !== STORAGE_KEY) {
                return;
            }

            try {

                settings = event.newValue === null
                    ? { ...DEFAULTS }
                    : normalizeSettings(JSON.parse(event.newValue));

            } catch (error) {

                settings = { ...DEFAULTS };

            }

            applySettings();
            updateControls();

        });

        updateControls();

    }


    if (document.readyState === 'loading') {

        document.addEventListener('DOMContentLoaded', initializeControls, { once: true });

    } else {

        initializeControls();

    }

})();