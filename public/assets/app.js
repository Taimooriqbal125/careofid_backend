document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'radio') return;
    const dropdown = input.closest('.custom-select');
    if (!(dropdown instanceof HTMLDetailsElement)) return;
    const label = input.dataset.label;
    const summary = dropdown.querySelector('summary span');
    if (label && summary) summary.textContent = label;
    dropdown.open = false;
});

document.addEventListener('click', (event) => {
    document.querySelectorAll('.custom-select[open]').forEach((dropdown) => {
        if (!dropdown.contains(event.target)) dropdown.open = false;
    });

    const target = event.target instanceof Element ? event.target : null;
    const openButton = target?.closest('[data-qr-open]');
    if (openButton) {
        const dialog = document.querySelector('[data-qr-dialog]');
        if (dialog instanceof HTMLDialogElement) dialog.showModal();
        return;
    }

    const closeButton = target?.closest('[data-qr-close]');
    if (closeButton) {
        const dialog = closeButton.closest('[data-qr-dialog]');
        if (dialog instanceof HTMLDialogElement) dialog.close();
        return;
    }

    if (event.target instanceof HTMLDialogElement && event.target.matches('[data-qr-dialog]')) {
        const bounds = event.target.getBoundingClientRect();
        const outside = event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom;
        if (outside) event.target.close();
    }
});

const refreshCoidLimit = (form) => {
    const toggle = form.querySelector('[data-limit-toggle]');
    const input = form.querySelector('[data-limit-input]');
    const warning = form.querySelector('[data-limit-warning]');
    if (!(toggle instanceof HTMLInputElement) || !(input instanceof HTMLInputElement)) return;
    input.disabled = toggle.checked;
    const proposed = toggle.checked ? Number(form.dataset.defaultLimit) : Number(input.value);
    const current = Number(form.dataset.currentCount);
    if (warning instanceof HTMLElement) warning.hidden = !Number.isFinite(proposed) || proposed >= current;
};

document.querySelectorAll('[data-coid-limit-form]').forEach(refreshCoidLimit);
document.addEventListener('input', (event) => {
    const form = event.target instanceof Element ? event.target.closest('[data-coid-limit-form]') : null;
    if (form instanceof HTMLFormElement) refreshCoidLimit(form);
});
document.addEventListener('change', (event) => {
    const form = event.target instanceof Element ? event.target.closest('[data-coid-limit-form]') : null;
    if (form instanceof HTMLFormElement) refreshCoidLimit(form);
});
