import { test, expect } from '@playwright/test';
import { inventoryJourney } from './inventory.mjs';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import { createHmac } from 'node:crypto';

const ownerEmail = 'fresh-owner@example.test';
const ownerPassword = 'fresh-owner-password-only';
const staffEmail = 'fresh-staff@example.test';
const staffPassword = 'fresh-staff-password-only';
const evidence = 'test-results/fresh-install';
const state = () => JSON.parse(fs.readFileSync(evidence + '/journey.json', 'utf8')).stages;

function php(...args) {
  // argv is passed directly. No shell evaluation or interpolation of tokens.
  const output = execFileSync('php', args, { encoding: 'utf8', timeout: 60_000 });
  process.stdout.write(output);
  return output;
}
function stage(operation, ...args) {
  const output = php('tests/fresh-install/journey.php', operation, ...args);
  return JSON.parse(output.trim().split('\n').at(-1));
}
function artisan(command) {
  return php('backend/artisan', command);
}
function code(secret) {
  let bits = 0, value = 0;
  const bytes = [], alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  for (const ch of secret.replace(/=+$/, '')) {
    value = (value << 5) | alphabet.indexOf(ch);
    bits += 5;
    if (bits >= 8) { bits -= 8; bytes.push((value >>> bits) & 255); }
  }
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30_000)));
  const digest = createHmac('sha1', Buffer.from(bytes)).update(counter).digest();
  return String((digest.readUInt32BE(digest[19] & 15) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}
async function passwordLogin(page, email, password, attempt=0) {
  if(attempt>2)throw new Error('Fresh password login remained throttled');

  await page.goto('/admin/login');
  await page.waitForFunction(() => window.Livewire?.all?.().some(c => c.el?.querySelector('input[type=email]')), null, { timeout: 30_000 });
  await page.locator('input[type=email]').fill(email);
  await page.getByLabel(/Password/).fill(password);
  await page.getByRole('button', { name: /sign in|log in/i }).first().click();
  const throttle=page.getByText(/Too many login attempts/i).first();
  const challenge=page.locator('input[autocomplete="one-time-code"]:visible,input[id*="code"]:visible').first();
  await expect.poll(async()=>new URL(page.url()).pathname!=='/admin/login'
    || await challenge.isVisible() || await throttle.isVisible(),
    {timeout:30_000,message:'Real password authentication outcome'}).toBe(true);
  if(await throttle.isVisible()){
    await respectFreshThrottle(page,throttle);
    return passwordLogin(page,email,password,attempt+1);
  }
}
async function respectFreshThrottle(page,notice){
  const text=await notice.innerText();
  const seconds=Number(text.match(/(\d+)\s+seconds?/i)?.[1]);
  expect(Number.isFinite(seconds)&&seconds>=1&&seconds<=120,
    'A real bounded server retry notice is required: '+text).toBe(true);
  await page.waitForTimeout((seconds+2)*1000);
}
async function fillCode(page, secret) {
  const remaining = 30_000 - (Date.now() % 30_000);
  if (remaining < 6000) await page.waitForTimeout(remaining + 250);
  const input = page.locator('input[autocomplete="one-time-code"]:visible, input[id*="code"]:visible').first();
  await expect(input).toBeVisible();
  await input.fill(code(secret));
}
async function enrollMfa(page, password) {
  await page.getByText('Set up', { exact: true }).click();
  const input = page.locator('input[autocomplete="one-time-code"]:visible, input[id*="code"]:visible').first();
  await expect(input).toBeVisible();
  const text = await page.locator('body').innerText();
  const secret = text.match(/\b[A-Z2-7]{16,64}\b/)?.[0];
  expect(secret, 'Authenticator enrollment must show a real secret').toBeTruthy();
  await fillCode(page, secret);
  const current = page.getByLabel(/Current password/);
  if (await current.isVisible().catch(() => false)) await current.fill(password);
  await page.getByRole('button', { name: /next/i }).last().click();
  await page.getByRole('button', { name: /enable authenticator app/i }).click();
  await expect(page.getByRole('button', { name: /enable authenticator app/i })).toBeHidden();
  return secret;
}
async function loginMfa(page, email, password, secret, attempt=0) {
  if(attempt>2)throw new Error('Fresh MFA login remained throttled');
  await passwordLogin(page, email, password);
  await fillCode(page, secret);
  const authenticated = url => {
    const path = new URL(url).pathname;
    return path.startsWith('/admin') && !/login|multi-factor-authentication|password-reset/.test(path);
  };
  // Filament may auto-submit a complete code. If that did not navigate,
  // use the real verification button, retaining server-side MFA validation.
  try {
    await page.waitForURL(authenticated, { timeout: 15_000 });
  } catch {
    const throttle=page.getByText(/Too many login attempts/i).first();
    if(await throttle.isVisible()){
      await respectFreshThrottle(page,throttle);
      return loginMfa(page,email,password,secret,attempt+1);
    }
    if (!authenticated(page.url())) {
      const verify = page.getByRole('button', {
        name: /confirm sign in|verify|continue|sign in/i,
      }).last();
      try {
        await expect(verify).toBeEnabled({ timeout: 10_000 });
        if (!authenticated(page.url())) await verify.click();
      } catch (error) {
        if (!authenticated(page.url())) throw error;
      }
    }
    try {
      await page.waitForURL(authenticated, { timeout: 30_000 });
    } catch(error) {
      if(await throttle.isVisible()){
        await respectFreshThrottle(page,throttle);
        return loginMfa(page,email,password,secret,attempt+1);
      }
      console.info('Fresh MFA failure diagnostics',JSON.stringify({
        email,path:new URL(page.url()).pathname,
        visibleText:(await page.locator('body').innerText()).slice(-3000),
      }));
      throw error;
    }
  }
}
async function logUrl(pattern) {
  let matches = [];
  await expect.poll(() => {
    const raw = fs.readFileSync('backend/storage/logs/laravel.log', 'utf8');
    const unfolded = raw.replace(/=\r?\n/g, '');
    matches = [...unfolded.matchAll(pattern)];
    return matches.length;
  }, { timeout: 20_000, message: 'Delivered verification/invitation link: ' + pattern.source }).toBeGreaterThan(0);
  let url = matches.at(-1)[0].replaceAll('&amp;', '&');
  // The log transport may retain plain URLs despite MIME headers. Only decode
  // escaped equals when the expiry parameter proves the URL was encoded.
  // A plain signature beginning with "3d" must retain those signed bytes.
  if (/[?&]expires=3D[0-9]/i.test(url)) url = url.replace(/=3D/gi, '=');
  return url;
}
async function snap(page, name) {
  await page.screenshot({ path: evidence + '/' + name + '.png', fullPage: true });
}

async function captureGui(page, area, screen) {
  const original=page.viewportSize() || {width:1280,height:900};
  const directory=evidence+'/gui-parity/'+area;
  fs.mkdirSync(directory,{recursive:true});
  for(const width of [1280,768,360]){
    await page.setViewportSize({width,height:900});
    await page.evaluate(()=>document.fonts.ready);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),
      screen+' horizontal overflow at '+width).toBe(false);
    await page.screenshot({path:directory+'/'+screen+'-'+width+'.png',fullPage:false,animations:'disabled'});
  }
  await page.setViewportSize(original);
}

