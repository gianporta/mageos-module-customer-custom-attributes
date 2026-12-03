# Architecture

For contributors and AI coding tools. Read this before changing code; [TESTING.md](TESTING.md) says how to verify a change and
[STATUS.md](STATUS.md) what exists. The user-facing description is in [../README.md](../README.md).

## Principles

1. **Definitions and customer/address values are core EAV.** Attributes are normal `customer` / `customer_address` EAV
   attributes (`is_user_defined = 1`), so core, REST and other modules see them. Which form shows an attribute is the core
   `customer_form_attribute` table. This module adds two pseudo form codes (see `Service/EntityDefinitions`):
   `mageos_hyva_checkout` and `mageos_address_text`.
2. **Quote and order values live in fixed-schema tables**, one row per parent and attribute, declared in `etc/db_schema.xml`.
   Nothing alters a table at runtime. After a schema change regenerate the whitelist:
   `bin/magento setup:db-declaration:generate-whitelist --module-name=MageOS_CustomerCustomAttributes`, then **remove the two order
   snapshot tables again** (`mageos_cca_order_value`, `mageos_cca_order_address_value`) from `etc/db_schema_whitelist.json`.
   Declarative schema drops the whitelisted tables of a disabled module on `setup:upgrade`; the snapshots are the only copy of what
   an order was placed with, so they stay out of the whitelist (`SchemaWhitelistTest` fails when they are back). The price is that
   declarative schema never alters or drops their existing columns, indexes or constraints: such a change needs a schema patch.
   `Setup/Uninstall` still drops them (`module:uninstall -r` is the explicit way to remove the data).
3. **Orders are snapshots.** Order tables store code, label, input type, value and value label and have **no foreign key to
   `eav_attribute`**: an order must render from its own rows even after the attribute was renamed, changed or deleted.
4. **Pure logic in `Service/`** (no Magento imports, unit tested in `Test/Unit`); Magento adapters (plugins, observers,
   blocks) stay thin and delegate.
5. **Hyvä first, no Luma.** Storefront layouts use the `hyva_` prefix, templates use Alpine.js and Tailwind, no Knockout or
   RequireJS. Hyvä Checkout code that implements Hyvä interfaces lives in the companion module, never here (see below).
6. **No runtime dependency on commercial sources.** Never copy code, templates or JS from commercial modules; never commit
   Hyvä Checkout sources.

## Packages

