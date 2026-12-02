import {add, multiply, decimal} from './decimal.js';

const $ = (selector, root = document) => root.querySelector(selector);
const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
const main = $('#main'), dialog = $('#editor');
const resources = ['staff', 'suppliers', 'products', 'catalogue', 'orders'];
const titles = {dashboard:'Overview', staff:'Staff', suppliers:'Suppliers', products:'Products', catalogue:'Supplier catalogue', orders:'Purchase orders'};
const singular = {staff:'staff member', suppliers:'supplier', products:'product', catalogue:'catalogue entry', orders:'purchase order'};
const descriptions = {staff:'Manage your team, roles and reporting relationships.', suppliers:'Keep your purchasing partners and their details in one place.', products:'Maintain the products your business purchases.', catalogue:'Connect suppliers with products and their quoted costs.', orders:'Create, review and manage your purchase orders.'};
const state = {data:{}, route:'dashboard', search:'', date:'', page:0, dirty:false, saving:false, loaded:false};
let toastTimer, pendingOrder = null, orderEditingId = null;
const nameFor = (resource, id) => {
    const row = state.data[resource]?.find(x => x.id === String(id));
    return row ? (row.staff_name ?? row.supplier_name ?? row.product_name) : (id ? `#${id}` : '—');
};
const options = (rows, label, selected = '', placeholder = 'Select an option') => `<option value="">${escape(placeholder)}</option>` + rows.map(row => `<option value="${escape(row.id)}" ${String(selected) === row.id ? 'selected' : ''}>${escape(row[label])} · #${escape(row.id)}</option>`).join('');
const badge = value => `<span class="badge-soft">${escape(value === 'owner_mechanic' ? 'Owner & mechanic' : value)}</span>`;
const today = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`; };

async function api(path, method = 'GET', body) {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 30000);
    try {
        const response = await fetch(`/api/${path}`, {method, signal:controller.signal, headers:body === undefined ? {} : {'Content-Type':'application/json'}, body:body === undefined ? undefined : JSON.stringify(body)});
        const result = response.status === 204 ? null : await response.json();
        if (!response.ok) {
            const error = new Error(result?.error?.message || 'The request could not be completed.');
            error.details = result?.error?.details; error.status = response.status;
            throw error;
        }
        return result;
    } catch (error) {
        if (error.name === 'AbortError') throw new Error('The request timed out. Check the record before retrying a save.');
        if (error instanceof TypeError) throw new Error('Cannot reach the workspace. Check the connection and try again.');
        throw error;
    } finally { clearTimeout(timeout); }
}

async function all(resource) {
    const rows = [];
    for (let offset = 0; offset <= 1000000; offset += 100) {
        const result = await api(`${resource}?limit=100&offset=${offset}`);
        rows.push(...result.data);
        if (result.data.length < 100) return rows;
    }
    throw new Error('This dataset is too large for the local workspace.');
}

async function load() {
    const connection = $('#connection');
    connection.textContent = 'Connecting…'; connection.classList.remove('offline');
    try {
        const rows = await Promise.all(resources.map(all));
        state.data = Object.fromEntries(resources.map((resource, i) => [resource, rows[i]]));
        state.loaded = true;
        connection.textContent = 'Database connected';
        render();
    } catch (error) {
        state.loaded = false;
        connection.textContent = 'Connection unavailable'; connection.classList.add('offline');
        main.innerHTML = `<div class="page-heading"><div><p class="eyebrow">WORKSPACE</p><h1>Let’s reconnect</h1></div></div><div class="panel empty-state"><h3>We couldn’t load your records</h3><p>${escape(error.message)}</p><button class="btn btn-primary" data-action="reload">Try again</button></div>`;
    }
}

function toast(message) {
    clearTimeout(toastTimer); $('#toast').textContent = message; $('#toast').hidden = false;
    toastTimer = setTimeout(() => { $('#toast').hidden = true; }, 5000);
}

function heading(title, description, action = '') {
    return `<div class="page-heading"><div><p class="eyebrow">PURCHASING WORKSPACE</p><h1>${escape(title)}</h1><p class="subtitle">${escape(description)}</p></div>${action}</div>`;
}
function newButton(resource) { return `<button class="btn btn-primary" data-action="new" data-resource="${resource}">+ ${resource === 'orders' ? 'Create order' : 'Add ' + singular[resource]}</button>`; }
function empty(resource, filtered = false) {
    return `<div class="empty-state"><div class="empty-icon" aria-hidden="true">${resource === 'orders' ? '▤' : '◇'}</div><h3>${filtered ? 'No matching records' : `No ${titles[resource].toLowerCase()} yet`}</h3><p>${filtered ? 'Try a different search or clear the filters.' : resource === 'orders' ? 'Your purchase orders will appear here. Start with your suppliers, products and catalogue.' : `Add your first ${singular[resource]} to get started.`}</p>${filtered ? '<button class="btn btn-outline-secondary" data-action="clear">Clear filters</button>' : newButton(resource)}</div>`;
}

function orderTable(rows, actions = true) {
    return `<div class="table-responsive"><table class="table"><thead><tr><th>Order</th><th>Supplier</th><th>Date</th><th class="text-end">Amount</th><th><span class="visually-hidden">Actions</span></th></tr></thead><tbody>${rows.map(row => `<tr><td><strong>PO-${escape(row.id)}</strong><small>${escape(nameFor('staff',row.owner_id))}</small></td><td>${escape(nameFor('suppliers',row.supplier_id))}</td><td>${escape(row.order_date)}</td><td class="text-end money">${escape(row.total_amount)}</td><td><div class="row-actions"><button data-action="view" data-resource="orders" data-id="${row.id}">View</button>${actions ? `<button data-action="edit" data-resource="orders" data-id="${row.id}">Edit</button><button data-action="delete" data-resource="orders" data-id="${row.id}">Delete</button>` : ''}</div></td></tr>`).join('')}</tbody></table></div>`;
}

function dashboard() {
    const cards = [['orders','Purchase orders','▤'],['suppliers','Suppliers','◇'],['products','Products','□'],['staff','Team members','♧']];
    const recent = [...state.data.orders].sort((a,b) => (b.order_date || '').localeCompare(a.order_date || '') || (BigInt(b.id) > BigInt(a.id) ? 1 : -1)).slice(0,5);
    main.innerHTML = heading('A clear view of your purchasing.', 'Manage your suppliers, catalogue and orders from one workspace.', newButton('orders')) +
        `<div class="stats-grid">${cards.map(([key,label,icon]) => `<div class="stat-card"><span class="stat-label">${label}</span><span class="stat-icon" aria-hidden="true">${icon}</span><div class="stat-value">${state.data[key].length.toLocaleString()}</div><a class="stat-link" href="#${key}">View ${titles[key].toLowerCase()}</a></div>`).join('')}</div>
        <div class="dashboard-grid"><section class="panel"><div class="panel-head"><h2>Recent purchase orders</h2><a href="#orders">View all orders</a></div>${recent.length ? orderTable(recent,false) : empty('orders')}</section>
        <aside class="dashboard-side"><div class="guide"><p class="eyebrow">FROM CATALOGUE TO ORDER</p><h2>Good purchasing<br>starts here.</h2><p>Select your supplier, add the products you need and review every detail before saving.</p><button class="btn" data-action="new" data-resource="orders">Create a purchase order</button></div><div class="panel quick-links"><h3>Keep things organized</h3><a href="#catalogue">Browse supplier catalogue <span class="float-end">${state.data.catalogue.length}</span></a><a href="#suppliers">Manage supplier details</a><a href="#staff">Manage your team</a></div></aside></div>`;
}

function filteredRows() {
    const term = state.search.trim().toLowerCase();
    return state.data[state.route].filter(row => {
        if (state.route === 'orders') return (!term || row.id === term.replace(/^po-/,'') || nameFor('suppliers',row.supplier_id).toLowerCase().includes(term)) && (!state.date || row.order_date === state.date);
        const text = Object.values(row).join(' ') + (state.route === 'catalogue' ? ` ${nameFor('suppliers',row.supplier_id)} ${nameFor('products',row.product_id)}` : '');
        return text.toLowerCase().includes(term);
    });
}

function masterTable(resource, rows) {
    const headers = {staff:['Team member','Role','Phone','Supervisor'],suppliers:['Supplier','Phone','Address'],products:['Product','Product price'],catalogue:['Product','Supplier','Supplier cost']}[resource];
    const cells = row => {
        if (resource === 'staff') return `<td><strong>${escape(row.staff_name)}</strong><small>#${row.id}</small></td><td>${badge(row.staff_type)}</td><td>${escape(row.staff_phone_number || '—')}</td><td>${escape(nameFor('staff',row.supervisor_id))}</td>`;
        if (resource === 'suppliers') return `<td><strong>${escape(row.supplier_name)}</strong><small>#${row.id}</small></td><td>${escape(row.supplier_phone_number || '—')}</td><td>${escape(row.supplier_address || '—')}</td>`;
        if (resource === 'products') return `<td><strong>${escape(row.product_name)}</strong><small>#${row.id}</small></td><td class="money">${escape(row.product_price ?? '—')}</td>`;
        return `<td><strong>${escape(nameFor('products',row.product_id))}</strong><small>#${row.id}</small></td><td>${escape(nameFor('suppliers',row.supplier_id))}</td><td class="money">${escape(row.supplier_cost)}</td>`;
    };
    return `<div class="table-responsive"><table class="table"><thead><tr>${headers.map(x=>`<th>${x}</th>`).join('')}<th><span class="visually-hidden">Actions</span></th></tr></thead><tbody>${rows.map(row=>`<tr>${cells(row)}<td><div class="row-actions">${['view','edit','delete'].map(action=>`<button data-action="${action}" data-resource="${resource}" data-id="${row.id}">${action[0].toUpperCase()+action.slice(1)}</button>`).join('')}</div></td></tr>`).join('')}</tbody></table></div>`;
}

