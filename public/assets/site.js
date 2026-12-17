'use strict';
const menu = document.querySelector('.menu-toggle');
const nav = document.querySelector('#main-nav');
if (menu && nav) {
    menu.hidden = false;
    menu.closest('.mast').classList.add('js-menu');
    const setMenu = (open) => {
        menu.setAttribute('aria-expanded', String(open));
        nav.classList.toggle('is-open', open);
        menu.querySelector('.menu-label').textContent = open ? 'Close' : 'Menu';
        menu.querySelector('.menu-symbol').textContent = open ? '−' : '+';
    };
    menu.addEventListener('click', () => setMenu(menu.getAttribute('aria-expanded') !== 'true'));
    document.addEventListener('click', (event) => {
        if (!menu.closest('.mast').contains(event.target)) setMenu(false);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.getAttribute('aria-expanded') === 'true') {
            setMenu(false);
            menu.focus();
        }
    });
}
for (const form of document.forms) {
    const update = () => {
        const proceedOnly = form.querySelector('[data-proceed-only]');
        if (proceedOnly && form.elements.outcome) {
            const show = form.elements.outcome.value === 'proceed';
            proceedOnly.hidden = !show;
            for (const input of proceedOnly.querySelectorAll('input, select, textarea')) {
                input.disabled = !show;
            }
            const toggle = form.elements.needs_visit;
            if (toggle && !show) toggle.checked = false;
        }
        for (const item of form.querySelectorAll('[data-other],[data-condition]')) {
            if (item.closest('[data-proceed-only]')?.hidden) continue;
            const name = item.dataset.other ?? item.dataset.condition;
            const value = item.dataset.equals ?? 'Other';
            const inputs = [...form.querySelectorAll('[name]')].filter((input) => input.name === name);
            const show = inputs.some((input) =>
                input.value === value && (!['radio', 'checkbox'].includes(input.type) || input.checked));
            item.hidden = !show;
            for (const input of item.querySelectorAll('input, select, textarea')) {
                input.disabled = !show;
                input.required = show;
            }
        }
        for (const item of form.querySelectorAll('[data-contact-detail]')) {
            const method = item.dataset.contactDetail;
            const checked = [...form.querySelectorAll('input[name="contact_method[]"]:checked')]
                .some((input) => input.value === method);
            item.hidden = !checked;
            for (const input of item.querySelectorAll('input, select, textarea')) {
                input.disabled = !checked;
                input.required = checked;
            }
        }
        const email = form.elements.namedItem('email');
        const emailMethods = form.querySelectorAll('input[name="contact_method[]"]:checked');
        if (email) email.required = [...emailMethods].some((input) => input.value === 'Email');
        const started = form.elements.namedItem('started_on');
        const completed = form.elements.namedItem('completed_on');
        if (started && completed && /^\d{4}-\d{2}-\d{2}$/.test(started.value)) {
            const [y, m, d] = started.value.split('-').map(Number);
            const next = new Date(Date.UTC(y, m - 1, d + 1)).toISOString().slice(0, 10);
            completed.min = next;
            if (completed.value && completed.value <= started.value) completed.value = next;
        }
    };
    form.addEventListener('change', update);
    form.addEventListener('invalid', (event) => {
        const details = event.target.closest('details');
        if (details) details.open = true;
    }, true);
    update();
}
for (const form of document.querySelectorAll('.booking-form')) {
    const steps = [...form.querySelectorAll('[data-booking-step]')];
    const indicators = [...form.querySelectorAll('[data-step-indicator]')];
    const status = form.querySelector('[data-step-status]');
    const labels = ['Appointment time', 'Client information', 'Project information', 'Optional pool and site details'];
    const contactMethods = [...form.querySelectorAll('input[name="contact_method[]"]')];
    if (!steps.length) continue;

    let active = 0;
    form.noValidate = true;
    const showStep = (index, shouldFocus = false) => {
        active = Math.max(0, Math.min(index, steps.length - 1));
        steps.forEach((step, stepIndex) => {
            step.hidden = stepIndex !== active;
            step.setAttribute('aria-hidden', String(stepIndex !== active));
        });
        indicators.forEach((indicator, stepIndex) => {
            if (stepIndex === active) indicator.setAttribute('aria-current', 'step');
            else indicator.removeAttribute('aria-current');
            if (stepIndex < active) indicator.dataset.complete = 'true';
            else delete indicator.dataset.complete;
        });
        if (status) status.textContent = `Step ${active + 1} of ${steps.length}: ${labels[active]}`;
        if (shouldFocus) {
            steps[active].scrollIntoView({behavior: motionAllowed.matches ? 'smooth' : 'instant', block: 'start'});
            steps[active].querySelector('legend,summary,h2')?.focus({preventScroll: true});
        }
    };
    const invalidControl = (step) => [...step.querySelectorAll('input,select,textarea')]
        .find((control) => !control.disabled && !control.checkValidity());
    const updateContactMethodValidity = () => {
        const selected = contactMethods.some((input) => input.checked);
        contactMethods.forEach((input) => input.setCustomValidity(selected ? '' : 'Select at least one preferred contact method.'));
    };
    contactMethods.forEach((input) => input.addEventListener('change', updateContactMethodValidity));
    updateContactMethodValidity();

    form.querySelectorAll('[data-step-next]').forEach((button) => {
        button.addEventListener('click', () => {
            const invalid = invalidControl(steps[active]);
            if (invalid) {
                invalid.reportValidity();
                invalid.focus();
                return;
            }
            showStep(active + 1, true);
        });
    });
    form.querySelectorAll('[data-step-prev]').forEach((button) => {
        button.addEventListener('click', () => showStep(active - 1, true));
    });
    form.addEventListener('submit', (event) => {
        for (let stepIndex = 0; stepIndex < steps.length; stepIndex++) {
            const invalid = invalidControl(steps[stepIndex]);
            if (!invalid) continue;
            event.preventDefault();
            showStep(stepIndex, true);
            invalid.reportValidity();
            invalid.focus();
            return;
        }
    });
    showStep(0);
}
const motionAllowed = window.matchMedia('(prefers-reduced-motion: no-preference)');
const publicMain = document.querySelector('.public #main');
if (publicMain) {
    let leaving = false;
    window.addEventListener('pageshow', () => {
        leaving = false;
        publicMain.classList.remove('is-leaving');
    });
    document.addEventListener('click', (event) => {
        if (!motionAllowed.matches || event.defaultPrevented || event.button !== 0 ||
            event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        const link = event.target.closest('a[href]');
        if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
        const destination = new URL(link.href);
        const filename = destination.pathname.split('/').pop();
        if (destination.origin !== location.origin || !['index.php', 'booking.php'].includes(filename) ||
            (destination.pathname === location.pathname && destination.search === location.search)) return;
        event.preventDefault();
        if (leaving) return;
        leaving = true;
        publicMain.classList.add('is-leaving');
        // The short fade leaves the header in place and uses ordinary link navigation.
        setTimeout(() => location.assign(destination), 100);
    });
}
const projectObserver = 'IntersectionObserver' in window ? new IntersectionObserver((entries, observer) => {
    for (const entry of entries) {
        if (!entry.isIntersecting) continue;
        observer.unobserve(entry.target);
        if (motionAllowed.matches && !entry.target.matches(':focus-within')) {
            entry.target.classList.add('is-entering');
            entry.target.addEventListener('animationend', () => entry.target.classList.remove('is-entering'), {once: true});
        }
    }
}, {threshold: .12}) : null;
const observeProjects = (container) => {
    if (!projectObserver || !motionAllowed.matches) return;
    container.querySelectorAll('.work-card').forEach((card) => projectObserver.observe(card));
};
observeProjects(document);

const searchForm = document.querySelector('[data-live-search]');
if (searchForm) {
    const query = searchForm.elements.q;
    const results = document.querySelector('#site-search-results');
    const announcement = document.querySelector('[data-search-announcement]');
    let timer;
    let pending;
    const refreshResults = async (submit = false) => {
        pending?.abort();
        const request = new AbortController();
        pending = request;
        const url = new URL(searchForm.action);
        url.search = new URLSearchParams(new FormData(searchForm));
        if (!query.value.trim()) url.searchParams.delete('q');
        if (!url.searchParams.get('type')) url.searchParams.delete('type');
        const fragment = new URL(url);
        fragment.searchParams.set('fragment', 'results');
        results.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(fragment, {signal: request.signal});
            if (!response.ok) throw new Error('Search unavailable');
            const html = await response.text();
            if (request.signal.aborted) return;
            const template = document.createElement('template');
            template.innerHTML = html;
            results.replaceChildren(template.content);
            announcement.classList.add('visually-hidden');
            announcement.textContent = results.querySelector('[data-result-summary]')?.textContent ?? 'Search suggestions available.';
            history.replaceState(null, '', url);
        } catch (error) {
            if (request.signal.aborted) return;
            if (submit) HTMLFormElement.prototype.submit.call(searchForm);
            else {
                announcement.classList.remove('visually-hidden');
                announcement.textContent = 'Live results are unavailable. Press Search to try again.';
            }
        } finally {
            if (pending === request) results.removeAttribute('aria-busy');
        }
    };
    query.addEventListener('input', () => {
        clearTimeout(timer);
        pending?.abort();
        timer = setTimeout(refreshResults, 230);
    });
    searchForm.addEventListener('change', (event) => {
        if (event.target.name !== 'type') return;
        clearTimeout(timer);
        refreshResults();
    });
    searchForm.addEventListener('submit', (event) => {
        event.preventDefault();
        clearTimeout(timer);
        refreshResults(true);
    });
}

