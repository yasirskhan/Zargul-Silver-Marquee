import { test, expect } from '@playwright/test';

test('fresh installation booking becomes invoice payment receipt and finance journal', async ({ page }) => {
  test.setTimeout(300_000);
  await page.request.get('/__test/license-window/valid');
  const prepared = await page.request.get('/__test/booking-fixture/finance-setup');
  expect(prepared.ok(), await prepared.text()).toBe(true);
  const catalog = await prepared.json();
  expect(catalog.seatingRevision).toBeGreaterThan(0);
  expect(catalog.addonRevision).toBeGreaterThan(0);
  await page.request.get('/__test/booking-fixture/reset');
  await page.goto('http://wizard.localhost:8000/book');
  await page.locator('input[name="event_date"]').fill('2027-08-20');
  await page.locator('select[name="program"]').selectOption('evening');
  await page.locator('input[name="guests"]').fill('120');
  await page.getByRole('button', { name: /See available halls/i }).click();
  const hall = page.locator('.card').filter({ hasText: 'Phase 10 Booking Hall' }).filter({ has: page.getByRole('button', { name: 'Review this hall' }) });
  await hall.getByRole('button', { name: 'Review this hall' }).click();
  await page.locator('input[name="first_name"]').fill('Fresh');
  await page.locator('input[name="last_name"]').fill('Journey');
  await page.locator('input[name="email"]').fill('fresh-journey@example.test');
  await page.locator('input[name="phone"]').fill('03001234567');
  await page.getByRole('button', { name: /Send verification code/i }).click();
  await page.locator('input[name="code"]').fill('123456');
  await page.getByRole('button', { name: /Verify and hold my date/i }).click();
  await expect(page.getByRole('heading', { name: 'Temporary hold created' })).toBeVisible();
  const body = await page.locator('body').innerText();
  const token = body.match(/cancellation token private:\s*([a-f0-9]{64})/i)?.[1];
  expect(token).toBeTruthy();
  const fixture = await page.request.get('/__test/booking-fixture');
  const { companyId } = await fixture.json();
  const verified = await page.request.get('/__test/booking-fixture/verify', { params: {
    company_id: companyId, token, reference: 'FRESH-'+token.slice(0, 12),
  }});
  expect(verified.ok()).toBe(true);
  await page.getByRole('button', { name: /Confirm booking after verified deposit/i }).click();
  await expect(page.getByRole('heading', { name: 'Booking confirmed' })).toBeVisible();
  const finance = await page.request.get('/__test/booking-fixture/finance');
  expect(finance.ok(), await finance.text()).toBe(true);
  const result = await finance.json();
  expect(result.invoiceNumber).toMatch(/^INV-/);
  expect(result.reservationId).toMatch(/^[a-f0-9-]{36}$/);
  expect(result.paymentId).toMatch(/^[a-f0-9-]{36}$/);
  expect(result.summary.totalMinor).toBeGreaterThan(0);
  expect(result.summary.paidMinor).toBeGreaterThan(0);
  expect(result.summary.dueMinor).toBe(result.summary.totalMinor - result.summary.paidMinor);
  expect(result.summary.payments[0].receiptNumber).toMatch(/^RCT-/);
  expect(result.summary.payments[0].journalId).toMatch(/^[a-f0-9-]{36}$/);
});
