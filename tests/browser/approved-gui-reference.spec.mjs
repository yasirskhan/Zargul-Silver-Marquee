import { test, expect } from '@playwright/test';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';

/*
 * Screenshot the ACTUAL approved 2026-11-15 mock, never a recreation.
 * This is the immutable design reference. Separate authenticated tests capture
 * the live application. Different real and illustrative data make raw pixel
 * equality misleading, so screenshot pairs require human visual acceptance.
 */
const PUBLIC = ['home', 'halls', 'packages', 'services', 'gallery', 'about',
  'contact', 'booking', 'status', 'privacy', 'terms'];
const VENUE = ['dashboard', 'search', 'calendar', 'newBooking', 'proposals',
  'reservations', 'publicBookings', 'enquiries', 'planning', 'events', 'finance',
  'historical', 'inventory', 'approvals', 'staff', 'audit', 'programs', 'pricing',
  'photos', 'website', 'licensing', 'support', 'setup', 'installation', 'login',
  'paymentMethods', 'approvalSettings', 'telegramSettings', 'securitySettings',
  'emailSettings'];
const CENTRAL = ['dashboard', 'customers', 'installations', 'licenses',
  'licenseQueue', 'plans', 'billing', 'vendorInvoices', 'paymentEvidence',
  'support', 'staff', 'team', 'audit', 'designer', 'login'];
const SCREENS = [
  ...PUBLIC.map(name => ['public', name]),
  ...VENUE.map(name => ['venue', name]),
  ...CENTRAL.map(name => ['central', name]),
  ['install', 'start'],
  ...Array.from({length:9},(_,i)=>['setup-steps','step-'+(i+2)]),
];
const WIDTHS = [1280, 768, 360];
const ROOT = 'test-results/gui-parity/approved-mock';

test('approved mock visual reference: public, VenueDesk, Central and installer at three widths', async ({ page }) => {
  test.setTimeout(240_000);
  const results = [];
  await mkdir(ROOT, { recursive: true });
  for (const [area, name] of SCREENS) {
    for (const width of WIDTHS) {
      await page.setViewportSize({ width, height: 900 });
      // Set the mock's own first-run state without changing its approved
      // source. Otherwise installed-only guards silently capture dashboard
      // for login/setup, and the scenario chooser is mistaken for installer.
      await page.goto('/docs/approved-gui-mock/dist/index.html#install/demo');
      const setupStep = area==='setup-steps' ? Number(name.slice(5))-1
        : area==='venue'&&name==='setup' ? 0 : null;
      await page.evaluate(({area,name,setupStep})=>{
        resetInstall(area==='install'||setupStep!==null?'fresh':'installed',
          !(area==='venue'&&name==='login'));
        if(setupStep!==null){
          installState.stage=5;
          installState.venueStep=setupStep;
        }
      },{area,name,setupStep});
      if(setupStep!==null) await page.evaluate(step=>{
        setupStep=step;
        persistInstall();
      },setupStep);
      const expectedRoute=setupStep!==null?'install/start':area+'/'+name;
      const response = await page.goto(
        '/docs/approved-gui-mock/dist/index.html#' + expectedRoute,
        { waitUntil: 'load' },
      );
      // Chromium returns null for a same-document URL/hash navigation
      // when the previous viewport already loaded this exact mock route.
      // Verify the loaded file path rather than fabricating an HTTP response.
      if (response) {
        expect(response.status(), 'approved mock file: ' + area + '/' + name).toBe(200);
      }
      expect(new URL(page.url()).pathname).toBe('/docs/approved-gui-mock/dist/index.html');
      await expect(page.locator('#app > *').first()).toBeVisible();
      await page.evaluate(() => document.fonts.ready);
      const details = await page.evaluate(() => {
        const visible = el => {
          const b = el.getBoundingClientRect();
          const style = getComputedStyle(el);
          return b.width > 0 && b.height > 0
            && style.visibility !== 'hidden' && style.display !== 'none';
        };
        const names = selector => [...document.querySelectorAll(selector)]
          .filter(visible).map(el => ({
            tag: el.tagName.toLowerCase(),
            name: (el.getAttribute('aria-label')
              || el.innerText || el.getAttribute('placeholder') || el.name || '')
              .trim().slice(0, 110),
            type: el.getAttribute('type') || null,
          }));
        const measured = selector => {
          const el = document.querySelector(selector);
          if (!el) return null;
          const computed = getComputedStyle(el);
          return {
            background: computed.backgroundColor,
            text: computed.color,
            radius: computed.borderRadius,
            height: Math.round(el.getBoundingClientRect().height),
          };
        };
        return {
          appearance: {
            body: measured('body'),
            header: measured('.publichead,.topbar,.prototypebar'),
            sidebar: measured('.sidebar'),
            card: measured('.card,.metric,section[aria-label]'),
            button: measured('button.btn.gold,button.btn.primary,button'),
            field: measured('input:not([type=hidden]),select,textarea'),
          },
          resolvedRoute: location.hash.replace(/^#/, ''),
          heading: document.querySelector('main h1, .content h1, .public h1, h1')
            ?.innerText.trim().slice(0, 130) || null,
          controls: names('button, input:not([type=hidden]), select, textarea'),
          links: names('a[href]'),
          horizontalOverflow: document.documentElement.scrollWidth > innerWidth + 1,
          pageTitle: document.title,
        };
      });
      const directory = path.join(ROOT, area);
      await mkdir(directory, { recursive: true });
      const filename = path.join(directory, name + '-' + width + '.png');
      await page.screenshot({ path: filename, animations: 'disabled', fullPage: false });
      results.push({ area, screen: name, width, screenshot: filename,
        routeMatches: details.resolvedRoute === expectedRoute,
        referenceState: setupStep!==null?'first-run venue step '+(setupStep+1)
          : area==='venue'&&name==='login'?'installed and signed out'
          : area==='install'?'new server':'installed and signed in', ...details });
    }
  }
  await writeFile(path.join(ROOT, 'manifest.json'),
    JSON.stringify({
      reference: 'docs/approved-gui-mock/dist',
      snapshot: '2026-11-15',
      widths: WIDTHS,
      screens: SCREENS.length,
      captures: results.length,
      items: results,
    }, null, 2));
  expect(results).toHaveLength(SCREENS.length * WIDTHS.length);
});
