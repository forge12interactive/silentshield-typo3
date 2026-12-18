// E2E: EXT:form-Kontaktformular einer echten TYPO3-Instanz gegen die API-ATTRAPPE (Tests/Fixtures/ApiStub/router.php).
// Die Attrappe ersetzt auch das Widget: ihr client.js setzt behavior_nonce aus dem Fragment der Seite
// (#nonce=bot-… / #nonce=none), ohne Fragment "human-…". Belegt wird damit die Einbindung (Skript lädt unter
// aktiver CSP mit Nonce) und die Serverprüfung samt Ablehnung — NICHT die Erkennung des echten Widgets.
//
// E2E_MODE (enforce|observe) und E2E_FAILURE_MODE (open|closed) müssen zu der Einstellung passen, mit der der
// TYPO3-Server gestartet wurde (run-e2e.sh setzt beides).
import { test, expect } from '@playwright/test';

const BASE = process.env.E2E_BASE_URL || 'http://127.0.0.1:8090';
const STUB = process.env.E2E_STUB_URL || 'http://127.0.0.1:8099';
const MODE = process.env.E2E_MODE || 'enforce';
const FAILURE_MODE = process.env.E2E_FAILURE_MODE || 'open';
const STUB_DOWN = process.env.E2E_STUB_DOWN === '1';

const THANK_YOU = 'E2E-THANK-YOU';
const MSG_REJECTED = 'could not be verified as coming from a person';
const MSG_NO_NONCE = 'spam protection could not run';
const MSG_UNAVAILABLE = 'temporarily unavailable';

async function resetCalls(request) {
  await request.delete(`${STUB}/stub/calls`);
}

async function calls(request) {
  return (await request.get(`${STUB}/stub/calls`)).json();
}

