import type { Page } from '@playwright/test';
import { accountValues, benchCommand, createWebsiteCustomer, deleteCreated, expect, loginOn, test, uniqueEmail } from './helpers';

/**
 * CUS14: a customer attribute made required after customers exist (for example a VAT number added to the registration form). Core checks
 * every required attribute when the customer is saved, and its checkout controller validates the customer before the checkout opens.
 * This records what a customer without a value can still do: login, newsletter, a new address in the address book and the password
 * reset work; the checkout (also by its own URL /hyva_checkout/) sends the customer to Account Information with core's message until the value is given; Account Information
 * asks for it; PUT /V1/customers/me and creating a customer without the value are refused.
 */
const VAT = 'e2e_c_vatreq';
const ACCOUNT_FORMS = 'customer_account_create,customer_account_edit';

type Mail = { id: string; subject: string; text: string; html: string };
const mailsTo = (address: string): Mail[] => JSON.parse(benchCommand('E2E_ASSERT_CMD', ['mail', address]));

let email = '';
let apiEmail = '';

test.beforeEach(() => {
    // the customer exists first, then the attribute becomes required: the customer has no value
    benchCommand('E2E_FIXTURE_CMD', ['create-attributes', 'customer', `--forms=${ACCOUNT_FORMS}`, VAT]);
    email = uniqueEmail('cus14');
    createWebsiteCustomer(email, 1);
    apiEmail = uniqueEmail('cus14api');
    createWebsiteCustomer(apiEmail, 1);
    benchCommand('E2E_FIXTURE_CMD', ['set-attribute', VAT, 'required=1', `forms=${ACCOUNT_FORMS}`]);
    benchCommand('E2E_ASSERT_CMD', ['mail-delete', email]);
    expect(accountValues(email).customer_attributes[VAT] ?? null, 'no value').toBeNull();
});

test.afterEach(() => {
    benchCommand('E2E_ASSERT_CMD', ['mail-delete', email]);
    deleteCreated(VAT);
});

async function fillAddressForm(page: Page): Promise<void> {
    await page.locator('[name="firstname"]').fill('Missing');
    await page.locator('[name="lastname"]').fill('Value');
    await page.locator('[name="telephone"]').fill('5551230000');
    await page.locator('[name="street[]"]').first().fill('1 Missing Street');
    await page.locator('[name="postcode"]').fill('75001');
    await page.locator('[name="city"]').fill('Dallas');
    const country = page.locator('[name="country_id"]');
    if ((await country.inputValue()) !== 'US') await country.selectOption({ label: 'United States' });
    const region = page.locator('select[name="region_id"]');
    await expect.poll(async () => region.locator('option').count()).toBeGreaterThan(1);
    await region.selectOption({ label: 'Texas' });
    await page.locator('[name="e2e_a_req"]').fill('required value');
}