const archiveFilter = document.querySelector('[data-archive-filter]');
if (archiveFilter) {
    const grid = document.querySelector('[data-archive-grid]');
    const count = document.querySelector('[data-archive-count]');
    let portfolio;
    let selection = 0;
    const renderCard = (work) => {
        const card = document.createElement('article');
        card.className = 'work-card';
        const link = document.createElement('a');
        link.href = 'index.php?page=project&id=' + encodeURIComponent(work.id);
        const image = work.images[0];
        const media = document.createElement('div');
        media.className = 'work-media';
        const visual = document.createElement(image ? 'img' : 'div');
        media.append(visual);
        if (image) {
            visual.src = image.path.startsWith('assets/') ? image.path : 'media.php?id=' + encodeURIComponent(image.id);
            visual.alt = image.alt;
            visual.loading = 'lazy';
        } else {
            visual.className = 'work-placeholder';
        }
        const caption = document.createElement('div');
        caption.className = 'work-caption';
        const info = document.createElement('div');
        const title = document.createElement('h2');
        title.textContent = work.title;
        const location = document.createElement('p');
        location.textContent = work.location ?? '';
        const arrow = document.createElement('span');
        arrow.className = 'work-arrow';
        arrow.setAttribute('aria-hidden', 'true');
        arrow.textContent = '↗';
        info.append(title);
        if (work.location) info.append(location);
        caption.append(info, arrow);
        link.append(media, caption);
        card.append(link);
        return card;
    };
    archiveFilter.addEventListener('click', async (event) => {
        const link = event.target.closest('a[data-category]');
        if (!link || event.button !== 0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        const request = ++selection;
        const category = link.dataset.category;
        const destination = new URL(link.href);
        try {
            portfolio ??= fetch('api.php?resource=portfolio').then(async (response) => {
                if (!response.ok) throw new Error('Portfolio unavailable');
                return (await response.json()).data;
            });
            const entries = await portfolio;
            if (request !== selection) return;
            const visible = category ? entries.filter((item) => item.category === category) : entries;
            grid.querySelectorAll('.work-card').forEach((card) => projectObserver?.unobserve(card));
            grid.replaceChildren(...visible.map(renderCard));
            observeProjects(grid);
            if (motionAllowed.matches && typeof grid.animate === 'function') {
                grid.animate([{opacity: .72}, {opacity: 1}], {duration: 220, easing: 'ease-out'});
            }
            document.querySelector('.archive-empty')?.remove();
            if (!visible.length) {
                const empty = document.createElement('p');
                empty.className = 'archive-empty';
                empty.textContent = 'No projects in this category.';
                grid.before(empty);
            }
            archiveFilter.querySelector('[aria-current]')?.removeAttribute('aria-current');
            link.setAttribute('aria-current', 'true');
            count.textContent = visible.length + (visible.length === 1 ? ' project' : ' projects');
            history.replaceState(null, '', destination);
            for (const view of document.querySelectorAll('[data-archive-view]')) {
                const target = new URL(view.href);
                if (category) target.searchParams.set('category', category);
                else target.searchParams.delete('category');
                view.href = target;
            }
        } catch {
            if (request === selection) location.assign(destination);
        }
    });
}
for (const form of document.querySelectorAll('[data-cms-api]')) {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const fields = Object.fromEntries(new FormData(form));
        const action = event.submitter?.value;
        const deleting = action === 'delete_content';
        const url = 'api.php?resource=' + encodeURIComponent(fields.kind)
            + (fields.id ? '&id=' + encodeURIComponent(fields.id) : '');
        const button = event.submitter ?? form.querySelector('button');
        const showError = (message) => {
            let notice = form.querySelector('[data-api-error]');
            if (!notice) {
                notice = document.createElement('p');
                notice.className = 'alert alert-danger';
                notice.dataset.apiError = '';
                notice.setAttribute('role', 'alert');
                form.prepend(notice);
            }
            notice.textContent = message;
        };
        button.disabled = true;
        try {
            const response = await fetch(url, {
                method: deleting ? 'DELETE' : fields.id ? 'PATCH' : 'POST',
                headers: {'Content-Type': 'application/json', 'X-CSRF-Token': fields.csrf},
                body: JSON.stringify(deleting ? {} : fields)
            });
            const payload = await response.json();
            if (!response.ok) throw new Error(payload.error ?? 'The change could not be saved.');
            location.href = 'admin.php?tab=cms&kind=' + encodeURIComponent(fields.kind)
                + (deleting ? '' : '&id=' + encodeURIComponent(payload.data.id) + '#entry-editor');
        } catch (error) {
            showError(error.message || 'The change could not be saved. Reload the page and try again.');
        } finally {
            button.disabled = false;
        }
    });
}
for (const trigger of document.querySelectorAll('[data-print]')) {
    trigger.addEventListener('click', () => window.print());
}
for (const trigger of document.querySelectorAll('[data-confirm]')) {
    trigger.addEventListener('click', (event) => {
        if (!window.confirm(trigger.dataset.confirm)) event.preventDefault();
    });
}