function tableArea() {
    const rows = filteredRows();
    const pages = Math.max(1,Math.ceil(rows.length/10));
    state.page = Math.min(state.page,pages-1);
    const visible = rows.slice(state.page*10,state.page*10+10);
    $('#records').innerHTML = rows.length ? (state.route === 'orders' ? orderTable(visible) : masterTable(state.route,visible)) + `<div class="pagination-bar"><span>${state.page*10+1}–${state.page*10+visible.length} of ${rows.length} records</span><div class="d-flex gap-2"><button class="btn btn-sm btn-outline-secondary" data-action="previous" ${state.page === 0 ? 'disabled' : ''}>Previous</button><button class="btn btn-sm btn-outline-secondary" data-action="next" ${state.page+1 === pages ? 'disabled' : ''}>Next</button></div></div>` : empty(state.route,!!state.search || !!state.date);
}

function render() {
    if (!state.loaded) return;
    $('#breadcrumb').textContent = titles[state.route] || 'Workspace closed';
    document.title = `${titles[state.route] || 'Closed'} · Merchabase`;
    document.querySelectorAll('[data-nav]').forEach(link => {
        const active = link.dataset.nav === state.route;
        link.classList.toggle('active',active);
        if (active) link.setAttribute('aria-current','page'); else link.removeAttribute('aria-current');
    });
    if (state.route === 'closed') {
        main.innerHTML = `<div class="panel empty-state"><h1>Workspace closed</h1><p>You can close this browser tab. Your saved records are still available.</p><a class="btn btn-primary" href="#dashboard">Return to workspace</a></div>`; return;
    }
    if (state.route === 'dashboard') { dashboard(); return; }
    main.innerHTML = heading(titles[state.route],descriptions[state.route],newButton(state.route)) + `<div class="toolbar"><div class="search-box"><label for="record-search">${state.route === 'orders' ? 'Search order ID or supplier' : 'Search records'}</label><input id="record-search" class="form-control" type="search" placeholder="${state.route === 'orders' ? 'Order ID or supplier name' : 'Search by name or details'}" value="${escape(state.search)}"></div>${state.route === 'orders' ? `<div><label for="order-date-filter">Order date</label><input class="form-control" id="order-date-filter" type="date" value="${escape(state.date)}"></div>` : ''}<button class="btn btn-outline-secondary" data-action="clear">Clear</button><button class="btn btn-outline-secondary ms-auto" data-action="reload">Refresh</button></div><section id="records" class="panel" aria-label="${escape(titles[state.route])} records"></section>`;
    tableArea();
}

