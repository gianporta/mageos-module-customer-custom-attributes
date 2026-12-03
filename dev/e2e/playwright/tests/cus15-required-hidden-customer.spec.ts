import type { Page } from '@playwright/test';
import { benchCommand, createWebsiteCustomer, deleteCreated, expect, loginOn, test, uniqueEmail } from './helpers';

/**
 * CUS15: a required customer attribute that the customer group restriction hides for the customer, and that has no value.
 * Core's checkout controller validates the whole customer (AccountManagement::validate(), the EAV backend validator) before the
 * checkout opens and sends a customer with an empty required attribute to Account Information. A hidden attribute is not
 * required (same rule as the forms), so the checkout opens; a visible one still sends the customer to Account Information (CUS14).
 * The website's "Required: Yes" (read by core before the attribute's own flag) is switched off together with it.
 */
const CODE = 'e2e_c_hidreq';
const FORMS = 'customer_account_create,customer_account_edit';
let email = '';

test.afterEach(() => {
    deleteCreated(CODE);
});

async function addToCart(page: Page): Promise<void> {
    await page.goto(process.env.E2E_PRODUCT_URL || '/strive-shoulder-pack.html');
    await Promise.all([
        page.waitForResponse((response) => response.url().includes('/checkout/cart/add'), { timeout: 20_000 }),
        page.locator('#product-addtocart-button').click(),
    ]);
}

test('CUS15: required, hidden by the group and empty: the checkout opens', { tag: ['@CUS15'] }, async ({ page }) => {
    test.setTimeout(300_000);
    // required for Wholesale only; the customer is General (group 1)
    benchCommand('E2E_FIXTURE_CMD', ['create-attributes', 'customer', `--forms=${FORMS}`, '--required', '--groups=2', CODE]);
    email = uniqueEmail('cus15');
    createWebsiteCustomer(email, 1);
    await loginOn(page, '', email);
    await addToCart(page);

    await page.goto('/checkout/');
    await expect(page).toHaveURL(/\/checkout\/?$/);
    await expect(page.locator('body')).not.toContainText('attribute value is empty');
    await expect(page.locator('[data-mageos-cca-customer]').first()).toBeAttached();
    // the Hyvä Checkout's own URL runs the same check
    await page.goto('/hyva_checkout/');
    await expect(page).toHaveURL(/\/hyva_checkout\/?$/);
    await expect(page.locator('body')).not.toContainText('attribute value is empty');
});

test('CUS15: optional, but required by the website override, hidden by the group: account and checkout work', { tag: ['@CUS15'] }, async ({ page }) => {
    test.setTimeout(300_000);
    benchCommand('E2E_FIXTURE_CMD', ['create-attributes', 'customer', `--forms=${FORMS}`, '--groups=2', CODE]);
    benchCommand('E2E_FIXTURE_CMD', ['set-website', CODE, '1', 'required=1']);
    email = uniqueEmail('cus15w');
    createWebsiteCustomer(email, 1);
    await loginOn(page, '', email);

    // Account Information saves without the hidden field
    await page.goto('/customer/account/edit/');
    await expect(page.locator(`[name="${CODE}"]`)).toBeHidden(); // printed for the script, hidden and disabled for this group
    await page.locator('[name="lastname"]').fill('Hidden');
    await page.locator('form[action*="editPost"] button[type="submit"]').click();
    await expect(page).toHaveURL(/customer\/account\/?$/);
    await expect(page.locator('body')).not.toContainText(/is a required value/i);

    await addToCart(page);
    await page.goto('/checkout/');
    await expect(page).toHaveURL(/\/checkout\/?$/);
});

test('CUS15: the same attribute visible for the customer (Wholesale) and empty still sends the customer to Account Information', { tag: ['@CUS15'] }, async ({ page }) => {
    test.setTimeout(300_000);
    benchCommand('E2E_FIXTURE_CMD', ['create-attributes', 'customer', `--forms=${FORMS}`, '--required', '--groups=2', CODE]);
    email = uniqueEmail('cus15v');
    createWebsiteCustomer(email, 1);
    benchCommand('E2E_FIXTURE_CMD', ['set-customer-group', email, '2']);
    await loginOn(page, '', email);
    await addToCart(page);

    await page.goto('/checkout/');
    await expect(page).toHaveURL(/customer\/account\/edit/);
    await expect(page.locator('body')).toContainText(`The "ADM ${CODE}" attribute value is empty. Set the attribute and try again.`);
    await page.goto('/hyva_checkout/');
    await expect(page).toHaveURL(/customer\/account\/edit/);
});
