// Customer account: orders and favourites. Orders are the sample ones plus those
// placed in this browser, or with the backend connected, GET /sales.json plus the
// orders this browser placed (the backend keeps a checkout's buyer on the sale, not the account).

import { currentUser } from './auth';
import { connected, request } from './backend';
import { favourites } from './favourites';
import { $, $$, carBySlug, data, escapeHtml, euro, store } from './lib';

const TONES = { paid: 'success', pending: 'warning', failed: 'danger', requested: 'sea', completed: 'success', cancelled: '' };
const LABELS = { requested: 'Being prepared', completed: 'Collected', cancelled: 'Cancelled', paid: 'Paid', pending: 'Pending', failed: 'Failed' };

function badge(status) {
    return `<span class="badge ${TONES[status] ? 'badge--' + TONES[status] : ''}">${LABELS[status] || status}</span>`;
}

/** A sale from the API in the shape the order list uses. */
export function orderFromApi(sale) {
    return {
        id: sale.id,
        slug: sale.car.slug,
        email: sale.buyer.email,
        buyer: `${sale.buyer.first_name} ${sale.buyer.last_name}`,
        phone: sale.buyer.phone || '',
        extras: sale.additions.map((a) => a.name),
        total: sale.total_price,
        status: sale.status,
        payment: sale.payment_status,
        ref: sale.payment_reference,
        requestedAt: sale.requested_at,
        date: new Date(sale.requested_at).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }),
        salesperson: sale.salesperson?.name || '',
        basePrice: sale.base_car_price,
    };
}

async function renderOrders(user) {
    const list = $('[data-orders]');
    if (!list) return;
    const sameEmail = (o) => o.email?.toLowerCase() === user.email.toLowerCase();
    let mine = [...store.get('orders', []), ...data().orders].filter(sameEmail);
    if (connected()) {
        // The account's own sales first (the backend links a logged-in customer's purchases, and they
        // have the latest status), then orders this browser placed before logging in, by email
        const fromServer =
            user.role === 'customer' ? await request('GET', 'sales.json').then((sales) => sales.map(orderFromApi)).catch(() => []) : [];
        const ids = new Set(fromServer.map((o) => o.id));
        mine = [...fromServer, ...store.get('orders', []).filter((o) => !ids.has(o.id) && sameEmail(o))];
    }
    $('[data-orders-empty]').hidden = mine.length > 0;
    list.innerHTML = mine
        .map((o) => {
            const car = carBySlug(o.slug);
            if (!car) return '';
            return `<article class="order-row">
                <img src="${car.image}" alt="" width="240" height="150">
                <div class="stack" style="--stack: 4px">
                    <strong>${escapeHtml(car.title)}</strong>
                    <span class="caption"><span class="mono">${o.id}</span>, ${escapeHtml(o.date)}</span>
                    <span class="caption">Extras: ${o.extras.length ? escapeHtml(o.extras.join(', ')) : 'none'}</span>
                </div>
                <div class="stack" style="--stack: 6px; align-items: flex-end">
                    <span class="price">${euro(o.total)}</span>
                    <span class="row" style="--row: 6px">${badge(o.status)}${badge(o.payment)}</span>
                </div>
            </article>`;
        })
        .join('');
}

function renderFavourites() {
    const grid = $('[data-favourites]');
    if (!grid) return;
    const saved = new Set(favourites());
    let count = 0;
    $$('[data-fav-card]', grid).forEach((el) => {
        el.hidden = !saved.has(el.dataset.favCard);
        if (!el.hidden) count++;
    });
    $('[data-fav-empty]').hidden = count > 0;
}

export function initAccount() {
    if (document.body.dataset.page !== 'account') return;
    const user = currentUser();
    if (!user) return;
    renderOrders(user);
    renderFavourites();
    document.addEventListener('riva:favourites', renderFavourites);
}
