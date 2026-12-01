import type { Page } from '@playwright/test';
import { accountValues, benchCommand, customerEmail, deleteSavedAddresses, expect, test } from './helpers';

/**
 * DEP20: a dropdown hidden by a rule in the account address form is disabled, so it is not sent. Core's form handling puts false into
 * every form field that was not sent, which was saved as 0 for a dropdown ("E2E Address Nested Middle: 0" in the address text), and
 * which overwrote the stored value of an existing address. Nothing must be stored for a new address, and an existing one keeps its value.
 * Fixtures: the rule e2e_a_nroot = On shows the dropdown e2e_a_nsel (Yes/No).
 */
const email = customerEmail();

test.afterEach(() => {
    deleteSavedAddresses(email);
});

async function fillAddressForm(page: Page): Promise<void> {
    await page.locator('[name="firstname"]').fill('Hidden');
    await page.locator('[name="lastname"]').fill('Dropdown');
    await page.locator('[name="telephone"]').fill('5551230000');
    await page.locator('[name="street[]"]').first().fill('1 Hidden Street');
    await page.locator('[name="postcode"]').fill('75001');
    await page.locator('[name="city"]').fill('Dallas');
    const country = page.locator('[name="country_id"]');
    if ((await country.inputValue()) !== 'US') await country.selectOption({ label: 'United States' });
    const region = page.locator('select[name="region_id"]');
    await region.waitFor({ state: 'visible', timeout: 5_000 });
    await expect.poll(async () => region.locator('option').count()).toBeGreaterThan(1);
    await region.selectOption({ label: 'Texas' });
    await page.locator('[name="e2e_a_req"]').fill('required value');
}

const save = (page: Page) => page.getByRole('button', { name: /save address/i }).click();
const nested = (page: Page) => page.locator('[name="e2e_a_nsel"]');

test('DEP20: a new address with the dropdown hidden stores nothing for it, and the address text has no "0"', { tag: ['@DEP20'] }, async ({ customerPage: page }) => {
    deleteSavedAddresses(email);
    await page.goto('/customer/address/new/');
    await fillAddressForm(page);
    await page.locator('[name="e2e_a_nroot"]').selectOption({ label: 'Off' });
    await expect(nested(page)).toBeHidden();
    await expect(nested(page)).toBeDisabled();
    await save(page);
    await expect(page).toHaveURL(/customer\/address(\/index)?\/?$/);

    const [saved] = Object.values(accountValues(email).addresses);
    expect(saved.e2e_a_nroot, 'the parent is saved').toMatch(/^\d+$/);
    expect(saved.e2e_a_nsel ?? null, 'nothing for the hidden dropdown').toBeNull();
    await expect(page.locator('main, #maincontent').first()).not.toContainText('Nested Middle: 0');
});

test('DEP20: an existing address keeps the stored value of a dropdown hidden in the form', { tag: ['@DEP20'] }, async ({ customerPage: page }) => {
    benchCommand('E2E_FIXTURE_CMD', ['set-address', email, 'e2e_a_nroot=On', 'e2e_a_nsel=Yes', 'e2e_a_req=required value']);
    const [[id, before]] = Object.entries(accountValues(email).addresses);
    expect(before.e2e_a_nsel, 'stored before').toMatch(/^\d+$/);

    await page.goto(`/customer/address/edit/id/${id}/`);
    await expect(nested(page)).toBeVisible();
    await page.locator('[name="e2e_a_nroot"]').selectOption({ label: 'Off' });
    await expect(nested(page)).toBeHidden();
    await save(page);
    await expect(page).toHaveURL(/customer\/address(\/index)?\/?$/);

    const after = accountValues(email).addresses[id];
    expect(after.e2e_a_nroot, 'the parent changed').not.toBe(before.e2e_a_nroot);
    expect(after.e2e_a_nsel, 'the hidden dropdown keeps its value').toBe(before.e2e_a_nsel);
});