// Öffnet die Seite, wartet auf das (Ersatz-)Widget und sendet ab. Sammelt CSP-Verstöße der Seite.
async function submit(page, fragment) {
  const violations = [];
  page.on('console', (msg) => {
    if (/Content Security Policy|Refused to (load|execute|connect)/i.test(msg.text())) violations.push(msg.text());
  });
  await page.goto(`${BASE}/${fragment ? `#${fragment}` : ''}`);
  await page.waitForFunction(() => window.__silentshieldStubLoaded === true);
  await page.fill('input[name="tx_form_formframework[contact-1][name]"]', 'E2E Person');
  await Promise.all([page.waitForLoadState('load'), page.click('button[type="submit"], input[type="submit"]')]);
  await page.waitForLoadState('domcontentloaded');
  return { body: await page.locator('body').innerText(), violations };
}

// 🔴 API-Ausfall (DDoS, Wartung): die Attrappe ist AUS. client.js lädt nicht, das Formular geht ohne Nonce ab
// (beim echten Widget gibt dessen Failopen das Formular nach 8 s frei). Mit fail-open muss die Absendung durchgehen,
// sonst wären bei jedem Ausfall alle Formulare des Kunden tot; mit fail-closed wird sie abgewiesen.
test.describe(`API down (stub stopped), mode ${MODE}, failure ${FAILURE_MODE}`, () => {
  test.skip(!STUB_DOWN, 'only with E2E_STUB_DOWN=1');

  test(`no nonce while the API is unreachable: ${FAILURE_MODE === 'closed' && MODE === 'enforce' ? 'rejected' : 'let through'}`, async ({ page }) => {
    await page.goto(`${BASE}/`);
    await page.fill('input[name="tx_form_formframework[contact-1][name]"]', 'E2E Person');
    await expect(page.locator('input[name="behavior_nonce"]')).toHaveCount(0);
    await Promise.all([page.waitForLoadState('load'), page.click('button[type="submit"]')]);
    const body = await page.locator('body').innerText();
    if (FAILURE_MODE === 'closed' && MODE === 'enforce') {
      // fail-closed ohne Nonce: abgewiesen, ohne den Dienst zu fragen.
      expect(body).toContain(MSG_NO_NONCE);
      expect(body).not.toContain(THANK_YOU);
    } else {
      expect(body).toContain(THANK_YOU);
    }
  });
});

test.describe(`EXT:form with SilentShield (mode ${MODE}, failure ${FAILURE_MODE})`, () => {
  test.skip(STUB_DOWN, 'needs the API stub');
  test.beforeEach(async ({ request }) => resetCalls(request));

  test('widget script loads under the active CSP with a nonce, no violations', async ({ page }) => {
    const response = await page.goto(`${BASE}/`);
    const csp = response.headers()['content-security-policy'] || '';
    expect(csp).toContain(STUB);
    const script = page.locator('script[src*="/client.js?k="]');
    await expect(script).toHaveCount(1);
    // Browser verbergen das nonce-Attribut nach dem Laden (nonce hiding); die Eigenschaft behält den Wert.
    expect(await script.evaluate((el) => el.nonce)).toBeTruthy();
    expect(await script.getAttribute('crossorigin')).toBe('anonymous');
    expect(await script.getAttribute('referrerpolicy')).toBe('origin');
    await page.waitForFunction(() => window.__silentshieldStubLoaded === true);
    await expect(page.locator('input[name="behavior_nonce"]')).toHaveValue('human-e2e');
  });

  test('human passes', async ({ page, request }) => {
    const { body, violations } = await submit(page, '');
    expect(body).toContain(THANK_YOU);
    expect(violations).toEqual([]);
    expect(await calls(request)).toEqual(['human-e2e']);
  });

  for (const nonce of ['bot-e2e', 'suspicious-e2e']) {
    test(`verdict ${nonce.split('-')[0]}: ${MODE === 'enforce' ? 'rejected' : 'let through (observe)'}`, async ({ page, request }) => {
      const { body } = await submit(page, `nonce=${nonce}`);
      if (MODE === 'enforce') {
        expect(body).toContain(MSG_REJECTED);
        expect(body).not.toContain(THANK_YOU);
      } else {
        expect(body).toContain(THANK_YOU);
      }
      expect(await calls(request)).toEqual([nonce]);
    });
  }

  // Ohne Nonce wird der Dienst trotzdem gefragt (leere Nonce); er antwortet 400 mit Urteil → Widget umgangen.
  test(`missing nonce, service answers: ${MODE === 'enforce' ? 'rejected' : 'let through'}`, async ({ page, request }) => {
    const { body } = await submit(page, 'nonce=none');
    if (MODE === 'enforce') {
      expect(body).toContain(MSG_NO_NONCE);
      expect(body).not.toContain(THANK_YOU);
    } else {
      expect(body).toContain(THANK_YOU);
    }
    // fail-closed weist ohne Nonce ohnehin ab — dann ohne Aufruf.
    expect(await calls(request)).toEqual(MODE === 'enforce' && FAILURE_MODE === 'closed' ? [] : ['']);
  });

  test(`service outage (503): ${MODE === 'enforce' && FAILURE_MODE === 'closed' ? 'rejected' : 'let through'}`, async ({ page, request }) => {
    const { body } = await submit(page, 'nonce=outage-e2e');
    if (MODE === 'enforce' && FAILURE_MODE === 'closed') {
      expect(body).toContain(MSG_UNAVAILABLE);
      expect(body).not.toContain(THANK_YOU);
    } else {
      expect(body).toContain(THANK_YOU);
    }
    expect(await calls(request)).toEqual(['outage-e2e']);
  });

  // 🔴 SIL-2747: der Angreifer hat den Rate-Topf des Schlüssels mit Absendungen gefüllt, der Dienst antwortet jedem
  // Aufruf 429 rate_limited. Das ist KEIN Ausfall: im Modus „durchsetzen“ abgewiesen, auch bei fail-open.
  for (const fragment of ['nonce=none', 'nonce=forged-e2e', 'nonce=human-e2e']) {
    test(`API rate-limited (429), ${fragment}: ${MODE === 'enforce' ? 'rejected, even with fail-open' : 'let through (observe)'}`, async ({ page, request }) => {
      await request.post(`${STUB}/stub/rate-limit`);
      try {
        const { body } = await submit(page, fragment);
        if (MODE === 'enforce') {
          expect(body).not.toContain(THANK_YOU);
          expect(body).toContain(fragment === 'nonce=none' && FAILURE_MODE === 'closed' ? MSG_NO_NONCE : MSG_UNAVAILABLE);
        } else {
          expect(body).toContain(THANK_YOU);
        }
      } finally {
        await request.delete(`${STUB}/stub/rate-limit`);
      }
    });
  }

  // Ein Bot, der das Formular ohne Browser absendet: holt die Seite, übernimmt die EXT:form-Felder, setzt eine
  // erfundene Nonce. Im Modus „durchsetzen“ muss der Server ablehnen.
  test('scripted POST with a forged nonce', async ({ request }) => {
    const html = await (await request.get(`${BASE}/`)).text();
    const action = html.match(/<form[^>]+action="([^"]+)"/)[1].replace(/&amp;/g, '&');
    const fields = {};
    for (const m of html.matchAll(/<input[^>]*type="hidden"[^>]*name="([^"]+)"[^>]*value="([^"]*)"/g)) fields[m[1]] = m[2].replace(/&quot;/g, '"').replace(/&amp;/g, '&');
    fields['tx_form_formframework[contact-1][name]'] = 'Bot';
    fields.behavior_nonce = 'forged-nonce';
    fields['tx_form_formframework[contact-1][__currentPage]'] = '1';
    const answer = await (await request.post(`${BASE}${action}`, { form: fields })).text();
    if (MODE === 'enforce') {
      expect(answer).toContain(MSG_REJECTED);
      expect(answer).not.toContain(THANK_YOU);
    } else {
      expect(answer).toContain(THANK_YOU);
    }
    expect(await calls(request)).toEqual(['forged-nonce']);
  });
});
