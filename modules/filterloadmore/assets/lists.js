// Filters, Load more and page numbers without a page load. Every control is a normal link; this only fetches the same address,
// takes the list out of the answer and puts it into the page. If anything is unexpected, the browser follows the link instead.
const CONTROL = '[data-yoolab-list]';
// Elements that hold the items of YOOtheme's Grid, Gallery, List, Table, Panel Slider and Description List.
const HOLDERS = '.uk-slider-items, [uk-grid], tbody, ul, ol, dl';

const here = () => location.pathname + location.search;
const controls = (root, id) => [...root.querySelectorAll(CONTROL)].filter((el) => !id || el.dataset.yoolabList === id);
let current = '';
/** Requests in progress, per list. */
const running = new Map();

/** The element that holds the items: the topmost holder in the list, but not the navigation of YOOtheme's own filter. */
function holder(list) {
    if (list.matches(HOLDERS)) return list;
    const inNavigation = (el) => {
        const nav = el.closest('nav, .uk-subnav, .uk-tab');
        return nav && nav !== list && list.contains(nav);
    };
    return list.querySelector('.js-filter') ?? [...list.querySelectorAll(HOLDERS)].find((el) => !inNavigation(el));
}

function swapControls(doc, id) {
    const fresh = controls(doc, id);
    controls(document, id).forEach((el, i) => {
        if (!fresh[i]) return;
        const text = (root) => root.querySelector('[data-yoolab-text]');
        if (text(el) && text(fresh[i]) && text(el).textContent !== text(fresh[i]).textContent) text(el).textContent = text(fresh[i]).textContent;
        el.querySelector('[data-yoolab-swap]')?.replaceChildren(...(fresh[i].querySelector('[data-yoolab-swap]')?.childNodes ?? []));
    });
}

/** The other lists' links must lead to this list's new choice too. */
function carry(url, id) {
    const own = (name) => name.startsWith(`yl_${id}_`);
    for (const link of document.querySelectorAll(`${CONTROL} a[data-yoolab-go]`)) {
        if (link.closest(CONTROL).dataset.yoolabList === id) continue;
        const to = new URL(link.href);
        [...to.searchParams.keys()].filter(own).forEach((name) => to.searchParams.delete(name));
        url.searchParams.forEach((value, name) => own(name) && to.searchParams.set(name, value));
        link.href = to.href;
    }
}

function replaceList(doc, id) {
    const old = document.getElementById(id);
    let fresh = doc.getElementById(id);
    if (!old) {
        if (fresh) throw new Error(`no place for the list "${id}"`);
        return;
    }
    if (!fresh) {
        // No results: YOOtheme prints no element. Keep its place for the next choice.
        fresh = document.createElement('div');
        fresh.id = id;
        fresh.hidden = true;
    }
    old.replaceWith(fresh);
}

function appendItems(doc, id) {
    const list = document.getElementById(id);
    const from = doc.getElementById(id);
    const [to, source] = [list && holder(list), from && holder(from)];
    if (!to || !source || to.tagName !== source.tagName) throw new Error(`the items of "${id}" were not found`);
    const items = [...source.children];
    to.append(...items);
    return items[0];
}

// The same patterns as NAME and TRACKING in src/Request.php, which builds our links.
const OWN = /^yl_[A-Za-z][A-Za-z0-9-]{0,40}_[a-z0-9_-]{1,32}$/;
export const TRACKING = /^(utm_\w+|gclid|gbraid|wbraid|fbclid|msclkid|srsltid|mc_[ce]id|_gl)$/;

/**
 * Is this address the current page with other choices? The path alone does not tell: "?rest_route=" or "?p=" open something else at
 * the same path. Our links change our parameters, leave campaign parameters out and keep every other one.
 */
export function isOurs(to, from) {
    const others = (url) => JSON.stringify([...url.searchParams].filter(([name]) => !OWN.test(name) && !TRACKING.test(name)));
    return to.origin === from.origin && to.pathname === from.pathname && others(to) === others(from);
}

/** The page at an address. A newer request for the same list ends the older one. */
export async function load(url, id) {
    running.get(id)?.abort();
    const controller = new AbortController();
    running.set(id, controller);
    const response = await fetch(url, { signal: controller.signal });
    const [asked, got] = [new URL(url), new URL(response.url)];
    if (!response.ok || got.origin !== location.origin || got.pathname !== asked.pathname) throw new Error(`HTTP ${response.status}`);
    // Anything else (JSON, a feed, a text file) can hold markup that is harmless only because browsers do not read it as a page.
    if (!/^text\/html\s*(;|$)/i.test(response.headers.get('content-type') ?? '')) throw new Error('not an HTML page');
    return new DOMParser().parseFromString(await response.text(), 'text/html');
}

function busy(id, on) {
    const list = document.getElementById(id);
    if (!list) return;
    if (on) list.setAttribute('aria-busy', 'true');
    else list.removeAttribute('aria-busy');
    list.style.opacity = on ? '.5' : '';
}

function focus(el) {
    if (!el) return;
    const target = el.matches('a, button') ? el : el.querySelector('a[href], button') || el;
    if (target === el && !el.matches('a, button')) el.tabIndex = -1;
    target.focus({ preventScroll: true });
}

async function follow(link) {
    const id = link.closest(CONTROL).dataset.yoolabList;
    const index = controls(document, id).indexOf(link.closest(CONTROL));
    const { yoolabGo: go, yoolabKey: key } = link.dataset;
    const url = new URL(link.href);
    busy(id, true);
    try {
        const doc = await load(url, id);
        if (go === 'append') {
            const first = appendItems(doc, id);
            swapControls(doc, id);
            focus(first);
        } else {
            replaceList(doc, id);
            swapControls(doc, id);
            carry(url, id);
            history.pushState(history.state, '', url);
            current = here();
            // The link was replaced: give the focus to its successor, or to the control.
            const control = controls(document, id)[index];
            focus([...control.querySelectorAll('[data-yoolab-key]')].find((el) => el.dataset.yoolabKey === key) || control);
            const list = document.getElementById(id);
            if (key.startsWith('page:') && list?.getBoundingClientRect().top < 0) list.scrollIntoView();
        }
        busy(id, false);
        document.dispatchEvent(new CustomEvent('yoolab:list', { detail: { id, action: go } }));
    } catch (error) {
        if (error.name !== 'AbortError') location.href = url;
    }
}

function start() {
    current = here();

    document.addEventListener('click', (event) => {
        const link = event.target.closest?.(`${CONTROL} a[data-yoolab-go]`);
        if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        // Our links differ from this page in our parameters only. Any other one was written by somebody else (an author's own HTML
        // may carry these attributes): its content must not end up in this page.
        if (!URL.canParse(link.href) || !isOurs(new URL(link.href), new URL(location.href))) return;
        event.preventDefault();
        follow(link);
    });

    addEventListener('popstate', async () => {
        if (here() === current || !document.querySelector(CONTROL)) return; // a jump to an anchor, or not our page
        current = here();
        try {
            const doc = await load(location.href, '');
            for (const id of new Set(controls(document).map((el) => el.dataset.yoolabList))) replaceList(doc, id);
            swapControls(doc);
        } catch (error) {
            if (error.name !== 'AbortError') location.reload();
        }
    });
}

// Not in the unit tests, which have no page.
if (typeof document !== 'undefined') start();
