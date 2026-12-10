// Login. On the static site it is simulated and accounts live in the browser
// (demo accounts match resources/data/backoffice.php, users 1, 2 and 4).
// With the backend connected (backend.js) it logs in through the API and keeps its token.

import { ApiError, connected, firstDetail, request, userFromApi } from './backend';
import { $, $$, data, store, toast } from './lib';

export const DEMO_PASSWORD = 'riva-demo';

const DEMO_USERS = {
    admin: { id: 1, first_name: 'Petra', last_name: 'Kovač', email: 'admin@rivamotors.example', phone: '+385 91 000 1101', role: 'admin' },
    salesman: { id: 2, first_name: 'Marko', last_name: 'Babić', email: 'sales@rivamotors.example', phone: '+385 91 000 1102', role: 'salesman' },
    customer: { id: 4, first_name: 'Ana', last_name: 'Horvat', email: 'customer@rivamotors.example', phone: '+385 98 000 2201', role: 'customer' },
};

const ROLE_LABELS = { admin: 'Admin', salesman: 'Sales team', customer: 'Customer' };

export function currentUser() {
    // A simulated login from the static site is no login on the backend
    if (connected() && !store.get('token')) return null;
    return store.get('user');
}

export function initials(user) {
    return ((user.first_name || '?')[0] + (user.last_name || ' ')[0]).trim().toUpperCase();
}

function signIn(user, token) {
    store.set('user', user);
    if (token) store.set('token', token);
}

export async function signOut() {
    if (connected() && store.get('token')) {
        await request('POST', 'logout').catch(() => {});
        store.remove('token');
        store.remove('favourites');
    }
    store.remove('user');
    window.location.href = data().routes.home;
}

function showLoginError(form, message) {
    const error = $('[data-login-error]', form);
    error.textContent = message;
    error.hidden = false;
}

function homeFor(user) {
    const { routes } = data();
    if (user.role === 'admin') return routes.admin;
    if (user.role === 'salesman') return routes.sales;
    return routes.account;
}

function findAccount(email, password) {
    const lower = email.trim().toLowerCase();
    const demo = Object.values(DEMO_USERS).find((u) => u.email === lower);
    if (demo) return password === DEMO_PASSWORD ? demo : null;
    const registered = store.get('accounts', []).find((u) => u.email === lower);
    return registered && registered.password === password ? stripPassword(registered) : null;
}

function stripPassword(account) {
    const { password, ...user } = account;
    return user;
}

function afterLogin(user, form) {
    const next = new URLSearchParams(window.location.search).get('next');
    if (form?.hasAttribute('data-stay')) {
        window.location.reload();
        return;
    }
    window.location.href = next && next.startsWith('/') ? next : homeFor(user);
}

function wireLoginForms() {
    $$('[data-login-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            const error = $('[data-login-error]', form);
            const email = form.elements.email.value;
            const password = form.elements.password.value;
            if (!email || !password) {
                error.textContent = 'Enter your email and password.';
                error.hidden = false;
                return;
            }
            if (connected()) {
                const button = $('button[type="submit"]', form);
                button.classList.add('is-loading');
                request('POST', 'login', { email: email.trim(), password })
                    .then(({ token, user }) => {
                        signIn(userFromApi(user), token);
                        afterLogin(userFromApi(user), form);
                    })
                    .catch((e) => {
                        button.classList.remove('is-loading');
                        showLoginError(form, e.status === 401 ? 'That email and password do not match. Check for typos and try again.' : e.message);
                        form.elements.password.focus();
                    });
                return;
            }
            const user = findAccount(email, password);
            if (!user) {
                error.textContent = 'That email and password do not match. Check for typos, or use a demo account below.';
                error.hidden = false;
                form.elements.password.focus();
                return;
            }
            signIn(user);
            afterLogin(user, form);
        });
    });

    $$('[data-demo-login]').forEach((button) => {
        // The demo accounts only exist in the simulation; the backend has its own accounts
        if (connected()) {
            const box = button.closest('.demo-accounts') || button;
            box.hidden = true;
            if (box.previousElementSibling?.classList.contains('divider')) box.previousElementSibling.hidden = true;
            return;
        }
        button.addEventListener('click', () => {
            const user = DEMO_USERS[button.dataset.demoLogin];
            signIn(user);
            afterLogin(user, button.closest('section')?.querySelector('[data-login-form]'));
        });
    });
}

