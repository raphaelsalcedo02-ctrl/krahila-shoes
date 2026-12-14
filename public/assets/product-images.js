(() => {
    'use strict';

    // Replace failed product-image requests with an accessible storefront fallback.
    document.addEventListener('error', (event) => {
        const image = event.target;

        if (!(image instanceof HTMLImageElement) || !image.matches('img[data-product-image]')) {
            return;
        }

        const fallback = document.createElement('div');
        fallback.className = 'neutral-product-fallback';
        fallback.setAttribute('role', 'img');
        fallback.setAttribute('aria-label', 'Product image could not be loaded. Product photography is pending.');
        fallback.textContent = 'Product image unavailable';

        image.replaceWith(fallback);
    }, true);
})();