async function onboardStaff(page, browser, email, password, role, hallIds) {
  let staffContext;
      await page.goto('/admin/staff-management');
      await page.getByLabel('Email', { exact: true }).fill(email);
      await page.getByLabel('Role').selectOption(role);
      await page.getByLabel('Reason', { exact: true }).fill('Fresh installation independent stock reviewer');
      for (const id of hallIds) {
        await page.locator('input[wire\\:model="hallIds"][value="' + id + '"]').check();
      }
      await page.getByRole('button', { name: 'Create invitation' }).click();
      await expect(page.getByText('Invitation sent', { exact: false })).toBeVisible();
      const acceptUrl = await logUrl(/http:\/\/127\.0\.0\.1:8000\/staff-invitation\/[a-f0-9]{64}/g);
      staffContext = await browser.newContext({ baseURL: 'http://127.0.0.1:8000' });
      let staff = await staffContext.newPage();
      let accepted = false;
      for (let attempt = 0; attempt < 2; attempt += 1) {
        await staff.goto(acceptUrl);
        await staff.getByLabel(/Your name/).fill('Fresh Staff');
        await staff.getByLabel(/^Password/).fill(password);
        await staff.getByLabel(/Confirm password/).fill(password);
        const [response] = await Promise.all([
          staff.waitForResponse(r => r.request().method() === 'POST'
            && new URL(r.url()).pathname.startsWith('/staff-invitation/')),
          staff.getByRole('button', { name: 'Accept invitation' }).click(),
        ]);
        if (response.status() === 429 && attempt === 0) {
          const retry = Number(response.headers()['retry-after'] ?? 60);
          expect(retry, 'Rate-limit retry must be bounded').toBeLessThanOrEqual(120);
          await staff.waitForTimeout((Math.max(1, retry) + 2) * 1000);
          continue;
        }
        expect([302, 303], 'Invitation acceptance POST status').toContain(response.status());
        await expect(staff).toHaveURL(/admin\/login/);
        accepted = true;
        break;
      }
      expect(accepted, 'Invitation must be accepted before checking verification email').toBe(true);
      await passwordLogin(staff, email, password);
      // Finish Livewire's login redirect before following the delivered link.
      // Otherwise its late navigation can abort the verification navigation.
      await staff.waitForURL(url => !new URL(url).pathname.startsWith('/admin/login'));
      const verifyUrl = await logUrl(/http:\/\/127\.0\.0\.1:8000\/email\/verify\/[^\s"'<>]+/g);
      await staff.goto(verifyUrl);
      if (staff.url().includes('/admin/login')) await passwordLogin(staff, email, password);
      await expect(staff.getByText('Set up', { exact: true })).toBeVisible();
      const secret = await enrollMfa(staff, password);
      await staff.goto('/admin/hall-calendar');
      await expect(staff.getByRole('heading', { name: 'Hall Calendar' })).toBeVisible();
      await staffContext.close();
      // Fresh cookies force password + the enrolled authenticator challenge.
      staffContext = await browser.newContext({ baseURL: 'http://127.0.0.1:8000' });
      staff = await staffContext.newPage();
      // Authenticator replay protection requires the next time step.
      await staff.waitForTimeout(30_000 - (Date.now() % 30_000) + 300);
      await loginMfa(staff, email, password, secret);
      await staff.goto('/admin/hall-calendar');
      await expect(staff.getByRole('heading', { name: 'Hall Calendar' })).toBeVisible();
      await snap(staff, role + '-authenticated');
      return { context: staffContext, page: staff, secret };
}

test('one fresh VenueDesk and Central installation completes the connected acceptance journey', async ({ page, browser }) => {
  let admin, receiver;
  try {
    await test.step('First Owner creation and real authenticator enrollment', async () => {
      expect(state().empty.VENUE.tablesBefore).toBe(0);
      expect(state().empty.CENTRAL.tablesBefore).toBe(0);
      await page.goto('/install');
      await captureGui(page,'install','start');
      await page.getByLabel('Operator installation token').fill(process.env.VENUE_INSTALL_TOKEN);
      await page.getByLabel('Company legal name').fill('Fresh Acceptance Venue');
      await page.getByLabel('Owner name', { exact: true }).fill('Fresh Owner');
      await page.getByLabel('Owner email').fill(ownerEmail);
      await page.getByRole('button', { name: 'Create one-time Owner link' }).click();
      await expect(page).toHaveURL(/install\/owner\/[a-f0-9]{64}/);
      await page.getByLabel('Owner password (at least 12 characters)').fill(ownerPassword);
      await page.getByLabel('Confirm password').fill(ownerPassword);
      await page.getByRole('button', { name: 'Create Owner', exact: true }).click();
      await page.goto('/admin/login');
      await expect(page.locator('input[type=email]')).toBeVisible();
      await captureGui(page,'venue','login');
      await passwordLogin(page, ownerEmail, ownerPassword);
      await expect(page.getByText('Set up', { exact: true })).toBeVisible();
      await enrollMfa(page, ownerPassword);
      stage('owner');
    });

    await test.step('Same-installation Central registration and signed HTTP license delivery', async () => {
      stage('enroll');
      // Explicit synthetic billing/signer boundary, no real settlement.
      const license = JSON.parse(php('central/venue_license_fixture.php'));
      expect(license.state).toBe('signed');
      expect(license.installation).toBe(state().enrollment.installationId);
      stage('license');
    });

    await test.step('Complete and reload all installation stages through the Owner UI', async () => {
      await page.goto('/admin/venue-setup');
      await expect(page.getByLabel('Legal venue name')).toBeVisible();
      await captureGui(page,'venue','setup');
      await page.getByLabel('Legal venue name').fill('Fresh Acceptance Venue');
      await page.getByLabel('Contact email').fill(ownerEmail);
      await page.getByLabel('ISO operating currency').fill('PKR');
      await page.getByLabel('IANA timezone').selectOption('Asia/Karachi');
      await page.getByRole('button', { name: 'Save and continue' }).click();
      await expect(page.getByRole('region', { name: 'Halls', exact: true })).toBeVisible();
      await captureGui(page,'setup-steps','step-2');
      await page.getByLabel('Hall name').first().fill('Fresh Hall One');
      await page.getByLabel('Hall address').first().fill('Synthetic first hall address');
      await page.getByLabel('Hall phone').first().fill('+1 555 0101');
      await page.getByLabel('Capacity', { exact: true }).first().fill('180');
      await page.getByRole('button', { name: 'Add another hall' }).click();
      await page.getByLabel('Hall name').nth(1).fill('Fresh Hall Two');
      await page.getByLabel('Hall address').nth(1).fill('Synthetic second hall address');
      await page.getByLabel('Hall phone').nth(1).fill('+1 555 0102');
      await page.getByLabel('Capacity', { exact: true }).nth(1).fill('160');
      await page.getByRole('button', { name: 'Save and continue' }).click();
      await expect(page.getByRole('region', { name: 'Hall programs', exact: true })).toBeVisible();
      await captureGui(page,'setup-steps','step-3');
      await page.getByRole('button', { name: 'Save and continue' }).click();
      await expect(page.getByRole('region', { name: 'Seating and guest pricing', exact: true })).toBeVisible();
      await captureGui(page,'setup-steps','step-4');
      const prices = page.locator('input[wire\\:model$=".guestPriceMinor"]');
      await expect(prices).toHaveCount(2);
      await expect(prices.first()).toBeVisible();
      for (const input of await prices.all()) await input.fill('20000000');
      await page.getByRole('button', { name: 'Save and continue' }).click();
      await expect(page.getByRole('region', { name: 'Add-ons', exact: true })).toBeVisible();
      await captureGui(page,'setup-steps','step-5');
      await page.getByRole('button', { name: 'Save and continue' }).click();
      await expect(page.getByRole('region', { name: 'Website branding', exact: true })).toBeVisible();
      await captureGui(page,'setup-steps','step-6');
      await page.getByLabel('Website display name').fill('Fresh Acceptance Website');
      await page.getByRole('button', { name: 'Save and continue' }).click();
      await expect(page.getByRole('region', { name: 'Tenant payment settings', exact: true })).toBeVisible();
      await captureGui(page,'setup-steps','step-7');
      await page.getByLabel('Approved deposit percentage (5% where applicable)').fill('5');
      await page.getByRole('button', { name: 'Save and continue' }).click();
      await expect(page.getByRole('region', { name: 'Staff invitations', exact: true })).toBeVisible();
      await captureGui(page,'setup-steps','step-8');
      await page.getByLabel('Staff setup').selectOption('owner_only');
      await page.getByRole('button', { name: 'Save and continue' }).click();
      await expect(page.getByRole('region', { name: 'Installation licensing', exact: true })).toBeVisible();
      await captureGui(page,'setup-steps','step-9');
      await expect(page.getByText(state().license.licenseId, { exact: true })).toBeVisible();
      await page.getByRole('button', { name: 'Save and continue' }).click();
      await expect(page.getByRole('heading', { name: 'Review', exact: true })).toBeVisible();
      await captureGui(page,'setup-steps','step-10');
      await page.reload();
      await page.getByRole('button', { name: 'Complete installation' }).click();
      await expect(page.getByText('Venue setup completed').first()).toBeVisible();
      await page.reload();
      await expect(page.getByText('Venue setup completed').first()).toBeVisible();
      await snap(page, 'installation-completed');
      stage('publish');
    });

    await test.step('Publish and serve all nine pages on this installation', async () => {
      for (const slug of Object.keys(state().publication.pages)) {
        const response = await page.goto('http://wizard.localhost:8000' + slug);
        expect(response.status(), 'Published page ' + slug).toBe(200);
        await expect(page.getByRole('heading', { name: /^Fresh / }).first()).toBeVisible();
      }
      await snap(page, 'published-website');
    });

    await test.step('Customer booking, verification, hold and synthetic deposit confirmation', async () => {
      await page.goto('http://wizard.localhost:8000/book');
      const date = new Date(Date.now() + 100 * 86400_000).toISOString().slice(0, 10);
      await page.locator('input[name=event_date]').fill(date);
      await page.locator('select[name=program]').selectOption('evening');
      await page.locator('input[name=guests]').fill('120');
      await page.getByRole('button', { name: /See available halls/i }).click();
      const hall = page.locator('.card').filter({ has: page.getByRole('button', { name: 'Review this hall' }) }).first();
      await hall.getByRole('button', { name: 'Review this hall' }).click();
      await page.locator('input[name=first_name]').fill('Fresh');
      await page.locator('input[name=last_name]').fill('Customer');
      await page.locator('input[name=email]').fill('fresh-customer@example.test');
      await page.locator('input[name=phone]').fill('03001234567');
      await page.getByRole('button', { name: /Send verification code/i }).click();
      await page.locator('input[name=code]').fill('123456');
      await page.getByRole('button', { name: /Verify and hold my date/i }).click();
      await expect(page.getByRole('heading', { name: 'Temporary hold created' })).toBeVisible();
      const text = await page.locator('body').innerText();
      const token = text.match(/cancellation token private:\s*([a-f0-9]{64})/i)?.[1];
      expect(token).toBeTruthy();
      stage('payment', token);
      await page.getByRole('button', { name: /Confirm booking after verified deposit/i }).click();
      await expect(page.getByRole('heading', { name: 'Booking confirmed' })).toBeVisible();
      await snap(page, 'booking-confirmed');
    });

    await test.step('Owner converts that booking through the real Finance action', async () => {
      await page.goto('/admin/public-bookings');
      await expect(page.getByText('Fresh Customer', { exact: false })).toBeVisible();
      await page.getByRole('button', { name: 'Create reservation, invoice and deposit receipt' }).click();
      await expect(page.getByText(/Invoice INV-/)).toBeVisible();
      stage('finance');
      await page.reload();
      await expect(page.getByText('Invoice ' + state().finance.invoiceNumber)).toBeVisible();
      await snap(page, 'booking-finance');
    });

    await test.step('Owner invites independent staff, email verification, MFA enrollment and a new authenticated session', async () => {
      admin = await onboardStaff(page, browser, staffEmail, staffPassword, 'admin', state().installation.hallIds);
      stage('staff');
      receiver = await onboardStaff(page, browser, 'fresh-receiver@example.test', 'fresh-receiver-password-only',
        'manager', [state().bookingHold.hallId]);
      const denied = {};
      for (const [key, path] of [['staffManagement','/admin/staff-management'], ['customers','/admin/customers'], ['support','/admin/hafzatech-support']]) {
        const response = await receiver.page.request.get(path, { maxRedirects: 0 });
        expect(response.status(), 'Limited staff route ' + path).toBe(403);
        denied[key] = response.status();
      }
      const guest = await browser.newContext({ baseURL: 'http://127.0.0.1:8000' });
      try {
        const response = await guest.request.get('/admin/public-bookings', { maxRedirects: 0 });
        expect(response.status(), 'Unauthenticated access must require sign in').toBe(302);
        expect(response.headers().location).toContain('/admin/login');
        denied.guest = response.status();
      } finally { await guest.close(); }
      stage('permissions', JSON.stringify(denied));

    });

    await test.step('Receive stock, independently authorize and conserve audited quantities through the UI', async () => {
      await inventoryJourney({ owner: page, receiver: receiver.page, reviewer: admin.page,
        hallId: state().bookingHold.hallId, stage, snap });
    });

    await test.step('Deliver early signed renewal and preserve the active paid term across its boundary', async () => {
      const renewed = JSON.parse(php('tests/fresh-install/central-renewal.php'));
      expect(renewed.state).toBe('signed');
      expect(renewed.revision).toBe(2);
      expect(renewed.licenseId).toBe(state().license.licenseId);
      stage('renewal');
      const publicResponse = await page.request.get('http://wizard.localhost:8000/');
      expect(publicResponse.status(), 'Early renewal must keep the current public site operational').toBe(200);
    });

    await test.step('Support reaches this Central installation and a signed reply returns exactly once', async () => {
      await page.goto('/admin/hafzatech-support');
      await page.getByLabel('Subject', { exact: true }).fill('Fresh installation support acceptance');
      await page.getByLabel('Message', { exact: true }).fill('Fresh installation support message using the same registered installation.');
      await page.getByRole('button', { name: 'Queue support request' }).click();
      await expect(page.getByText('Support request queued for protected HAFZATECH delivery.')).toBeVisible();
      const ticket = stage('support-queue').ticketId;
      expect(artisan('venuedesk:send-hafzatech-support')).toContain('sent');
      expect(artisan('venuedesk:send-hafzatech-support')).toContain('idle');
      const reply = execFileSync('php', ['central/support_reply_fixture.php'], {
        encoding: 'utf8', timeout: 30_000, env: { ...process.env, CLIENT_TICKET_ID: ticket },
      });
      process.stdout.write(reply);
      expect(artisan('venuedesk:pull-hafzatech-support-replies')).toContain('received');
      artisan('venuedesk:pull-hafzatech-support-replies');
      stage('support-check');
      await page.reload();
      await expect(page.getByRole('heading', { name: 'Ticket ' + state().support.ticketNumber })).toBeVisible();
      await expect(page.getByText('HAFZATECH has verified the acceptance support ticket', { exact: false })).toBeVisible();
      await expect(page.getByText('1 unread reply', { exact: true })).toBeVisible();
      await page.getByRole('button', { name: 'Mark as read', exact: true }).click();
      await expect(page.getByText('0 unread replies', { exact: true })).toBeVisible();
      await page.reload();
      await expect(page.getByText('0 unread replies', { exact: true })).toBeVisible();
      stage('support-inbox');
      await snap(page, 'owner-support-inbox');
    });
    stage('final');
  } finally {
    await admin?.context.close();
    await receiver?.context.close();
  }
});