test('CUS14: login, newsletter and address book work; the checkout sends the customer to Account Information', { tag: ['@CUS14'] }, async ({ page }) => {
    test.setTimeout(300_000);
    await loginOn(page, '', email);

    // newsletter: core saves the customer without the attribute check
    await page.goto('/newsletter/manage/');
    await page.locator('[name="is_subscribed"]').check();
    await page.locator('form[action*="newsletter/manage/save"] button[type="submit"]').click();
    await expect(page.locator('body')).toContainText(/saved your subscription|confirmation request has been sent/i);
    await expect(page.locator('body')).not.toContainText(/something went wrong/i);

    // a new address in the address book (default billing and shipping)
    await page.goto('/customer/address/new/');
    await fillAddressForm(page);
    await page.getByRole('button', { name: /save address/i }).click();
    await expect(page).toHaveURL(/customer\/address(\/index)?\/?$/);
    expect(Object.keys(accountValues(email).addresses), 'the address is saved').toHaveLength(1);

    // the checkout: core validates the customer first and sends it to Account Information with its message
    await page.goto(process.env.E2E_PRODUCT_URL || '/strive-shoulder-pack.html');
    await Promise.all([
        page.waitForResponse((response) => response.url().includes('/checkout/cart/add'), { timeout: 20_000 }),
        page.locator('#product-addtocart-button').click(),
    ]);
    await page.goto('/checkout/');
    await expect(page).toHaveURL(/customer\/account\/edit/);
    await expect(page.locator('body')).toContainText(`The "ADM ${VAT}" attribute value is empty. Set the attribute and try again.`);

    // the Hyvä Checkout's own URL skips core's check (its controller is not core's Onepage): the module runs the same check there
    await page.goto('/hyva_checkout/');
    await expect(page).toHaveURL(/customer\/account\/edit/);
    await expect(page.locator('body')).toContainText(`The "ADM ${VAT}" attribute value is empty. Set the attribute and try again.`);

    // with the value given in Account Information the checkout opens
    await page.locator(`[name="${VAT}"]`).fill('IT12345678901');
    await page.locator('form[action*="editPost"] button[type="submit"]').click();
    await expect(page).toHaveURL(/customer\/account\/?$/);
    await page.goto('/checkout/');
    await expect(page).toHaveURL(/\/checkout\/?$/);
    await expect(page.locator('[data-mageos-cca-customer]').first()).toBeAttached();
    await page.goto('/hyva_checkout/');
    await expect(page).toHaveURL(/\/hyva_checkout\/?$/);
});

test('CUS14: the password reset works without the required value', { tag: ['@CUS14'] }, async ({ page }) => {
    // the bench's forgot-password form has a CAPTCHA: the same core calls are run by the fixture command
    const result = JSON.parse(benchCommand('E2E_FIXTURE_CMD', ['password-reset', email]));
    expect(result, 'request and reset').toEqual({ request: 'ok', reset: 'ok' });
    await expect.poll(() => mailsTo(email).some((m) => /password/i.test(m.subject)), { timeout: 40_000, intervals: [2000], message: 'the reset mail' }).toBe(true);

    // the new password signs in
    const newPassword = `${process.env.E2E_CUSTOMER_PASSWORD as string}Rx9`;
    await page.goto('/customer/account/login/');
    const form = page.locator('form[action*="loginPost"]');
    await form.locator('[name="login[username]"]').fill(email);
    await form.locator('[name="login[password]"]').fill(newPassword);
    await form.locator('button[type="submit"]').click();
    await page.waitForURL(/customer\/account(?!\/login)/, { timeout: 20_000 });
});

test('CUS14: Account Information and PUT customers/me ask for the value; a new customer needs it', { tag: ['@CUS14'] }, async ({ page, request }) => {
    // the customer API refuses a save without the value (core's check), with a message naming it
    const tokenResponse = await request.post('/rest/V1/integration/customer/token', { data: { username: apiEmail, password: process.env.E2E_CUSTOMER_PASSWORD } });
    expect(tokenResponse.ok()).toBe(true);
    const headers = { Authorization: `Bearer ${await tokenResponse.json()}` };
    const me = await (await request.get('/rest/V1/customers/me', { headers })).json();
    const put = await request.put('/rest/V1/customers/me', { headers, data: { customer: { ...me, firstname: 'Changed' } } });
    expect(put.status(), await put.text()).toBe(400);
    expect(await put.text()).toContain(`ADM ${VAT}`);

    // a customer created without the value (a script, an import through the repository) is refused too
    expect(() => createWebsiteCustomer(uniqueEmail('cus14new'), 1), 'creating a customer without the value').toThrow();

    // Account Information asks for it
    await loginOn(page, '', email);
    await page.goto('/customer/account/edit/');
    const field = page.locator(`[name="${VAT}"]`);
    await expect(field).toBeVisible();
    await page.locator('form[action*="editPost"] button[type="submit"]').click();
    expect(await field.evaluate((element: HTMLInputElement) => element.validity.valueMissing), 'the form asks for it').toBe(true);
    await field.fill('IT12345678901');
    await page.locator('form[action*="editPost"] button[type="submit"]').click();
    await expect(page).toHaveURL(/customer\/account\/?$/);
    expect(accountValues(email).customer_attributes[VAT]).toBe('IT12345678901');
});