| Package | Magento module | Contains |
|---|---|---|
| `mage-os/module-customer-custom-attributes` | `MageOS_CustomerCustomAttributes` | everything except the code that implements or extends Hyvä Checkout classes |
| `mage-os/module-customer-custom-attributes-hyva-checkout` | `MageOS_CustomerCustomAttributesHyvaCheckout` | `Model/AttributeVisibilityModifier` (extends Hyvä Checkout's form modifier class; `form:*:magewire` hooks, plus the bare 1.x hooks on Checkout 1.x only), the Magewire component `Magewire/CustomerAttributes` for the customer attribute sections, their layout `hyva_checkout_index_index.xml` and template, and the `etc/frontend/di.xml` registration |

Both packages share one version number and are tagged together. The companion's `composer.json` requires Hyvä Checkout 1.3.15 or newer
(the first version with `AddressAttributeFormFilter`; the same code serves 1.3 and 3.x, see the companion README) and the main package
of the same minor version (`^0.1.0`). Both `composer.json` files carry the version, and `etc/module.xml` the same `setup_version`; a
release changes all four and the two CHANGELOGs together, then tags both repositories (`v0.1.0`).

The split exists because `setup:di:compile` loads every class of every enabled module: a class that implements a Hyvä
Checkout interface fatals on stores without Hyvä Checkout. Keep the main module free of references to `Hyva\Checkout\*`
classes (plugins on Hyvä classes in `etc/di.xml` are fine, a plugin class must not type-hint them).

## Data flow (address attributes)

```
Hyvä Checkout form / REST cart endpoint
   → quote address (Model/Quote/Address/CustomAttributeList keeps the custom attributes)
   → mageos_cca_quote_address_value   (Plugin/QuoteAddressSaveValues on the resource save, Observer/QuoteAddressLoadAfter)
   → order address  (Plugin/ConvertQuoteAddressToOrderAddress)
   → mageos_cca_order_address_value   (Observer/OrderAddressSaveAfter, loaded by OrderAddressLoadAfter as `mageos_cca_attributes`)
   → customer address (core EAV) when "save in address book" is ticked or a saved address is used
        (Plugin/QuoteAddressCustomerAddressConversion keeps values in both directions)
```

Customer (non-address) attributes: values stay on the customer (core EAV); when a logged-in customer places an order
`Observer/QuoteSubmitBefore` + `OrderSaveAfter` write the snapshot to `mageos_cca_order_value`, `OrderLoadAfter` loads it.
`mageos_cca_quote_value` holds the customer attribute values typed in the Hyvä Checkout sections (`Model/Checkout/CustomerCheckoutAttributes`,
`Model/ResourceModel/QuoteValueStorage`); they go to the order snapshot and never to the customer account.

## Map of the code

| Area | Files |
|---|---|
| Admin attribute screens | `Controller/Adminhtml/Attribute*`, `Block/Adminhtml/Attribute/*` (grid, edit tabs Main/Front/Advanced/Websites), `Model/Attribute/{EntityContext,FormProcessor,ReservedCodeProvider}`, layouts `mageos_cca_attribute_*`. One controller set serves both entities, chosen by the `entity` request parameter (`customer` or `address`), with an ACL resource each (`etc/acl.xml`) |
| Admin relations | `Controller/Adminhtml/Relation*`, `Block/Adminhtml/Relation/Relation`, templates `relation/{list,edit}.phtml`, `Model/ResourceModel/RelationStorage`, `Service/RelationValidator` |
| Value persistence | `Model/ResourceModel/{QuoteAddressValueStorage,OrderAddressValueStorage,OrderValueStorage,AttributeGroupStorage,AttributeWebsiteStorage,RelationStorage}`, `Model/{AddressAttributeProvider,CustomerAttributeProvider}`, `Service/{ValueNormalizer,SnapshotRowBuilder,ValueLabelResolver}` |
| Validation | `Service/ValueValidator` (rules), `Model/AddressValueValidator` (adapter), `Observer/ValidateQuoteAddresses` (before the order is created; outside the admin it also drops attributes that are not in the checkout forms), `Plugin/QuoteAddressSaveValues` (keeps only those on a storefront quote address), `Plugin/OrderAddressSaveSubmittedValues` (admin order address edit, rules applied), `Plugin/MetadataFormRequiredForHiddenAttribute` (admin order create) |
| Dependencies and groups | `Service/VisibilityResolver` (the server side; the browser scripts below repeat the same resolution in JavaScript and must stay in step with it), `Model/Dependency/{RuleProvider,VisibilityService,RelationAttributes}`, `view/frontend/templates/form/visibility.phtml` (account forms), `Plugin/StorefrontFormHiddenValues` (a posted hidden value is not saved, frontend `etc/frontend/di.xml`), `hyva-checkout/visibility.phtml` (checkout; writes classes only when they change, so its page observer does not wake itself up); the page gets only the restriction state of the customer's own group (`VisibilityResolver::restrictionsForGroup`) |
| Per-website scope | `Block/Adminhtml/Attribute/Edit/Tab/Websites`, `Service/WebsiteScopeNormalizer`, `Model/ResourceModel/AttributeWebsiteStorage` writing core's `customer_eav_attribute_website` |
| Display | `Plugin/AddressRendererCustomAttributes` + `Model/AddressText/*` + `Service/AddressText/AddressTextBuilder` |
| Storefront forms | `ViewModel/FormAttributes`, `Service/FieldAttributeBuilder`, templates `address/`, `customer/`, `form/field.phtml` (radio and checkbox groups), layouts `hyva_customer_*` |
| Hyvä Checkout | `Plugin/HyvaCheckoutAddressAttributeFilter`, `ViewModel/HyvaCheckoutVisibility`, `view/frontend/layout/hyva_checkout_*`, templates `hyva-checkout/*`, `Model/SavedAddressRequirements`, `Plugin/CustomerManagementSavedAddressMessage`; the form modifier is in the companion module |
| Customer attributes in the checkout | `Service/CheckoutPositions`, `Model/Checkout/CustomerCheckoutAttributes` (fields per position, values, prefill, rules, validation), `Model/ResourceModel/QuoteValueStorage`, admin fields in `Block/Adminhtml/Attribute/Edit/Tab/Front`, `Observer/QuoteSubmitBefore` (order snapshot + validation, only with the companion enabled), `Observer/QuoteMergeCustomerValues` (guest values fill the empty ones of the customer's cart on login); in the companion module `Magewire/CustomerAttributes` (one virtual type per position in `etc/frontend/di.xml`), `view/frontend/layout/hyva_checkout_index_index.xml` (one block per position in Hyvä Checkout's shared component containers, which every checkout type moves into its steps) and `checkout/customer-attributes.phtml`; the field markup is the main module's `form/field.phtml` bound with `wire:model.lazy`; instant show/hide in `hyva-checkout/visibility.phtml` |
| Customer attribute settings | `Service/ValidateRulesBuilder` (the keys), `Service/SettingConflicts` (combinations the screen refuses), `Model/Attribute/FormProcessor`, `Block/Adminhtml/Attribute/Edit/Tab/Front` (the fields) |
| Admin-only attributes | `Service/AdminOnlyAccess`, `Plugin/CustomerAdminOnlyValues`, `ViewModel/FormAttributes` (never prints the field) |
| Save on Orders | `Observer/QuoteSubmitBefore` (leaves no row), `Observer/OrderSaveAfter`; the two snapshot tables are not in `etc/db_schema_whitelist.json` (`Test/Unit/SchemaWhitelistTest`) |
| Save to account from the checkout | `Service/AccountSaveDecider`, `Observer/SaveCheckoutValuesToAccount` |
| Order emails | `Service/{EmailTypes,AdditionalInformation,EmailTemplateInserter}`, `Observer/AddAdditionalInformationToEmails`, `Plugin/OrderEmailTemplate`, `etc/config.xml` and `etc/adminhtml/system.xml` (Sales Emails > "Add the Section Automatically") |
| Admin warnings for required attributes | `Model/Attribute/RequiredFormWarning` (edit and save: address attributes and the checkout, customer attributes and the account forms), `Service/RequiredAddressFormCheck`, `Service/RequiredCustomerFormCheck`, the grid list in `Controller/Adminhtml/Attribute/Index` |
| Customer grid flags | `Block/Adminhtml/Attribute/Edit/Tab/Front` (fieldset "Customer Grid"), `Model/Attribute/FormProcessor` (saved only when posted); core invalidates the customer grid index |
| Unknown input types | `Block/Adminhtml/Attribute/Edit/Tab/Main` (shown as "(not supported)"); `FormProcessor` keeps the type and touches no type-specific data |
| Grid column "Shown in" | `Service/FormColumn`, `Model/ResourceModel/AttributeFormStorage`, `Block/Adminhtml/Attribute/Grid/Renderer/Forms` |
| Admin order create / edit / reorder | `Plugin/AdminOrder*`, `Plugin/AdminOrderCreateAddressFormValues`, `Plugin/QuoteAddressSaveValues`, `Model/QuoteAddressValueReader`; reorder: `Plugin/AdminOrderReorderAddressValues` (after `Create::initFromOrder`, core copies the addresses with a fieldset of standard fields only) + `Service/ReorderValues` |
| API | `etc/extension_attributes.xml`, `Api/Data/AddressAttributeValueInterface`, `Plugin/OrderAddressExtensionAttributes` (`custom_attribute_values` on order addresses, `customer_attribute_values` on orders) |
| Hyvä Tailwind | `Observer/RegisterModuleForHyvaConfig` on `hyva_config_generate_before` (adds the module to `app/etc/hyva-themes.json`) |
| Install/uninstall | `etc/db_schema.xml`, `Setup/Uninstall` (Magento records the module in `setup_module` because `etc/module.xml` has a `setup_version`, so `module:uninstall` finds it) |

### Tables

| Table | Key | Notes |
|---|---|---|
| `mageos_cca_quote_address_value` | quote address + attribute id | FK to `quote_address` and `eav_attribute`, cascade (checkout connection) |
| `mageos_cca_quote_value` | quote + attribute id | customer attribute values typed in the checkout sections |
| `mageos_cca_order_address_value` | order address + attribute code | snapshot, FK to `sales_order_address` only (sales connection) |
| `mageos_cca_order_value` | order + attribute code | snapshot of customer attributes, FK to `sales_order` only |
| `mageos_cca_relation`, `mageos_cca_relation_detail` | relation; parent attribute + option + dependent attribute | dependency rules, FK cascade to the attributes |
| `mageos_cca_attribute_group` | attribute + customer group | group restriction |

### Input types and rules

Supported: text field, text area, date, yes/no, dropdown, multiple select. Dropdown and yes/no can be displayed as radio
buttons and multiple select as checkboxes through the extra validate rule key `mageos_display` (`Service/ValidateRulesBuilder`),
so the stored data, REST output and metadata stay those of the standard type. Dates are stored as `YYYY-MM-DD HH:MM:SS`.
Validation rules live in the core `customer_eav_attribute.validate_rules` JSON.

## Magento and Hyvä behaviours this code depends on

Learned the hard way; check them before "simplifying":

- Quote address and order address resources are version-controlled or snapshot resources: they skip `save` and its events when
  no column changed, so a change of only custom values does not trigger `*_save_after`. The module hooks `save()` with plugins
  instead (`QuoteAddressSaveValues`, `OrderAddressSaveSubmittedValues`).
- The cart REST endpoints replace the quote address: the old one is flagged deleted and saved. Code that stores data after the
  resource save must skip deleted addresses (foreign key failure otherwise).
- Core converts the quote address to the order address **before** `sales_model_service_quote_submit_before`; values of hidden
  attributes must also be removed from the order address data key `mageos_cca_values`.
- `AbstractExtensibleModel` keeps a posted flat key beside the custom attribute; `Model/QuoteAddressValueReader` prefers the flat
  key (admin order create).
- Core validates saved addresses and saved customers (account information form, registration, admin) with the EAV data models, which
  would reject a required attribute that is hidden by a rule or a group restriction: `Plugin/EavDataRequiredForHiddenAttribute`
  relaxes it, for address and customer attributes. The same rule applies to core's backend validation of a whole customer
  (`Eav\Validator\Attribute\Backend`, used by `AccountManagement::validate()`, which core's checkout controller runs before the
  checkout opens; the Hyvä Checkout and the Luma checkout both go through it): `Plugin/EavBackendRequiredForHiddenAttribute`.
  A customer attribute loaded for a website reads the website's "Required" (`scope_is_required`) before `is_required`, so both
  plugins switch both flags with `Model/Attribute/RequiredFlag` and put them back.
- Core runs that customer validation only in `Checkout\Controller\Onepage::dispatch()` (`/checkout/`). Hyvä's own controller
  (`/hyva_checkout/`) extends `Checkout\Controller\Action`, so opened by its URL it skipped the check.
  `Observer/ValidateCustomerBeforeHyvaCheckout` (event `controller_action_predispatch_hyva_checkout_index_index`, frontend) runs the
  same `AccountManagement::validate()` with core's messages and redirect to `customer/account/edit`; a request forwarded from
  `/checkout/` (core already checked it) is left alone. No Hyvä class is used, so the event simply never fires without Hyvä Checkout. A hidden field is disabled in the browser, so the form does not send it and core
  passes `false` as the value. Core wraps validation messages of the shipping-information endpoint into a generic text.
- Core also validates every required attribute of the address book form (`customer_address_edit`) on the quote address at the
  checkout. A required attribute that is in that form but not in the Hyvä Checkout address forms can never be filled, so no order can
  be placed. The module keeps core's behaviour and warns on the attribute's edit page (`Model/Attribute/RequiredFormWarning`,
  rule in the pure `Service/RequiredAddressFormCheck`).
- Core's mass action reads ids without collection bind parameters: `Block/Adminhtml/Attribute/Grid/Massaction` overrides
  `getGridIdsJson` to use `getAllIds()`.
- Customer and address attributes are loaded per website by `Eav\Config` (`customer_eav_attribute_website`); read
  `getIsRequired()`, `getIsVisible()`, `getDefaultValue()` through the providers with the right website. The admin has no current
  website and sees the default values.
- Hyvä Checkout: strict Content Security Policy (inline scripts need `$hyvaCsp->registerInlineScript()`); form fields are removed
  when `hide()` is called and come back only through a server update, so rule-hidden fields are rendered with a `hidden` wrapper
  class and toggled instantly by the browser script; Hyvä never edits address-book entries; its messenger shows plain text, so the
  saved-address notice is a separate block with a link; it limits text values to the attribute's maximum text length (255 default).
- In the multi-step and mobile checkout the parent of a rule can be on another step: the browser script cannot read it there and keeps
  the state the server rendered for such a field (it only applies rules whose parents are on the page).
- Magewire (v1) reports a change either as `values.<code>` or as the whole `values` array, so `updated($value, $name)` must handle both.
  Prefill and defaults run in `mount()` (first render only), never on later updates, or a cleared field would refill at once.
- Admin pages load prototype.js, which changes `Array.from`; keep admin scripts defensive.

## Decisions

- Order rows are snapshots; no grid columns, filters or search for the values in this version.
- Dependencies: named relations with detail rows (parent attribute + option → dependent attribute) and customer group restrictions
  through one pure resolver used by server and browser; nested and cycle-safe; no per-option control of the child's options.
- Per-website scope uses core's `customer_eav_attribute_website` table (Enabled, Required, Default value); everything else is global.
  The Websites tab shows one block per website.
- Customer attributes shown in the checkout (ticked for "Hyvä Checkout" in Show in Forms) get their own sections, like order
  attributes: position (the seven positions in `Service/CheckoutPositions`), sort order and prefill are stored in the validate rules
  (`mageos_checkout_position`, `mageos_checkout_sort`, `mageos_checkout_prefill`). Values typed there live on the quote
  (`mageos_cca_quote_value`) and the order snapshot only; the customer account is written from the checkout only for attributes with "Also Save to Customer Account" (`mageos_checkout_save_to_account`, `Observer/SaveCheckoutValuesToAccount` on `sales_model_service_quote_submit_success`, storefront area, logged-in customers; one `saveAttribute` per changed attribute, then a customer grid reindex; an empty value never erases; errors are logged and never stop the order; the decision is `Service/AccountSaveDecider`). Prefill fills
  only attributes without a value on the quote, on the first render of the page (a guest who logs in keeps what was typed); the
  default value is used when nothing is prefilled. Guests see the fields. The order snapshot of such an attribute reads the quote
  values, not the customer, in the storefront checkout; an order made in the admin or through the API has no typed values and uses the
  account value, like an attribute outside the checkout. Required values and rules are enforced in the storefront area at order placement
  (`Observer/QuoteSubmitBefore`) and by the section's completion check; REST orders are not forced to supply them.
- A later "Update my account" button is possible: the typed values are already separate from the account.
- Hyvä Checkout hiding is instant in both directions in the browser and the server clears the values of hidden attributes.
- A saved address that lacks a required attribute is reported (checkout notice with an edit link, one field named, several give a
  generic text); there is no automatic back-fill.
- Not built: multiline, file and image types, GraphQL, import/export of attribute definitions.

## Adding things

- **New input type:** `Service/InputTypeMap`, `Service/ValidateRulesBuilder`, `Service/FieldAttributeBuilder`, `ValueValidator`,
  `ValueNormalizer`, admin `Block/.../Tab/Main`, storefront `form/field.phtml` and `hyva-checkout/field/*`, snapshot formatting
  (`Service/ValueLabelResolver`, `Model/AddressText/ValueFormatter`). Add unit tests first.
- **New form code:** `Service/EntityDefinitions` (code ≤ 32 characters because of `customer_form_attribute.form_code`), the Front
  tab, and the reader of that form.
- **New table:** `etc/db_schema.xml`, regenerate the whitelist (keep a table out of it only when losing it on `module:disable` would
  be data loss, like the order snapshots), add it to `Setup/Uninstall`, document it here.
- **New per-attribute setting of a customer attribute:** a constant and a key in `Service/ValidateRulesBuilder` (a missing key means the
  old behaviour), the field in `Block/.../Tab/Front`, the decision in a pure `Service/` class, a unit test. Examples:
  `mageos_order_snapshot` (`Observer/QuoteSubmitBefore`), `mageos_admin_only` (`Service/AdminOnlyAccess`, `Plugin/CustomerAdminOnlyValues`), `mageos_email` (`Service/EmailTypes`, `Observer/AddAdditionalInformationToEmails`).
- **New phrase:** wrap in `__()` and regenerate `i18n/en_US.csv`.

## The "Additional Information" section of the order emails
Setting `mageos_email` ("Show in Emails", a multiselect: the list of emails `order`, `invoice`, `shipment`, `creditmemo` in `Service/EmailTypes`; a stored 1 of the
earlier Yes/No flag means all four; needs Save on Orders, not admin-only: `Service/SettingConflicts`). The observer knows the email from the event name, not from the
sender class, and lists only the attributes selected for it: core fires each of these events from two kinds of senders, the
`Order\Email\Sender\*Sender` classes (admin screens, checkout, asynchronous sending by the cron jobs, which load the order through a
collection) and the service-contract senders `Order\{Invoice,Shipment,Creditmemo}\Sender\EmailSender` (REST `POST /V1/order/:id/invoice`,
`/ship` and `/refund` with `notify`). Before relying on another core event, grep core for every place that dispatches it.
The events fire before core switches to the order's store for the template (`AbstractTemplate::applyDesignConfig`), so the observer builds
the section in a store emulation of its own (`Magento\Store\Model\App\Emulation`, injected with `shared="false"` in `etc/di.xml`: the shared
object ignores a nested start, and its stop would end the caller's emulation). Without it the heading of an email sent from the admin, REST
or cron was in the language of that request. Labels and option values come translated from the snapshot. Core limitation: in the admin
area database translations are read for store 0 only (`scope` "admin" in Magento_Translation's adminhtml `di.xml`), for the templates too. The events
`email_order_`, `email_invoice_`, `email_shipment_` and `email_creditmemo_set_template_vars_before` (`Observer/AddAdditionalInformationToEmails`;
the comment emails are not touched) put the template variable `mageos_additional_information_html` (`Service/AdditionalInformation`) into the
email variables, built from the order's snapshot rows (`OrderSaveAfter` leaves the rows on the order object under `OrderLoadAfter::DATA_KEY`,
so the email of a just placed order has them). The variable is filled whatever the config, so a template can place it by hand.
The config `sales_email/mageos_cca/add_section` (Yes by default, store view scope) adds the flag variable `mageos_additional_information_insert`;
only with the flag `Plugin/OrderEmailTemplate` (around `Magento\Email\Model\Template::getProcessedTemplate`) inserts
`{{var mageos_additional_information_html|raw}}` for that rendering (`Service/EmailTemplateInserter`): after the last `method-info` cell, at the end
of the order details table, which the four core templates and their guest variants share. A template that already contains the variable, or has no
`method-info` cell (a custom template), is left alone: the merchant places the variable.
