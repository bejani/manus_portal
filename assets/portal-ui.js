(function () {
    'use strict';

    var dialog = document.getElementById('portal-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    var title = dialog.querySelector('[data-dialog-title]');
    var message = dialog.querySelector('[data-dialog-message]');
    var icon = dialog.querySelector('[data-dialog-icon]');
    var inputWrap = dialog.querySelector('[data-dialog-input-wrap]');
    var input = dialog.querySelector('[data-dialog-input]');
    var inputError = dialog.querySelector('[data-dialog-input-error]');
    var cancelButton = dialog.querySelector('[data-dialog-cancel]');
    var acceptButton = dialog.querySelector('[data-dialog-accept]');
    var pendingResolve = null;

    function showDialog(options) {
        return new Promise(function (resolve) {
            if (pendingResolve && dialog.open) {
                dialog.close();
                pendingResolve(false);
            }
            pendingResolve = resolve;
            var previousFocus = document.activeElement;
            var kind = options.kind || 'confirm';
            var tone = options.tone || 'warning';
            dialog.className = 'portal-dialog portal-dialog-' + tone;
            dialog.dataset.kind = kind;
            title.textContent = options.title || (kind === 'alert' ? 'پیام سامانه' : kind === 'prompt' ? 'تکمیل اطلاعات' : 'تأیید عملیات');
            message.textContent = options.message || '';
            icon.textContent = options.icon || (tone === 'danger' ? '!' : tone === 'success' ? '✓' : kind === 'prompt' ? '✎' : '?');
            cancelButton.hidden = kind === 'alert';
            acceptButton.textContent = options.acceptText || (kind === 'alert' ? 'متوجه شدم' : kind === 'prompt' ? 'ادامه' : 'تأیید');
            cancelButton.textContent = options.cancelText || 'انصراف';
            inputWrap.hidden = kind !== 'prompt';
            input.value = '';
            input.required = kind === 'prompt' && options.required !== false;
            input.placeholder = options.placeholder || '';
            input.maxLength = options.maxLength || 500;
            inputError.textContent = '';

            function finish(value) {
                if (!dialog.open) return;
                dialog.close();
                pendingResolve = null;
                resolve(value);
                if (previousFocus && typeof previousFocus.focus === 'function') previousFocus.focus();
            }

            acceptButton.onclick = function () {
                if (kind === 'prompt') {
                    var value = input.value.trim();
                    if (input.required && !value) {
                        inputError.textContent = 'تکمیل این فیلد الزامی است.';
                        input.focus();
                        return;
                    }
                    finish(value);
                } else {
                    finish(kind === 'alert' ? true : true);
                }
            };
            cancelButton.onclick = function () { finish(kind === 'prompt' ? null : false); };
            dialog.oncancel = function (event) {
                event.preventDefault();
                finish(kind === 'prompt' ? null : false);
            };
            dialog.showModal();
            window.requestAnimationFrame(function () {
                (kind === 'prompt' ? input : acceptButton).focus();
            });
        });
    }

    function showAlert(text, tone) {
        return showDialog({ kind: 'alert', tone: tone || 'info', title: tone === 'danger' ? 'توجه' : 'پیام سامانه', message: String(text || '') });
    }

    function showConfirm(options) {
        return showDialog(options);
    }

    document.addEventListener('submit', async function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        var submitter = event.submitter || null;
        function formOption(name) {
            return form.dataset[name] || (submitter && submitter.dataset[name]) || '';
        }
        if (form.dataset.portalUiBypass === '1') {
            delete form.dataset.portalUiBypass;
            return;
        }

        var promptText = formOption('prompt');
        var confirmText = formOption('confirm');
        var selectionCount = null;
        var selectionSelector = formOption('confirmSelection');
        if (selectionSelector) {
            try { selectionCount = document.querySelectorAll(selectionSelector).length; }
            catch (error) { selectionCount = 0; }
            if (!selectionCount) {
                event.preventDefault();
                await showAlert(formOption('emptyMessage') || 'ابتدا دست‌کم یک مورد را انتخاب کنید.', 'warning');
                return;
            }
        }
        if (!promptText && !confirmText) return;

        event.preventDefault();
        if (promptText) {
            var promptValue = await showDialog({
                kind: 'prompt', tone: 'warning',
                title: formOption('promptTitle') || 'تکمیل اطلاعات',
                message: promptText,
                placeholder: formOption('promptPlaceholder'),
                required: formOption('promptRequired') !== 'false',
                maxLength: Number(formOption('promptMaxlength') || 500)
            });
            if (promptValue === null) return;
            var promptTarget = form.querySelector('[name="' + (formOption('promptTarget') || 'reason') + '"]');
            if (promptTarget) promptTarget.value = promptValue;
        }
        if (confirmText) {
            var formattedMessage = confirmText.replace(/\{count\}/g, String(selectionCount === null ? '' : selectionCount));
            var accepted = await showConfirm({
                kind: 'confirm',
                tone: formOption('confirmTone') || 'warning',
                title: formOption('confirmTitle') || (formOption('confirmTone') === 'danger' ? 'تأیید حذف' : 'تأیید عملیات'),
                message: formattedMessage,
                acceptText: formOption('confirmAccept') || 'تأیید و ادامه',
                cancelText: formOption('confirmCancel') || 'انصراف'
            });
            if (!accepted) return;
        }
        form.dataset.portalUiBypass = '1';
        if (event.submitter) form.requestSubmit(event.submitter);
        else form.requestSubmit();
    }, true);

    document.querySelectorAll('[data-dismiss-alert]').forEach(function (button) {
        button.addEventListener('click', function () {
            var alert = button.closest('.flash-alert');
            if (alert) alert.remove();
        });
    });

    document.querySelectorAll('.flash-alert[data-autohide="true"]').forEach(function (alert) {
        window.setTimeout(function () {
            if (alert.isConnected) {
                alert.classList.add('flash-alert-leaving');
                window.setTimeout(function () { alert.remove(); }, 240);
            }
        }, 6500);
    });
})();


