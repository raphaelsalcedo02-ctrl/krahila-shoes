const selector = document.getElementById('product-color');
const preview = document.querySelector('.product-detail-image img');
if (selector && preview) {
    const original = preview.getAttribute('src');
    const note = document.getElementById('variant-note');
    function displayVariant() {
        const photo = selector.selectedOptions[0]?.dataset.photo;
        const sizes = selector.selectedOptions[0]?.dataset.sizes;
        const size = document.getElementById('product-size');
        if (size) {
            for (const option of size.options) {
                option.disabled = Boolean(option.value && sizes && !sizes.split(',').includes(option.value));
            }
            if (size.selectedOptions[0]?.disabled) size.value = '';
        }
        const level = document.getElementById('stock-level');
        const stock = JSON.parse(level?.dataset.stock || '[]');
        if (size && level && Object.keys(stock).length) {
            const available = stock[selector.value]?.[size.value];
            level.textContent = available === undefined ? 'Select size and color for demo stock'
                : available ? available + ' demo units available' : 'Out of stock';
            const submit = selector.form.querySelector('button[type="submit"]');
            if (submit) submit.disabled = available === 0;
        }
        preview.src = photo || original;
        note.textContent = selector.value && !photo
            ? 'Style preview only. A photo in ' + selector.value + ' is unavailable.'
            : '';
    }
    selector.addEventListener('change', displayVariant);
    document.getElementById('product-size')?.addEventListener('change', displayVariant);
    for (const button of document.querySelectorAll('[data-shade]')) {
        button.addEventListener('click', () => {
            selector.value = button.dataset.shade;
            selector.dispatchEvent(new Event('change'));
        });
    }
    displayVariant();
}
