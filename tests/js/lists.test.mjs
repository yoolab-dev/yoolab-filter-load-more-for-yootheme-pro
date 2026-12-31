// Unit tests for lists.js: which links it follows and which answers it uses (Node's built-in test runner, no dependencies).
import { afterEach, test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

import { TRACKING, focus, focusControl, isOurs, load } from '../../modules/filterloadmore/assets/lists.js';

const SITE = 'https://example.org';
const ours = (to, from) => isOurs(new URL(to, SITE), new URL(from, SITE));

test('our links: only our parameters differ', () => {
  assert.equal(ours('/news/?yl_events_page=2', '/news/'), true);
  assert.equal(ours('/news/', '/news/?yl_events_category=club&yl_events_page=3'), true);
  assert.equal(ours('/news/?yl_events_post_tag=a,%E6%97%A5&yl_My-List2_page=2', '/news/?yl_events_post_tag=b'), true);
});

test('our links keep the other parameters of the address', () => {
  assert.equal(ours('/?p=5&lang=pt&yl_events_page=2', '/?p=5&lang=pt'), true);
  assert.equal(ours('/?s=caf%C3%A9+bar&yl_events_page=2', '/?s=caf%C3%A9+bar'), true);
  assert.equal(ours('/?s=caf%C3%A9%20bar&yl_events_page=2', '/?s=caf%C3%A9+bar'), true, 'written another way, same value');
  assert.equal(ours('/?tag[]=a&tag[]=b&yl_events_page=2', '/?yl_two_page=3&tag[]=a&tag[]=b'), true);
});

test('our links leave campaign parameters out', () => {
  assert.equal(ours('/?s=x&yl_events_page=2', '/?utm_source=mail&s=x&gclid=1&_gl=2'), true);
  assert.equal(ours('/?utm_source=mail&yl_events_page=2', '/?utm_source=mail'), true);
});

test('the campaign parameters are the ones PHP leaves out', () => {
  const php = readFileSync(new URL('../../modules/filterloadmore/src/Request.php', import.meta.url), 'utf8');
  assert.equal(TRACKING.source, php.match(/const TRACKING = '\/(.+)\/';/)[1]);
});

test('a link that opens something else at the same path is not ours', () => {
  for (const query of ['?rest_route=/wp/v2/posts/9', '?rest_route=/wp/v2/posts/9&yl_events_page=2', '?p=9', '?feed=rss2', '?format=json', '?yl_events=1', '?xyl_events_page=2']) {
    assert.equal(ours(`/my-post/${query}`, '/my-post/'), false, query);
  }
  assert.equal(ours('/?p=9', '/?p=5'), false, 'another value');
  assert.equal(ours('/', '/?p=5'), false, 'a parameter left out');
  assert.equal(ours('/?p=5&p=9', '/?p=5'), false, 'a parameter given twice');
});

test('another path or site is not ours', () => {
  assert.equal(ours('/other/', '/news/'), false);
  assert.equal(ours('https://evil.example/news/', '/news/'), false);
});

const real = { fetch: globalThis.fetch };
afterEach(() => {
  globalThis.fetch = real.fetch;
  delete globalThis.document;
  delete globalThis.location;
  delete globalThis.DOMParser;
});

/** Runs load() against one canned answer; resolves to the parsed text. */
function answer(requested, { type = 'text/html; charset=UTF-8', url = requested, status = 200, given = new URL(requested, SITE) } = {}) {
  globalThis.location = new URL(SITE);
  globalThis.DOMParser = class {
    parseFromString(text) {
      return text;
    }
  };
  const response = new Response('the page', { status, headers: type === null ? {} : { 'content-type': type } });
  if (type === null) response.headers.delete('content-type');
  Object.defineProperty(response, 'url', { value: new URL(url, SITE).href });
  globalThis.fetch = async () => response;
  return load(given, 'events');
}

test('an HTML page at the requested path is used', async () => {
  assert.equal(await answer('/news/?yl_events_page=2'), 'the page');
  assert.equal(await answer('/news/', { type: 'text/html' }), 'the page');
  assert.equal(await answer('/news/?yl_events_page=2', { url: '/news/?yl_events_page=2&lang=en' }), 'the page', 'the site added a parameter');
});

test('popstate: the current address, given as text, is used', async () => {
  assert.equal(await answer('/news/', { given: `${SITE}/news/` }), 'the page');
});

test('an answer that is not an HTML page is refused', async () => {
  for (const type of ['application/json; charset=UTF-8', 'text/plain', 'application/rss+xml', 'text/html-sandboxed', null]) {
    await assert.rejects(answer('/news/', { type }), undefined, String(type));
  }
});

test('an answer from another path or site, and an error, are refused', async () => {
  await assert.rejects(answer('/news/', { url: '/wp-login.php' }));
  await assert.rejects(answer('/news/', { url: 'https://evil.example/news/' }));
  await assert.rejects(answer('/news/', { status: 500 }));
});

/** An element that keeps what was done to it. `keyboard`: the browser shows the focus, as it does for who uses the keyboard. */
function element({ tag = 'div', keyboard = false, inner = null, key, id, links = [] } = {}) {
  const done = [];
  return {
    done, dataset: { yoolabKey: key, yoolabList: id },
    matches: (selector) => (selector === ':focus-visible' ? keyboard : selector.split(', ').includes(tag)),
    querySelector: () => inner, querySelectorAll: () => links,
    focus: (options) => done.push(['focus', options]),
    scrollIntoView: (options) => done.push(['scroll', options]),
  };
}
const FOCUS = ['focus', { preventScroll: true }];
const SCROLL = ['scroll', { block: 'nearest' }];

test('an added item is shown again when UIkit has laid it out, if it still has the focus', (t) => {
  const frames = [];
  globalThis.requestAnimationFrame = (run) => frames.push(run);
  t.after(() => delete globalThis.requestAnimationFrame);
  const options = { tag: 'a', keyboard: true };
  const link = element(options);
  link.matches = (selector) => (selector === ':focus-visible' ? options.keyboard : selector.split(', ').includes('a'));
  focus(link, true);
  assert.deepEqual(link.done, [FOCUS, SCROLL]);
  frames.shift()();
  assert.equal(link.done.length, 2);
  frames.shift()();
  assert.deepEqual(link.done, [FOCUS, SCROLL, SCROLL]);

  focus(link, true);
  options.keyboard = false; // the visitor went on
  frames.shift()();
  frames.shift()();
  assert.deepEqual(link.done, [FOCUS, SCROLL, SCROLL, FOCUS, SCROLL]);
});

test('with the keyboard, the page follows the focus', () => {
  const link = element({ tag: 'a', keyboard: true });
  focus(link);
  assert.deepEqual(link.done, [FOCUS, SCROLL]);

  const inner = element({ tag: 'a', keyboard: true });
  const item = element({ inner });
  focus(item);
  assert.deepEqual([inner.done, item.done, item.tabIndex], [[FOCUS, SCROLL], [], undefined]);
});

test('with the mouse, the page stays where it is', () => {
  const item = element();
  focus(item);
  assert.deepEqual([item.done, item.tabIndex], [[FOCUS], -1]);
});

test('nothing to put the focus on: nothing happens', () => {
  assert.equal(focus(undefined), undefined);
});

test('the focus goes to the link with the same key in the same control, or to the control', () => {
  const [first, second] = [element({ tag: 'a', key: 'tag:a' }), element({ tag: 'a', key: 'tag:b' })];
  const twin = element({ tag: 'a', key: 'tag:b' });
  const other = element({ id: 'events', links: [twin] });
  const own = element({ id: 'events', links: [first, second] });
  globalThis.document = { querySelectorAll: () => [element({ id: 'second' }), other, own] };

  focusControl('events', 1, 'tag:b');
  assert.deepEqual([first.done, second.done, own.done, other.done, twin.done], [[], [FOCUS], [], [], []]);
  focusControl('events', 1, 'reset');
  assert.deepEqual([second.done, own.done], [[FOCUS], [FOCUS]]);
});