(function () {
    'use strict';
    var classSelect = document.getElementById('analytics-class');
    var subjectSelect = document.getElementById('analytics-subject');
    var examSelect = document.getElementById('analytics-exam');
    if (!classSelect || !subjectSelect || !examSelect) return;

    function filterExamOptions(clearInvalidSelection) {
        var classId = classSelect.value;
        var subjectId = subjectSelect.value;
        Array.prototype.forEach.call(examSelect.options, function (option) {
            if (!option.value || option.value === '0') {
                option.hidden = false;
                option.disabled = false;
                return;
            }
            var matches = (!classId || classId === '0' || option.dataset.classId === classId) &&
                (!subjectId || subjectId === '0' || option.dataset.subjectId === subjectId);
            option.hidden = !matches;
            option.disabled = !matches;
            if (clearInvalidSelection && !matches && option.selected) examSelect.value = '0';
        });
    }

    classSelect.addEventListener('change', function () { filterExamOptions(true); });
    subjectSelect.addEventListener('change', function () { filterExamOptions(true); });
    filterExamOptions(false);
})();


(function () {
    'use strict';

    var sidebarConfigs = [
        { selector: '.bank-navigation-sidebar:not(.student-bank-navigation-sidebar)', workspace: '.bank-workspace', kind: 'bank', breakpoint: 950, panel: '.bank-navigation-panel' },
        { selector: '.report-sidebar', workspace: '.report-workspace', kind: 'reports', breakpoint: 950, panel: '.report-sidebar-card' },
        { selector: '.teacher-dashboard-sidebar', workspace: '.teacher-dashboard-workspace', kind: 'teacher-dashboard', breakpoint: 950, panel: '.teacher-dashboard-navigation-panel' },
        { selector: '.student-bank-navigation-sidebar', workspace: '.student-workspace', kind: 'student', breakpoint: 950, panel: '.bank-navigation-panel' },
        { selector: '.class-picker-panel', workspace: '.class-workspace', kind: 'classes', breakpoint: 800, panel: '.class-picker-panel' }
    ];
    var reportIcons = [
        '<path d="M4 6h16M4 12h11M4 18h16"/><circle cx="18" cy="12" r="2"/>',
        '<path d="M4 19h16M6 16V9m6 7V5m6 11v-4"/>',
        '<path d="M4 19V5M4 19h16M7 15l4-4 3 2 5-7"/>',
        '<circle cx="12" cy="12" r="8"/><path d="M12 7v5l3 2"/>',
        '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm10 10v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        '<path d="M6 3h9l4 4v14H6zM14 3v5h5M9 13h7M9 17h7"/>'
    ];

    function makeSvg(path) {
        return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + path + '</svg>';
    }

    function storageGet(key) {
        try { return window.localStorage.getItem(key) === '1'; }
        catch (error) { return false; }
    }

    function storageSet(key, value) {
        try { window.localStorage.setItem(key, value ? '1' : '0'); }
        catch (error) { /* Keep the control usable when storage is unavailable. */ }
    }

    sidebarConfigs.forEach(function (config) {
        document.querySelectorAll(config.selector).forEach(function (sidebar) {
            var workspace = sidebar.closest(config.workspace);
            var panel = sidebar.querySelector(config.panel) || sidebar;
            if (!workspace || !panel) return;

            workspace.classList.add('sidebar-workspace');
            sidebar.classList.add('sidebar-collapsible');
            sidebar.dataset.sidebarKind = config.kind;
            sidebar.querySelectorAll('a').forEach(function (link) {
                var labelNode = link.querySelector('.report-nav-copy strong, .bank-section-link-copy strong, .class-picker-item strong');
                var label = labelNode ? labelNode.textContent.trim() : link.textContent.replace(/\s+/g, ' ').trim();
                if (label && !link.hasAttribute('aria-label')) link.setAttribute('aria-label', label);
                if (label && !link.title) link.title = label;
            });
            workspace.style.setProperty('--sidebar-open-width', config.kind === 'reports' ? '250px' : config.kind === 'classes' ? '285px' : '275px');
            workspace.style.setProperty('--sidebar-closed-width', '68px');

            if (config.kind === 'reports') {
                var iconSet = reportIcons;
                sidebar.querySelectorAll('.report-nav-index').forEach(function (badge, index) {
                    badge.innerHTML = makeSvg(iconSet[index % iconSet.length]);
                    badge.setAttribute('aria-hidden', 'true');
                });
            }

            if (config.kind === 'classes') {
                sidebar.querySelectorAll('.class-picker-item').forEach(function (item) {
                    var name = item.querySelector('strong');
                    var text = item.textContent.replace(/\s+/g, ' ').trim();
                    item.title = text;
                    if (name) item.setAttribute('aria-label', name.textContent.trim());
                    if (!item.querySelector('.class-picker-item-icon')) {
                        var icon = document.createElement('span');
                        icon.className = 'class-picker-item-icon';
                        icon.setAttribute('aria-hidden', 'true');
                        icon.innerHTML = makeSvg('<path d="M3 10 12 5l9 5v9H3zM7 19v-6h10v6M8 10h.01M12 10h.01M16 10h.01"/>');
                        item.insertBefore(icon, item.firstChild);
                    }
                });
            }

            if (config.kind === 'reports') {
                var reportLinks = sidebar.querySelectorAll('.report-side-nav a[href^="#"]');
                var reportPanels = workspace.querySelectorAll('[data-report-panel]');
                var reportSectionInput = document.querySelector('.analytics-filters input[name="report_section"]');
                function showReportPanel(panelId, updateHistory) {
                    var targetPanel = Array.prototype.find.call(reportPanels, function (panel) { return panel.id === panelId; });
                    if (!targetPanel) return false;
                    reportPanels.forEach(function (panel) { panel.hidden = panel !== targetPanel; });
                    if (reportSectionInput) reportSectionInput.value = panelId;
                    reportLinks.forEach(function (link) {
                        var selected = link.getAttribute('href') === '#' + panelId;
                        link.classList.toggle('active', selected);
                        if (selected) link.setAttribute('aria-current', 'location');
                        else link.removeAttribute('aria-current');
                        link.setAttribute('aria-controls', link.getAttribute('href').slice(1));
                    });
                    if (updateHistory && window.location.hash !== '#' + panelId) {
                        window.history.pushState(null, '', '#' + panelId);
                    }
                    window.requestAnimationFrame(function () { window.dispatchEvent(new Event('resize')); });
                    return true;
                }
                reportLinks.forEach(function (link) {
                    link.addEventListener('click', function (event) {
                        var panelId = link.getAttribute('href').slice(1);
                        if (!showReportPanel(panelId, true)) return;
                        event.preventDefault();
                    });
                });
                var reportSectionParam = new URLSearchParams(window.location.search).get('report_section');
                var initialReportPanel = window.location.hash.slice(1) || reportSectionParam || '';
                if (!showReportPanel(initialReportPanel, false) && reportLinks.length) {
                    showReportPanel(reportLinks[0].getAttribute('href').slice(1), false);
                }
                function restoreReportPanel() {
                    var requestedPanel = window.location.hash.slice(1) || reportSectionParam || '';
                    if (!showReportPanel(requestedPanel, false) && reportLinks.length) {
                        showReportPanel(reportLinks[0].getAttribute('href').slice(1), false);
                    }
                }
                window.addEventListener('popstate', restoreReportPanel);
                window.addEventListener('hashchange', restoreReportPanel);
            }

            if (config.kind === 'teacher-dashboard') {
                var teacherDashboardLinks = sidebar.querySelectorAll('[data-teacher-dashboard-link]');
                var teacherDashboardPanels = workspace.querySelectorAll('[data-teacher-dashboard-panel]');
                function showTeacherDashboardPanel(panelId, updateHistory) {
                    var targetPanel = Array.prototype.find.call(teacherDashboardPanels, function (item) { return item.id === panelId; });
                    if (!targetPanel) return false;
                    teacherDashboardPanels.forEach(function (item) { item.hidden = item !== targetPanel; });
                    teacherDashboardLinks.forEach(function (link) {
                        var selected = link.dataset.teacherDashboardLink === panelId;
                        link.classList.toggle('active', selected);
                        if (selected) link.setAttribute('aria-current', 'location');
                        else link.removeAttribute('aria-current');
                        var state = link.querySelector('.bank-section-link-state');
                        if (state) state.textContent = selected ? 'بخش فعلی' : '←';
                        link.setAttribute('aria-controls', link.dataset.teacherDashboardLink);
                    });
                    if (updateHistory && window.location.hash !== '#' + panelId) {
                        window.history.pushState(null, '', '#' + panelId);
                    }
                    window.requestAnimationFrame(function () { window.dispatchEvent(new Event('resize')); });
                    return true;
                }
                teacherDashboardLinks.forEach(function (link) {
                    link.addEventListener('click', function (event) {
                        if (!showTeacherDashboardPanel(link.dataset.teacherDashboardLink, true)) return;
                        event.preventDefault();
                    });
                });
                function restoreTeacherDashboardPanel() {
                    if (!showTeacherDashboardPanel(window.location.hash.slice(1), false) && teacherDashboardLinks.length) {
                        showTeacherDashboardPanel(teacherDashboardLinks[0].dataset.teacherDashboardLink, false);
                    }
                }
                restoreTeacherDashboardPanel();
                window.addEventListener('popstate', restoreTeacherDashboardPanel);
                window.addEventListener('hashchange', restoreTeacherDashboardPanel);
            }

            if (config.kind === 'student') {
                var studentPanelLinks = sidebar.querySelectorAll('[data-student-panel-link]');
                var studentPanels = workspace.querySelectorAll('[data-student-panel]');
                function showStudentPanel(panelId, updateHistory) {
                    var targetPanel = Array.prototype.find.call(studentPanels, function (panel) { return panel.id === panelId; });
                    if (!targetPanel) return false;
                    studentPanels.forEach(function (panel) { panel.hidden = panel !== targetPanel; });
                    studentPanelLinks.forEach(function (link) {
                        var selected = link.dataset.studentPanelLink === panelId;
                        link.classList.toggle('active', selected);
                        if (selected) link.setAttribute('aria-current', 'location');
                        else link.removeAttribute('aria-current');
                        var state = link.querySelector('.bank-section-link-state');
                        if (state) state.textContent = selected ? 'بخش فعلی' : '←';
                    });
                    if (updateHistory && window.location.hash !== '#' + panelId) {
                        window.history.pushState(null, '', '#' + panelId);
                    }
                    return true;
                }
                studentPanelLinks.forEach(function (link) {
                    link.addEventListener('click', function (event) {
                        event.preventDefault();
                        showStudentPanel(link.dataset.studentPanelLink, true);
                    });
                });
                var initialPanel = window.location.hash.slice(1);
                if (!showStudentPanel(initialPanel, false)) showStudentPanel('active-exams', false);
                window.addEventListener('popstate', function () { showStudentPanel(window.location.hash.slice(1), false); });
                window.addEventListener('hashchange', function () { showStudentPanel(window.location.hash.slice(1), false); });
            }

            var controlRow = document.createElement('div');
            controlRow.className = 'sidebar-collapse-control';
            var toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'sidebar-collapse-toggle';
            toggle.innerHTML = makeSvg('<path d="m14 6-6 6 6 6"/><path d="M20 6v12"/>');
            controlRow.appendChild(toggle);
            panel.insertBefore(controlRow, panel.firstChild);

            var preferenceKey = 'portal-sidebar-compact-' + config.kind;
            var compact = storageGet(preferenceKey);

            function applyState() {
                var canCollapse = window.innerWidth > config.breakpoint;
                controlRow.hidden = !canCollapse;
                var compactNow = compact && canCollapse;
                workspace.classList.toggle('sidebar-is-compact', compactNow);
                toggle.setAttribute('aria-expanded', compactNow ? 'false' : 'true');
                toggle.setAttribute('aria-label', compactNow ? 'باز کردن منوی کناری' : 'جمع کردن منوی کناری');
                toggle.title = compactNow ? 'باز کردن منوی کناری' : 'جمع کردن منوی کناری';
            }

            toggle.addEventListener('click', function () {
                compact = !compact;
                storageSet(preferenceKey, compact);
                applyState();
            });

            window.addEventListener('resize', applyState);
            applyState();
        });
    });
})();