function open(title, body, wide = false) {
    state.dirty = false; pendingOrder = null;
    dialog.classList.toggle('wide',wide); $('#dialog-title').textContent = title;
    $('#dialog-eyebrow').textContent = wide ? 'PURCHASE ORDERS' : 'MANAGEMENT';
    $('#dialog-body').innerHTML = body;
    if (!dialog.open) dialog.showModal();
    requestAnimationFrame(() => $('input:not([disabled]),select:not([disabled]),button', $('#dialog-body'))?.focus());
}
function close(force = false) {
    if (state.saving) return;
    if (!force && state.dirty && !window.confirm('Discard your unsaved changes?')) return;
    dialog.close(); state.dirty = false; pendingOrder = null;
}
function field(name,label,value='',extra='') {
    return `<div><label class="form-label" for="f-${name}">${label}</label><input class="form-control" id="f-${name}" name="${name}" value="${escape(value)}" ${extra}><div class="field-error" data-error-for="${name}"></div></div>`;
}
function select(name,label,html,extra='') {
    return `<div><label class="form-label" for="f-${name}">${label}</label><select class="form-select" id="f-${name}" name="${name}" ${extra}>${html}</select><div class="field-error" data-error-for="${name}"></div></div>`;
}
const decimalAttrs = 'inputmode="decimal" pattern="(0|[1-9][0-9]*)(\\.[0-9]+)?" title="Use a non-negative decimal, for example 12.50"';
const actions = label => `<div class="dialog-actions"><button type="button" class="btn btn-outline-secondary" data-action="cancel">Cancel</button><button class="btn btn-primary" type="submit">${label}</button></div>`;
const errors = '<div class="error-box" id="form-error" role="alert" tabindex="-1" hidden></div>';

