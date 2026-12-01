import { expect } from '@playwright/test';

const region = (page, name) => page.getByRole('region', { name, exact: true });
const idFrom = text => text.match(/[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}/i)?.[0];
// Livewire 4 derives its endpoint prefix from each installation's APP_KEY.
const livewirePost = (response, endpoint) => response.request().method() === 'POST'
  && new RegExp(`^/livewire(?:-[a-f0-9]{8})?/${endpoint}$`).test(new URL(response.url()).pathname);

async function focus(page, hallId) {
  await page.goto('/admin/hall-inventory');
  const select = page.locator('select[wire\\:model\\.live="hallId"]');
  await expect(select).toBeVisible();
  if (await select.inputValue() !== hallId) {
    await Promise.all([
      page.waitForResponse(r => livewirePost(r, 'update')),
      select.selectOption(hallId),
    ]);
  }
  await page.getByRole('button', { name: 'Stock & counts', exact: true }).click();
  await expect(region(page, 'Purchased stock request and receipt history')).toBeVisible();
}

async function attach(page, purchaseId, kind, file) {
  const form = page.getByRole('form', { name: 'Upload private purchase and receiving evidence' });
  await form.getByLabel('Purchase claim').selectOption(purchaseId);
  await form.getByLabel('Evidence type').selectOption(kind);
  const [uploaded, hydrated] = await Promise.all([
    page.waitForResponse(r => livewirePost(r, 'upload-file')),
    page.waitForResponse(r => livewirePost(r, 'update') && r.request().postData()?.includes('_finishUpload')),
    form.getByLabel('Original file').setInputFiles(file),
  ]);
  expect(uploaded.ok(), 'Real HTTP upload must succeed').toBe(true);
  expect(hydrated.ok(), 'Livewire must accept the uploaded temporary file').toBe(true);
  await form.getByRole('button', { name: 'Save private evidence' }).click();
  await expect(form.getByRole('status')).toContainText('Private evidence saved:');
}

async function preview(page) {
  const history = region(page, 'Hall physical count history');
  await history.getByRole('button', { name: 'Refresh count history' }).click();
  await history.locator('article').filter({ hasText: 'Fresh Received Chairs' })
    .getByRole('button', { name: 'Preview count-to-book variance' }).click();
  await expect(region(page, 'Immutable physical count variance preview')).toBeVisible();
}

