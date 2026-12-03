import { test, expect } from '@playwright/test';
import { inventoryLogin } from './inventory-auth.mjs';
import { execFileSync } from 'node:child_process';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';

/**
 * Real application captures paired with tests/browser/approved-gui-reference.spec.mjs.
 * Screenshot/controls evidence is NOT a claim of pixel-perfect identity.
 * A visible page and no horizontal overflow are basic gates; all screenshot
 * differences must still be reviewed against the approved reference.
 */
const OWNER = {
  email: 'browser-e2e-inventory-owner-c@example.test',
  password: 'synthetic-inventory-owner-c-only',
  secret: 'KRSXG5AUMVZWK4TT',
};
const ROOT = 'test-results/gui-parity/live';
const WIDTHS = [1280, 768, 360];
const PUBLIC = [
  ['home', '/'], ['halls', '/halls'], ['packages', '/packages'],
  ['services', '/services'], ['gallery', '/gallery'], ['about', '/about'],
  ['contact', '/contact'], ['booking', '/book'],
  // Private status requires a token. The real three-width capture comes from
  // zzz-public-booking.spec.mjs after an actually confirmed booking.
  ['privacy', '/privacy'], ['terms', '/terms'],
];
// Names are approved mock route keys. Real routes are resolved server-side and
// are never replaced by synthetic prototype actions.
const VENUE = [
  ['dashboard', '/admin/overview'],
  ['search', '/admin/internal-search'],
  ['calendar', '/admin/hall-calendar'],
  ['newBooking', '/admin/booking-proposals'],
  ['proposals', '/admin/booking-proposals'],
  ['reservations', '/admin/reservations'],
  ['publicBookings', '/admin/public-bookings'],
  ['enquiries', '/admin/enquiries'],
  ['planning', '/admin/operations-planning'],
  ['events', '/admin/event-operations'],
  ['finance', '/admin/finance-review'],
  ['historical', '/admin/historical-invoices'],
  ['inventory', '/admin/hall-inventory'],
  ['approvals', '/admin/approval-center'],
  ['staff', '/admin/staff-management'],
  ['audit', '/admin/audit-history'],
  ['programs', '/admin/hall-programs'],
  ['pricing', '/admin/guest-pricing'],
  ['photos', '/admin/hall-photos'],
  ['website', '/admin/website'],
  ['licensing', '/admin/licensing'],
  ['support', '/admin/hafzatech-support'],
  ['installation', '/admin/installation-setup'],
  ['paymentMethods', '/admin/payment-settings'],
  ['approvalSettings', '/admin/approval-settings'],
  ['telegramSettings', '/admin/telegram-settings'],
  ['securitySettings', '/admin/security-settings'],
  ['emailSettings', '/admin/email-settings'],
];
function evidence(page) {
  return page.evaluate(() => {
    const visible = el => {
      const box = el.getBoundingClientRect();
      const style = getComputedStyle(el);
      return box.width > 0 && box.height > 0 &&
        style.display !== 'none' && style.visibility !== 'hidden';
    };
    const controls = [...document.querySelectorAll(
      'main button,main input:not([type=hidden]),main select,main textarea'
    )].filter(visible).map(el => ({
      tag: el.tagName.toLowerCase(),
      label: (el.getAttribute('aria-label') || el.labels?.[0]?.innerText ||
        el.innerText || el.getAttribute('placeholder') || '').trim().slice(0, 100),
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
    const styleFailures = [];
    for (const el of document.querySelectorAll('.fi-page .vd-btn-primary')) {
      if (!visible(el)) continue;
      const style = getComputedStyle(el);
      if (!['rgb(18, 61, 45)', 'rgb(32, 83, 62)'].includes(style.backgroundColor)
          || style.color !== 'rgb(255, 255, 255)' || style.borderRadius !== '7px') {
        styleFailures.push({control: el.textContent.trim().slice(0, 80), kind: 'primary',
          background: style.backgroundColor, text: style.color, radius: style.borderRadius});
      }
    }
    for (const el of document.querySelectorAll('.fi-page input:not([type=checkbox]):not([type=radio]):not([type=hidden]),.fi-page select,.fi-page textarea')) {
      if (!visible(el)) continue;
      const style = getComputedStyle(el);
      if (style.borderRadius !== '7px' || parseFloat(style.minHeight) < 40) {
        styleFailures.push({control: el.getAttribute('wire:model') || el.name || el.tagName,
          kind: 'field', radius: style.borderRadius, minHeight: style.minHeight});
      }
    }
    return {
      styleFailures,
      actualPath: location.pathname,
      appearance: {
        body: measured('body'),
        header: measured('.site-header,.publichead,.fi-topbar,.topbar,.central-top'),
        sidebar: measured('.fi-sidebar,.sidebar'),
        card: measured('.vd-panel,.hall-card,.card,.fi-section,section[aria-label]'),
        button: measured('.pill.gold,.btn.gold,main button,.fi-btn'),
        field: measured('input:not([type=hidden]),select,textarea'),
      },
      heading: document.querySelector('main h1,main h2,h1')?.innerText?.trim().slice(0,130) || null,
      controls,
      horizontalOverflow: document.documentElement.scrollWidth > innerWidth + 1,
      title: document.title,
    };
  });
}
test('live Public Website and VenueDesk visual audit across approved mock widths', async ({ browser }) => {
  test.setTimeout(900_000);
  await mkdir(ROOT, { recursive: true });
  const results = [];
  const failures = [];
  const { ctx, page } = await inventoryLogin(
    browser, OWNER.email, OWNER.password, OWNER.secret,
    {width:1280,height:900}
  );
  try {
    const license = await page.request.get('/__test/license-window/valid');
    expect(license.ok()).toBe(true);
    // Resolve the exact website served by the isolated public fixture.
    // Its controller logs out its own synthetic actor, so keep its cookies
    // separate from the actual MFA Owner's context.
    const fixture=await browser.newContext({baseURL:'http://127.0.0.1:8000'});
    let websiteId;
    try {
      const configured=await fixture.request.get('/__test/site-layout/classic');
      expect(configured.ok()).toBe(true);
      websiteId=(await configured.json()).websiteId;
      expect(websiteId).toMatch(/^[0-9a-f-]{36}$/);
    } finally { await fixture.close(); }
    // This command is testing-only and publishes the previously approved
    // eight public pages through real authorized CMS services.
    // It does not grant GUI permissions or bypass authentication.
    const publication = execFileSync('php',
      ['artisan', 'venuedesk:publish-standard-pages', '--owner=' + OWNER.email, '--website='+websiteId],
      {cwd:'backend', encoding:'utf8', timeout:45_000, env:process.env});
    expect(publication).toContain('/halls');
    for (const [area, screens] of [['public',PUBLIC], ['venue',VENUE]]) {
      await mkdir(path.join(ROOT, area), { recursive:true });
      for (const [name, route] of screens) {
        for (const width of WIDTHS) {
          await page.setViewportSize({width,height:900});
          let status=0;
          let error=null;
          try {
            const target = area === 'public'
              ? 'http://wizard.localhost:8000' + route : route;
            const response = await page.goto(target, {waitUntil:'domcontentloaded',timeout:30_000});
            status = response?.status() ?? 0;
            if (status === 200) {
              await expect(page.locator('main, body').first()).toBeVisible({timeout:10_000});
              await page.evaluate(() => document.fonts.ready);
            }
          } catch(e) { error = String(e); }
          const data=await evidence(page);
          const filename=path.join(ROOT,area,name+'-'+width+'.png');
          await page.screenshot({path:filename,fullPage:false,animations:'disabled'});
          results.push({area,screen:name,route,width,status,error,screenshot:filename,...data});
          if(status!==200||data.horizontalOverflow||error||data.actualPath!==route||data.styleFailures.length) {
            failures.push({area,name,width,status,overflow:data.horizontalOverflow,error,actualPath:data.actualPath,styleFailures:data.styleFailures});
          }
        }
      }
    }
  } finally {
    await writeFile(path.join(ROOT,'manifest.json'),JSON.stringify({
      source: 'real Laravel/Filament VenueDesk app',
      reference:'docs/approved-gui-mock/dist',
      widths: WIDTHS,
      screenCount: PUBLIC.length+VENUE.length,
      captureCount:results.length,
      failures, items:results,
      note:'Visual parity must be checked using paired screenshots, not inferred from HTTP 200.',
    },null,2));
    await ctx.close();
  }
  expect(failures, 'Live GUI basic gates: inspect manifest for exact affected pages').toEqual([]);
  expect(results).toHaveLength((PUBLIC.length+VENUE.length)*WIDTHS.length);
});