async function editMaster(resource,id) {
    const row = id ? (await api(`${resource}/${id}`)).data : {};
    let fields = '';
    if (resource === 'staff') {
        fields = field('staff_name','Full name',row.staff_name,'required maxlength="150"') + field('staff_phone_number','Phone number',row.staff_phone_number,'type="tel" maxlength="30"') +
            select('staff_type','Staff type',['general','owner','mechanic',...(row.staff_type === 'owner_mechanic' ? ['owner_mechanic'] : [])].map(type=>`<option value="${type}" ${(row.staff_type || 'general') === type ? 'selected' : ''}>${type === 'owner_mechanic' ? 'Owner & mechanic' : type[0].toUpperCase()+type.slice(1)}</option>`).join(''),id ? 'disabled' : '') +
            select('supervisor_id','Supervisor (optional)',options(state.data.staff.filter(x=>x.id !== id),'staff_name',row.supervisor_id,'No supervisor')) +
            `<div data-subtype="owner">${field('owner_since','Owner since',row.owner_since,'type="date" min="0001-01-01" max="9999-12-31"')}</div><div data-subtype="mechanic">${field('specialisation','Specialisation',row.specialisation,'maxlength="150"')}</div>`;
    } else if (resource === 'suppliers') {
        fields = field('supplier_name','Supplier name',row.supplier_name,'required maxlength="150"') + field('supplier_phone_number','Phone number',row.supplier_phone_number,'type="tel" maxlength="30"') + `<div class="full"><label class="form-label" for="f-supplier_address">Address (optional)</label><textarea class="form-control" id="f-supplier_address" name="supplier_address" maxlength="500" rows="3">${escape(row.supplier_address)}</textarea><div class="field-error" data-error-for="supplier_address"></div></div>`;
    } else if (resource === 'products') {
        fields = field('product_name','Product name',row.product_name,'required maxlength="150"') + field('product_price','Product price (optional)',row.product_price,decimalAttrs);
    } else {
        fields = select('supplier_id','Supplier',options(state.data.suppliers,'supplier_name',row.supplier_id,'Select supplier'),id ? 'disabled' : 'required') + select('product_id','Product',options(state.data.products,'product_name',row.product_id,'Select product'),id ? 'disabled' : 'required') + field('supplier_cost','Supplier cost',row.supplier_cost,`required ${decimalAttrs}`);
    }
    open(`${id ? 'Edit' : 'Add'} ${singular[resource]}`, `<form id="master-form" data-resource="${resource}" data-id="${id || ''}">${errors}<div class="form-grid">${fields}</div>${resource === 'catalogue' && (!state.data.products.length || !state.data.suppliers.length) ? '<p class="form-text">Add a supplier and a product before creating a catalogue entry.</p>' : ''}${actions('Save ' + singular[resource])}</form>`);
    if (resource === 'staff') updateSubtype();
}

