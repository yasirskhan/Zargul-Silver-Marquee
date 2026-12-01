import {test, expect} from '@playwright/test';
import {mkdir} from 'node:fs/promises';

test('customer books a hall through quote hold verified deposit and status at three viewports', async ({page}) => {
  test.setTimeout(600_000);
  await mkdir('test-results/gui-parity/live/public', {recursive:true});
  await page.request.get('/__test/license-window/valid');
  const fixture = await page.request.get('/__test/booking-fixture');
  expect(fixture.ok()).toBe(true);
  const {companyId} = await fixture.json();

  for (const viewport of [
    {width: 1280, height: 900},
    {width: 768, height: 1024},
    {width: 360, height: 800},
  ]) {
    await page.request.get('/__test/booking-fixture/reset');
    await page.setViewportSize(viewport);
    await page.goto('http://wizard.localhost:8000/book');
    if (viewport.width <= 800) {
      const nav = page.getByRole('navigation', {name: 'Booking navigation'});
      await expect(nav).toBeHidden();
      await page.locator('label.booking-menu').click();
      await expect(nav).toBeVisible();
      await expect(nav.getByRole('link', {name: 'Our Halls'})).toHaveAttribute('href', '/#halls');
      await page.locator('label.booking-menu').click();
      await expect(nav).toBeHidden();
    }
    await page.locator('input[name="event_date"]').fill('2027-12-12');
    await page.locator('select[name="program"]').selectOption('evening');
    await page.locator('input[name="guests"]').fill('120');
    await page.getByRole('button', {name: 'See available halls and price'}).click();
    await expect(page.getByRole('heading', {name: 'Step 2 of 3 — choose a hall'})).toBeVisible();
    const hallCard = page.locator('.card').filter({hasText: 'Phase 10 Booking Hall'}).first();
    await expect(hallCard).toContainText('Phase 10 Booking Hall');
    await hallCard.getByRole('button', {name: 'Review this hall'}).click();
    await expect(page.getByRole('heading', {name: 'Step 3 of 3 — review and request hold'})).toBeVisible();
    await page.locator('input[name="first_name"]').fill('Browser');
    await page.locator('input[name="last_name"]').fill('Booking Customer');
    await page.locator('input[name="email"]').fill('browser-booking@example.test');
    await page.locator('input[name="phone"]').fill('03001234567');
    await page.getByRole('button', {name: 'Send verification code'}).click();
    await expect(page.getByRole('heading', {name: 'Verify your email'})).toBeVisible();
    await page.locator('input[name="code"]').fill('123456');
    await page.getByRole('button', {name: 'Verify and hold my date'}).click();
    await expect(page.getByRole('heading', {name: 'Temporary hold created'})).toBeVisible();    await expect(page.locator('#hold-id')).toHaveText(
      /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/);
    const bodyText = await page.locator('body').innerText();
    const tokenMatch = bodyText.match(/cancellation token private:\s*([a-f0-9]{64})/i);
    expect(tokenMatch).not.toBeNull();
    const token = tokenMatch[1];
    const verified = await page.request.get('/__test/booking-fixture/verify', {params: {
      company_id: companyId,
      token: token,
      reference: 'SYNTH-'+token.slice(0, 12),
    }});
    expect(verified.ok()).toBe(true);
    await page.getByRole('button', {name: 'Confirm booking after verified deposit'}).click();
    await expect(page.getByRole('heading', {name: 'Booking confirmed'})).toBeVisible();
    await expect(page.getByText('verified 5% deposit')).toBeVisible();
    await page.goto('http://wizard.localhost:8000/book/status?token='+token);
    await expect(page.getByText('Status: confirmed')).toBeVisible();
    await page.screenshot({
      path: 'test-results/gui-parity/live/public/status-'+viewport.width+'.png',
      animations: 'disabled',
      fullPage: false,
    });
    const overflow = await page.evaluate(() =>
      document.documentElement.scrollWidth > window.innerWidth + 1);
    expect(overflow, 'booking must not overflow at '+viewport.width+'px').toBe(false);
    await page.request.get('/__test/booking-fixture/reset');
  }
});
