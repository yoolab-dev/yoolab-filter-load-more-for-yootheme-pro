// Playwright steps for browser.sh, which replaces __DATA__. Sets a filter and the sort fields up like an editor would.
async page => {
  const { login, editor, publicUrl } = __DATA__;
  const done = [];
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  const check = (name, ok, detail = '') => {
    if (!ok) throw new Error(`FAIL ${name}: ${JSON.stringify(detail)}`);
    done.push(name);
  };
  // The builder lays a link over the label of each element, so Playwright's own click calls the label covered.
  const press = async locator => {
    await locator.waitFor();
    let box, calm = 0;
    while (calm < 5) { // the panel slides in: press where it came to rest
      await page.waitForTimeout(100);
      const now = await locator.boundingBox();
      calm = now && JSON.stringify(now) === JSON.stringify(box) ? calm + 1 : 0;
      box = now;
    }
    await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
  };
  const builder = async () => {
    await page.goto(editor);
    await page.getByRole('link', { name: 'Pages', exact: true }).click();
    await page.getByRole('button', { name: 'Builder', exact: true }).click();
  };
  const save = async () => {
    await page.getByText('Save Layout', { exact: true }).click();
    await page.getByText('Save Layout', { exact: true }).waitFor({ state: 'hidden' });
  };
  const publicMain = async () => {
    const html = await (await page.request.get(publicUrl)).text();
    return html.slice(html.indexOf('<main'), html.indexOf('</main>'));
  };
  const headlines = html => [...html.matchAll(/<h3[^>]*>\s*(?:<[^>]+>\s*)*(Item \d\d)/g)].map(m => m[1].slice(-2)).slice(3).join(' ');
  const preview = page.frameLocator('iframe').last();
  const choice = text => preview.locator('a[data-yoolab-go]').filter({ hasText: text }); // the demo widgets have links with these names too
  const heading = text => page.getByRole('heading', { name: text, exact: true }).filter({ visible: true });
  // Which of these names no visible select has. YOOtheme's own selects have none.
  const missing = async names => {
    const found = await page.locator('select:visible').evaluateAll(all => all.map(e => e.getAttribute('aria-label')));
    return names.filter(name => !found.includes(name)).join();
  };
  const kind = page.locator('select:visible').filter({ hasText: /categor/i }).first();

  // A new site greets the first visit to the editor with a "What's New" window.
  const news = page.getByText("What's New in YOOtheme Pro");
  await page.addLocatorHandler(news, async () => {
    await page.keyboard.press('Escape');
    await news.waitFor({ state: 'hidden' });
  });

  // WordPress puts the focus into the user field 200 ms after the page was read, and text typed then lands in the wrong
  // field: fill until both fields hold their text. Then wait for the form to be gone, not for a quiet network: WebKit
  // calls the page loaded before the redirect.
  await page.goto(login.url);
  for (let tries = 0; tries < 30; tries++) {
    await page.locator(login.user).fill('admin');
    await page.locator(login.password).fill('yootheme-local-123');
    if ((await page.locator(login.user).inputValue()) === 'admin' && (await page.locator(login.password).inputValue()) === 'yootheme-local-123') break;
    await page.waitForTimeout(100);
  }
  await page.locator(login.submit).click();
  await page.locator(login.user).waitFor({ state: 'detached', timeout: 30000 });

  await builder();
  await preview.getByText('Set the List ID').first().waitFor();
  check('the preview says what is missing', true);
  check('the public page does not', !(await publicMain()).includes('Set the List ID'));

  await press(page.getByText('List Filter', { exact: true }).last());
  await heading('List ID').waitFor();
  await page.locator('input[type=text]:visible, input:not([type]):visible').first().fill('events');
  const kinds = await kind.locator('option').allTextContents();
  check('kinds of this site on offer', kinds.length >= 3 && /tag/i.test(kinds.join()), kinds);
  check('our selects have a name for a screen reader', await missing(['Filter by', 'Choices', 'Style']) === '', await missing(['Filter by', 'Choices', 'Style']));
  await kind.selectOption({ label: kinds.find(k => /categor/i.test(k)) });
  await choice('Club').waitFor();
  check('live preview shows the choices', await choice('Events').count() === 1);
  await save();
  let main = await publicMain();
  check('public page: filter and results', main.includes('>Club</a>') && main.includes('3 of 28'));

  const then = heading('Then by');
  const orders = page.locator('select:visible').filter({ hasText: 'None' }).filter({ hasText: 'Alphabetical' });
  const openHeadline = async () => {
    await builder();
    await press(page.getByText('Headline', { exact: true }).last());
    await page.getByRole('link', { name: 'Advanced', exact: true }).click();
    await then.first().waitFor();
  };
  await openHeadline();
  check('one more sort field, then another', await then.count() === 1, await then.count());
  await orders.first().selectOption({ label: 'Alphabetical' });
  await then.nth(1).waitFor();
  await page.locator('select:visible').filter({ hasText: 'Descending' }).nth(1).selectOption({ label: 'Descending' });
  check('the sort fields have a name too', await missing(['Then by', 'Direction']) === '', await missing(['Then by', 'Direction']));
  await page.waitForTimeout(2500);
  await save();
  main = await publicMain();
  check('public page: sorted by both fields', headlines(main) === '27 26 25 24', headlines(main));
  await openHeadline();
  check('the sort field is there after a reload', await then.count() === 2 && await orders.first().inputValue() !== '');

  await builder();
  await choice('Club').waitFor();
  const search = page.getByRole('searchbox').first();
  for (let i = 0; i < 5 && !await search.isVisible(); i++) { // a click while the preview redraws the list is lost
    await page.getByRole('link', { name: 'Add Element', exact: true }).last().click({ timeout: 5000 }).catch(() => {});
    await search.waitFor({ timeout: 3000 }).catch(() => {});
  }
  for (const name of ['List Filter', 'Load More', 'List Results']) {
    await search.fill(name);
    const icon = page.getByRole('img', { name, exact: true });
    await icon.waitFor();
    check(`picker: ${name} with its icon`, await icon.evaluate(e => getComputedStyle(e.querySelector('path')).stroke === 'rgb(79, 91, 240)'));
  }
  check('no JavaScript errors', errors.length === 0, errors);
  return done;
}