function updateSubtype() {
    const type = $('#f-staff_type').value;
    document.querySelectorAll('[data-subtype]').forEach(container => {
        const active = type === container.dataset.subtype || type === 'owner_mechanic';
        container.hidden = !active;
        container.querySelectorAll('input').forEach(input => {input.disabled = !active; input.required = active;});
    });
}

function formError(error) {
    const box = $('#form-error');
    if (!box) { toast(error.message); return; }
    box.hidden = false; box.textContent = error.message; box.focus();
    const name = error.details?.field;
    if (name && /^[a-z_]+$/.test(name)) {
        const input = $(`[name="${name}"]`,dialog), message = $(`[data-error-for="${name}"]`,dialog);
        input?.classList.add('is-invalid'); input?.setAttribute('aria-invalid','true');
        if (message) {message.textContent = error.message; message.id = `error-${name}`; input?.setAttribute('aria-describedby',message.id);}
        input?.focus();
    }
}
function clearErrors() {
    const error = $('#form-error'); if (error) error.hidden = true;
    dialog.querySelectorAll('.field-error').forEach(x=>{x.textContent='';});
    dialog.querySelectorAll('.is-invalid').forEach(x=>{x.classList.remove('is-invalid'); x.removeAttribute('aria-invalid');});
}
async function saving(work, message) {
    if (state.saving) return;
    state.saving = true;
    const buttons = [...dialog.querySelectorAll('button')];
    const original = buttons.map(x=>x.disabled); buttons.forEach(x=>{x.disabled=true;});
    dialog.setAttribute('aria-busy','true');
    try {
        await work();
        state.saving=false; close(true); state.search=''; state.date=''; state.page=0;
        await load(); toast(message);
    } catch (error) { formError(error); }
    finally {state.saving=false; dialog.removeAttribute('aria-busy'); buttons.forEach((x,i)=>{x.disabled=original[i];});}
}

async function saveMaster(form) {
    clearErrors(); const body = Object.fromEntries(new FormData(form));
    for (const key of Object.keys(body)) if (body[key] === '') body[key] = null;
    const resource = form.dataset.resource, id = form.dataset.id;
    await saving(()=>api(`${resource}${id ? '/' + id : ''}`,id ? 'PATCH' : 'POST',body),`${singular[resource][0].toUpperCase()+singular[resource].slice(1)} saved.`);
}

