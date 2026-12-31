// The plugin's fields in an element's Advanced tab, for someone who works with the keyboard or a screen reader. YOOtheme draws
// them from what the plugin describes, with its own field types; the plugin answers for this: every list and text field has a
// name a screen reader can say, Tab goes through all of them in their order, and conditions can be set without a mouse.
// YOOtheme's own, on its own Display Condition too, and so told, not judged: its colours, where the focus goes when its list
// of fields closes. Not looked at: the link that opens that list says the field it holds ("None"), not what it is for.
// The page has a headline with four conditions and a text with YOOtheme's own one (a11y.sh). browser.js has config, until, signIn.
async page => {
  const results = [], notes = [], errors = [];
  const check = (name, pass, detail = '') => results.push({ name: `panel: ${name}`, pass: !!pass, detail: pass ? '' : JSON.stringify(detail).slice(0, 900) });
  const agent = await page.evaluate(() => navigator.userAgent);
  check(`runs in ${config.browser}`, (/Firefox\//.test(agent) ? 'firefox' : /Chrome\//.test(agent) ? 'chrome' : 'webkit') === config.browser, agent);
  page.on('pageerror', error => errors.push(error.message));
  const heading = text => page.getByRole('heading', { name: text, exact: true });
  const news = page.getByText("What's New in YOOtheme Pro"); // greets the first visit of a new site
  await page.addLocatorHandler(news, async () => { await page.keyboard.press('Escape'); await news.waitFor({ state: 'hidden' }); });

  await signIn(page);

  // The Advanced tab of an element; window.e2ePanel is the part that holds the plugin's fields.
  async function open(element) {
    await page.goto(config.editor);
    await page.getByRole('link', { name: 'Pages', exact: true }).click();
    await page.getByRole('button', { name: 'Builder', exact: true }).click();
    const link = page.getByText(element, { exact: true }).last();
    await link.waitFor();
    await link.evaluate(el => new Promise(done => { // the panel slides in: until its place is the same for 300 ms
      let place = '', since = 0;
      const look = now => {
        const { x, y } = el.getBoundingClientRect();
        if (`${x} ${y}` !== place) [place, since] = [`${x} ${y}`, now];
        if (now - since > 300) done(); else requestAnimationFrame(look);
      };
      requestAnimationFrame(look);
    }));
    const box = await link.boundingBox();
    await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
    await page.getByRole('link', { name: 'Advanced', exact: true }).click();
    await heading('Display Condition 2').waitFor();
    await page.evaluate(() => {
      window.e2ePanel = [...document.querySelectorAll('h3')].find(h => h.textContent.trim() === 'Display Condition 2').closest('.yo-sidebar-fields');
    });
  }

  // The plugin's controls that are there, in the order of the page, with the name a screen reader says.
  const controls = () => page.evaluate(() => {
    const clean = text => (text ?? '').trim().replace(/\s+/g, ' ');
    const said = el => clean(el.getAttribute('aria-labelledby')?.split(/\s+/).map(id => document.getElementById(id)?.textContent ?? '').join(' '))
      || clean(el.getAttribute('aria-label')) || clean(el.id && document.querySelector(`label[for="${el.id}"]`)?.textContent) || clean(el.closest('label')?.textContent)
      || clean(el.localName === 'a' ? el.textContent : '') || clean(el.getAttribute('title'));
    // UIkit takes the title of a control away while its tooltip shows, so also while it has the focus: the name is the one before.
    const names = window.e2eNames ??= new Map();
    window.e2eName = el => { const name = said(el) || names.get(el) || ''; names.set(el, name); return name; };
    return [...window.e2ePanel.querySelectorAll('a[href], button, input, select, textarea')].filter(el => el.checkVisibility()).map(el => ({ tag: el.localName, name: window.e2eName(el), value: el.value ?? '' }));
  });
  const brief = list => list.map(c => `${c.tag} "${c.name.replace(/^Title - .*/, 'Title')}"`); // the group after it differs from CMS to CMS
  const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
  // Which of those controls has the focus, and how it looks; null when it is somewhere else.
  const focused = () => page.evaluate(() => {
    const el = document.activeElement;
    if (!el || !window.e2ePanel.contains(el)) return null;
    window.e2eLook ??= e => { const s = getComputedStyle(e); return [s.outlineStyle, s.outlineWidth, s.outlineColor, s.borderTopColor, s.boxShadow, s.backgroundColor, s.color, s.textDecorationLine].join(' '); };
    (window.e2eStops ??= []).push(el);
    return { tag: el.localName, name: window.e2eName(el), value: el.value ?? '', look: window.e2eLook(el) };
  });
  const press = async key => { // and wait until the focus has moved: Firefox does that a moment after the key
    await page.evaluate(() => { window.e2eWas = document.activeElement; });
    await page.keyboard.press(key);
    await until(page, 1000, () => document.activeElement !== window.e2eWas);
  };
  // Tab until the focus is on the control that fits, 25 times at most.
  async function reach(test, what) {
    for (let n = 0; n < 25; n++) {
      const on = await focused();
      if (on && test(on)) return on;
      await press('Tab');
    }
    throw new Error(`FAIL panel: Tab does not reach ${what}, the focus is on ${JSON.stringify(await focused())}`);
  }

  // 1. Four conditions: every control has a name, and Tab goes through all of them in their order.
  await open('Headline');
  const now = await controls();
  const choice = ['a "Title"', 'a "Edit"'];
  const wanted = [...choice, 'select "Display Condition 2: Condition"', 'input "Value"', 'select "Combine Conditions"',
    ...choice, 'select "Display Condition 3: Condition"', 'input "Value"', ...choice, 'select "Display Condition 4: Condition"', 'input "Value"'];
  check('every control has a name that a screen reader says, and no two lists have the same', same(brief(now), wanted), { now: brief(now), wanted });
  check('the controls show what is stored', same(now.filter(c => c.tag !== 'a').map(c => c.value), ['^=', 'A', 'any', '$=', 'B', '~=', 'C']), now.map(c => c.value));
  await page.evaluate(() => [...window.e2ePanel.querySelectorAll('a[href]')].find(a => a.checkVisibility()).focus());
  const stops = [];
  for (let stop = await focused(); stop && stops.length < 30; stop = await focused()) { stops.push(stop); await press('Tab'); }
  check('Tab goes through all of them in their order and leaves them at the end', same(brief(stops), brief(now)), { now: brief(stops), wanted: brief(now) });
  // The look of the focus is YOOtheme's: a control on which it does not show is told, not judged.
  await page.evaluate(() => document.activeElement?.blur());
  const unseen = await page.evaluate(looks => new Promise(done => setTimeout(() => done((window.e2eStops ?? []).map((el, n) => window.e2eLook(el) === looks[n] ? el.localName : '')), 400)), stops.map(s => s.look)); // a colour takes a moment to fade
  if (unseen.some(Boolean)) notes.push(`YOOtheme's editor shows no focus on ${unseen.filter(Boolean).length} of the ${stops.length} controls: ${[...new Set(unseen.filter(Boolean))].join(', ')}`);

  // 2. axe-core on the plugin's fields and on nothing else: the editor around them is YOOtheme's.
  await page.addScriptTag({ path: 'axe.min.js' });
  const found = await page.evaluate(async () => {
    const result = await window.axe.run(window.e2ePanel, { resultTypes: ['violations'] });
    return { rules: result.passes.length + result.violations.length, all: result.violations.flatMap(v => v.nodes.map(n => ({ rule: v.id, text: `${v.id} (${v.impact}): ${n.html.replace(/\s+/g, ' ').slice(0, 160)}` }))) };
  });
  const colours = found.all.filter(f => ['color-contrast', 'link-in-text-block'].includes(f.rule)), other = found.all.filter(f => !colours.includes(f));
  check('axe-core looked at the fields', found.rules > 5, found.rules);
  check('axe-core finds nothing in the fields but YOOtheme\'s colours', other.length === 0, other.map(f => f.text));
  if (colours.length) notes.push(`axe-core on YOOtheme's colours, the plugin sets none: ${colours.length} times, the first ${colours[0].text}`);

  // 3. A second condition with the keyboard alone, on an element that has only YOOtheme's own.
  async function setOne() {
    await open('Text');
    check('an element with one condition is offered the second and no more', same(brief(await controls()), ['a "None"']), brief(await controls()));
    await page.evaluate(() => [...window.e2ePanel.querySelectorAll('a[href]')].find(a => a.checkVisibility()).focus());
    await page.keyboard.press('Enter');
    const list = page.locator('.yo-dropdown');
    await list.getByRole('link', { name: 'Title', exact: true }).waitFor();
    const inside = () => page.evaluate(() => { const el = document.activeElement; return el?.closest('.yo-dropdown') ? el.textContent.trim() || el.type : null; });
    check('Enter opens the list of fields and puts the focus into it', await until(page, 3000, () => document.activeElement?.closest('.yo-dropdown')), await inside());
    for (let n = 0; n < 10 && await inside() !== 'Title'; n++) await press('Tab');
    check('Tab reaches the field "Title" in the list', await inside() === 'Title', await inside());
    await page.keyboard.press('Enter');
    await list.waitFor({ state: 'hidden' });
    await heading('Display Condition 3').waitFor();
    if (await page.evaluate(() => document.activeElement === document.body)) notes.push('YOOtheme\'s list of fields closes and leaves the focus on nothing: the next Tab starts somewhere else');
    // A list closed again: its options by their first letters, as a keyboard user does.
    const choose = async (name, text, value) => {
      await reach(on => on.tag === 'select' && on.name === name, `the list "${name}"`);
      await page.keyboard.type(text);
      await until(page, 3000, value => document.activeElement.value === value, value);
    };
    await choose('Display Condition 2: Condition', 'Ends', '$=');
    await reach(on => on.name === 'Value', 'the value');
    await page.keyboard.type('XT');
    await choose('Combine Conditions', 'Any', 'any');
    const set = await controls();
    check('a second condition can be set with the keyboard alone', same(set.map(c => [c.name.replace(/^Title - .*/, 'Title'), c.value]),
      [['Title', ''], ['Edit', ''], ['Display Condition 2: Condition', '$='], ['Value', 'XT'], ['Combine Conditions', 'any'], ['None', '']]), set);
  }
  // Each step needs the one before. The first that fails ends this part, and what was found above is still told.
  await setOne().catch(error => check('a second condition can be set with the keyboard alone', false, error.message));
  check('no script error', errors.length === 0, errors);
  return { results, notes };
}
