// Heart buttons on cards and the car page. Saved per browser, or with the
// backend connected and a customer logged in, in their account (/favorites).

import { connected, request } from './backend';
import { $$, store, toast } from './lib';

export function favourites() {
    return store.get('favourites', []);
}

function paint() {
    const saved = new Set(favourites());
    $$('[data-fav]').forEach((button) => {
        const on = saved.has(button.dataset.fav);
        button.setAttribute('aria-pressed', on);
        const label = button.querySelector('[data-fav-label]');
        if (label) label.textContent = on ? 'Saved to favourites' : 'Save to favourites';
    });
}

// Only customers have favourites on the backend; staff keep theirs in this browser
const signedIn = () => connected() && Boolean(store.get('token')) && store.get('user')?.role === 'customer';

// Read the account's favourites; hearts saved before logging in are added to it.
async function sync() {
    if (!signedIn()) return;
    try {
        const remote = (await request('GET', 'favorites.json')).map((car) => car.slug);
        const extra = favourites().filter((slug) => !remote.includes(slug));
        await Promise.all(extra.map((slug) => request('POST', `favorites/${slug}`).catch(() => {})));
        store.set('favourites', [...remote, ...extra]);
        paint();
        document.dispatchEvent(new CustomEvent('riva:favourites'));
    } catch {
        // Keep showing the hearts saved in this browser
    }
}

export function initFavourites() {
    paint();
    sync();
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-fav]');
        if (!button) return;
        event.preventDefault();
        const slug = button.dataset.fav;
        const saved = favourites();
        const on = !saved.includes(slug);
        store.set('favourites', on ? [...saved, slug] : saved.filter((s) => s !== slug));
        paint();
        button.classList.remove('pop');
        void button.offsetWidth;
        if (on) button.classList.add('pop');
        toast(on ? 'Saved to favourites' : 'Removed from favourites');
        document.dispatchEvent(new CustomEvent('riva:favourites'));
        if (signedIn()) {
            request('POST', on ? `favorites/${slug}` : `favorites/${slug}/delete`).catch((e) => {
                // Undo the heart when the server refused
                store.set('favourites', saved);
                paint();
                document.dispatchEvent(new CustomEvent('riva:favourites'));
                toast(e.message);
            });
        }
    });
}
