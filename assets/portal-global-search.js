(function () {
    'use strict';

    var forms = document.querySelectorAll('[data-global-search]');
    if (!forms.length || typeof window.fetch !== 'function') return;

    forms.forEach(function (form) {
        var input = form.querySelector('[data-search-input]');
        var panel = form.querySelector('[data-search-suggestions]');
        var timer = null;
        var requestController = null;
        if (!input || !panel) return;

        function closePanel() {
            panel.hidden = true;
            input.setAttribute('aria-expanded', 'false');
        }

        function showMessage(message) {
            panel.replaceChildren();
            var status = document.createElement('div');
            status.className = 'global-search-suggestion-message';
            status.textContent = message;
            panel.appendChild(status);
            panel.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        function render(data) {
            panel.replaceChildren();
            if (!data.total) {
                showMessage('نتیجه‌ای پیدا نشد. برای جست‌وجوی کامل Enter بزنید.');
                return;
            }

            var count = document.createElement('div');
            count.className = 'global-search-suggestion-count';
            count.textContent = data.total + ' نتیجهٔ مرتبط';
            panel.appendChild(count);

            data.groups.forEach(function (group) {
                var section = document.createElement('section');
                section.className = 'global-search-suggestion-group';
                var heading = document.createElement('h3');
                heading.textContent = group.label;
                section.appendChild(heading);

                group.items.forEach(function (item) {
                    var link;
                    try {
                        link = new URL(item.url, window.location.href);
                        if (link.origin !== window.location.origin) return;
                    } catch (error) { return; }

                    var anchor = document.createElement('a');
                    anchor.className = 'global-search-suggestion-item';
                    anchor.href = link.href;
                    anchor.setAttribute('role', 'option');
                    anchor.tabIndex = 0;
                    var title = document.createElement('strong');
                    title.textContent = item.title;
                    var detail = document.createElement('small');
                    detail.textContent = item.detail;
                    anchor.append(title, detail);
                    section.appendChild(anchor);
                });
                if (section.querySelector('a')) panel.appendChild(section);
            });

            var footer = document.createElement('div');
            footer.className = 'global-search-suggestion-footer';
            footer.textContent = 'Enter را بزنید تا همهٔ نتیجه‌ها را ببینید';
            panel.appendChild(footer);
            panel.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        function runSearch() {
            var value = input.value.trim();
            if (Array.from(value).length < 2) {
                if (value) showMessage('برای جست‌وجو دست‌کم دو نویسه بنویسید.');
                else closePanel();
                return;
            }

            if (requestController) requestController.abort();
            requestController = typeof AbortController === 'function' ? new AbortController() : null;
            showMessage('در حال جست‌وجو…');
            var endpoint = new URL(form.action, window.location.href);
            endpoint.searchParams.set('ajax', '1');
            endpoint.searchParams.set('q', value);
            var options = { credentials: 'same-origin', headers: { 'Accept': 'application/json' } };
            if (requestController) options.signal = requestController.signal;

            window.fetch(endpoint.href, options).then(function (response) {
                if (!response.ok) throw new Error('Search request failed');
                return response.json();
            }).then(function (data) {
                if (input.value.trim() !== value) return;
                render(data);
            }).catch(function (error) {
                if (error && error.name === 'AbortError') return;
                showMessage('پیشنهادها بارگذاری نشدند؛ برای جست‌وجوی کامل Enter بزنید.');
            });
        }

        input.addEventListener('input', function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(runSearch, 260);
        });

        input.addEventListener('keydown', function (event) {
            var options = Array.prototype.slice.call(panel.querySelectorAll('[role="option"]'));
            if (event.key === 'Escape') {
                closePanel();
                return;
            }
            if (event.key === 'ArrowDown' && options.length) {
                event.preventDefault();
                options[0].focus();
            }
        });

        panel.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closePanel();
                input.focus();
                return;
            }
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            var options = Array.prototype.slice.call(panel.querySelectorAll('[role="option"]'));
            if (!options.length) return;
            event.preventDefault();
            var current = options.indexOf(document.activeElement);
            if (event.key === 'ArrowUp' && current === 0) {
                input.focus();
                return;
            }
            var next = event.key === 'ArrowDown' ? Math.min(options.length - 1, current + 1) : Math.max(0, current - 1);
            options[next].focus();
        });

        panel.addEventListener('focusout', function (event) {
            if (!panel.contains(event.relatedTarget) && event.relatedTarget !== input) closePanel();
        });

        document.addEventListener('click', function (event) {
            if (!form.contains(event.target)) closePanel();
        });
    });
})();
