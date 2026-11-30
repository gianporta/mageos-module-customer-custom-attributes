import type { Page } from '@playwright/test';
import { accountValues, benchCommand, createWebsiteCustomer, deleteSavedAddresses, expect, ITA, loginOn, requireSecondWebsite, test, uniqueEmail } from './helpers';

/**
 * CUS13: date attributes in the storefront account forms of a store whose locale has a short date format that is not ISO (the Italy
 * store view, it_IT: dd/MM/yy). The forms show native date inputs, which always send YYYY-MM-DD; core's locale date filter cannot read
 * that value and dropped it without a message. The date must be saved in the registration, Account Information and address book forms.
 * Fixtures: e2e_c_date (customer, account forms), e2e_a_date (address, address book; at most 2027-12-31).
 */
requireSecondWebsite();

// e2e_c_req and e2e_c_rmulti are required but only in the checkout forms: core would refuse every registration (see CUS12)
const CHECKOUT_ONLY = ['e2e_c_req', 'e2e_c_rmulti'];
const emails: string[] = [];

test.afterEach(() => {
    for (const code of CHECKOUT_ONLY) benchCommand('E2E_FIXTURE_CMD', ['set-attribute', code, 'required=1', 'forms=mageos_hyva_checkout,adminhtml_checkout']);
    for (const email of emails.splice(0)) deleteSavedAddresses(email);
});

const day = (value: string | null | undefined) => (value ?? '').slice(0, 10);

async function italianCustomer(page: Page): Promise<string> {
    const email = uniqueEmail('cus13');
    createWebsiteCustomer(email, 2);
    emails.push(email);
    await loginOn(page, ITA, email);
    return email;
}

test('CUS13: registration on the Italian store saves the date', { tag: ['@CUS13'] }, async ({ page }) => {
    test.skip(!process.env.E2E_CUSTOMER_PASSWORD, 'E2E_CUSTOMER_PASSWORD is not set');
    for (const code of CHECKOUT_ONLY) benchCommand('E2E_FIXTURE_CMD', ['set-attribute', code, 'required=0', 'forms=mageos_hyva_checkout,adminhtml_checkout']);
    const email = uniqueEmail('cus13reg');
    emails.push(email);
    const password = process.env.E2E_CUSTOMER_PASSWORD as string;

    await page.goto(`${ITA}/customer/account/create/`);
    const form = page.locator('form[action*="createpost"]');
    await form.locator('[name="firstname"]').fill('Maria');
    await form.locator('[name="lastname"]').fill('Rossi');
    await form.locator('[name="email"]').fill(email);
    await form.locator('[name="password"]').fill(password);
    await form.locator('[name="password_confirmation"]').fill(password);
    await form.locator('[name="e2e_c_areq"]').fill('richiesto');
    await expect(form.locator('[name="e2e_c_date"]')).toHaveAttribute('type', 'date');
    await form.locator('[name="e2e_c_date"]').fill('2026-05-10');
    await form.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/customer\/account\/?$/, { timeout: 30_000 });

    expect(day(accountValues(email).customer_attributes.e2e_c_date), 'the date of the registration').toBe('2026-05-10');
});

test('CUS13: Account Information on the Italian store saves the date and shows it again', { tag: ['@CUS13'] }, async ({ page }) => {
    const email = await italianCustomer(page);
    await page.goto(`${ITA}/customer/account/edit/`);
    await page.locator('[name="e2e_c_areq"]').fill('richiesto');
    await page.locator('[name="e2e_c_date"]').fill('2026-12-31');
    await page.locator('form[action*="editPost"] button[type="submit"]').click();
    await expect(page).toHaveURL(/customer\/account\/?$/);

    expect(day(accountValues(email).customer_attributes.e2e_c_date), 'the date of Account Information').toBe('2026-12-31');
    await page.goto(`${ITA}/customer/account/edit/`);
    await expect(page.locator('[name="e2e_c_date"]')).toHaveValue('2026-12-31');
});

test('CUS13: the address book on the Italian store saves the date of a new address', { tag: ['@CUS13'] }, async ({ page }) => {
    const email = await italianCustomer(page);
    await page.goto(`${ITA}/customer/address/new/`);
    await page.locator('[name="firstname"]').fill('Maria');
    await page.locator('[name="lastname"]').fill('Rossi');
    await page.locator('[name="telephone"]').fill('0612345678');
    await page.locator('[name="street[]"]').first().fill('Via Roma 1');
    await page.locator('[name="city"]').fill('Roma');
    await page.locator('[name="postcode"]').fill('00100');
    const country = page.locator('[name="country_id"]');
    if ((await country.inputValue()) !== 'IT') await country.selectOption('IT');
    const region = page.locator('select[name="region_id"]');
    await expect.poll(async () => region.locator('option').count()).toBeGreaterThan(1);
    await region.selectOption({ label: 'Roma' });
    await page.locator('[name="e2e_a_req"]').fill('richiesto');
    await page.locator('[name="e2e_a_date"]').fill('2027-03-15');
    await page.getByRole('button', { name: /save address|salva indirizzo/i }).click();
    await expect(page).toHaveURL(/customer\/address(\/index)?\/?$/);

    const saved = Object.values(accountValues(email).addresses);
    expect(saved, 'one saved address').toHaveLength(1);
    expect(day(saved[0].e2e_a_date), 'the date of the address').toBe('2027-03-15');
});
