test('Central MFA login controls remain usable at approved mock widths', async ({ page }) => {
  for (const width of [1280, 768, 360]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/staff/login');
    await expect(page.getByRole('heading', { name: 'HAFZATECH staff' })).toBeVisible();
    await expect(page.locator('.vendor-brand')).toContainText('CENTRAL CONTROL CENTER');
    await expect(page.getByLabel('Staff email')).toBeVisible();
    await expect(page.getByLabel('Password')).toBeVisible();
    await expect(page.getByLabel('Authenticator code')).toBeVisible();
    await expect(page.getByRole('button', { name: /sign in/i })).toBeVisible();
    await page.screenshot({path: `docs/evidence/central-login-${width}.png`, fullPage:true});
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
    expect(overflow, 'Central login must fit at ' + width).toBe(false);
  }
});

import { test, expect } from '@playwright/test';
import { createHmac } from 'node:crypto';
const SECRET='JBSWY3DPEHPK3PXP';
function totp(secret){const c=Buffer.alloc(8);c.writeBigUInt64BE(BigInt(Math.floor(Date.now()/30000)));
 const d=createHmac('sha1',Buffer.from(secret)).update(c).digest();const o=d[19]&15;
 return String((d.readUInt32BE(o)&0x7fffffff)%1000000).padStart(6,'0');}
