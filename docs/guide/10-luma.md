# 10. Luma

The module is built for Hyvä first. With **Luma** (Magento/luma, Magento/blank and themes based on them) the same attributes,
rules and values work in the account forms and in the Luma checkout. Nothing has to be configured: the Luma pieces are used by
every theme that is not a Hyvä theme.

## Account forms

| Form | Attributes | Where |
|---|---|---|
| Registration | customer attributes ticked for "Customer Registration" | above the "Create an Account" button |
| Account Information | customer attributes ticked for "Customer Account Edit" | above the "Save" button |
| Add/Edit Address | address attributes ticked for "Address Book (Customer Account)" | above the "Save Address" button |

The fields, the browser validation and the dependency rules (instant show and hide, hidden fields are not sent) are the same as in
the Hyvä forms. Radio buttons and checkboxes ("Display As") are shown side by side by a small LESS file of the module.

## Checkout

The address attributes ticked for **Checkout Address Forms** are added to the shipping address form and to the billing address
form (one per payment method, or the shared one when "Display Billing Address On" is "Payment Page"):

- text fields, text areas, dates, dropdowns, yes/no, multiple selects, radio buttons and checkboxes;
- the browser checks required fields, email, URL, letters/numbers and the text length; the server checks everything again when
  the order is placed, as for Hyvä Checkout;
- dependency rules and customer group restrictions show and hide the fields as the customer types; a hidden field is emptied;
- the saved address cards, "Ship To" and the billing details list the values as "Label: value" (option labels, no empty lines);
- values are saved on the quote, the order snapshot and, when the customer saves the address, the address book.

A customer whose required customer attribute is hidden by a rule and empty can open the checkout (core would otherwise send them to
the Account Information page).

## Not available on Luma

- **Customer attributes in the checkout** ("Hyvä Checkout" in Show in Forms, with position, sort order and prefill): they need the
  Hyvä Checkout companion module. On Luma, customer attributes are filled in the registration and Account Information forms.
- **The checkout notice for a saved address that misses a required attribute.** The order is still refused with a message that
  names the address and the field.

## Themes that override the checkout address templates

The module replaces three core checkout templates (`shipping-address/address-renderer/default`,
`shipping-information/address-renderer/default`, `billing-address/details`) with copies that skip a custom attribute without a value.
A theme with its own copy of these templates keeps it; add `<if args="$parent.getCustomAttributeLabel(element)">` around the custom
attribute line there to hide the empty lines.

After installing or upgrading on a Luma store run `bin/magento setup:static-content:deploy` (production mode) as usual.
