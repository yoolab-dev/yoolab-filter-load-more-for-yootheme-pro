// Playwright steps for browser.sh, which replaces __DATA__ with name => address. Uses the lists like a visitor would.
async page => {
  const pages = __DATA__;
  const done = [];
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  const check = (name, ok, detail = '') => {
    if (!ok) throw new Error(`FAIL ${name}: ${JSON.stringify(detail)}`);
    done.push(name);
  };
  const open = async (name, query = '') => {
    await page.goto(pages[name] + query);
    await page.waitForLoadState('networkidle');
    await page.evaluate(() => { window.sameDocument = true; window.statusNodes = [...document.querySelectorAll('[role=status]')]; });
  };
  const items = (id = 'events') => page.evaluate(i => (document.getElementById(i)?.innerText.match(/Item \d\d/gi) ?? []).map(t => t.slice(-2)), id);
  const status = (nth = 0) => page.locator('[role=status]').nth(nth).textContent();
  const same = () => page.evaluate(() => window.sameDocument === true);
  const list = (action) => Promise.all([page.evaluate(() => new Promise(r => document.addEventListener('yoolab:list', e => r(e.detail), { once: true }))), action()]);
  const link = (name, nth = 0) => page.locator('a[data-yoolab-go]').filter({ hasText: new RegExp(`^${name}$`) }).nth(nth);
  const search = () => page.evaluate(() => decodeURIComponent(location.search));

  await open('main');
  const [one] = [await items()];
  await list(() => link('Load more').click());
  await list(() => link('Load more').click());
  const nine = await items();
  check('Load more twice adds the items', nine.length === 9 && new Set(nine).size === 9 && one.every((t, i) => nine[i] === t) && await status() === '9 of 28, page 3 of 10', [nine, await status()]);
  check('no page load, same address', await same() && !(await search()).includes('page='), await search());
  const focused = await page.evaluate(() => [document.activeElement.closest('#events') !== null, document.activeElement.innerText.match(/Item \d\d/i)?.[0].slice(-2)]);
  check('focus on the first new item', focused[0] && focused[1] === nine[6], focused);
  check('the status region stays in the page', await page.evaluate(() => window.statusNodes.every(n => n.isConnected)));

  await list(() => link('Club').click());
  check('a filter replaces the items', (await items()).length === 3 && (await status()).startsWith('3 of 10') && (await search()).includes('yl_events_category='), [await items(), await status()]);
  check('focus stays on the choice', await page.evaluate(() => document.activeElement.textContent === 'Club' && document.activeElement.getAttribute('aria-current') === 'true'));
  await list(() => link('Even').press('Enter'));
  check('second filter, by keyboard', (await status()).startsWith('3 of 5'), await status());
  await list(() => link('Load more').click());
  check('Load more keeps the filters', (await items()).length === 5 && await link('Load more').count() === 0, await items());
  await page.goBack();
  await page.waitForFunction(() => document.querySelector('[role=status]').textContent.startsWith('3 of 10'));
  check('Back restores the first filter without a page load', (await items()).length === 3 && await same(), await items());
  await page.evaluate(() => { location.hash = 'somewhere'; });
  await page.waitForTimeout(500);
  await page.goBack();
  await page.waitForTimeout(500);
  check('a jump to an anchor does not load anything', await same() && (await status()).startsWith('3 of 10'), await status());

  // The only way to an empty list is a hand-made address.
  await page.evaluate(() => { const a = [...document.querySelectorAll('a[data-yoolab-go]')].find(l => l.textContent === 'Even'); const u = new URL(a.href); u.searchParams.set([...u.searchParams.keys()].find(k => /tag$/.test(k)), /^884[03]$/.test(location.port) ? '日本' : '203'); a.href = u; });
  await list(() => link('Even').click());
  check('no results: text, no items, a way back', await status() === 'Nothing found.' && (await items()).length === 0 && await link('Clear').count() === 1, await status());
  await list(() => link('Clear').click());
  check('the list comes back in its place', (await items()).join() === one.join() && await same() && !(await search()).includes('yl_'), [await items(), await search()]);

  await open('two');
  await list(() => link('Load more', 1).click());
  await list(() => link('Club', 0).click());
  check('two lists: the other one keeps its items', (await items('second')).length === 10 && (await items()).length === 3 && await status(1) === '10 of 28, page 2 of 6', [await items('second'), await status(1)]);
  await list(() => link('Load more', 1).click());
  await list(() => link('Events', 1).click());
  check('two lists: each choice is in the address', /yl_events_category=.*yl_second_category=/.test(await search()) && (await items()).length === 3 && (await status(0)).startsWith('3 of 10') && (await status(1)).startsWith('5 of 9'), [await search(), await status(0), await status(1)]);

  await open('numbers');
  await list(() => link('14').click());
  check('page numbers', (await items()).length === 2 && await page.locator('[aria-current=page]').textContent() === '14' && (await search()).includes('page=14') && await page.evaluate(() => document.activeElement.closest('nav')?.dataset.yoolabList === 'events'), await items());

  for (const name of Object.keys(pages).filter(n => n.startsWith('as-'))) {
    await open(name);
    const before = await page.evaluate(() => [...document.querySelectorAll('#events *, #events')].filter(e => [...e.children].filter(c => /Item \d\d/i.test(c.textContent)).length === 3).length);
    await list(() => link('Load more').click());
    const after = await page.evaluate(() => {
      const titles = document.getElementById('events').textContent.match(/Item \d\d/g);
      const holder = [...document.querySelectorAll('#events *, #events')].find(e => [...e.children].filter(c => /Item \d\d/i.test(c.textContent)).length === 6);
      return [new Set(titles).size, holder ? [...new Set([...holder.children].map(c => c.tagName + c.children.length))].length : 0];
    });
    check(`Load more in ${name.slice(3)}`, before > 0 && after[0] === 6 && after[1] === 1, [before, after]);
  }

  await open('own-filter');
  await list(() => link('Load more').click());
  check('a grid with YOOtheme\'s own filter', (await items()).length === 6 && await page.evaluate(() => document.querySelector('#events .js-filter').children.length) === 6, await items());

  await open('animated');
  await list(() => link('Load more').click());
  // The last items come in when they are on the screen. Not looked at after a fixed time: a busy machine is still moving them then.
  await page.evaluate(() => document.querySelector('#events .uk-grid, #events[uk-grid]').children[11]?.scrollIntoView());
  await page.waitForFunction(() => {
    const cells = [...document.querySelector('#events .uk-grid, #events[uk-grid]').children];
    const now = JSON.stringify(cells.map(c => { const b = c.getBoundingClientRect(); return [b.left, b.top, b.height, getComputedStyle(c).opacity]; }));
    const calm = window.lastCards === now && !cells.some(c => [c, ...c.querySelectorAll('*')].some(e => getComputedStyle(e).opacity === '0' || getComputedStyle(e).visibility === 'hidden'));
    window.lastCards = now;
    return calm;
  }, null, { polling: 300, timeout: 15000 }).catch(() => {}); // the check says what was wrong
  const cards = await page.evaluate(() => {
    const cells = [...document.querySelector('#events .uk-grid, #events[uk-grid]').children];
    const boxes = cells.map(c => c.getBoundingClientRect());
    const overlap = boxes.some((a, i) => boxes.some((b, j) => j > i && a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1));
    const hidden = cells.filter(c => [c, ...c.querySelectorAll('*')].some(e => getComputedStyle(e).opacity === '0' || getComputedStyle(e).visibility === 'hidden')).length;
    return [cells.length, overlap, hidden];
  });
  check('animated masonry: new items are visible and do not overlap', cards[0] === 12 && !cards[1] && cards[2] === 0, cards);

  await open('lightbox');
  await list(() => link('Load more').click());
  await page.evaluate(() => document.querySelectorAll('#events a[href$=".png"]')[4].click());
  await page.locator('.uk-lightbox.uk-open').waitFor();
  check('a new item opens in the lightbox', await page.locator('.uk-lightbox .uk-lightbox-items > *').count() === 6, await page.locator('.uk-lightbox .uk-lightbox-items > *').count());

  // An author's own HTML with our attributes must not bring a foreign page into this one.
  await open('main');
  const fetched = [];
  page.on('request', request => { if (request.resourceType() === 'fetch') fetched.push(request.url()); });
  await page.evaluate(() => { for (const a of document.querySelectorAll('a[data-yoolab-go]')) if (a.textContent === 'Load more') a.href = '/robots.txt?evil'; });
  await link('Load more').click();
  await page.waitForURL(/robots\.txt/);
  check('a foreign address is followed like any link', !fetched.some(url => url.includes('evil')), fetched);
  await open('main');
  await page.evaluate(() => { for (const a of document.querySelectorAll('a[data-yoolab-go]')) if (a.textContent === 'Load more') a.href = `${location.pathname}?rest_route=/`; });
  await link('Load more').click();
  await page.waitForURL(/rest_route/);
  check('something else at the same path too', !fetched.some(url => url.includes('rest_route')), fetched);

  if (pages.author) { // WordPress: the same with a link that an author wrote and an answer that runs a script when read as a page
    await open('author');
    await page.locator('a', { hasText: 'Read on' }).click();
    await page.waitForURL(/rest_route/); // the script would change the address too, and stay on this HTML page
    const author = await page.evaluate(() => [window.pwned === true, document.contentType]);
    check("an author's link opens like any link", !author[0] && author[1] === 'application/json' && !fetched.some(url => url.includes('rest_route')), [author, fetched]);
  }

  // Without a usable answer the link works like any link.
  await open('main');
  await page.route('**/*yl_events_page=2*', route => route.request().resourceType() === 'fetch' ? route.fulfill({ status: 500, body: '' }) : route.continue());
  await link('Load more').click();
  await page.waitForURL(/yl_events_page=2/);
  check('a failed request falls back to the page itself', (await items()).length === 3 && !await same() && (await status()).startsWith('6 of 28'), await items());
  check('no JavaScript errors', errors.length === 0, errors);
  return done;
}