for (const panel of document.querySelectorAll('[data-batch]')) {
    const boxes = [...panel.closest('form').querySelectorAll('input[type="checkbox"]')];
    const print = panel.querySelector('[type=submit]');
    const update = () => {
        const count = boxes.filter(box => box.checked).length;
        print.disabled = count === 0;
        print.textContent = 'Print selected (' + count + ')';
    };
    for (const button of panel.querySelectorAll('[type=button]')) {
        button.hidden = false;
        button.addEventListener('click', () => {
            for (const box of boxes) box.checked = button.hasAttribute('data-all');
            update();
        });
    }
    for (const box of boxes) box.addEventListener('change', update);
    window.addEventListener('pageshow', update);
    update();
}
for (const button of document.querySelectorAll('[data-copy]')) {
    button.hidden = false;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(button.dataset.copy);
            button.textContent = 'Copied';
        } catch {
            window.prompt('Copy', button.dataset.copy);
        }
    });
}
// Keep native scrollable tables when JavaScript is unavailable.
for (const table of document.querySelectorAll('.admin-main .table')) {
    const labels = [...table.querySelectorAll('thead th')].map(th => th.textContent);
    for (const row of table.querySelectorAll('tbody tr')) {
        [...row.cells].forEach((cell, index) => {
            const label = document.createElement('span');
            label.className = 'cell-label';
            label.setAttribute('aria-hidden', 'true');
            label.textContent = labels[index];
            const value = document.createElement('div');
            value.append(...cell.childNodes);
            cell.append(label, value);
        });
    }
    table.classList.add('responsive-records');
}

