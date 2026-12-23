(() => {
    const controls = document.getElementById('trend-controls');
    const result = document.getElementById('trend-result');
    if (!controls || !result) return;
    let pending;
    controls.querySelector('.trend-apply').hidden = true;

    function wireChart() {
        const plot = result.querySelector('.trend-plot');
        if (!plot) return;
        const tip = plot.querySelector('.trend-tip');
        const hide = () => { tip.hidden = true; };
        const show = bar => {
            tip.textContent = bar.getAttribute('aria-label');
            tip.hidden = false;
            const box = plot.getBoundingClientRect();
            const rect = bar.querySelector('.trend-fill').getBoundingClientRect();
            const x = rect.left + (rect.width - tip.offsetWidth) / 2 - box.left;
            tip.style.left = Math.max(0, Math.min(x, box.width - tip.offsetWidth)) + 'px';
            tip.style.top = (rect.top - box.top - tip.offsetHeight - 8) + 'px';
        };
        plot.querySelectorAll('.trend-column').forEach(bar => {
            for (const event of ['pointerenter','focus','click']) bar.addEventListener(event, () => show(bar));
            bar.addEventListener('pointerleave', hide);
            bar.addEventListener('blur', hide);
            bar.addEventListener('keydown', e => { if (e.key === 'Escape') hide(); });
        });
        plot.querySelector('.trend-scroll').addEventListener('scroll', hide);
    }

    async function update() {
        pending?.abort();
        const request = pending = new AbortController();
        const query = new URLSearchParams(new FormData(controls));
        result.setAttribute('aria-busy','true');
        result.textContent = 'Loading sales…';
        try {
            const response = await fetch('trends.php?' + query, { signal:request.signal, cache:'no-store' });
            if (response.redirected) { location.assign('index.php?' + query + '#trends'); return; }
            if (!response.ok) throw Error();
            const view = new DOMParser().parseFromString(await response.text(),'text/html');
            if (request !== pending) return;
            const chart = view.querySelector('[data-trend-chart]');
            if (!chart) throw Error();
            result.replaceChildren(chart);
            history.replaceState(null,'','index.php?' + query + '#trends');
            wireChart();
        } catch (error) {
            if (request !== pending) return;
            result.textContent = 'Sales data unavailable. ';
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.textContent = 'Retry';
            retry.addEventListener('click', update);
            result.append(retry);
        } finally {
            if (pending === request) result.removeAttribute('aria-busy');
        }
    }
    controls.addEventListener('change', update);
    wireChart();
})();