function eligibleProducts(supplier) {
    const ids = new Set(state.data.catalogue.filter(x=>x.supplier_id === supplier).map(x=>x.product_id));
    return state.data.products.filter(x=>ids.has(x.id));
}
let lineCounter = 0;
function addLine(item = {}) {
    const number = ++lineCounter;
    const supplier = $('#f-supplier_id').value;
    const choices = eligibleProducts(supplier);
    const container = document.createElement('div'); container.className='line-row';
    container.innerHTML = `<div class="line-product"><label for="line-product-${number}">Product</label><select class="form-select" id="line-product-${number}" name="line_product" required ${supplier ? '' : 'disabled'}>${options(choices,'product_name',item.product_id,supplier ? 'Select catalogue product' : 'Select a supplier first')}</select></div><div><label for="line-quantity-${number}">Quantity</label><input class="form-control" id="line-quantity-${number}" name="line_quantity" value="${escape(item.quantity ?? '1')}" required ${decimalAttrs}></div><div><label for="line-price-${number}">Unit price</label><input class="form-control" id="line-price-${number}" name="line_price" value="${escape(item.unit_price)}" placeholder="0.00" required ${decimalAttrs}></div><div><label>Line total</label><div class="line-total">—</div></div><button type="button" class="remove-line" data-action="remove-line" aria-label="Remove item ${number}">×</button>`;
    $('#order-lines').append(container); totals();
}
function totals() {
    const values = []; let valid = true;
    document.querySelectorAll('.line-row').forEach(row => {
        try {
            const value = multiply($('[name=line_quantity]',row).value,$('[name=line_price]',row).value);
            $('.line-total',row).textContent = value; values.push(value);
        } catch { $('.line-total',row).textContent='—'; valid=false; }
    });
    $('#preview-total').textContent = valid && values.length ? add(values) : '—';
}

async function editOrder(id) {
    const order = id ? (await api(`orders/${id}`)).data : {};
    orderEditingId = id || null;
    const owners = state.data.staff.filter(x=>['owner','owner_mechanic'].includes(x.staff_type));
    const missing = !owners.length || !state.data.suppliers.length || !state.data.catalogue.length;
    open(id ? `Edit purchase order PO-${id}` : 'Create purchase order', `<div id="order-edit">${missing ? '<div class="notice">Before creating an order, add an owner, a supplier and at least one supplier catalogue entry.</div>' : ''}<form id="order-form">${errors}<div class="form-grid">${select('owner_id','Owner',options(owners,'staff_name',order.owner_id,'Select owner'),id ? 'disabled' : 'required')}${select('supplier_id','Supplier',options(state.data.suppliers,'supplier_name',order.supplier_id,'Select supplier'),id ? 'disabled' : 'required')}${field('order_date','Order date',order.order_date || today(),'type="date" required min="0001-01-01" max="9999-12-31"')}</div><div class="line-heading"><h3 class="mb-0">Order items</h3><button class="btn btn-sm btn-outline-secondary" type="button" data-action="add-line">+ Add item</button></div><p class="form-text">Choose products from this supplier’s catalogue. Enter the agreed unit price for each line.</p><div id="order-lines"></div><div class="order-total"><span>Order total</span><strong id="preview-total">—</strong></div><p class="form-text">Amounts are shown without a currency. Review all details before saving.</p>${actions('Review order')}</form></div><div id="order-review" hidden></div>`,true);
    $('#f-supplier_id').dataset.previous = order.supplier_id || '';
    (order.items?.length ? order.items : [{}]).forEach(addLine);
}

function orderSummary(order) {
    return `<dl class="detail-grid"><div><dt>Owner</dt><dd>${escape(nameFor('staff',order.owner_id))}</dd></div><div><dt>Supplier</dt><dd>${escape(nameFor('suppliers',order.supplier_id))}</dd></div><div><dt>Order date</dt><dd>${escape(order.order_date)}</dd></div></dl><div class="table-responsive"><table class="table"><thead><tr><th>Product</th><th>Quantity</th><th>Unit price</th><th class="text-end">Line total</th></tr></thead><tbody>${order.items.map(item=>`<tr><td>${escape(item.product_name || nameFor('products',item.product_id))}</td><td>${escape(item.quantity)}</td><td>${escape(item.unit_price)}</td><td class="text-end money">${escape(item.line_total ?? multiply(item.quantity,item.unit_price))}</td></tr>`).join('')}</tbody></table></div><div class="order-total"><span>Order total</span><strong>${escape(order.total_amount ?? add(order.items.map(item=>multiply(item.quantity,item.unit_price))))}</strong></div>`;
}

