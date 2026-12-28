// Playwright steps for editor.sh, which replaces __CONFIG__. Uses the editor like a person would, then checks the public page.
async page => {
  const { login, editor, publicUrl } = __CONFIG__;
  const done = [];
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  const check = (name, ok, detail = '') => {
    if (!ok) throw new Error(`FAIL ${name} ${detail}`);
    done.push(name);
  };
  const label = text => page.getByRole('heading', { name: text, exact: true });
  const shown = async () => {
    const html = await (await page.request.get(publicUrl)).text();
    const main = html.slice(html.indexOf('<main'), html.indexOf('</main>'));
    return ['Team wins the cup', 'Team loses at home', 'First Team news', 'New stadium lights', 'New coach', 'Open day', 'Summer camp', 'Ticket prices']
      .filter(title => main.includes(title)).length;
  };
  const save = async () => {
    await page.getByText('Save Layout', { exact: true }).click();
    await page.getByText('Save Layout', { exact: true }).waitFor({ state: 'hidden' });
  };
  // The builder lays a link over the label of each element, so Playwright's own click calls the label covered.
  const press = async locator => {
    await locator.waitFor();
    await page.waitForTimeout(800); // the panel slides in
    const box = await locator.boundingBox();
    await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
  };
  const open = async element => {
    await page.goto(editor);
    await page.getByRole('link', { name: 'Pages', exact: true }).click();
    await page.getByRole('button', { name: 'Builder', exact: true }).click();
    await press(page.getByText(element, { exact: true }).last());
    await page.getByRole('link', { name: 'Advanced', exact: true }).click();
    await label('Display Condition').waitFor();
  };

  // A new site greets the first visit to the editor with a "What's New" window.
  const news = page.getByText("What's New in YOOtheme Pro");
  await page.addLocatorHandler(news, async () => {
    await page.keyboard.press('Escape');
    await news.waitFor({ state: 'hidden' });
  });

  await page.goto(login.url);
  await page.locator(login.user).fill('admin');
  await page.locator(login.password).fill('yootheme-local-123');
  await page.locator(login.submit).click();
  await page.waitForLoadState('networkidle');

  await open('Headline');
  check('public page before: YOOtheme\'s condition only', await shown() === 3, await shown());
  check('second condition offered, third not yet', await label('Display Condition 2').isVisible() && !await label('Display Condition 3').isVisible());

  const second = page.locator('a.uk-select, .yo-select-options a').filter({ hasText: 'None', visible: true }).last();
  await second.click();
  await page.locator('.yo-dropdown, .uk-dropdown, .uk-drop').getByRole('link', { name: 'Title', exact: true }).filter({ visible: true }).last().click();
  await label('Combine Conditions').waitFor();
  check('third condition offered', await label('Display Condition 3').isVisible());
  await page.locator('select').filter({ hasText: 'Any condition can match (OR)', visible: true }).selectOption({ label: 'Any condition can match (OR)' });
  await page.locator('select').filter({ hasText: 'Ends with', visible: true }).last().selectOption({ label: 'Ends with' });
  await page.getByRole('textbox', { name: 'Value' }).filter({ visible: true }).last().fill('s');
  await page.frameLocator('iframe').last().getByText('Ticket prices').waitFor();
  check('live preview shows the new match', true);
  await save();
  check('public page: OR applies', await shown() === 5, await shown());

  await open('Headline');
  check('conditions are there after a reload', await page.getByRole('textbox', { name: 'Value' }).filter({ visible: true }).last().inputValue() === 's'
    && await page.locator('select').filter({ hasText: 'Any condition can match (OR)', visible: true }).inputValue() !== '');

  await page.getByRole('button', { name: 'Select Element' }).click();
  await press(page.locator('.uk-modal').getByText('Text', { exact: true }).last());
  await save();
  check('public page: OR survives the change into Text', await shown() === 5, await shown());

  await open('Text');
  await page.getByText('Show element only if dynamic content is empty').click();
  await label('Display Condition 2').waitFor({ state: 'hidden' });
  check('only-if-empty hides the extra conditions', true);
  check('no JavaScript errors', errors.length === 0, errors.join(' | '));

  return done;
}
