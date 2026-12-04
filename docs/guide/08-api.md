# 8. API

The module uses standard Magento REST endpoints; it adds no new routes. GraphQL is not supported.

## Writing address values on a cart

Send the values as `custom_attributes` on the shipping and billing address of the cart endpoints, for guests
(`/V1/guest-carts/:cartId/shipping-information`, `/V1/guest-carts/:cartId/payment-information`) and customers
(`/V1/carts/mine/...`):

```json
{
  "addressInformation": {
    "shipping_address": {
      "firstname": "Ada", "lastname": "Lovelace", "street": ["1 Main St"],
      "city": "Austin", "region_id": 57, "postcode": "78701", "country_id": "US", "telephone": "5125550100",
      "custom_attributes": [
        {"attribute_code": "delivery_notes", "value": "Leave at the gate"},
        {"attribute_code": "tags", "value": "12,14"}
      ]
    },
    "shipping_method_code": "flatrate", "shipping_carrier_code": "flatrate"
  }
}
```

Formats: see [value formats](07-orders-and-data.md#value-formats). The values are stored on the quote address and copied to the order.
Invalid values (too short, unknown option, missing required value, wrong type) make placing the order fail with a 400 error.
Core wraps some validation messages into a generic text. Values of attributes hidden by a rule or customer group are dropped, as
in the browser. Only the attributes ticked for "Hyvä Checkout Address Forms" and enabled for the website are accepted: a value for
any other attribute (one shown only in the admin or the address book, or disabled) is dropped when the order is placed, so a
customer cannot set it. The same applies to the values a saved address brings along.

Customer attributes have no cart endpoint: for a logged-in customer they are read from the customer account when the order is
placed, also those shown in the Hyvä Checkout (nobody typed them). A required checkout attribute does not block REST orders. An invoice,
shipment or credit memo created through the API with `notify` sends its email with the "Additional Information" section, like one
created in the admin.

## Customers

`GET` and `PUT /V1/customers/me` read and update customer and address attributes as `custom_attributes`, like any attribute. The
metadata endpoints list them with their input types, so `custom_attributes` follow the standard format. This is core behaviour and
covers every user-defined attribute, also one shown in the admin forms only: a customer can set such a value through this endpoint.
For a customer attribute that only the merchant may set (a price level, an ERP id), switch on **Customer Cannot Change This Value**:
the value sent with a customer token or without a token (`PUT /V1/customers/me`, `POST /V1/customers`, GraphQL `updateCustomer` and
`createCustomer`) is ignored, and admin and integration tokens still write it. Address attributes have no such setting: keep values
that only the merchant may set out of address attributes, or check them where they are used.

A required customer attribute is checked by Magento on every customer save, also through the API: `PUT /V1/customers/me`,
`PUT /V1/customers/:id` and `POST /V1/customers` are refused (HTTP 400, the message names the attribute) while it has no value. Send the
value with the customer, or fill it for existing customers before making the attribute required (see "Making an attribute required when
customers already exist" in [Customer attributes](04-customer-attributes.md)).

## Reading orders

Orders carry two extension attributes (order get, list, and the order address repository):

- `extension_attributes.custom_attribute_values` on the **billing and shipping address** (also inside
  `shipping_assignments[].shipping.address`)
- `extension_attributes.customer_attribute_values` on the **order** (customer attributes)

Each entry:

```json
{
  "attribute_code": "delivery_notes",
  "attribute_label": "Delivery notes",
  "input_type": "text",
  "value": "Leave at the gate",
  "value_label": "Leave at the gate"
}
```

`value` is the stored value (option ids for selects), `value_label` the readable text. They come from the order snapshot, so they
are stable when the attribute changes later.

## PHP interface

`MageOS\CustomerCustomAttributes\Api\Data\AddressAttributeValueInterface` exposes `getAttributeCode()`, `getAttributeLabel()`,
`getInputType()`, `getValue()` and `getValueLabel()`; it is used for both extension attributes.

## Other checkouts

The values typed in the customer attribute sections go on the order, and their required flag and rules are enforced, only when the
order comes from a checkout that shows the sections. Every other order (admin, REST, GraphQL, a script) takes the values of the
customer account. `MageOS\CustomerCustomAttributes\Model\Checkout\CheckoutSections` makes this decision: by default Hyvä Checkout
with the companion module, in the storefront area.

The integration module of another checkout stores the values the way the companion does
(`Model\Checkout\CustomerCheckoutAttributes::saveValues()` for customer attributes, custom attributes of the quote addresses for
address attributes) and adds a source that recognises its orders, for example one that places the order through GraphQL:

```xml
<type name="MageOS\CustomerCustomAttributes\Model\Checkout\CheckoutSections">
    <arguments>
        <argument name="sources" xsi:type="array">
            <item name="my_checkout" xsi:type="object">Vendor\MyCheckout\Model\CheckoutSectionsSource</item>
        </argument>
    </arguments>
</type>
```

The source implements `Model\Checkout\CheckoutSectionsSourceInterface::hasSections(Quote $quote): bool`.
