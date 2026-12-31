// Around every browser script of this folder: lib.sh puts the script and its settings where the two names in capitals stand.
// The script can use what is here: config, lost, signIn, until. It answers {results: [{name, pass, detail}], notes: []}.
async page => {
  const config = __CONFIG__;
  // Chrome gives up every request that still waits for a connection (net::ERR_NETWORK_CHANGED) when a network address appears or
  // disappears on this machine, and one does whenever any Docker container starts or stops. A page that lost a file of the lab
  // this way proves nothing, pass or fail: that run is void and is repeated. No other failure is repeated.
  const dropped = [];
  const lost = request => { // a script that opens a context of its own listens there too
    if (request.failure()?.errorText === 'net::ERR_NETWORK_CHANGED' && request.url().startsWith('http://localhost:')) dropped.push(request.url());
  };
  page.context().on('requestfailed', lost);
  const until = (page, timeout, test, value) => page.waitForFunction(test, value, { timeout, polling: 50 }).then(() => true, () => false);

  // WordPress puts the focus into the user field 200 ms after its login page was read. A fill that is under way at that moment
  // types into that field, and the form, with an empty password, is not sent. So: fill until both fields hold their text. Then
  // wait for a page without the form: after a redirect "load" can still mean the old page in WebKit.
  const signIn = async page => {
    const { url, user, password, submit } = config.login;
    const values = [[user, 'admin'], [password, 'yootheme-local-123']];
    await page.context().clearCookies(); // a run that is repeated is still signed in, and then there is no form
    await page.goto(url, { timeout: 60000 });
    for (let filled = false, tries = 0; !filled && tries < 5; tries++) {
      for (const [field, text] of values) await page.fill(field, text);
      filled = await page.evaluate(values => values.every(([field, text]) => document.querySelector(field)?.value === text), values);
    }
    await page.click(submit);
    if (!await until(page, 30000, button => !document.querySelector(button) && document.readyState !== 'loading', submit)) throw new Error('FAIL nobody is signed in');
  };

  const script = __SCRIPT__;
  let answer, error;
  try { answer = await script(page); } catch (thrown) { error = thrown; }
  if (dropped.length) throw new Error(`NETWORK CHANGED: Chrome dropped ${dropped.length} requests, the first ${dropped[0]}`);
  if (error) throw error;
  return JSON.stringify(answer);
}