function wireRegister() {
    const form = $('[data-register-form]');
    if (!form) return;
    const emailTaken = () => {
        const field = form.elements.email.closest('.field');
        field.classList.add('has-error');
        let msg = field.querySelector('.field-error');
        if (!msg) {
            msg = document.createElement('p');
            msg.className = 'field-error';
            field.append(msg);
        }
        msg.textContent = 'An account with this email already exists. Log in instead.';
    };
    if (connected()) {
        const note = form.parentElement.querySelector(':scope > .caption');
        if (note) note.textContent = 'Your account is kept by Riva Motors, so you can log in on any device.';
    }
    form.addEventListener('riva:valid', () => {
        if (connected()) {
            const body = Object.fromEntries(['first_name', 'last_name', 'email', 'phone', 'password'].map((k) => [k, form.elements[k].value.trim()]));
            request('POST', 'register', body)
                .then(({ token, user }) => {
                    signIn(userFromApi(user), token);
                    afterLogin(userFromApi(user), null);
                })
                .catch((e) => {
                    if (e.code === 'email_taken') emailTaken();
                    else toast(e instanceof ApiError ? firstDetail(e) : 'Something went wrong. Try again.');
                });
            return;
        }
        const email = form.elements.email.value.trim().toLowerCase();
        const accounts = store.get('accounts', []);
        const taken = accounts.some((a) => a.email === email) || Object.values(DEMO_USERS).some((u) => u.email === email);
        if (taken) {
            emailTaken();
            return;
        }
        const account = {
            id: Date.now(),
            first_name: form.elements.first_name.value.trim(),
            last_name: form.elements.last_name.value.trim(),
            email,
            phone: form.elements.phone.value.trim(),
            role: 'customer',
            password: form.elements.password.value,
        };
        store.set('accounts', [...accounts, account]);
        signIn(stripPassword(account));
        afterLogin(account, null);
    });
}

function wireTabs() {
    const root = $('[data-auth]');
    if (!root) return;
    const tabs = $$('[data-tab]', root);
    const select = (name) => {
        tabs.forEach((tab) => {
            const on = tab.dataset.tab === name;
            tab.setAttribute('aria-selected', on);
            tab.tabIndex = on ? 0 : -1;
            document.getElementById(tab.getAttribute('aria-controls')).hidden = !on;
        });
    };
    tabs.forEach((tab) => {
        tab.addEventListener('click', () => select(tab.dataset.tab));
        tab.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                const other = tabs.find((t) => t !== tab);
                select(other.dataset.tab);
                other.focus();
            }
        });
    });
    if (new URLSearchParams(window.location.search).get('tab') === 'register') select('register');
}

// Fill name, email and role anywhere the page asks for them.
function paintUser(user) {
    $$('[data-account-link]').forEach((link) => {
        link.href = user ? homeFor(user) : data().routes.login;
    });
    $$('[data-account-label]').forEach((el) => {
        el.textContent = user ? (user.role === 'customer' ? 'My account' : user.first_name) : 'Log in';
    });
    if (!user) return;
    $$('[data-user-first]').forEach((el) => (el.textContent = user.first_name));
    $$('[data-user-name]').forEach((el) => (el.textContent = user.first_name + ' ' + user.last_name));
    $$('[data-user-email]').forEach((el) => (el.textContent = user.email));
    $$('[data-user-role]').forEach((el) => (el.textContent = ROLE_LABELS[user.role]));
    $$('[data-user-initials]').forEach((el) => (el.textContent = initials(user)));
    $$('[data-admin-only]').forEach((el) => (el.hidden = user.role !== 'admin' || document.body.dataset.area === 'admin'));
    $$('[data-sales-switch]').forEach((el) => (el.hidden = user.role !== 'admin' || document.body.dataset.area === 'sales'));
    $$('[data-staff-link]').forEach((el) => {
        el.hidden = user.role === 'customer';
        el.href = homeFor(user);
    });
}

// Pages that need a role check it before showing their content.
function guard(user) {
    const required = document.body.dataset.requireRole;
    if (!required) return true;
    if (!user) {
        const here = window.location.pathname + window.location.search;
        window.location.replace(data().routes.login + '?next=' + encodeURIComponent(here));
        return false;
    }
    if (!required.split(',').includes(user.role)) {
        store.set(
            'flash',
            required === 'admin'
                ? `The admin area is for admins. You are logged in as ${ROLE_LABELS[user.role].toLowerCase()}.`
                : 'That area is for the sales team. You are logged in as a customer.',
        );
        window.location.replace(homeFor(user));
        return false;
    }
    document.body.classList.add('auth-ok');
    return true;
}

export function initAuth() {
    const user = currentUser();
    if (!guard(user)) return;
    paintUser(user);
    wireLoginForms();
    wireRegister();
    wireTabs();
    $$('[data-logout]').forEach((button) => button.addEventListener('click', signOut));

    const flash = store.get('flash');
    if (flash) {
        store.remove('flash');
        toast(flash);
    }
}
