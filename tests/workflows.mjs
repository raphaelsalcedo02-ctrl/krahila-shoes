// Isolated loopback integration tests. No requests to live Supabase.
import http from 'node:http';
import { spawn } from 'node:child_process';
import { readFileSync, mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import assert from 'node:assert/strict';
import { once } from 'node:events';
import { randomUUID } from 'node:crypto';
const id = randomUUID();
const sessions = new Map(), objects = new Map();
const salesOnly=process.argv.includes('--sales-entry');
let submitted=0,expense;
const office=process.argv.includes('--office');
const purchasing=process.argv.includes('--purchasing');
let supplier,order,stock=8;
const profile = {id,full_name:'Fixture Customer',phone:null,avatar_url:null};
const api = http.createServer(async (req,res)=>{
    const chunks = [];
    for await (const chunk of req) chunks.push(chunk);
    const data = Buffer.concat(chunks);
    const path = req.url.split('?')[0];
    const send = value => res.end(JSON.stringify(value));
    if (path === '/auth/v1/signup') return send({user:{id}});
    if (path === '/auth/v1/token') {
        const role = JSON.parse(data).email.split('@')[0];
        const token = randomUUID();
        sessions.set(token,role);
        return send({access_token:token,expires_in:3600,user:{id,email:role+'@example.test'}});
    }
    const token = req.headers.authorization?.slice(7);
    const role = sessions.get(token);
    if (!role) {res.statusCode=401; return send({});}
    if(path==='/rest/v1/rpc/create_staff_sale' || path==='/rest/v1/rpc/record_sales_payment'){
        submitted++;
        return send([{sale_id:42}]);
    }
    if (office && path==='/rest/v1/expenses') {
        if(req.method==='POST') expense={id:1,archived:false,staff:id,...JSON.parse(data)};
        if(req.method==='PATCH') Object.assign(expense,JSON.parse(data));
        res.setHeader('Content-Range',expense?'0-0/1':'*/0');
        return send(expense?[expense]:[]);
    }
    if (office && path==='/rest/v1/rpc/manage_style') return send(1);
    if (path === '/auth/v1/logout') {sessions.delete(token);return send({});}
    if (path === '/rest/v1/profiles') {
        if (req.method==='PATCH') Object.assign(profile,JSON.parse(data));
        return send([{...profile,role}]);
    }
    if (path.startsWith('/storage/v1/object/')) {
        const file = path.split('/').pop();
        if (req.method==='POST') objects.set(file,data);
        if (req.method==='DELETE') objects.delete(file);
        if (req.method==='GET') return res.end(objects.get(file));
        return send({});
    }
    const query = new URL(req.url,'http://localhost').searchParams;
    if(purchasing) {
        const list=rows=>{res.setHeader('Content-Range',rows.length?'0-0/1':'*/0');return send(rows)};
        if(path==='/rest/v1/rpc/save_supplier_catalog') {
            const input=JSON.parse(data);
            supplier={...input.p_details,id:1,is_active:true,supplier_products:input.p_products.map(product_id=>({product_id}))};
            return send(1);
        }
        if(path==='/rest/v1/suppliers') {
            if(req.method==='PATCH') supplier.is_active=JSON.parse(data).is_active;
            return list(supplier?[supplier]:[]);
        }
        if(path==='/rest/v1/products') return list([{id:3,name:'Runner',sku:'KRA-DEMO-003',product_variants:[{id:5,size:38,color:'Red',stock_quantity:stock}]}]);
        if(path==='/rest/v1/rpc/order_supplier_stock') {
            const input=JSON.parse(data), line=input.p_items[0];
            order={id:6,supplier_id:input.p_supplier,status:'ordered',order_date:'2026-12-23',order_number:input.p_number,
                notes:'[DEMO DATA] Academic receiving only',total_amount:line.qty*line.cost,purchase_order_items:[{
                id:7,variant_id:line.variant_id,quantity_received:0,quantity_ordered:line.qty,unit_cost:line.cost,purchase_receipts:[]}]};
            return send(6);
        }
        if(path==='/rest/v1/purchase_orders') return list(order?[order]:[]);
        if(path==='/rest/v1/rpc/receive_supplier_stock') {
            const input=JSON.parse(data),line=order.purchase_order_items[0];
            if(input.p_prior!==line.quantity_received){res.statusCode=409;return send({});}
            line.quantity_received+=input.p_units;
            stock+=input.p_units;
            line.purchase_receipts.push({receipt_ref:input.p_reference,units:input.p_units,received_at:'2026-12-23T00:00:00Z'});
            order.status='received';
            return send(9);
        }
    }
    if (path==='/rest/v1/products' && query.get('select')==='id') {
        res.setHeader('Content-Range',query.get('is_active')==='eq.true'?'0-0/7':'0-0/49');
        return send([{id:1}]);
    }
    if (path==='/rest/v1/product_variants' && query.get('select')?.includes('stock_quantity')) {
        const active = query.get('products.is_active')==='eq.true' && query.get('select').includes('products!inner');
        const n=active?13:290;
        res.setHeader('Content-Range','0-'+(n-1)+'/'+n);
        return send(Array.from({length:n},(_,i)=>({id:i+1,stock_quantity:4,reorder_level:2})));
    }
    if (path==='/rest/v1/sales' && query.get('select')?.startsWith('id,sale_number,sale_date,total_amount,payment_method,payment_status,sale_status,order_status,customer_id')) {
        const record = {sale_date:'2024-02-28T16:00:00Z',customer_id:1,sale_status:'completed',
            order_status:'completed',payment_status:'paid',payment_method:'cash',sale_items:[]};
        res.setHeader('Content-Range','0-1/2');
        return send([
            {...record,id:10,sale_number:'DEMO-10',total_amount:1234.56},
            {...record,id:11,sale_number:'ORD-11',total_amount:500,
                payments:[{id:1,status:'completed',amount:500,paid_at:record.sale_date},{id:2,status:'refunded',amount:100}]}
        ]);
    }
    if(path==='/rest/v1/sales' && query.get('select')?.includes('sales_returns(')) {
        res.setHeader('Content-Range','0-0/1');
        return send([{id:41,sale_number:'DEMO-41',sale_date:'2025-12-31T16:00:00Z',customer_id:1,
            customers:{full_name:'=Fixture'},subtotal:1500,discount:0,total_amount:1500,shipping_total:0,
            sale_status:'pending',payment_status:'pending',order_status:'pending',delivery_status:'pending',
            payment_method:'cash',payments:[],sales_returns:[],sale_items:[{id:1,product_name_snapshot:'Archived trainer',
            quantity:2,unit_price:750,line_total:1500,product_variants:{products:{categories:{name:'Sports Shoes'}}}}]}]);
    }
    res.setHeader('Content-Range','*/0');
    return send([]);
});
const listen = async server => {
    server.listen(0,'127.0.0.1');
    await once(server,'listening');
    return 'http://127.0.0.1:'+server.address().port;
};
const backend = await listen(api);
const port = http.createServer();
const base = await listen(port);
await new Promise(resolve=>port.close(resolve));
const dir=mkdtempSync(join(tmpdir(),'krahila-qa-'));
const php = spawn(process.env.PHP_BINARY || 'C:/xampp/php/php.exe',
    ['-d','session.save_path='+dir,'-S',base.slice(7),'api/index.php'],
    {windowsHide:true,env:{...process.env,SUPABASE_URL:backend,SUPABASE_PUBLISHABLE_KEY:'fixture',
    KRAHILA_SESSION_STORE:'files',VERCEL:'0',KRAHILA_DEMO:(salesOnly||purchasing||office)?'0':'1',KRAHILA_DEMO_DIR:dir,KRAHILA_CATALOG_SIZE:''}});
let cookie='',csrf='';
let errors=0;
php.stderr.on('data',chunk=>{if (/Fatal error|Warning:|Deprecated:/.test(chunk.toString())) errors++;});
async function page(path,status=200,fields=null) {
    const body = fields instanceof FormData ? fields : fields ? new URLSearchParams({csrf_token:csrf,...fields}) : null;
    const res=await fetch(base+'/'+path,{method:body?'POST':'GET',body,headers:{cookie},redirect:'manual',signal:AbortSignal.timeout(6000)});
    assert.equal(res.status,status,path);
    for (const value of res.headers.getSetCookie()) cookie=value.split(';')[0];
    if (path==='avatar.php' && status===200) return Buffer.from(await res.arrayBuffer());
    const html=await res.text();
    assert.doesNotMatch(html,/Fatal error|Warning:|Deprecated:/,path);
    csrf=html.match(/name="csrf_token"\s+value="([^"]+)"/)?.[1] || csrf;
    return html;
}
try {
    await Promise.race([once(php.stderr,'data'),new Promise((_,reject)=>setTimeout(()=>reject(Error('startup')),5000).unref())]);
    assert.equal(php.exitCode,null);
    await page('register.php');
    assert.match(await page('register.php',200,{full_name:'Test',email:'customer@example.test',password:randomUUID()}),/Registration successful/);
    for (const role of ['customer','admin','manager','sales','inventory']) {
        cookie='';csrf='';
        await page('login.php');
        await page('login.php',302,{email:role+'@example.test',password:randomUUID()});
        if(office) {
            const exp='management/office.php?area=expenses',style='management/style.php';
            if(role==='admin'||role==='manager'){
                await page(exp);
                const record={action:'save',category:'Rent',description:'<test>',expense_date:'2026-01-01',payment_method:'Cash',reference:'RENT-001',amount:'200.25'};
                await page(exp,400,{...record,amount:'-1'});
                await page(exp,403,{...record,csrf_token:'wrong'});
                await page(exp,303,record);
                assert.match(await page(exp+'&q=Rent'),/&lt;test&gt;/);
                await page(exp,303,{...record,id:1,amount:'300.75'});
                assert.match(await page(exp+'&period=2026-01&csv=1'),/300.75/);
                await page(exp,303,{id:1,action:'archive'});
                assert.equal(expense.archived,true);
                await page(exp,303,{id:1,action:'restore'});
                assert.equal(expense.archived,false);
            } else await page(exp,403);
            if(role==='admin'){
                await page(style);
                await page(style,400,{action:'archive'});
                await page(style,303,{action:'save',sku:'QA-001',name:'Test',price:'200',category:'1'});
            } else await page(style,403);
            console.log('Office '+role+' passed');
            continue;
        }
        if(purchasing) {
            const dirPage='management/operations.php?module=suppliers',poPage='management/operations.php?module=purchase-orders';
            const supplierForm={action:'create',supplier_name:'Sample Shoes',phone:'09000000000',email:'sample@example.invalid','products[]':3};
            if(role==='admin'){
                await page(dirPage);
                await page(dirPage,403,{...supplierForm,csrf_token:'wrong'});
                await page(dirPage,400,{...supplierForm,email:'bad'});
                await page(dirPage,303,supplierForm);
                await page(dirPage,303,{...supplierForm,action:'update',supplier_id:1,contact_person:'Test Person'});
                assert.match(await page(dirPage+'&q=Runner'),/Test Person/);
                assert.doesNotMatch(await page(dirPage+'&q=missing'),/Test Person/);
                assert.match(await page(dirPage+'&id=1'),/Red \/ 38/);
                await page(dirPage,303,{action:'order',supplier_id:1,reference:'TEST-1','qty[5]':3,'cost[5]':'10.50'});
                assert.match(await page(dirPage+'&id=1'),/31.50/);
            } else if(role==='manager'){
                await page(dirPage);
                await page(dirPage,303,{supplier_id:1,action:'archive'});
                assert.match(await page(dirPage+'&status=inactive'),/Sample Shoes/);
                await page(dirPage,303,{supplier_id:1,action:'restore'});
            } else {
                await page(dirPage,403);
                if(role==='inventory'){
                    await page(poPage);
                    const delivery={action:'receive',order_id:6,item_id:7,prior:0,units:3,reference:'DR-001'};
                    await page(poPage,303,delivery);
                    await page(poPage,409,delivery);
                    assert.match(await page(poPage),/DR-001/);
                    assert.equal(stock,11);
                } else await page(poPage,403);
            }
            console.log('Purchasing '+role+' passed');
            continue;
        }
        if(salesOnly) {
            if(role==='admin') {
                for(const module of ['sales','payments']) {
                    const route='management/operations.php?module='+module;
                    const form=await page(route);
                    const request_key=form.match(/name="request_key" value="([a-f0-9]+)"/)?.[1];
                    assert.ok(request_key);
                    const payload={request_key,variant_id:'1',quantity:'1',payment_method:'cash',
                        sale_id:'42',amount:'15.00',payment_reference:'QA-42',payment_status:'completed'};
                    const before=submitted;
                    await page(route,303,payload);
                    await page(route,409,payload);
                    assert.equal(submitted,before+1);
                }
                console.log('Staff sale and payment form replay blocked');
                break;
            }
            continue;
        }
        await page('index.php');
        const staff=['admin','manager'];
        const rules={'pos.php':[...staff,'sales'],'style.php':['admin'],'office.php?area=expenses':staff,'office.php?area=profit':staff,
            'office.php?area=audit':['admin'],'office.php?area=notifications':staff,'index.php':staff,'index.php?period=2026&source=paid':staff,'staff.php':['admin'],'products.php':[...staff,'inventory'],
            'categories.php':[...staff,'inventory'],
            'reports.php':staff,'export.php':staff,'operations.php?module=sales':[...staff,'sales'],
            'operations.php?module=inventory':[...staff,'inventory'],'operations.php?module=customers':[...staff,'sales']};
        Object.assign(rules, {
            'operations.php?module=shipping':staff,
            'operations.php?module=suppliers':staff,
            'operations.php?module=purchase-orders':[...staff,'inventory'],
            'operations.php?module=returns':[...staff,'sales'],
            'operations.php?module=payments':[...staff,'sales']
        });
        for (const [path,roles] of Object.entries(rules)) {
            const html=await page('management/'+path,roles.includes(role)?200:403);
            if (path==='index.php' && staff.includes(role)) {
                assert.match(html,/Active products<\/span>\s*<strong class="metric-value">\s*7\s*<\/strong>/);
                assert.match(html,/Active product variants<\/span>\s*<strong class="metric-value">\s*13\s*<\/strong>/);
            }
            if (path.startsWith('index.php') && staff.includes(role)) {
                assert.equal(html.match(/class="trend-column"/g)?.length,12);
                assert.equal(html.match(/<select name="(period|month)"/g)?.length,2);
                assert.doesNotMatch(html,/<progress /);
            }
        }
        const trend='management/trends.php?period=2024&month=02';
        const daily=await page(trend,staff.includes(role)?200:403);
        if (staff.includes(role)) {
            assert.equal(daily.match(/class="trend-column"/g)?.length,29);
            assert.match(daily,/Feb 29, 2024 · ₱1,234.56/);
            assert.match(await page(trend+'&source=paid'),/Feb 29, 2024 · ₱400.00/);
            assert.match(await page('management/export.php?period=2024&month=02&source=paid'),/2024-02-29,400.00,1,1/);
            assert.equal((await page('management/trends.php?period=2025&month=02')).match(/class="trend-column"/g)?.length,28);
            assert.equal((await page('management/trends.php?period=2026&month=04')).match(/class="trend-column"/g)?.length,30);
            assert.equal((await page('management/trends.php?period=2026&month=12')).match(/class="trend-column"/g)?.length,31);
        }
        if (role==='admin' && process.env.KRAHILA_TEST_BROWSER) {
            const {checkChart}=await import('./chart-browser.mjs');
            await checkChart(page,dir);
        }
        const salesRole=[...staff,'sales'].includes(role);
        const sales=await page('management/sales.php',salesRole?200:403);
        const csv=await page('management/sales.php?view=csv',staff.includes(role)?200:403);
        if(staff.includes(role)) assert.match(csv,/'=Fixture/);
        if(salesRole) {
            assert.match(sales,/Archived trainer/);
            assert.match(await page('management/sales.php?id=41'),/Transaction summary/);
            assert.match(await page('management/sales.php?view=print'),/DEMO-41/);
            assert.match(await page('management/sales.php?source=customer'),/No transactions/);
            await page('management/sales.php?from=2026-02-31',400);
            await page('management/sales.php?id=999',404);
        }
        const sim='management/simulation.php';
        await page(sim,role==='customer'?403:200);
        if (role==='sales' || role==='inventory') {
            const action=role==='sales'?'Sell':'Receive';
            const fields={request:randomUUID().replaceAll('-',''),action,id:'5001',quantity:'1'};
            await page(sim,403,{...fields,action:role==='sales'?'Receive':'Sell'});
            await page(sim,303,fields);
            const html=await page(sim);
            if(role==='sales') {
                assert.match(html,/Simulated paid/);
                await page(sim,303,{action:'Returned',request:fields.request,id:'2'});
            }
        }
        if (role==='customer') {
            for (const route of ['account.php','addresses.php','wishlist.php','cart.php','catalog.php','product.php?id=demo-001']) await page(route);
            await page('cart.php',303,{action:'add',product_id:'demo-001',color:'Ivory',size:'38',quantity:'1'});
            const review=await page('checkout.php',200,{zone:'bacolod',method:'standard',city:'Bacolod',street:'Sample street'});
            const request=review.match(/name="request" value="([a-f0-9]+)"/)?.[1];
            assert.ok(request,'Expected review nonce');
            await page('checkout.php',303,{action:'pay',request});
            assert.match(await page('orders.php'),/Simulated payment received/);
            await page('orders.php',303,{order:'1'});
            assert.match(await page('orders.php'),/Simulated refund/);
            await page('profile.php');
            await page('checkout.php');
            const form=new FormData();
            form.set('csrf_token',csrf);form.set('full_name','Fixture');form.set('phone','');
            const photo=readFileSync('public/assets/images/product-photos/sneakers/demo-002-metro-court-low.jpg');
            form.set('avatar',new Blob([photo],{type:'image/jpeg'}),'test.jpg');
            assert.match(await page('profile.php',200,form),/src="avatar.php"/);
            assert.deepEqual(await page('avatar.php'),photo);
            const next=readFileSync('public/assets/images/product-photos/sneakers/demo-003-harbor-canvas-5.jpg');
            form.set('avatar',new Blob([next],{type:'image/jpeg'}),'replacement.jpg');
            await page('profile.php',200,form);
            assert.match(await page('account.php'),/src="avatar.php"/);
            assert.deepEqual(await page('avatar.php'),next);
            assert.equal(objects.size,1);
            await page('profile.php',200,{full_name:'Fixture',phone:'',remove_avatar:'1'});
            assert.equal(objects.size,0);
            await page('avatar.php',404);
        } else await page('profile.php',403);
        await page('logout.php',302,{});
        await page('checkout.php',302);
        await page('avatar.php',302);
        console.log(role+' passed');
    }
    assert.equal(errors,0);
} finally {
    php.kill();
    api.closeAllConnections();
    api.close();
}