function reviewOrder() {
    clearErrors();
    try {
        const lines = [...document.querySelectorAll('.line-row')];
        if (!lines.length) throw new Error('Add at least one order item.');
        pendingOrder = {owner_id:$('#f-owner_id').value,supplier_id:$('#f-supplier_id').value,order_date:$('#f-order_date').value,items:lines.map(row=>({product_id:$('[name=line_product]',row).value,quantity:decimal($('[name=line_quantity]',row).value,true),unit_price:decimal($('[name=line_price]',row).value)}))};
        if (!pendingOrder.owner_id || !pendingOrder.supplier_id || pendingOrder.items.some(x=>!x.product_id)) throw new Error('Select an owner, supplier and a product for every line.');
        $('#order-review').innerHTML = `<p class="review-label">Ready for your review · Nothing has been saved yet</p>${orderSummary(pendingOrder)}<div class="error-box" id="review-error" role="alert" tabindex="-1" hidden></div><div class="dialog-actions"><button class="btn btn-outline-secondary" data-action="back-edit">Back to editing</button><button class="btn btn-primary" data-action="confirm-order">Confirm and save</button></div>`;
        $('#order-edit').hidden=true; $('#order-review').hidden=false; $('[data-action=confirm-order]',dialog).focus();
    } catch(error) {formError(error);}
}

async function confirmOrder() {
    // Restore the editor on validation/server failure, preserving every input.
    const body = orderEditingId ? {order_date:pendingOrder.order_date,items:pendingOrder.items} : pendingOrder;
    await saving(async()=>{
        try {await api(`orders${orderEditingId ? '/' + orderEditingId : ''}`,orderEditingId ? 'PATCH' : 'POST',body);}
        catch(error) {$('#order-edit').hidden=false; $('#order-review').hidden=true; throw error;}
    },'Purchase order saved.');
}

async function view(resource,id) {
    const row = (await api(`${resource}/${id}`)).data;
    const labels = {staff_name:'Name',staff_type:'Role',staff_phone_number:'Phone',supervisor_id:'Supervisor',owner_since:'Owner since',specialisation:'Specialisation',supplier_name:'Supplier',supplier_phone_number:'Phone',supplier_address:'Address',product_name:'Product',product_price:'Product price',product_id:'Product',supplier_id:'Supplier',supplier_cost:'Supplier cost'};
    const detail = resource === 'orders' ? orderSummary(row) : `<dl class="detail-grid">${Object.entries(row).filter(([key])=>key !== 'id').map(([key,value])=>`<div><dt>${escape(labels[key] || key)}</dt><dd>${escape(key === 'supervisor_id' ? nameFor('staff',value) : key === 'product_id' ? nameFor('products',value) : key === 'supplier_id' ? nameFor('suppliers',value) : value ?? '—')}</dd></div>`).join('')}</dl>`;
    open(resource === 'orders' ? `Purchase order PO-${id}` : `${singular[resource][0].toUpperCase()+singular[resource].slice(1)} #${id}`,`${detail}<div class="dialog-actions"><button class="btn btn-outline-secondary" data-action="cancel">Close</button><button class="btn btn-primary" data-action="edit" data-resource="${resource}" data-id="${id}">Edit ${singular[resource]}</button></div>`,resource === 'orders');
}

