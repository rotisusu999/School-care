(() => {
    'use strict';

    const STORAGE_KEY = 'schoolCare.appearance.v1';
    const root = document.documentElement;
    const toggle = document.getElementById('themeToggle');

    const readSettings = () => {
        try {
            const stored = window.localStorage.getItem(STORAGE_KEY);
            const parsed = stored ? JSON.parse(stored) : {};
            return parsed && typeof parsed === 'object' ? parsed : {};
        } catch (error) {
            return {};
        }
    };

    let settings = readSettings();
    let theme = settings.theme === 'dark' ? 'dark' : 'light';

    const applyTheme = () => {
        root.dataset.theme = theme;
        if (toggle) {
            toggle.setAttribute('aria-pressed', String(theme === 'dark'));
            toggle.setAttribute(
                'aria-label',
                theme === 'dark' ? 'Gunakan Light Mode' : 'Gunakan Dark Mode'
            );
        }
    };

    const saveTheme = () => {
        try {
            settings = { ...readSettings(), theme };
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(settings));
        } catch (error) {
            // Theme switching remains available for this page if storage is blocked.
        }
    };

    applyTheme();

    if (toggle) {
        toggle.addEventListener('click', () => {
            theme = theme === 'dark' ? 'light' : 'dark';
            applyTheme();
            saveTheme();
        });
    }

    window.addEventListener('storage', (event) => {
        if (event.key !== STORAGE_KEY) {
            return;
        }
        settings = readSettings();
        theme = settings.theme === 'dark' ? 'dark' : 'light';
        applyTheme();
    });
})();
