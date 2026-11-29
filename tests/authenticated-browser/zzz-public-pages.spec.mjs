import { test, expect } from '@playwright/test';

const pages = [
  ['/halls', 'Our halls'],
  ['/packages', 'Packages'],
  ['/services', 'Services'],
  ['/gallery', 'Gallery'],
  ['/about', 'About the venue'],
  ['/contact', 'Contact the venue'],
  ['/privacy', 'Privacy'],
  ['/terms', 'Terms'],
];

test('all approved public CMS pages return 200 with content at three widths', async ({ page }) => {
  test.setTimeout(240_000);
  for (const width of [1280, 768, 360]) {
    await page.setViewportSize({ width, height: 900 });
    for (const [path, heading] of pages) {
      const response = await page.goto('http://wizard.localhost:8000' + path);
      expect(response?.status(), path + ' status').toBe(200);
      await expect(page.getByRole('heading', { name: heading, exact: false }).first())
        .toBeVisible({ timeout: 10000 });
      const overflow = await page.evaluate(() =>
        document.documentElement.scrollWidth > window.innerWidth + 1);
      expect(overflow, path + ' overflow at ' + width).toBe(false);
    }
  }
});
