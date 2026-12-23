const printSales = document.getElementById('sales-print');
if (printSales) {
    printSales.addEventListener('click', () => window.print());
} else {
    const filters = document.querySelector('.sales-filters');
    let dirty = false;
    filters?.addEventListener('input', () => { dirty = true; });
    setInterval(() => {
        if (!dirty && !document.hidden && !filters?.contains(document.activeElement)
            && !window.getSelection()?.toString()) window.location.reload();
    }, 120000);
}