function deleteRecord(resource,id) {
    const row = state.data[resource].find(x=>x.id === id);
    const label = resource === 'orders' ? `PO-${id}` : row?.staff_name || row?.supplier_name || row?.product_name || `catalogue entry #${id}`;
    open(`Delete ${singular[resource]}?`,`${errors}<p>You are about to delete <strong>${escape(label)}</strong>.</p><p class="danger-note">${resource === 'orders' ? 'This also removes every line in this order.' : 'Records with related orders or other dependencies cannot be deleted.'} This cannot be undone.</p><div class="dialog-actions"><button class="btn btn-outline-secondary" data-action="cancel">Keep record</button><button class="btn btn-danger" data-action="confirm-delete" data-resource="${resource}" data-id="${id}">Delete permanently</button></div>`);
}

document.addEventListener('click',async event=>{
    const button = event.target.closest('[data-action]'); if (!button || button.disabled || state.saving) return;
    const {action,resource,id} = button.dataset;
    try {
        if (action === 'new' || action === 'edit') {if (!state.loaded) return; await (resource === 'orders' ? editOrder(id) : editMaster(resource,id));}
        if (action === 'view') await view(resource,id);
        if (action === 'delete') deleteRecord(resource,id);
        if (action === 'confirm-delete') await saving(()=>api(`${resource}/${id}`,'DELETE',resource === 'orders' ? {confirm:true} : undefined),'Record deleted.');
        if (action === 'cancel') close();
        if (action === 'reload') await load();
        if (action === 'clear') {state.search='';state.date='';state.page=0;render();}
        if (action === 'next' || action === 'previous') {state.page += action === 'next' ? 1 : -1;tableArea();}
        if (action === 'add-line') {addLine(); state.dirty=true;}
        if (action === 'remove-line') {button.closest('.line-row').remove();totals();state.dirty=true;}
        if (action === 'back-edit') {$('#order-edit').hidden=false;$('#order-review').hidden=true;$('#f-order_date').focus();}
        if (action === 'confirm-order') await confirmOrder();
    } catch(error) {dialog.open ? formError(error) : toast(error.message);}
});

document.addEventListener('submit',event=>{
    if (event.target.id === 'master-form') {event.preventDefault();saveMaster(event.target);}
    if (event.target.id === 'order-form') {event.preventDefault();reviewOrder();}
});
document.addEventListener('input',event=>{
    if (event.target.id === 'record-search') {state.search=event.target.value;state.page=0;tableArea();}
    if (dialog.contains(event.target)) {state.dirty=true;if (event.target.closest('.line-row')) totals();}
});
document.addEventListener('change',event=>{
    if (event.target.id === 'order-date-filter') {state.date=event.target.value;state.page=0;tableArea();}
    if (event.target.id === 'f-staff_type') updateSubtype();
    if (event.target.id === 'f-supplier_id' && $('#order-form')) {
        const select = event.target;
        const hasProducts = [...dialog.querySelectorAll('[name=line_product]')].some(x=>x.value);
        if (hasProducts && !window.confirm('Changing supplier clears the current order items. Continue?')) {select.value=select.dataset.previous;return;}
        select.dataset.previous=select.value; $('#order-lines').innerHTML='';addLine();state.dirty=true;
    }
});
$('.close-dialog').addEventListener('click',()=>close());
dialog.addEventListener('cancel',event=>{event.preventDefault();close();});
window.addEventListener('beforeunload',event=>{if (state.dirty || state.saving) {event.preventDefault();event.returnValue='';}});
$('#menu-toggle').addEventListener('click',()=>{const expanded = $('#sidebar').classList.toggle('open');$('#menu-toggle').setAttribute('aria-expanded',String(expanded));});
$('#exit-workspace').addEventListener('click',()=>{location.hash='closed';});
function route() {
    const key = location.hash.slice(1) || 'dashboard';
    state.route = ['dashboard','closed',...resources].includes(key) ? key : 'dashboard';
    state.search='';state.date='';state.page=0;
    $('#sidebar').classList.remove('open');$('#menu-toggle').setAttribute('aria-expanded','false');
    render();
}
window.addEventListener('hashchange',route);
route();load();