async function login(page, email, secret) {
  await page.goto('/staff/login');
  await expect(page.getByRole('heading', { name: 'HAFZATECH staff' })).toBeVisible();
  await page.getByLabel('Staff email').fill(email);
  await page.getByLabel('Password').fill('central-browser-password');
  await page.getByLabel('Authenticator code').fill(totp(secret));
  await page.getByRole('button', { name: /sign in/i }).click();
  await expect(page.getByRole('link', { name: 'Open Central Control Center' })).toBeVisible({ timeout: 20000 });
  await page.getByRole('link', { name: 'Open Central Control Center' }).click();
  await expect(page).toHaveURL(/\/staff\/home$/);
}
test('authenticated Central operator journey through the real entrypoint', async ({ page }) => {
  await login(page, 'central-browser@example.test', 'JBSWY3DPEHPK3PXP');
  await expect(page.getByRole('link', { name: 'Customers & installations' })).toBeVisible();
  await expect(page.locator('link[rel="stylesheet"]')).toHaveAttribute('href','/staff.css');
  await page.screenshot({ path: 'docs/evidence/central-home-desktop.png', fullPage: true });
  await page.getByRole('link', { name: 'Customers & installations' }).click();
  await expect(page.getByText('Synthetic Central Venue').first()).toBeVisible();
  await expect(page.getByText('Foreign Central Venue')).toHaveCount(0);
  await page.screenshot({ path: 'docs/evidence/central-directory-desktop.png', fullPage: true });
  await page.getByRole('link', { name: 'Open workspace' }).first().click();
  await expect(page.getByText('central-browser.example.test').first()).toBeVisible();
  await expect(page.locator('section[aria-label="Registered installations"]')).toBeVisible();
  await page.screenshot({ path: 'docs/evidence/central-customer-desktop.png', fullPage: true });
  await page.getByRole('link', { name: 'Licensing and renewals' }).click();
  await expect(page.locator('section[aria-label="Private HAFZATECH customer licenses"]')).toBeVisible();
  await expect(page.getByText('central-browser.example.test').first()).toBeVisible();
  await expect(page.getByText('Not settlement eligible: BROWSER-INV-0002')).toBeVisible();

  const renewalForm = page.locator('form[action="/staff/licensing/prepare"]');
  await renewalForm.locator('input[name="staff_csrf"]').evaluate((el) => { el.value = '0'.repeat(64); });
  let denial = page.waitForResponse((r) =>
    r.url().endsWith('/staff/licensing/prepare') && r.request().method() === 'POST');
  await page.getByRole('button', { name: 'Prepare paid renewal' }).click();
  expect((await denial).status()).toBeGreaterThanOrEqual(400);

  await page.goto('/staff/customers/11111111-1111-4111-8111-111111111111/licensing');
  await renewalForm.locator('input[name="customer_id"]').evaluate((el) => {
    el.value = '22222222-2222-4222-8222-222222222222';
  });
  denial = page.waitForResponse((r) =>
    r.url().endsWith('/staff/licensing/prepare') && r.request().method() === 'POST');
  await page.getByRole('button', { name: 'Prepare paid renewal' }).click();
  expect((await denial).status()).toBeGreaterThanOrEqual(400);

  await page.goto('/staff/customers/11111111-1111-4111-8111-111111111111/licensing');
  await renewalForm.locator('input[name="installation_id"]').evaluate((el) => {
    el.value = '99999999-9999-4999-8999-999999999999';
  });
  denial = page.waitForResponse((r) =>
    r.url().endsWith('/staff/licensing/prepare') && r.request().method() === 'POST');
  await page.getByRole('button', { name: 'Prepare paid renewal' }).click();
  expect((await denial).status()).toBeGreaterThanOrEqual(400);

  await page.goto('/staff/customers/11111111-1111-4111-8111-111111111111/licensing');
  await page.getByLabel('Eligible invoice').selectOption({ index: 0 });
  await page.getByRole('button', { name: 'Prepare paid renewal' }).click();
  await expect(page.getByText('Paid license renewal prepared')).toBeVisible({ timeout: 20000 });
  await page.goto('/staff/customers/11111111-1111-4111-8111-111111111111/licensing');
  await expect(page.getByText('awaiting_isolated_signer')).toBeVisible();
  await expect(page.getByText('15151515-1515-4515-8515-151515151515')).toBeVisible();  await expect(page.locator('tbody tr').first().locator('td').nth(10)).toHaveText('1');
  await expect(page.getByRole('cell', { name: '1', exact: true }).last()).toBeVisible();
  await page.screenshot({ path: 'docs/evidence/central-licensing-desktop.png', fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.screenshot({ path: 'docs/evidence/central-customer-mobile.png', fullPage: true });
  await page.setViewportSize({ width: 1440, height: 900 });

  await page.goto('/staff/plans');
  await expect(page.locator('section[aria-label="Private HAFZATECH plan catalog"]')).toBeVisible();
  await page.screenshot({ path: 'docs/evidence/central-plans-desktop.png', fullPage: true });
  await page.getByLabel('Plan code').fill('browser_plan');
  await page.getByLabel('Price in minor units').fill('12000');
  await page.getByRole('button', { name: 'Publish next plan version' }).click();
  await expect(page.getByText('Plan version published')).toBeVisible({ timeout: 20000 });
  await page.goto('/staff/plans');
  await expect(page.getByText('browser_plan').first()).toBeVisible({ timeout: 20000 });
  await page.screenshot({ path: 'docs/evidence/central-plan-published-desktop.png', fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/staff/plans');
  await page.screenshot({ path: 'docs/evidence/central-plans-mobile.png', fullPage: true });
  await page.setViewportSize({ width: 1440, height: 900 });

  await page.goto('/staff/team');
  await expect(page.locator('section[aria-label="Private HAFZATECH team dashboard"]')).toBeVisible();
  await page.screenshot({ path: 'docs/evidence/central-team-desktop.png', fullPage: true });
  await page.getByLabel('Staff email').fill('central-pending@example.test');
  await page.getByLabel('Display name').fill('Pending Central Operator');
  await page.locator('form[action="/staff/team/create-pending"]').getByLabel('Reason').fill('Browser acceptance for pending staff');
  await page.getByRole('button', { name: 'Prepare pending staff identity' }).click();
  await expect(page.getByText('Pending staff identity prepared')).toBeVisible({ timeout: 20000 });
  await page.goto('/staff/staff');
  await expect(page.getByText('central-pending@example.test')).toBeVisible({ timeout: 20000 });
  await page.screenshot({ path: 'docs/evidence/central-staff-desktop.png', fullPage: true });

  await page.goto('/staff/audit');
  await expect(page.locator('section[aria-label="Private HAFZATECH staff audit"]')).toBeVisible();
  await page.screenshot({ path: 'docs/evidence/central-audit-desktop.png', fullPage: true });

  await page.goto('/staff/customers/11111111-1111-4111-8111-111111111111/renewals');
  const designerPath = await page.getByRole('link', {name:'Open designer workspace'}).first().getAttribute('href');
  expect(designerPath).toMatch(/^\/staff\/licenses\/[0-9a-f-]{36}\/designer-credit$/);
  const centralPages = [
    ['home','/staff/home'],
    ['directory','/staff/customers/directory'],
    ['installations','/staff/customers/11111111-1111-4111-8111-111111111111/installations'],
    ['expiry','/staff/licenses/expiring'],
    ['renewals','/staff/customers/11111111-1111-4111-8111-111111111111/renewals'],
    ['designer',designerPath],
    ['customer','/staff/customers/11111111-1111-4111-8111-111111111111'],
    ['licensing','/staff/customers/11111111-1111-4111-8111-111111111111/licensing'],
    ['plans','/staff/plans'],
    ['team','/staff/team'],
    ['staff','/staff/staff'],
    ['audit','/staff/audit'],
  ];
  for (const width of [1280, 768, 360]) {
    await page.setViewportSize({ width, height: 900 });
    for (const [name, path] of centralPages) {
      const response = await page.goto(path);
      expect(response?.status(), name + ' at ' + width).toBeLessThan(400);
      if (name === 'renewals') {
        await expect(page.locator('section[aria-label="Private HAFZATECH licensing queue"]')).toBeVisible();
        await expect(page.getByText('Awaiting isolated signer').first()).toBeVisible();
      }
      if (name === 'designer') {
        await expect(page.getByLabel('Credit state')).toBeVisible();
        await expect(page.getByRole('button', {name:'Save signed credit settings'})).toBeVisible();
      }
      if (name === 'directory') {
        await expect(page.getByRole('table', { name: 'Authorized customer workspaces' })).toBeVisible();
        await expect(page.getByText('Synthetic Central Venue').first()).toBeVisible();
        await expect(page.getByText('Foreign Central Venue')).toHaveCount(0);
      }
      if (name === 'home') {
        await expect(page.locator('section[aria-label="Central quick actions"]')).toBeVisible();
        await expect(page.locator('.central-home .central-metrics')).toBeVisible();
        await expect(page.locator('.central-home-columns')).toBeVisible();
      }
      const overflow = await page.evaluate(() =>
        document.documentElement.scrollWidth > window.innerWidth + 1);
      expect(overflow, name + ' overflow at ' + width).toBe(false);
      await page.screenshot({path: `docs/evidence/central-${name}-${width}.png`, fullPage: true});
    }
  }
  await page.setViewportSize({ width: 1440, height: 900 });
  const foreign = await page.goto('/staff/customers/22222222-2222-4222-8222-222222222222');
  expect(foreign.status()).toBeGreaterThanOrEqual(400);
  await expect(page.getByText('Foreign Central Venue')).toHaveCount(0);
  await page.goto('/staff/home');
  await page.getByRole('button', { name: 'Sign out' }).first().click();
  await expect(page.getByText(/signed out|HAFZATECH staff sign in/i)).toBeVisible({ timeout: 20000 });
});
test('separate billing operator sees invoices and support but not staff administration', async ({ page }) => {
  await login(page, 'central-billing@example.test', 'JBSWY3DPEHPK3PXP');
  await page.goto('/staff/customers/11111111-1111-4111-8111-111111111111/billing');
  await expect(page.locator('section[aria-label="Private HAFZATECH vendor invoices"]')).toBeVisible();
  await page.screenshot({ path: 'docs/evidence/central-billing-desktop.png', fullPage: true });
  await expect(page.getByText('BROWSER-CLAIM-0001')).toBeVisible();
  // Separate read screens retain the actual independent Billing Officer session.
  for (const width of [1280, 768, 360]) {
    await page.setViewportSize({width, height:900});
    for (const [name, suffix, label] of [
      ['invoices','invoices','Private HAFZATECH vendor invoices'],
      ['evidence','payment-evidence','Private HAFZATECH payment evidence queue'],
    ]) {
      const response=await page.goto('/staff/customers/11111111-1111-4111-8111-111111111111/'+suffix);
      expect(response.status()).toBe(200);
      await expect(page.locator('section[aria-label="'+label+'"]')).toBeVisible();
      await expect(page.getByText('Foreign Central Venue')).toHaveCount(0);
      expect(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)).toBe(false);
      await page.screenshot({path:`docs/evidence/central-${name}-${width}.png`,fullPage:true});
    }
  }
  await page.setViewportSize({width:1440,height:900});
  for (const suffix of ['invoices','payment-evidence','renewals']) {
    const denied=await page.goto('/staff/customers/22222222-2222-4222-8222-222222222222/'+suffix);
    expect(denied.status()).toBeGreaterThanOrEqual(400);
  }
  const deniedDesigner=await page.goto('/staff/licenses/55555555-5555-4555-8555-555555555555/designer-credit');
  expect(deniedDesigner.status()).toBeGreaterThanOrEqual(400);
  await page.goto('/staff/customers/11111111-1111-4111-8111-111111111111/billing');
  await page.getByLabel('Reason').fill('Forged evidence binding denial');
  await page.locator('input[name="evidence_id"]').evaluate((el) => {
    el.value = '99999999-9999-4999-8999-999999999999';
  });
  let forged = page.waitForResponse((r) =>
    r.url().endsWith('/staff/billing/payment-evidence/decide') && r.request().method() === 'POST');
  await page.getByRole('button', { name: 'Record evidence decision' }).click();
  expect((await forged).status()).toBeGreaterThanOrEqual(400);
  await page.goto('/staff/customers/11111111-1111-4111-8111-111111111111/billing');
  const foreignBilling = await page.goto(
    '/staff/customers/22222222-2222-4222-8222-222222222222/billing');
  expect(foreignBilling.status()).toBeGreaterThanOrEqual(400);
  await page.goto('/staff/customers/11111111-1111-4111-8111-111111111111/billing');
  await page.getByLabel('Decision').selectOption('reviewed');
  await page.getByLabel('Reason').fill('Synthetic evidence review only, not settlement');
  await page.getByRole('button', { name: 'Record evidence decision' }).click();
  await expect(page.getByText('Payment evidence decision recorded')).toBeVisible({ timeout: 20000 });
  await page.goto('/staff/customers/11111111-1111-4111-8111-111111111111/billing');
  await expect(page.getByText('BROWSER-CLAIM-0001')).toHaveCount(0);
  for (const width of [1280, 768, 360]) {
    await page.setViewportSize({ width, height: 900 });
    for (const [name, path] of [
      ['billing','/staff/customers/11111111-1111-4111-8111-111111111111/billing'],
      ['support','/staff/customers/11111111-1111-4111-8111-111111111111/support'],
    ]) {
      const response = await page.goto(path);
      expect(response?.status(), name + ' at ' + width).toBeLessThan(400);
      const overflow = await page.evaluate(() =>
        document.documentElement.scrollWidth > window.innerWidth + 1);
      expect(overflow, name + ' overflow at ' + width).toBe(false);
      await page.screenshot({path: `docs/evidence/central-${name}-${width}.png`, fullPage: true});
    }
  }
  await page.goto('/staff/customers/11111111-1111-4111-8111-111111111111/support');
  await expect(page.locator('section[aria-label="Private HAFZATECH support queue"]')).toBeVisible();
  await page.getByLabel('Reply body').fill('Synthetic browser support reply');
  await page.getByRole('button', { name: 'Send encrypted reply' }).click();
  await expect(page.getByText('Support reply recorded')).toBeVisible({ timeout: 20000 });
  await page.goto('/staff/customers/11111111-1111-4111-8111-111111111111/support');
  await expect(page.getByText('waiting_for_client')).toBeVisible();
  await page.screenshot({ path: 'docs/evidence/central-support-desktop.png', fullPage: true });
  await page.request.get('/__test/revoke-billing-role');
  const revokedBilling = await page.goto(
    '/staff/customers/11111111-1111-4111-8111-111111111111/billing');
  expect(revokedBilling.status()).toBeGreaterThanOrEqual(400);
  await expect(page.locator('section[aria-label="Private HAFZATECH vendor invoices"]'))
    .toHaveCount(0);
  const denied = await page.goto('/staff/team');
  expect(denied.status()).toBeGreaterThanOrEqual(400);
  await expect(page.getByText('Private HAFZATECH team dashboard')).toHaveCount(0);
});



test('role request requires an independent approver and never self-approves', async ({ page }) => {
  await login(page, 'central-requester@example.test', 'KRSXG5AUMVZWK4TT');
  await page.goto('/staff/team');
  await page.getByLabel('Target staff ID').fill('abababab-abab-4bab-8bab-abababababab');
  await page.getByLabel('Requested role').selectOption('support_agent');
  await page.getByLabel('Customer scope ID').fill('11111111-1111-4111-8111-111111111111');
  await page.locator('form[action="/staff/team/role-request"]').getByLabel('Reason').fill('Independent browser role approval fixture');
  await page.getByRole('button', { name: 'Submit for independent approval' }).click();
  await expect(page.getByText('Role proposal recorded')).toBeVisible({ timeout: 20000 });
  await page.goto('/staff/team');
  await page.getByRole('button', { name: 'Pending independent role reviews' }).click();
  await expect(page.getByText('central-target@example.test')).toHaveCount(0);
  await page.goto('/staff/home');
  await page.getByRole('button', { name: 'Sign out' }).first().click();
  await expect(page.getByText(/signed out|HAFZATECH staff sign in/i)).toBeVisible({ timeout: 20000 });

  await login(page, 'central-approver@example.test', 'MZXW6YTBOI234567');
  await page.goto('/staff/team');
  await page.getByRole('button', { name: 'Pending independent role reviews' }).click();
  await expect(page.getByText('central-target@example.test')).toBeVisible({ timeout: 20000 });
  const decisionRow = page.locator('tr', { hasText: 'central-target@example.test' });
  await decisionRow.getByLabel('Outcome').selectOption('approved');
  await decisionRow.getByLabel('Decision reason').fill('Independent browser approval');
  await decisionRow.getByRole('button', { name: 'Record decision' }).click();
  await expect(page.getByText(/Staff role request approved/i)).toBeVisible({ timeout: 20000 });

  await page.goto('/staff/team');
  await page.getByRole('button', { name: 'Pending independent role reviews' }).click();
  await expect(page.getByText('central-target@example.test')).toHaveCount(0);
  await page.goto('/staff/staff');
  await expect(page.getByText('central-target@example.test')).toBeVisible();

  await page.goto('/staff/home');
  await page.getByRole('button', { name: 'Sign out' }).first().click();
  await page.goto('/staff/login');
  await page.getByLabel('Staff email').fill('central-target@example.test');
  await page.getByLabel('Password').fill('central-browser-password');
  await page.getByLabel('Authenticator code').fill(totp('JBSWY3DPEHPK3PXP'));
  await page.getByRole('button', { name: /sign in/i }).click();
  await expect(page.getByRole('link', { name: 'Open Central Control Center' })).toHaveCount(0);
});

test('independent approver rejects a role request without granting it', async ({ page }) => {
  test.setTimeout(240_000);
  // Arrive in a fresh TOTP step so the previous approval test's code cannot replay.
  await page.waitForTimeout(31_000);
  await login(page, 'central-requester@example.test', 'KRSXG5AUMVZWK4TT');
  await page.goto('/staff/team');
  await page.getByLabel('Target staff ID').fill('abababab-abab-4bab-8bab-abababababab');
  await page.getByLabel('Requested role').selectOption('license_officer');
  await page.getByLabel('Customer scope ID').fill('11111111-1111-4111-8111-111111111111');
  await page.locator('form[action="/staff/team/role-request"]').getByLabel('Reason')
    .fill('Independent browser role rejection fixture');
  await page.getByRole('button', { name: 'Submit for independent approval' }).click();
  await expect(page.getByText('Role proposal recorded')).toBeVisible({ timeout: 20000 });
  await page.goto('/staff/home');
  await page.getByRole('button', { name: 'Sign out' }).first().click();
  await login(page, 'central-approver@example.test', 'MZXW6YTBOI234567');
  await page.goto('/staff/team');
  await page.getByRole('button', { name: 'Pending independent role reviews' }).click();
  const row = page.locator('tr', { hasText: 'central-target@example.test' });
  await row.getByLabel('Outcome').selectOption('rejected');
  await row.getByLabel('Decision reason').fill('Independent browser rejection');
  await row.getByRole('button', { name: 'Record decision' }).click();
  await expect(page.getByText(/Staff role request rejected/i)).toBeVisible({ timeout: 20000 });
  await page.goto('/staff/team');
  await page.getByRole('button', { name: 'Pending independent role reviews' }).click();
  await expect(page.getByText('central-target@example.test')).toHaveCount(0);
  await page.goto('/staff/staff');
  await expect(page.getByText('central-target@example.test')).toBeVisible();
});