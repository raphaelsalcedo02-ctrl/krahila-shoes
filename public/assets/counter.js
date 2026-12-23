const form = document.querySelector('#counter');
const money = new Intl.NumberFormat('en-PH', {style:'currency',currency:'PHP'});
function updateCounter() {
    const fields = form.elements;
    const query = document.querySelector('#find-style').value.toLowerCase();
    let subtotal = 0, units = 0;
    for (const line of form.querySelectorAll('[data-line]')) {
        const qty = line.querySelector('input');
        units += Number(qty.value);
        subtotal += Number(qty.value)*Number(qty.dataset.cents);
        line.hidden = !Number(qty.value) && !line.textContent.toLowerCase().includes(query);
    }
    const due = subtotal-Math.round(Number(fields.discount.value)*100);
    const change = Math.round(Number(fields.tender.value)*100)-due;
    fields.due.value = (due/100).toFixed(2);
    form.querySelector('output').textContent = units+' units · Due '+money.format(due/100)+' · '+(change<0?'Short ':'Change ')+money.format(Math.abs(change)/100);
    form.querySelector('button').disabled = due<=0 || change<0 || (fields.method.value!=='cash' && change!==0) || !fields.confirm.checked;
}
form.addEventListener('input',updateCounter);
updateCounter();
