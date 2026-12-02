import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';

const base = 'http://127.0.0.1:8000';
const browser = await chromium.launch({channel:'chrome',headless:true});
const context = await browser.newContext({viewport:{width:1440,height:1000}});
const page = await context.newPage();
const created = {orders:[],catalogue:[],products:[],suppliers:[],staff:[]};
const prefix = `UI_${Date.now()}`;
const errors = [];
page.on('pageerror', error=>errors.push(error.message));
let checks = 0;
const check = (condition,message)=>{assert.ok(condition,message);checks++;};
async function ready() {await page.waitForFunction(()=>document.querySelector('#connection')?.textContent === 'Database connected');}
async function nav(resource) {await page.locator(`[data-nav="${resource}"]`).click();await page.waitForFunction(r=>location.hash === '#'+r,resource);}
async function fill(fields) {for (const [name,value] of Object.entries(fields)) {const el = page.locator(`[name="${name}"]`); if (await el.evaluate(x=>x.tagName)==='SELECT') await el.selectOption(value); else await el.fill(value);}}
async function save(resource,label,method='POST') {
    const response = page.waitForResponse(r=>r.request().method()===method && new URL(r.url()).pathname.startsWith('/api/'+resource));
    await page.getByRole('button',{name:label,exact:true}).click();
    const result = await response;
    check(result.ok(),`${method} ${resource} succeeds`);
    const row = (await result.json()).data;
    if (method==='POST') created[resource].push(row.id);
    await page.locator('#editor').waitFor({state:'hidden'});await ready();return row;
}
async function create(resource,fields) {
    await nav(resource);await page.locator(`main [data-action="new"][data-resource="${resource}"]`).first().click();
    await fill(fields);return save(resource,`Save ${ {staff:'staff member',suppliers:'supplier',products:'product',catalogue:'catalogue entry'}[resource]}`);
}
async function rowAction(resource,id,action) {await nav(resource);await page.locator(`main [data-action="${action}"][data-resource="${resource}"][data-id="${id}"]`).click();await page.locator('#editor').waitFor({state:'visible'});}
async function dismissDirty() {page.once('dialog',d=>d.accept());await page.locator('#editor [data-action="cancel"]').click();await page.locator('#editor').waitFor({state:'hidden'});}
async function remove(resource,id) {
    await rowAction(resource,id,'delete');
    const response = page.waitForResponse(r=>r.request().method()==='DELETE' && new URL(r.url()).pathname===`/api/${resource}/${id}`);
    await page.getByRole('button',{name:'Delete permanently'}).click();
    check((await response).status()===204,`${resource} UI deletion succeeds`);
    created[resource]=created[resource].filter(x=>x!==id);
    await page.locator('#editor').waitFor({state:'hidden'});await ready();
}
try {
    await fs.mkdir('test-results',{recursive:true});
    await page.goto(base);await ready();
    check(await page.getByRole('heading',{name:'A clear view of your purchasing.'}).isVisible(),'Dashboard visible');
    check(await page.locator('.stat-card').count()===4,'Four live dashboard counts');
    await page.screenshot({path:'test-results/dashboard-empty.png',fullPage:true});
    await nav('staff');await page.locator('main [data-action="new"]').first().click();
    await page.getByRole('button',{name:'Save staff member',exact:true}).click();
    check(await page.locator('[name=staff_name]').evaluate(x=>!x.validity.valid),'Required name validation');
    await page.locator('#editor [data-action=cancel]').click();

    const owner = await create('staff',{staff_name:prefix+' Owner',staff_type:'owner',owner_since:'2020-01-01'});
    const mechanic = await create('staff',{staff_name:prefix+' Mechanic',staff_type:'mechanic',specialisation:'Engine',supervisor_id:owner.id});
    const general = await create('staff',{staff_name:prefix+' General',staff_type:'general'});
    await rowAction('staff',owner.id,'edit');await fill({supervisor_id:mechanic.id});
    await page.getByRole('button',{name:'Save staff member',exact:true}).click();
    await page.locator('#form-error').waitFor({state:'visible'});
    check((await page.locator('#form-error').textContent()).includes('cycle'),'Cycle error shown');await dismissDirty();
    await rowAction('staff',mechanic.id,'edit');await fill({specialisation:'Transmission'});await save('staff','Save staff member','PATCH');
    await rowAction('staff',mechanic.id,'view');check((await page.locator('#dialog-body').textContent()).includes('Transmission'),'Staff detail reads saved subtype');await page.locator('#editor [data-action=cancel]').click();

    const supplier = await create('suppliers',{supplier_name:prefix+' Supplier',supplier_phone_number:'0123456789',supplier_address:'Local test address'});
    await rowAction('suppliers',supplier.id,'edit');await fill({supplier_address:'Updated address'});await save('suppliers','Save supplier','PATCH');
    await rowAction('suppliers',supplier.id,'view');check((await page.locator('#dialog-body').textContent()).includes('Updated address'),'Supplier detail');await page.locator('#editor [data-action=cancel]').click();
    const product = await create('products',{product_name:prefix+' Oil filter',product_price:'12.50'});
    const other = await create('products',{product_name:prefix+' Other product',product_price:'3'});
    await rowAction('products',product.id,'edit');await fill({product_price:'13.25'});await save('products','Save product','PATCH');
    await rowAction('products',product.id,'view');check((await page.locator('#dialog-body').textContent()).includes('13.25'),'Product detail');await page.locator('#editor [data-action=cancel]').click();
    const catalogue = await create('catalogue',{supplier_id:supplier.id,product_id:product.id,supplier_cost:'10.25'});
    await rowAction('catalogue',catalogue.id,'edit');await fill({supplier_cost:'10.50'});await save('catalogue','Save catalogue entry','PATCH');
    await rowAction('catalogue',catalogue.id,'view');check((await page.locator('#dialog-body').textContent()).includes('10.5'),'Catalogue detail');await page.locator('#editor [data-action=cancel]').click();

    await nav('orders');await page.locator('main [data-action=new]').first().click();
    await fill({owner_id:owner.id,supplier_id:supplier.id,order_date:'2026-11-28'});
    check(await page.locator(`[name=line_product] option[value="${other.id}"]`).count()===0,'Only supplier catalogue products selectable');
    await page.locator('[name=line_product]').selectOption(product.id);await page.locator('[name=line_quantity]').fill('1.5');await page.locator('[name=line_price]').fill('10.25');
    await page.getByRole('button',{name:'+ Add item',exact:true}).click();
    await page.locator('[name=line_product]').nth(1).selectOption(product.id);await page.locator('[name=line_quantity]').nth(1).fill('2');await page.locator('[name=line_price]').nth(1).fill('0.10');
    check(await page.locator('#preview-total').textContent()==='15.575','Exact browser total');
    await page.getByRole('button',{name:'Review order',exact:true}).click();
    check((await page.locator('#order-review').textContent()).includes('Nothing has been saved yet'),'Review is not persistent');
    await page.getByRole('button',{name:'Back to editing',exact:true}).click();
    check(await page.locator('[name=line_quantity]').first().inputValue()==='1.5','Review preserves form inputs');
    await page.getByRole('button',{name:'Review order',exact:true}).click();
    const order = await save('orders','Confirm and save');
    check(order.total_amount==='15.575','Browser total agrees with Oracle');
    await rowAction('orders',order.id,'view');check((await page.locator('#dialog-body').textContent()).includes('15.575'),'Order details visible');
    await page.screenshot({path:'test-results/order-detail.png',fullPage:true});await page.locator('#editor [data-action=cancel]').click();
    await page.locator('#record-search').fill(order.id);check(await page.locator('#records tbody tr').count()===1,'Order ID search');
    await page.locator('#order-date-filter').fill('2020-01-01');check(await page.getByText('No matching records',{exact:true}).isVisible(),'Date filtering');
    await page.getByRole('button',{name:'Clear filters',exact:true}).click();
    await rowAction('orders',order.id,'edit');await page.locator('[name=line_quantity]').first().fill('2');await page.getByRole('button',{name:'Review order',exact:true}).click();
    const updated = await save('orders','Confirm and save','PATCH');check(updated.total_amount==='20.7','Order edit persisted');
    await rowAction('catalogue',catalogue.id,'delete');await page.getByRole('button',{name:'Delete permanently'}).click();await page.locator('#form-error').waitFor({state:'visible'});
    check((await page.locator('#form-error').textContent()).includes('Existing purchase orders'),'Protected catalogue deletion feedback');await page.getByRole('button',{name:'Keep record'}).click();
    await rowAction('suppliers',supplier.id,'delete');await page.getByRole('button',{name:'Delete permanently'}).click();await page.locator('#form-error').waitFor({state:'visible'});check((await page.locator('#form-error').textContent()).includes('Related records'),'Protected supplier deletion');await page.getByRole('button',{name:'Keep record'}).click();

    await nav('dashboard');await page.screenshot({path:'test-results/dashboard-desktop.png',fullPage:true});
    await page.setViewportSize({width:390,height:844});
    await page.screenshot({path:'test-results/dashboard-mobile.png',fullPage:true});
    check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Mobile has no page overflow');
    await page.getByRole('button',{name:'Toggle navigation'}).click();await page.locator('[data-nav=products]').click();
    check(await page.getByRole('heading',{name:'Products',exact:true}).isVisible(),'Mobile navigation');
    await page.locator('main [data-action=new]').first().click();await page.locator('[name=product_name]').fill('Unsaved product');await dismissDirty();
    await page.setViewportSize({width:1440,height:1000});

    await page.route('**/api/products?*',route=>route.abort());await page.getByRole('button',{name:'Refresh',exact:true}).click();await page.getByRole('heading',{name:'Let’s reconnect'}).waitFor();check(await page.getByRole('button',{name:'Try again'}).isVisible(),'Recoverable loading failure');
    await page.unroute('**/api/products?*');await page.getByRole('button',{name:'Try again'}).click();await ready();
    await remove('orders',order.id);await remove('catalogue',catalogue.id);await remove('products',product.id);await remove('products',other.id);await remove('suppliers',supplier.id);await remove('staff',mechanic.id);await remove('staff',general.id);await remove('staff',owner.id);
    await page.getByRole('button',{name:'Close workspace',exact:true}).click();await page.getByRole('heading',{name:'Workspace closed'}).waitFor();await page.getByRole('link',{name:'Return to workspace'}).click();
    check(errors.length===0,'No uncaught browser JavaScript errors: '+errors.join('; '));
    const summary = `PASS: ${checks} browser assertions; CRUD across all five modules, order review, Oracle totals, validation, rollback feedback, mobile layout and recovery.\n`;
    await fs.writeFile('test-results/browser-summary.txt',summary);console.log(summary);
} finally {
    for (const resource of ['orders','catalogue','products','suppliers','staff']) {
        for (const id of [...created[resource]].reverse()) {
            const result = await context.request.delete(`${base}/api/${resource}/${id}`,resource==='orders'?{data:{confirm:true}}:{});
            if (![204,404].includes(result.status())) console.error(`Cleanup needed: ${resource}/${id}`);
        }
    }
    await browser.close();
}