export async function inventoryJourney({ owner, receiver, reviewer, hallId, stage, snap }) {
  await focus(owner, hallId);
  const cat = region(owner, 'Create hall inventory catalog item');
  await cat.getByLabel('Item name').fill('Fresh Received Chairs');
  await cat.getByLabel('Category').selectOption('Furniture');
  await cat.getByLabel('Minimum quantity target (not current stock)').fill('10');
  await cat.getByLabel('Reason for creating item').fill('Fresh installation receiving catalog');
  await cat.getByRole('button', { name: 'Add hall item' }).click();
  await expect(cat.getByRole('status')).toContainText('Fresh Received Chairs');

  const purchasing = region(owner, 'Purchased stock request and receipt history');
  await purchasing.getByLabel('Hall inventory item').selectOption({ label: 'Fresh Received Chairs (piece)' });
  await purchasing.getByLabel('Quantity delivered or expected').fill('20');
  await purchasing.getByLabel('Supplier / vendor name').fill('Synthetic Chair Supplier');
  await purchasing.getByLabel('Supplier document reference').fill('FRESH-CHAIRS-20');
  await purchasing.getByLabel(/Evidence reference \/ document fingerprint/).fill('Synthetic supplier evidence for isolated acceptance');
  await purchasing.getByLabel('Receiving request reason').fill('Receive twenty chairs using independent receiving and review');
  await purchasing.getByRole('button', { name: 'Submit unverified purchase claim' }).click();
  const claim = purchasing.getByRole('status').filter({ hasText: 'Purchase claim saved:' });
  await expect(claim).toBeVisible();
  const purchaseId = idFrom(await claim.innerText());
  expect(purchaseId).toBeTruthy();
  // The requester has no option to witness their own delivery.
  await expect(owner.getByRole('form', { name: 'Record physical purchase receiving' })
    .getByLabel('Purchase claim').locator('option[value="' + purchaseId + '"]')).toHaveCount(0);
  await attach(owner, purchaseId, 'supplier_document', {
    name: 'fresh-supplier.pdf', mimeType: 'application/pdf',
    buffer: Buffer.from('%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF'),
  });

  await focus(receiver, hallId);
  const receiving = receiver.getByRole('form', { name: 'Record physical purchase receiving' });
  await receiving.getByLabel('Purchase claim').selectOption(purchaseId);
  await receiving.getByLabel('Quantity physically counted').fill('20');
  await receiving.getByLabel('Physical evidence reference (not verified)').fill('Synthetic independent physical receiving photograph');
  await receiving.getByLabel('Condition notes').fill('Twenty usable chairs counted on delivery');
  await receiving.getByRole('button', { name: 'Record physical receiving assertion only' }).click();
  const receipt = region(receiver, 'Purchased stock request and receipt history').getByRole('status').filter({ hasText: 'Receiving record' });
  await expect(receipt).toBeVisible();
  const receiptId = idFrom(await receipt.innerText());
  expect(receiptId).toBeTruthy();
  await attach(receiver, purchaseId, 'receiving_photo', {
    name: 'fresh-receiving.png', mimeType: 'image/png',
    buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScLJ5QAAAABJRU5ErkJggg==', 'base64'),
  });
  await expect(receiver.getByRole('form', { name: 'Independently review physical receiving' })).toHaveCount(0);

  await focus(reviewer, hallId);
  const review = reviewer.getByRole('form', { name: 'Independently review physical receiving' });
  await review.getByLabel('Receiving assertion').selectOption(receiptId);
  await review.getByLabel('Review notes').fill('Independent third actor reviewed twenty received chairs and private evidence');
  await review.getByRole('button', { name: 'Record independent review only' }).click();
  const history = region(reviewer, 'Purchased stock request and receipt history');
  await expect(history.getByRole('status').filter({ hasText: 'Review ' })).toBeVisible();
  const record = history.locator('article').filter({ hasText: 'Claim ID: ' + purchaseId });
  await record.getByRole('button', { name: 'Accept purchased stock (no financial entry)' }).click();
  await expect(record).toContainText('Owned inventory posted: YES. Financially posted: NO.');
  stage('inventory-received', purchaseId);

  await focus(owner, hallId);
  const count = region(owner, 'Physical inventory stocktake');
  await count.getByLabel('Audit type').selectOption('monthly');
  await count.getByRole('button', { name: '+ Add item row' }).click();
  await count.locator('select[wire\\:model="countRows.0.itemId"]').selectOption({ label: 'Fresh Received Chairs' });
  await count.locator('select[wire\\:model="countRows.0.ownership"]').selectOption('owned');
  await count.locator('input[wire\\:model="countRows.0.usableCount"]').fill('19');
  await count.locator('input[wire\\:model="countRows.0.damagedCount"]').fill('1');
  await count.getByLabel('Count reason / observations').fill('One received chair was damaged; twenty owned chairs remain in total');
  await count.getByRole('button', { name: 'Save physical count evidence' }).click();
  await expect(count.getByRole('status')).toContainText('Inventory balances were not adjusted.');
  await preview(owner);
  const ownerVariance = region(owner, 'Immutable physical count variance preview');
  await ownerVariance.getByLabel('Reason for reviewing physical discrepancy').fill('The physical counter must not approve their own discrepancy');
  const [denial] = await Promise.all([
    owner.waitForResponse(r => livewirePost(r, 'update')),
    ownerVariance.getByRole('button', { name: 'Record independent variance review' }).click(),
  ]);
  expect(denial.status(), 'Counter self-approval must be rejected by the server').toBe(403);
  stage('inventory-denied', purchaseId);

  await focus(reviewer, hallId);
  await preview(reviewer);
  const variance = region(reviewer, 'Immutable physical count variance preview');
  await variance.getByLabel('Reason for reviewing physical discrepancy').fill('Independent reviewer verified nineteen usable and one damaged chair');
  await variance.getByRole('button', { name: 'Record independent variance review' }).click();
  await expect(variance.getByText('An independent reviewer recorded the discrepancy.', { exact: false })).toBeVisible();
  await variance.getByLabel('Reason for independently reviewed condition correction').fill('Reclassify one received chair as damaged while conserving twenty owned units');
  await variance.getByRole('button', { name: 'Reclassify owned condition', exact: true }).click();
  await expect(variance).toContainText('OWNED CONDITION RECLASSIFIED');
  stage('inventory', purchaseId);
  await snap(reviewer, 'inventory-received-and-adjusted');
}
