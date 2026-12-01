import {test, expect} from '@playwright/test';
import {inventoryLogin} from './inventory-auth.mjs';

const OWNER = {
  email: 'browser-e2e-inventory-owner-c@example.test',
  password: 'synthetic-inventory-owner-c-only',
  secret: 'KRSXG5AUMVZWK4TT',
};

test('published venue website renders all approved layouts at desktop tablet and phone widths', async ({browser}) => {
  test.setTimeout(900_000);
  const {ctx, page} = await inventoryLogin(browser, OWNER.email, OWNER.password, OWNER.secret,
    {width: 1280, height: 900});
  // Isolate fixture requests: site-layout logs out its synthetic actor, and must
  // never mutate the authenticated Owner browser cookie jar.
  const fixtureContext = await browser.newContext({baseURL: 'http://127.0.0.1:8000'});
  const license = await fixtureContext.request.get('/__test/license-window/valid');
  expect(license.ok()).toBe(true);
  const layouts = [
    ['editorial', 'theme-editorial'],
    ['minimal', 'theme-minimal'],
    ['classic', 'theme-classic'],
  ];
  const publicPage = await ctx.newPage();
  for (const [preset, bodyClass] of layouts) {
    const published = await fixtureContext.request.get('/__test/site-layout/'+preset);
    expect(published.ok(), 'Owner publication must succeed for '+preset).toBe(true);
    for (const viewport of [
      {width: 1280, height: 900},
      {width: 768, height: 1024},
      {width: 360, height: 800},
    ]) {
      await publicPage.setViewportSize(viewport);
      await publicPage.goto('http://wizard.localhost:8000/');
      await expect(publicPage.locator('body')).toHaveClass(new RegExp(bodyClass));
      await expect(publicPage.getByRole('heading', {name: 'Phase 10 celebration venue'})).toBeVisible();
      await expect(publicPage.getByRole('link', {name: 'Halls'}).first()).toHaveAttribute('href', '/halls');
      await expect(publicPage.getByText('Synthetic Test Hall').first()).toBeVisible();
      await expect(publicPage.getByText('12 Synthetic Mall Road, Lahore').first()).toBeVisible();
      await expect(publicPage.getByRole('link', {name: /Get directions/i}).first()).toBeVisible();
      await expect(publicPage.getByRole('link', {name: '+92 300 1234567'}).first())
        .toHaveAttribute('href', 'tel:+923001234567');
      await expect(publicPage.getByRole('link', {name: '+92 300 7654321'}).first())
        .toHaveAttribute('href', 'https://wa.me/923007654321');
      expect(await publicPage.locator('[onclick]').count()).toBe(0);
      expect(await publicPage.locator('img[src*="images.unsplash.com"]').count()).toBe(0);
      if (viewport.width < 500) {
        await publicPage.locator('label.menu-toggle').click();
        await expect(publicPage.getByRole('link', {name: 'Halls'}).first()).toBeVisible();
      }
      const overflow = await publicPage.evaluate(() =>
        document.documentElement.scrollWidth > window.innerWidth + 1);
      expect(overflow, preset+' must not overflow horizontally at '+viewport.width+'px').toBe(false);
    }
  }
  // The real Owner workspace must use the three-pane approved mock geometry,
  // and collapse without horizontal overflow on tablet and phone.
  const websiteResponse = await page.goto('/admin/website');
  expect(websiteResponse?.status(), 'Owner website workspace is accessible').toBe(200);
  await expect(page.getByRole('heading', {name:'Website & CMS'})).toBeVisible();
  const editor = page.locator('.vd-editor-workbench');
  // The site-layout fixture publishes branding only. A newly seeded company
  // can have no SitePage, so the editor legitimately has no selected draft.
  // Create the first private page through the real authorized Owner UI.
  if (await editor.count() === 0) {
    await expect(page.getByText('No accessible page is selected.')).toBeVisible();
    await page.getByLabel('Page title', {exact:true}).fill('Halls');
    await page.getByLabel('Creation reason (no contact information)')
      .fill('Open a first draft for the approved mock GUI acceptance');
    await page.getByRole('button', {name:'Create unpublished page'}).click();
  }
  await expect(editor).toBeVisible({timeout:30000});
  for (const viewport of [
    {width:1280,height:900,columns:3},
    {width:768,height:1024,columns:1},
    {width:360,height:800,columns:1},
  ]) {
    await page.setViewportSize({width:viewport.width,height:viewport.height});
    const columns = await editor.evaluate(element =>
      getComputedStyle(element).gridTemplateColumns.trim().split(/\s+/).length);
    expect(columns, 'mock editor panes at '+viewport.width).toBe(viewport.columns);
    await expect(editor.getByRole('button',{name:'Save draft',exact:true})).toBeVisible();
    await expect(editor.getByRole('heading',{name:'Draft preview'})).toBeVisible();
    const overflow = await page.evaluate(() =>
      document.documentElement.scrollWidth > window.innerWidth + 1);
    expect(overflow, 'website editor must not overflow at '+viewport.width).toBe(false);
    await page.screenshot({path:'docs/evidence/admin-website-mock-'+viewport.width+'.png',fullPage:true});
  }
  await publicPage.close();
  await fixtureContext.close();
  await ctx.close();
});