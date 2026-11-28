import { test, expect } from '@playwright/test';
import { createHmac } from 'node:crypto';

function base32(input){const a='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';let bits=0,v=0;const out=[];for(const ch of input.toUpperCase()){const d=a.indexOf(ch);if(d<0)throw new Error('bad secret');v=(v<<5)|d;bits+=5;if(bits>=8){bits-=8;out.push((v>>>bits)&255);}}return Buffer.from(out);}
function totp(secret){const c=Buffer.alloc(8);c.writeBigUInt64BE(BigInt(Math.floor(Date.now()/30000)));const d=createHmac('sha1',base32(secret)).update(c).digest();const o=d[19]&15;return String((d.readUInt32BE(o)&0x7fffffff)%1000000).padStart(6,'0');}
async function login(page,email,password,secret){await page.goto('/admin/login');await page.locator('input[type=email]').fill(email);await page.getByLabel(/Password/).fill(password);await page.getByRole('button',{name:/sign in|log in/i}).first().click();const code=page.locator('input[autocomplete="one-time-code"]:visible, input[id*="code"]:visible').first();await expect(code).toBeVisible({timeout:25000});await code.fill(totp(secret));await page.waitForURL(u=>!new URL(u).pathname.startsWith('/admin/login')&&!new URL(u).pathname.startsWith('/admin/multi-factor-authentication'));}

test('active manager session is denied immediately after Owner revocation', async ({ browser }) => {
  test.setTimeout(360_000);
  const managerContext=await browser.newContext();
  const manager=await managerContext.newPage();
  await manager.waitForTimeout(65_000);
  await login(manager,'browser-e2e-inventory-manager-a@example.test','synthetic-inventory-manager-a-only','JBSWY3DPEHPK3PXP');
  await manager.goto('/admin/hall-inventory');
  await expect(manager.getByRole('heading',{name:'Hall Inventory'}).first()).toBeVisible({timeout:20000});

  const ownerContext=await browser.newContext();
  const owner=await ownerContext.newPage();
  await login(owner,'browser-e2e-inventory-owner-c@example.test','synthetic-inventory-owner-c-only','KRSXG5AUMVZWK4TT');
  await owner.goto('/admin/staff-management');
  const row=owner.locator('tr',{hasText:'browser-e2e-inventory-manager-a@example.test'});
  await row.getByRole('button',{name:/Manage/i}).click();
  await owner.waitForTimeout(500);
  await owner.locator('textarea[wire\\:model="staffReason"]').fill('Revoke during active manager acceptance session');
  await owner.getByRole('button',{name:/Revoke staff membership/i}).click();
  await expect(owner.getByText(/revoked|revocation/i).first()).toBeVisible({timeout:20000});

  const response=await manager.goto('/admin/hall-inventory');
  expect([403, 302]).toContain(response?.status());
  if (manager.url().includes('/admin/hall-inventory')) {
    await expect(manager.getByRole('heading', { name: '403' })).toBeVisible();
  } else {
    expect(manager.url()).toContain('/admin/login');
  }
  await managerContext.close();
  await ownerContext.close();
});
