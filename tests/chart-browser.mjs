// Serve only pages rendered by the isolated role fixtures in workflows.mjs.
import http from 'node:http';
import { readFileSync } from 'node:fs';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { once } from 'node:events';
import assert from 'node:assert/strict';

export async function checkChart(page,dir) {
    const fixtures = new Map();
    fixtures.set('/management/index.php',await page('management/index.php'));
    for(const period of ['2024','2026']) {
        for(const month of ['02','all']) {
            for(const source of ['demo','paid']) {
                const path='management/trends.php?period='+period+'&month='+month+'&source='+source;
                fixtures.set('/'+path,await page(path));
            }
        }
    }
    let finish;
    const server=http.createServer((req,res)=>{
        if(req.url==='/hold'){
            finish=()=>res.end('');
            return;
        }
        if(req.url==='/done'){finish?.();return res.end('');}
        if (req.url==='/assets/css/management.css'||req.url==='/assets/trends.js') {
            res.setHeader('Content-Type',req.url.endsWith('.js')?'text/javascript':'text/css');
            return res.end(readFileSync('public'+req.url));
        }
        res.setHeader('Content-Type','text/html; charset=utf-8');
        if (req.url==='/') return res.end(`<!doctype html><body><output>pending</output><img src="/hold" hidden><iframe></iframe>
        <script>
        const frame=document.querySelector('iframe'), output=document.querySelector('output');
        frame.onload=async()=>{
            const d=frame.contentDocument, q=s=>d.querySelector(s), bars=()=>d.querySelectorAll('.trend-column');
            const check=(ok,label)=>{if(!ok)throw Error(label)};
            async function change(field,value){
                output.textContent='waiting for '+value;
                const input=q(field);
                if(input.type==='radio')input.checked=true;else input.value=value;
                const ready=new Promise(resolve=>{
                    const observer=new MutationObserver(()=>{
                        if(!q('#trend-result').hasAttribute('aria-busy')){
                            observer.disconnect();resolve();
                        }
                    });
                    observer.observe(q('#trend-result'),{attributes:true});
                });
                input.dispatchEvent(new Event('change',{bubbles:true}));
                await Promise.race([ready,new Promise((_,reject)=>setTimeout(()=>reject(Error(q('#trend-result').getAttribute('aria-busy')+' '+q('#trend-result').textContent.trim().slice(0,60))),3000))]);
            }
            try {
                check(bars().length===12,'annual');
                await change('[name=period]','2024');
                check(bars()[1].dataset.amount==='123456','February sales');
                await change('[name=month]','02');
                check(bars().length===29,'leap day');
                await change('[name=source][value=paid]','paid');
                check(bars()[28].dataset.amount==='40000','paid amount');
                for(const width of [1440,768,390,320]) {
                    frame.width=width;
                    const chart=q('.trend-plot');
                    check(chart.getBoundingClientRect().right<=width,'overflow '+width);
                    check(q('.trend-fill').offsetHeight===0,'empty day');
                    check(bars()[28].querySelector('.trend-fill').offsetHeight>0,'bar height');
                    bars()[28].dispatchEvent(new Event('pointerenter'));
                    check(q('.trend-tip').textContent.includes('₱400.00')&&!q('.trend-tip').hidden,'tooltip');
                }
                await change('[name=month]','all');
                check(bars().length===12,'reset month');
                output.textContent='PASS';
            } catch(e){output.textContent=e.message;} finally {fetch('/done');}
        };
        frame.src='/management/index.php';
        </script>`);
        if (!fixtures.has(req.url)) res.statusCode=404;

        res.end(fixtures.get(req.url)||'');
    });
    server.listen(0,'127.0.0.1');
    await once(server,'listening');
    try {
        const {stdout}=await promisify(execFile)(process.env.KRAHILA_TEST_BROWSER,
            ['--headless','--disable-gpu','--no-first-run','--disable-background-networking',
            '--user-data-dir='+dir+'/browser','--timeout=15000','--dump-dom',
            'http://127.0.0.1:'+server.address().port+'/'],{timeout:45000,windowsHide:true});
        assert.equal(stdout.match(/<output>(.*?)<\/output>/s)?.[1],'PASS');
        console.log('Chrome chart updates, leap day, source, tooltip and four widths passed');
    } finally { server.closeAllConnections();server.close(); }
}