function focusEditor() {
    if (!['#slot-editor','#entry-editor','#project','#appointment-actions','#meeting','#slot-agenda'].includes(location.hash)) return;
    const editor = document.getElementById(location.hash.slice(1));
    if (!editor || document.querySelector('.alert-danger')) return;
    editor.focus({preventScroll:true});
    editor.scrollIntoView({behavior:'instant',block:'start'});
}
window.addEventListener('load', focusEditor);
window.addEventListener('hashchange', focusEditor);

const staffMenuToggle = document.querySelector('.staff-menu-toggle');
if (staffMenuToggle) {
    staffMenuToggle.hidden = false;
    const setStaffMenu = (expanded) => {
        staffMenuToggle.setAttribute('aria-expanded', String(expanded));
        staffMenuToggle.textContent = expanded ? 'Close menu' : 'Menu';
    };
    staffMenuToggle.addEventListener('click', () => {
        setStaffMenu(staffMenuToggle.getAttribute('aria-expanded') !== 'true');
    });
    staffMenuToggle.closest('.staff-sidebar').addEventListener('keydown', event => {
        if (event.key === 'Escape' && staffMenuToggle.getAttribute('aria-expanded') === 'true') {
            setStaffMenu(false);
            staffMenuToggle.focus();
        }
    });
}
const templatePreviewDialog = document.querySelector('[data-template-preview-dialog]');
if (templatePreviewDialog && typeof templatePreviewDialog.showModal === 'function') {
    const previewContent = templatePreviewDialog.querySelector('[data-template-preview-content]');
    const examples = {
        form: 'PSA-2026-0001',
        appointment: 'January 15, 2027 at 9:00 AM PHT',
        visit: 'January 17, 2027 at 10:00 AM PHT',
        reason: 'Weather conditions',
        rebook_link: 'https://example.com/rebook'
    };
    for (const template of document.querySelectorAll('.message-template')) {
        const editor = template.querySelector('textarea[name="body"]');
        const count = template.querySelector('[data-template-count]');
        const updateCount = () => {
            if (count) count.textContent = editor.value.length + ' / 800 characters';
        };
        editor.addEventListener('input', updateCount);
        template.querySelector('[data-template-preview]')?.addEventListener('click', () => {
            previewContent.textContent = editor.value.replace(/\{(form|appointment|visit|reason|rebook_link)\}/g, (field, key) => examples[key]);
            templatePreviewDialog.showModal();
        });
        updateCount();
    }
    templatePreviewDialog.querySelector('[data-template-preview-close]')?.addEventListener('click', () => templatePreviewDialog.close());
}
