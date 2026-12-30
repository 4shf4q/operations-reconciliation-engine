'use strict';

document.documentElement.classList.add('js');

// Mobile menu
const menuButton = document.querySelector('.menu-button');
menuButton.addEventListener('click', () => {
    const open = document.querySelector('.sidebar').classList.toggle('open');
    menuButton.setAttribute('aria-expanded', String(open));
});

// Show that a submitted form is being processed and block a second click
for (const form of document.querySelectorAll('form')) {
    form.addEventListener('submit', () => {
        const button = form.querySelector('button:not([type="button"])');
        if (!button || form.hasAttribute('data-download')) return;
        const label = button.innerHTML;
        button.setAttribute('aria-busy', 'true');
        button.style.minWidth = button.offsetWidth + 'px';
        button.textContent = 'Working...';
        setTimeout(() => { button.disabled = true; });
        addEventListener('pageshow', () => { button.disabled = false; button.removeAttribute('aria-busy'); button.innerHTML = label; }, { once: true });
    });
}

// Show only the fields that the selected action needs. The server checks them again.
for (const choice of document.querySelectorAll('select[data-switch]')) {
    const update = () => {
        for (const label of choice.form.querySelectorAll('[data-for]')) {
            const field = label.querySelector('input, select');
            const needed = label.dataset.for.split(' ').includes(choice.value);
            label.hidden = !needed;
            field.disabled = !needed;
            field.required = needed;
        }
    };
    choice.addEventListener('change', update);
    addEventListener('pageshow', update);
    update();
}

// Customer lookup: three characters, debounced, late answers ignored
const search = document.getElementById('lookup');
if (search) {
    const list = document.getElementById('lookup-results');
    const status = document.getElementById('lookup-status');
    let timer;
    let sequence = 0;
    search.addEventListener('input', () => {
        const current = ++sequence;
        clearTimeout(timer);
        list.replaceChildren();
        const text = search.value.trim();
        if (text.length < 3) { status.textContent = 'Type at least three characters.'; return; }
        status.textContent = 'Searching...';
        timer = setTimeout(async () => {
            try {
                const response = await fetch('lookup.php?q=' + encodeURIComponent(text));
                if (!response.ok) throw new Error('lookup failed');
                const rows = await response.json();
                if (current !== sequence) return;
                status.textContent = rows.length === 0 ? 'No customer starts with this text.' : rows.length === 100 ? 'First 100 matches. Type more to narrow them.' : rows.length + (rows.length === 1 ? ' match.' : ' matches.');
                for (const row of rows) {
                    const link = document.createElement('a');
                    link.href = 'customers.php?id=' + encodeURIComponent(row.id);
                    link.textContent = row.name;
                    const item = document.createElement('li');
                    item.append(link);
                    list.append(item);
                }
            } catch (_) {
                if (current === sequence) status.textContent = 'The search failed. Try again.';
            }
        }, 250);
    });
}

// Chart tooltips for mouse and keyboard
const tooltip = document.createElement('div');
tooltip.className = 'tooltip';
tooltip.hidden = true;
document.body.append(tooltip);
for (const mark of document.querySelectorAll('[data-tip]')) {
    const show = () => {
        tooltip.textContent = mark.dataset.tip;
        tooltip.hidden = false;
        const box = mark.getBoundingClientRect();
        const left = box.left + box.width / 2 - tooltip.offsetWidth / 2;
        tooltip.style.left = Math.max(8, Math.min(left, innerWidth - tooltip.offsetWidth - 8)) + 'px';
        tooltip.style.top = Math.max(8, box.top - tooltip.offsetHeight - 6) + 'px';
    };
    const hide = () => { tooltip.hidden = true; };
    mark.addEventListener('mouseenter', show);
    mark.addEventListener('focus', show);
    mark.addEventListener('mouseleave', hide);
    mark.addEventListener('blur', hide);
}
