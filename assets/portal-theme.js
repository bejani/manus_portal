(function () {
    'use strict';

    var key = 'manus-portal-theme';
    var root = document.documentElement;
    var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    var button;

    function storedTheme() {
        try {
            var value = window.localStorage.getItem(key);
            return value === 'light' || value === 'dark' ? value : null;
        } catch (error) {
            return null;
        }
    }

    function apply(theme) {
        root.setAttribute('data-theme', theme);
        root.style.colorScheme = theme;
        if (!button) return;
        var dark = theme === 'dark';
        button.setAttribute('aria-pressed', dark ? 'true' : 'false');
        button.setAttribute('aria-label', dark ? 'فعال‌سازی حالت روشن' : 'فعال‌سازی حالت تاریک');
        var icon = button.querySelector('[data-theme-icon]');
        var label = button.querySelector('[data-theme-label]');
        if (icon) icon.textContent = dark ? '☀' : '☾';
        if (label) label.textContent = dark ? 'حالت روشن' : 'حالت تیره';
    }

    function preferredTheme() {
        return storedTheme() || (media && media.matches ? 'dark' : 'light');
    }

    apply(preferredTheme());

    document.addEventListener('DOMContentLoaded', function () {
        button = document.querySelector('[data-theme-toggle]');
        apply(root.getAttribute('data-theme') || preferredTheme());
        if (!button) return;

        button.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            try { window.localStorage.setItem(key, next); }
            catch (error) { /* The current page still changes when storage is unavailable. */ }
            apply(next);
        });

        if (media) {
            var onPreferenceChange = function (event) {
                if (!storedTheme()) apply(event.matches ? 'dark' : 'light');
            };
            if (typeof media.addEventListener === 'function') media.addEventListener('change', onPreferenceChange);
            else if (typeof media.addListener === 'function') media.addListener(onPreferenceChange);
        }
    });
})();
