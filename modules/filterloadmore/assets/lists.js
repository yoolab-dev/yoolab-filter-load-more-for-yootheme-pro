// Filters, Load more and page numbers without a page load. Every control is a normal link; this only fetches the same address,
// takes the list out of the answer and puts it into the page. If anything is unexpected, the browser follows the link instead.
const CONTROL = '[data-yoolab-list]';
// Elements that hold the items of YOOtheme's Grid, Gallery, List, Table, Panel Slider and Description List.
const HOLDERS = '.uk-slider-items, [uk-grid], tbody, ul, ol, dl';

const here = () => location.pathname + location.search;
/** @param {Document} root @param {string} [id] */
const controls = (root, id) => {
    /** @type {NodeListOf<HTMLElement>} */
    const all = root.querySelectorAll(CONTROL);
    return [...all].filter((el) => !id || el.dataset.yoolabList === id);
};
/** @param {Element} link @returns {HTMLElement | null} */
const control = (link) => link.closest(CONTROL);
let current = '';
/** Requests in progress, per list. @type {Map<string, AbortController>} */
const running = new Map();

/** The element that holds the items: the topmost holder in the list, but not the navigation of YOOtheme's own filter. @param {Element} list */
function holder(list) {
    if (list.matches(HOLDERS)) return list;
    const inNavigation = (/** @type {Element} */ el) => {
        const nav = el.closest('nav, .uk-subnav, .uk-tab');
        return nav && nav !== list && list.contains(nav);
    };
    return list.querySelector('.js-filter') ?? [...list.querySelectorAll(HOLDERS)].find((el) => !inNavigation(el));
}

/** @param {Document} doc @param {string} [id] */
function swapControls(doc, id) {
    const fresh = controls(doc, id);
    controls(document, id).forEach((el, i) => {
        if (!fresh[i]) return;
        const [text, now] = [el, fresh[i]].map((root) => root.querySelector('[data-yoolab-text]'));
        if (text && now && text.textContent !== now.textContent) text.textContent = now.textContent;
        el.querySelector('[data-yoolab-swap]')?.replaceChildren(...(fresh[i].querySelector('[data-yoolab-swap]')?.childNodes ?? []));
    });
}

/** The other lists' links must lead to this list's new choice too. @param {URL} url @param {string} id */
function carry(url, id) {
    const own = (/** @type {string} */ name) => name.startsWith(`yl_${id}_`);
    /** @type {NodeListOf<HTMLAnchorElement>} */
    const links = document.querySelectorAll(`${CONTROL} a[data-yoolab-go]`);
    for (const link of links) {
        if (control(link)?.dataset.yoolabList === id) continue;
        const to = new URL(link.href);
        [...to.searchParams.keys()].filter(own).forEach((name) => to.searchParams.delete(name));
        url.searchParams.forEach((value, name) => own(name) && to.searchParams.set(name, value));
        link.href = to.href;
    }
}

/** @param {Document} doc @param {string} id */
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

/** @param {Document} doc @param {string} id */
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
 *
 * @param {URL} to
 * @param {URL} from
 */
export function isOurs(to, from) {
    const others = (/** @type {URL} */ url) => JSON.stringify([...url.searchParams].filter(([name]) => !OWN.test(name) && !TRACKING.test(name)));
    return to.origin === from.origin && to.pathname === from.pathname && others(to) === others(from);
}

/** The page at an address. A newer request for the same list ends the older one. @param {string | URL} url @param {string} id */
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

/** @param {string} id @param {boolean} on */
function busy(id, on) {
    const list = document.getElementById(id);
    if (!list) return;
    if (on) list.setAttribute('aria-busy', 'true');
    else list.removeAttribute('aria-busy');
    list.style.opacity = on ? '.5' : '';
}

/** @param {Element | undefined} el */
function focus(el) {
    if (!el) return;
    /** @type {HTMLElement | null} */
    const inner = el.matches('a, button') ? null : el.querySelector('a[href], button');
    const target = inner ?? /** @type {HTMLElement} */ (el);
    if (!inner && !el.matches('a, button')) target.tabIndex = -1;
    target.focus({ preventScroll: true });
}

/** @param {HTMLAnchorElement} link @param {HTMLElement} from its control */
async function follow(link, from) {
    const id = from.dataset.yoolabList ?? '';
    const index = controls(document, id).indexOf(from);
    const { yoolabGo: go, yoolabKey: key = '' } = link.dataset;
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
            const now = controls(document, id)[index];
            /** @type {NodeListOf<HTMLElement>} */
            const successors = now.querySelectorAll('[data-yoolab-key]');
            focus([...successors].find((el) => el.dataset.yoolabKey === key) ?? now);
            const list = document.getElementById(id);
            if (key.startsWith('page:') && list && list.getBoundingClientRect().top < 0) list.scrollIntoView();
        }
        busy(id, false);
        document.dispatchEvent(new CustomEvent('yoolab:list', { detail: { id, action: go } }));
    } catch (error) {
        if (!aborted(error)) location.href = url.href;
    }
}

/** @param {unknown} error */
const aborted = (error) => error instanceof Error && error.name === 'AbortError';

function start() {
    current = here();

    document.addEventListener('click', (event) => {
        /** @type {HTMLAnchorElement | null} */
        const link = event.target instanceof Element ? event.target.closest(`${CONTROL} a[data-yoolab-go]`) : null;
        const from = link && control(link);
        if (!link || !from || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        // Our links differ from this page in our parameters only. Any other one was written by somebody else (an author's own HTML
        // may carry these attributes): its content must not end up in this page.
        if (!URL.canParse(link.href) || !isOurs(new URL(link.href), new URL(location.href))) return;
        event.preventDefault();
        follow(link, from);
    });

    addEventListener('popstate', async () => {
        if (here() === current || !document.querySelector(CONTROL)) return; // a jump to an anchor, or not our page
        current = here();
        try {
            const doc = await load(location.href, '');
            for (const id of new Set(controls(document).map((el) => el.dataset.yoolabList ?? ''))) replaceList(doc, id);
            swapControls(doc);
        } catch (error) {
            if (!aborted(error)) location.reload();
        }
    });
}

// Not in the unit tests, which have no page.
if (typeof document !== 'undefined') start();
