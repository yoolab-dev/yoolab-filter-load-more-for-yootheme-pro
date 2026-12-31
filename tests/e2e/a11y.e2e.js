// What a visitor reaches with the keyboard and with assistive technology. browser.sh runs this twice on the same pages: with
// the plugin off (the page then has the list and no control: what axe finds and where Tab stops is the theme's and the
// content's, the measure, only told), then with it on. With it on, the controls must add nothing for axe, every one must
// have a name, take the focus in its order and show it, and the page around them must stay as it was. Then they are used
// with the keyboard alone: Load more, a filter, a second one, Back, the reset link, a page number. After each step the
// focus must be on something that shows, inside the window, and the new count must be told in the live region.
// Colours are the theme's: the page has the same UIkit components written by its author (#measure), and a colour that axe
// also finds there is told, not counted.
// browser.sh replaces __DATA__: the site, the browser, the pages ({name: address}), the mode, what the first run saw.
async main => {
  const { site, browser: wanted, pages, mode, before } = __DATA__;
  const CONTROL = '[data-yoolab-list]';
  // Known defects: [rule of axe or "focus", selector of the elements, why]. Told in every run and not counted. None today.
  const known = [];
  const sizes = { desktop: { width: 1280, height: 800 }, mobile: { width: 390, height: 800 } };
  const results = [], notes = [], seen = {}, theirs = {};
  const check = (name, pass, detail = '') => results.push({ name: `${site} ${name}`, pass: !!pass, detail: pass ? '' : JSON.stringify(detail) });
  const browser = main.context().browser();
  // A runner that quietly falls back to Chrome would record a test that never ran.
  const agent = await main.evaluate(() => navigator.userAgent);
  check(`runs in ${wanted}`, (/Firefox\//.test(agent) ? 'firefox' : /Chrome\//.test(agent) ? 'chrome' : 'webkit') === wanted, agent);
  const until = (page, timeout, test, value) => page.waitForFunction(test, value, { timeout, polling: 20 }).then(() => true, () => false);
  const alike = (a, b) => JSON.stringify(a) === JSON.stringify(b);

  // A new visitor's page, with axe-core in it. Not as a script element: a Content-Security-Policy does not stop this.
  async function open(url, viewport) {
    const context = await browser.newContext({ viewport });
    main.e2eWatch?.(context); // a file lost to a change in this machine's network makes the run void, see browser.sh
    await context.addInitScript({ path: 'axe.min.js' });
    await context.addInitScript(() => {
      // How an element looks where a focus can show: on itself and around it.
      window.e2eLook = el => [el, el.parentElement].filter(Boolean).map(e => {
        const s = getComputedStyle(e);
        // Only lines that are drawn: a theme's :focus rule also moves the offset of an outline that is not there.
        const line = (style, width, ...more) => (style === 'none' || parseFloat(width) === 0 ? 'none' : [style, width, ...more].join(' '));
        return [line(s.outlineStyle, s.outlineWidth, s.outlineColor, s.outlineOffset), line(s.borderTopStyle, s.borderTopWidth, s.borderTopColor),
          line(s.borderBottomStyle, s.borderBottomWidth, s.borderBottomColor), s.boxShadow, s.backgroundColor, s.color, s.textDecorationLine].join(' ');
      }).join(' | ');
      window.e2eName = el => (el.getAttribute('aria-label') || el.textContent || el.getAttribute('title') || '').trim().replace(/\s+/g, ' ').slice(0, 40);
    });
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    const errors = [];
    // The "ResizeObserver loop" notice is the browser postponing a layout step (UIkit), not a script that failed.
    page.on('pageerror', e => /^ResizeObserver loop/.test(e.message) || errors.push(e.message));
    const response = await page.goto(url, { waitUntil: 'load' });
    // A colour on its way from one state to the other says nothing about either: every state is there at once.
    await page.addStyleTag({ content: '*, *::before, *::after { transition: none !important; }' });
    await settled(page);
    return { context, page, errors, status: response.status() };
  }

  // UIkit sets its elements up over some frames: finished is the page that has not changed for a tenth of a second.
  async function settled(page) {
    await until(page, 8000, () => document.readyState === 'complete' && window.UIkit && window.UIkit._initialized !== false);
    await page.evaluate(() => new Promise(done => {
      const finish = () => { observer.disconnect(); done(); };
      const observer = new MutationObserver(() => { clearTimeout(quiet); quiet = setTimeout(finish, 100); });
      let quiet = setTimeout(finish, 100);
      observer.observe(document.documentElement, { subtree: true, childList: true, attributes: true });
      setTimeout(finish, 3000);
    }));
  }

  // The element that has the focus: its number on this page, what it is, how it looks now.
  const focused = page => page.evaluate(CONTROL => {
    const el = document.activeElement;
    if (!el || el === document.body || el === document.documentElement) return null;
    const stops = window.e2eStops ??= [];
    const n = stops.includes(el) ? stops.indexOf(el) : stops.push(el) - 1;
    const box = el.getBoundingClientRect();
    return {
      n, ours: !!el.closest(CONTROL), tag: el.localName, name: window.e2eName(el), href: el.getAttribute('href') ?? '',
      look: window.e2eLook(el), there: box.width > 0 && box.height > 0 && el.checkVisibility({ visibilityProperty: true }),
    };
  }, CONTROL);
  const what = s => `${s.tag} "${s.name}"${s.href && ` ${s.href}`}`;

  // Tab, on a page that was just loaded, until the focus leaves the page or is back at the first element. Once per page: a
  // second walk does not start at the top again in every browser. The focus shows on a stop that looks another way with it.
  async function walk(page) {
    const stops = [];
    let end = 'no end after 150 elements';
    while (stops.length < 150) {
      await page.keyboard.press('Tab');
      await until(page, 500, n => (window.e2eStops ?? [])[n] !== document.activeElement, stops.at(-1)?.n ?? -1); // Firefox moves the focus a moment after the key
      const stop = await focused(page);
      if (!stop || stop.n === stops[0]?.n) { end = ''; break; }
      if (stops.some(s => s.n === stop.n)) { end = `after ${what(stops.at(-1))} the focus is on ${what(stop)} again`; break; }
      stops.push(stop);
    }
    const calm = await page.evaluate(() => { document.activeElement?.blur?.(); return (window.e2eStops ?? []).map(el => window.e2eLook(el)); });
    for (const stop of stops) stop.shown = stop.there && stop.look !== calm[stop.n];
    return { stops, end };
  }

  // axe-core, every rule. A finding is named by its rule and the start of its element: the controls move the place of what
  // follows them, not its HTML. `like` is the UIkit component it sits in and its state there, to find it again in #measure.
  const audit = page => page.evaluate(async ([CONTROL, known]) => {
    const like = el => {
      const button = el.closest('.uk-button');
      if (button) return [...button.classList].filter(c => c.startsWith('uk-button')).sort().join('.');
      const list = el.closest('.uk-subnav, .uk-tab, .uk-pagination'), item = el.closest('li');
      return list ? `${[...list.classList].filter(c => /^uk-(subnav|tab|pagination)/.test(c)).sort().join('.')} ${item?.matches('.uk-active') ? 'active' : item?.matches('.uk-disabled') ? 'disabled' : ''}` : '';
    };
    const found = await window.axe.run(document, { resultTypes: ['violations'], elementRef: true });
    return {
      rules: found.passes.length + found.violations.length,
      violations: found.violations.flatMap(v => v.nodes.map(node => ({
        rule: v.id, impact: v.impact, help: v.help, html: node.html.replace(/\s+/g, ' ').slice(0, 120), like: node.element ? like(node.element) : '',
        ours: !!node.element?.closest(CONTROL), measure: !!node.element?.closest('#measure'),
        known: known.some(([rule, selector]) => rule === v.id && node.element?.matches(selector)),
      }))),
    };
  }, [CONTROL, known]);
  const told = list => [...new Set(list.map(v => `${v.rule} (${v.impact}): ${v.html}`))];
  // What counts of the findings in a control: not the theme's colours, not a known defect.
  const themes = (v, all) => v.rule === 'color-contrast' && all.some(m => m.measure && m.rule === v.rule && m.like === v.like);
  const counted = all => all.filter(v => v.ours && !v.known && !themes(v, all));

  // What Tab must reach in the controls, in the order of the page: every link that shows.
  const links = page => page.evaluate(CONTROL => [...document.querySelectorAll(`${CONTROL} a[href], ${CONTROL} button, ${CONTROL} [tabindex="0"]`)]
    .filter(el => el.checkVisibility({ visibilityProperty: true })).map(el => ({ tag: el.localName, name: window.e2eName(el) })), CONTROL);

  // Steps with the keyboard alone, on a page of its own: Tab to a control, then a key on it. Never a click, never a focus set
  // by this script.
  async function keyboard(url, viewport, name) {
    const { context, page, errors } = await open(url, viewport);
    // What the live regions say, one entry per change, and whether the regions are the ones the page was loaded with: a
    // region that is replaced says nothing.
    await page.evaluate(() => {
      window.e2eTold = [];
      window.e2eRegions = [...document.querySelectorAll('[role="status"]')];
      for (const region of window.e2eRegions) {
        new MutationObserver(() => { const text = region.textContent.trim(); if (window.e2eTold.at(-1) !== text) window.e2eTold.push(text); })
          .observe(region, { childList: true, characterData: true, subtree: true });
      }
    });
    const link = text => page.locator(`${CONTROL} a[data-yoolab-go]`).filter({ hasText: new RegExp(`^${text}$`) }).first();
    const on = target => target.evaluate(el => document.activeElement === el, null, { timeout: 1000 }).catch(() => false);
    const reach = async (target, label, keys = ['Tab', 'Shift+Tab'], most = 60) => {
      // Without it no key can reach it, and each look at it would wait: end here.
      if (await target.count() === 0) throw new Error(`${label}: there is no such control`);
      for (const key of keys) {
        for (let n = 0; n < most && !await on(target); n++) {
          await page.keyboard.press(key);
          await page.waitForTimeout(40); // Firefox moves the focus a moment after the key
        }
      }
      check(`${name}: Tab reaches ${label}`, await on(target));
    };
    // A step, and the page after it: where the focus is, what was told since.
    const step = async (label, action, answered = null) => {
      await page.evaluate(() => {
        window.e2eTold.length = 0;
        window.e2eAnswered = new Promise(done => document.addEventListener('yoolab:list', () => done(true), { once: true }));
      });
      await action();
      const came = answered ? await until(page, 10000, answered) : await page.evaluate(() => Promise.race([window.e2eAnswered, new Promise(done => setTimeout(done, 10000, false))]));
      // UIkit lays new items out in the next frames: what counts is where the focus is when the page rests.
      await page.evaluate(() => new Promise(done => { let n = 6; const frame = () => (n-- ? requestAnimationFrame(frame) : done()); frame(); }));
      const now = await page.evaluate(CONTROL => {
        const el = document.activeElement, nothing = !el || el === document.body || el === document.documentElement;
        if (nothing) return { on: 'nothing', told: window.e2eTold.slice(), kept: window.e2eRegions.every(r => r.isConnected), busy: !!document.querySelector('[aria-busy="true"]') };
        const box = el.getBoundingClientRect(), look = window.e2eLook(el);
        const there = box.width > 0 && box.height > 0 && el.checkVisibility({ visibilityProperty: true });
        const inside = box.top < innerHeight && box.bottom > 0 && box.left < innerWidth && box.right > 0;
        el.blur();
        const calm = window.e2eLook(el);
        el.focus({ preventScroll: true });
        return {
          on: `${el.closest(CONTROL) ? 'control' : el.closest('#events') ? 'item' : 'page'}: ${window.e2eName(el)}`, tag: el.localName, state: el.getAttribute('aria-current') ?? '', there, inside, shown: look !== calm,
          told: window.e2eTold.slice(), kept: window.e2eRegions.every(r => r.isConnected), busy: !!document.querySelector('[aria-busy="true"]'),
        };
      }, CONTROL);
      check(`${name}: ${label}: the list answers`, came && !now.busy, { came, busy: now.busy });
      check(`${name}: ${label}: the focus is on something that shows, inside the window`, now.on !== 'nothing' && now.there && now.inside, now);
      check(`${name}: ${label}: the focus can be seen`, now.shown || now.on === 'nothing', now);
      if (viewport === sizes.desktop) notes.push(`${name}: ${label}: the focus is on ${now.tag ?? ''} "${now.on}"${now.state && `, aria-current=${now.state}`}; told: ${now.told.map(t => `"${t}"`).join(', ') || 'nothing'}`);
      return now;
    };
    const says = (label, now, text) => check(`${name}: ${label}: the live region says "${text}", once`, now.kept && alike(now.told, [text]), now);
    return { context, page, errors, link, reach, step, says, on };
  }

  // Filters, the count, a list of links and Load more.
  async function filters(url, viewport, name) {
    const { context, page, errors, link, reach, step, says, on } = await keyboard(url, viewport, name);
    try {
      const item = n => page.locator('#events a[href]').nth(n);
      await reach(link('Load more'), 'Load more');
      const more = await step('Load more', () => page.keyboard.press('Enter'));
      check(`${name}: Load more: the focus is on the first new item`, await on(item(3)), more);
      says('Load more', more, '6 of 28, page 2 of 10');
      await reach(link('Load more'), 'Load more again after the three new items', ['Tab'], 3);

      await reach(link('Club'), 'a filter');
      const club = await step('a filter', () => page.keyboard.press('Enter'));
      check(`${name}: a filter: the focus stays on the choice, which says that it is on`, club.on === 'control: Club' && club.state === 'true', club);
      says('a filter', club, '3 of 10, page 1 of 4');

      await reach(link('Even'), 'a second filter');
      const even = await step('a second filter', () => page.keyboard.press('Enter'));
      check(`${name}: a second filter: the focus stays on the choice, which says that it is on`, even.on === 'control: Even' && even.state === 'true', even);
      says('a second filter', even, '3 of 5, page 1 of 2');

      const back = await step('Back', () => page.goBack(), () => document.querySelector('[role="status"]').textContent.startsWith('3 of 10'));
      check(`${name}: Back: the focus stays on the choice that is off again`, back.on === 'control: Even' && back.state === '', back);
      says('Back', back, '3 of 10, page 1 of 4');

      await reach(link('Even'), 'the second filter again');
      await step('the second filter again', () => page.keyboard.press('Enter'));
      await reach(link('Load more'), 'the last Load more');
      const last = await step('the last Load more', () => page.keyboard.press('Enter'));
      check(`${name}: the last Load more: the button is gone, the focus is on the first new item`, await link('Load more').count() === 0 && await on(item(3)), last);
      says('the last Load more', last, '5 of 5, page 2 of 2');

      await reach(link('Clear'), 'the reset link');
      const clear = await step('the reset link', () => page.keyboard.press('Enter'));
      check(`${name}: the reset link: it is gone, the focus stays where it was, at the count`, await link('Clear').count() === 0 && clear.on.startsWith('control: 3 of 28'), clear);
      says('the reset link', clear, '3 of 28, page 1 of 10');

      const { violations } = await audit(page), left = counted(violations);
      check(`${name}: nothing for axe in the controls after all of it`, left.length === 0, told(left));
      check(`${name}: no script error`, errors.length === 0, errors);
    } finally { await context.close(); }
  }

  // Page numbers.
  async function numbers(url, viewport, name) {
    const { context, page, errors, link, reach, step, says, on } = await keyboard(url, viewport, name);
    try {
      await reach(link('3'), 'a page number');
      const three = await step('a page number', () => page.keyboard.press('Enter'));
      // The number that was used is no link any more: the focus is on the first one, so Tab goes on from there.
      check(`${name}: a page number: the focus stays at the page numbers`, three.on === 'control: 1', three);
      check(`${name}: a page number: 3 is marked as the current page`, await page.locator('nav [aria-current="page"]').textContent() === '3');
      says('a page number', three, '6 of 28, page 3 of 14');
      await reach(link('2'), 'the next page number with the next Tab', ['Tab'], 1);
      check(`${name}: no script error`, errors.length === 0, errors);
      const { violations } = await audit(page), left = counted(violations);
      check(`${name}: nothing for axe in the controls after all of it`, left.length === 0, told(left));
    } finally { await context.close(); }
  }

  // Items without a link, controls above them: each new item is further from the control that was used.
  async function plain(url, viewport, name) {
    const { context, page, errors, link, reach, step, says } = await keyboard(url, viewport, name);
    try {
      for (let n = 2; n <= 9; n++) {
        await reach(link('Load more'), `Load more, time ${n - 1}`);
        const now = await step(`Load more, time ${n - 1}`, () => page.keyboard.press('Enter'));
        const first = await page.evaluate(n => document.querySelector('#events').textContent.match(/Item \d\d/g)[n], (n - 1) * 3);
        check(`${name}: Load more, time ${n - 1}: the focus is on the first new item`, now.on === `item: ${first}`, { now, first });
        says(`Load more, time ${n - 1}`, now, `${n * 3} of 28, page ${n} of 10`);
      }
      check(`${name}: no script error`, errors.length === 0, errors);
    } finally { await context.close(); }
  }
  const flows = { a11y: filters, 'a11y-numbers': numbers, main: plain };

  for (const [title, use] of Object.entries(flows)) {
    for (const [size, viewport] of Object.entries(sizes)) {
      const name = `${mode} the plugin, ${title}, ${size}`, was = before?.[`${title} ${size}`];
      const { context, page, errors, status } = await open(pages[title], viewport);
      try {
        const amount = await page.locator(CONTROL).count();
        const { stops, end } = await walk(page);
        const found = await audit(page);
        check(`${name}: the page answers 200, with its list`, status === 200 && await page.locator('#events').count() === 1, status);
        check(`${name}: the page has ${mode === 'with' ? 'the controls' : 'no controls'}`, mode === 'with' ? amount > 1 : amount === 0, amount);
        check(`${name}: axe looked at the page`, found.rules > 0, found.rules);
        check(`${name}: the walk with Tab has an end, nothing holds the focus`, end === '' && stops.length > 0, end || 'no element takes the focus');
        check(`${name}: no script error`, errors.length === 0, errors);
        if (mode === 'without') {
          for (const v of found.violations) (theirs[`axe, ${v.rule} (${v.impact})${v.measure ? `, on ${v.like}` : ''}: ${v.help}`] ??= []).push(`${title} ${size}`);
          for (const s of stops.filter(s => !s.shown)) (theirs[`the focus does not show on ${what(s)}`] ??= []).push(`${title} ${size}`);
          seen[`${title} ${size}`] = { stops: stops.map(({ tag, name, href, shown }) => ({ tag, name, href, shown })), violations: found.violations.map(({ rule, html }) => ({ rule, html })) };
          continue;
        }
        const around = stops.filter(s => !s.ours), inside = stops.filter(s => s.ours), expected = await links(page);
        const same = alike(around.map(what), was.stops.map(what));
        const other = same ? around.filter((s, n) => s.shown !== was.stops[n].shown) : [];
        const dark = inside.filter(s => !s.shown), unnamed = expected.filter(l => !l.name);
        // Items without the second sort field stand in another order without the plugin: compare them without their number.
        const plainly = v => `${v.rule} ${v.html.replace(/\d+/g, '#')}`;
        const more = found.violations.filter(v => !v.ours && !was.violations.some(w => plainly(w) === plainly(v)));
        const ours = counted(found.violations), theme = found.violations.filter(v => v.ours && themes(v, found.violations));
        check(`${name}: around the controls Tab reaches the same elements in the same order as without the plugin`, same, { without: was.stops.map(what), with: around.map(what) });
        check(`${name}: around the controls the focus shows as without the plugin`, other.length === 0, other.map(what));
        check(`${name}: Tab reaches every link of the controls, in its order`, expected.length > 0 && alike(inside.map(s => s.name), expected.map(l => l.name)), { 'the controls have': expected, 'Tab reached': inside.map(what) });
        check(`${name}: the focus shows on each link of the controls`, dark.length === 0, dark.map(what));
        check(`${name}: every link of the controls has a name`, unnamed.length === 0, unnamed);
        check(`${name}: nothing more for axe around the controls than without the plugin`, more.length === 0, told(more));
        check(`${name}: nothing for axe in the controls`, ours.length === 0, told(ours));
        if (theme.length) notes.push(`${name}: the theme's colours, as in the author's own ${[...new Set(theme.map(v => v.like.trim()))].join(', ')}: color-contrast`);
        for (const v of found.violations.filter(v => v.known)) notes.push(`${name}: known, ${v.rule}: ${v.html}`);
        await use(pages[title], viewport, name);
      } catch (e) {
        check(`${name}: runs to the end`, false, e.message.slice(0, 400));
      } finally {
        await context.close();
      }
    }
  }
  // Not the plugin's: told once, with the pages it was seen on.
  for (const [found, where] of Object.entries(theirs)) notes.push(`${site} without the plugin, ${found}: ${where.length} times, on ${[...new Set(where)].join(', ')}`);
  return JSON.stringify({ results, notes, seen });
}
