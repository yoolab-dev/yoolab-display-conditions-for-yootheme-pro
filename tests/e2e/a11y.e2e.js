// What a visitor reaches with the keyboard and with assistive technology when conditions show some elements and hide others.
// The plugin draws nothing for visitors: it decides which elements the page has. So the measure is a page on which the hidden
// elements were never written and nothing has a condition (config.plain), and the page with conditions (config.walk) must be
// the same for a visitor, at 1280 px and at 390 px: the same text and headings in the same order, the same stops of the Tab
// key with the same look of the focus, the same answer to Enter, the same findings of axe-core (every default rule and
// target-size). A hidden element leaves nothing behind: no text, no link, no empty heading. What axe finds on both pages is the
// theme's or the content's and is told as a note. a11y.sh makes the two pages (pages.py), browser.js has config, lost, until.
async main => {
  const sizes = { desktop: { width: 1280, height: 800 }, mobile: { width: 390, height: 800 } };
  const results = [], notes = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : JSON.stringify(detail).slice(0, 900) });
  const browser = main.context().browser();
  // A runner that quietly falls back to Chrome would record a test that never ran.
  const agent = await main.evaluate(() => navigator.userAgent);
  check(`runs in ${config.browser}`, (/Firefox\//.test(agent) ? 'firefox' : /Chrome\//.test(agent) ? 'chrome' : 'webkit') === config.browser, agent);

  // A new visitor's page, with axe-core in it (not as a script element: a Content-Security-Policy does not stop this).
  async function open(url, viewport) {
    const context = await browser.newContext({ viewport, reducedMotion: 'reduce' });
    context.on('requestfailed', lost);
    await context.addInitScript({ path: 'axe.min.js' });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await page.goto(url, { waitUntil: 'load' });
    // UIkit sets its elements up over some frames: finished is the page that has not changed for a tenth of a second.
    await until(page, 8000, () => document.readyState === 'complete' && window.UIkit && window.UIkit._initialized !== false);
    await page.evaluate(() => new Promise(done => {
      const finish = () => { observer.disconnect(); done(); };
      const observer = new MutationObserver(() => { clearTimeout(quiet); quiet = setTimeout(finish, 100); });
      let quiet = setTimeout(finish, 100);
      observer.observe(document.documentElement, { subtree: true, childList: true, attributes: true });
      setTimeout(finish, 3000);
    }));
    return { context, page, errors };
  }

  // What the page is for assistive technology: its headings, its text, and what is left of the hidden elements anywhere in it.
  const outline = page => page.evaluate(() => ({
    headings: [...document.querySelectorAll('h1, h2, h3, h4, h5, h6, [role="heading"]')].map(h => `${h.getAttribute('aria-level') ?? h.localName.slice(1)} ${h.textContent.trim().replace(/\s+/g, ' ')}`),
    text: document.body.innerText.replace(/\s+/g, ' ').trim(),
    // The structure, element by element, without what differs from page to page (addresses and numbers).
    tree: [...document.querySelectorAll('main *, #tm-main *')].map(el => `${el.localName}.${el.className?.baseVal ?? el.className}`).join('\n'),
    left: [...document.documentElement.outerHTML.matchAll(/.{0,60}(?:GONE|#gone|yoolab_condition).{0,60}/g)].map(m => m[0]),
  }));

  // The element that has the focus: its number on this page, what it is for assistive technology, how the focus shows on it.
  const focused = page => page.evaluate(() => {
    const el = document.activeElement;
    if (!el || el === document.body || el === document.documentElement) return null;
    const stops = window.e2eStops ??= [];
    const n = stops.includes(el) ? stops.indexOf(el) : stops.push(el) - 1;
    const style = getComputedStyle(el), box = el.getBoundingClientRect();
    return {
      n, tag: el.localName, name: (el.getAttribute('aria-label') || el.innerText || el.getAttribute('title') || '').trim().replace(/\s+/g, ' ').slice(0, 40),
      href: el.getAttribute('href') ?? '', role: el.getAttribute('role') ?? '', expanded: el.getAttribute('aria-expanded') ?? '',
      // The look of the focus: an outline, or another border colour or shadow. Both pages must show it the same way.
      look: [style.outlineStyle, style.outlineWidth, style.outlineColor, style.outlineOffset, style.boxShadow, style.borderColor, style.color, style.backgroundColor].join(' '),
      visible: box.width > 0 && box.height > 0 && el.checkVisibility({ opacityProperty: true, visibilityProperty: true }),
    };
  });
  const what = s => `${s.tag} "${s.name}"${s.href && ` ${s.href}`}`;

  // Tab, on a page that was just loaded, until the focus leaves the page or is back at the first element. Once per page:
  // a second walk does not start at the top again in every browser.
  async function walk(page) {
    const stops = [];
    let end = 'no end after 100 elements';
    while (stops.length < 100) {
      await page.keyboard.press('Tab');
      await until(page, 500, n => (window.e2eStops ?? [])[n] !== document.activeElement, stops.at(-1)?.n ?? -1); // Firefox moves the focus a moment after the key
      const stop = await focused(page);
      if (!stop || stop.n === stops[0]?.n) { end = ''; break; }
      if (stops.some(s => s.n === stop.n)) { end = `after ${what(stops.at(-1))} the focus is on ${what(stop)} again`; break; }
      stops.push(stop);
    }
    return { stops: stops.map(({ n, ...stop }) => stop), end };
  }

  // axe-core, every rule it runs by default and the size of what a finger must hit (WCAG 2.2, 2.5.8). A finding is named by
  // its rule and the HTML of its element, never by its place.
  const audit = page => page.evaluate(async () => {
    const found = await window.axe.run(document, { resultTypes: ['violations'], rules: { 'target-size': { enabled: true } } });
    return {
      rules: found.passes.length + found.violations.length,
      violations: found.violations.flatMap(v => v.nodes.map(node => ({ rule: v.id, impact: v.impact, help: v.help, html: node.html.replace(/\s+/g, ' ').slice(0, 160) }))),
    };
  });
  const finding = v => `${v.rule}: ${v.html}`;

  // Enter on the second title of the accordion, on a page of its own: what the key did, and where the focus is after it.
  async function operate(url, viewport) {
    const { context, page } = await open(url, viewport);
    const on = () => page.evaluate(() => ({ text: (document.activeElement?.innerText ?? '').trim().slice(0, 40), expanded: document.activeElement?.getAttribute('aria-expanded') ?? null }));
    let before = await on();
    for (let n = 0; n < 40 && before.text !== 'Question two'; n++) {
      await page.evaluate(() => { window.e2eWas = document.activeElement; });
      await page.keyboard.press('Tab');
      await until(page, 500, () => document.activeElement !== window.e2eWas);
      before = await on();
    }
    await page.keyboard.press('Enter');
    await until(page, 3000, () => document.activeElement?.getAttribute('aria-expanded') === 'true');
    const after = { before, after: await on(), shown: await page.evaluate(() => [...document.querySelectorAll('.uk-accordion-content')].map(c => c.checkVisibility() && c.getBoundingClientRect().height > 0)) };
    await context.close();
    return after;
  }

  for (const [size, viewport] of Object.entries(sizes)) {
    const seen = {};
    for (const name of ['plain', 'walk']) {
      const { context, page, errors } = await open(config[name], viewport);
      const shape = await outline(page);
      const { stops, end } = await walk(page);
      const found = await audit(page);
      await context.close();
      seen[name] = { ...shape, stops, violations: found.violations };
      const title = `${size}, the page ${name === 'plain' ? 'without' : 'with'} conditions`;
      check(`${title}: axe looked at the page`, found.rules > 0, found.rules);
      check(`${title}: the walk with Tab has an end, nothing holds the focus`, end === '' && stops.length > 0, end || 'no element takes the focus');
      check(`${title}: every stop of the Tab key can be seen`, stops.every(s => s.visible), stops.filter(s => !s.visible).map(what));
      check(`${title}: no script error`, errors.length === 0, errors);
    }
    const { plain, walk: page } = seen;
    const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
    // Without these the comparison below could compare two empty pages.
    check(`${size}: the shown elements are there`, ['Both link', 'Either button', 'Question two', 'Last link'].every(text => page.stops.some(s => s.name.toLowerCase() === text.toLowerCase())) && page.headings.includes('2 Shown section') && page.headings.includes('3 Third card'), { headings: page.headings, stops: page.stops.map(what) });
    check(`${size}: a hidden element leaves nothing behind`, page.left.length === 0, page.left);
    check(`${size}: the same text in the same order`, page.text === plain.text, { plain: plain.text.slice(0, 400), walk: page.text.slice(0, 400) });
    check(`${size}: the same headings in the same order`, same(page.headings, plain.headings), { plain: plain.headings, walk: page.headings });
    check(`${size}: the same elements with the same classes`, page.tree === plain.tree, { 'first other one': page.tree.split('\n').find((el, n) => el !== plain.tree.split('\n')[n]) ?? 'fewer' });
    check(`${size}: Tab stops at the same elements in the same order`, same(page.stops.map(what), plain.stops.map(what)), { plain: plain.stops.map(what), walk: page.stops.map(what) });
    const looks = page.stops.filter((s, n) => !same(s, plain.stops[n]));
    check(`${size}: every stop is the same for assistive technology and shows the focus the same way`, page.stops.length === plain.stops.length && looks.length === 0, looks.slice(0, 3));
    const more = page.violations.filter(v => !plain.violations.some(w => finding(w) === finding(v)));
    check(`${size}: axe finds nothing more with conditions`, more.length === 0, more.map(v => `${v.rule} (${v.impact}): ${v.html}`));
    check(`${size}: axe finds nothing less either, and as often`, page.violations.length === plain.violations.length, { plain: plain.violations.map(finding), walk: page.violations.map(finding) });
    const rules = {};
    for (const v of plain.violations) rules[v.rule] = { ...v, times: (rules[v.rule]?.times ?? 0) + 1 };
    for (const v of Object.values(rules)) notes.push(`${size}, on both pages, the theme's or the content's: axe, ${v.rule} (${v.impact}), ${v.times} times: ${v.help}`);

    const keys = { plain: await operate(config.plain, viewport), walk: await operate(config.walk, viewport) };
    check(`${size}: Enter opens the second title of the accordion on the page without conditions`, keys.plain.before.expanded === 'false' && keys.plain.after.expanded === 'true' && keys.plain.after.text === 'Question two', keys.plain);
    check(`${size}: Enter does the same with conditions, and the focus stays`, same(keys.walk, keys.plain), keys);
  }
  return { results, notes };
}
