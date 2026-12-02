# Phase 3 API

Base URL: `http://127.0.0.1:8000/api`. This local demonstration has no login.
Use the same origin for browser requests. Successful responses wrap records in
`{"data": ...}`. All IDs and Oracle numeric outputs are JSON strings. Send decimal
amounts/quantities as strings (integers are also accepted); JSON floating-point
numbers are rejected to preserve precision. Dates use `YYYY-MM-DD`.

## Routes

For each resource below, collection `GET` lists records and `POST` creates;
`GET /{id}` retrieves, `PATCH /{id}` edits supplied fields, and `DELETE /{id}` removes.

| Resource | Create fields | Update behavior |
| --- | --- | --- |
| `/staff` | staff_name, staff_type; optional staff_phone_number, supervisor_id; owner_since for owner, specialisation for mechanic | Base fields and existing subtype's fields only; subtype conversion rejected |
| `/suppliers` | supplier_name; optional supplier_phone_number, supplier_address | Same fields |
| `/products` | product_name; optional product_price | Same fields |
| `/catalogue` | supplier_id, product_id, supplier_cost | supplier_cost only |
| `/orders` | owner_id, supplier_id, order_date, items | order_date and/or full replacement items array |

`GET /health` tests the database connection. Unknown routes return 404;
unsupported methods return 405 with Allow. There is no standalone order-line
mutation endpoint: lines are changed atomically with their order.

Create returns 201 with a Location header, reads/edits return 200, deletes return
204 with no body. Deleting an order requires JSON `{"confirm":true}`. Other
deletes need no body. Creation is the confirmed save: abandoned client-side
drafts create no records, and no draft/status field is added.

## Lists and search

All collection GETs accept `limit` (1–100, default 25) and `offset` (0–1,000,000,
default 0). Records sort by ascending ID. List responses include
`meta: {limit, offset, count}`; count is the page's length, not the total.

- Orders: `order_id` and/or `order_date` exact-day filter.
- Catalogue: `supplier_id` and/or `product_id` filters.
- Unknown query/body fields are rejected, not silently ignored.

## Example workflow

Create an owner (use returned IDs in subsequent requests):

```sh
curl -X POST http://127.0.0.1:8000/api/staff \
  -H 'Content-Type: application/json' \
  -d '{"staff_name":"Example Owner","staff_type":"owner","owner_since":"2020-01-01"}'
```

Create a supplier and product, then add their catalogue pair:

```json
{"supplier_name":"Example Supplier","supplier_phone_number":"0123456789"}
```

```json
{"product_name":"Example Part","product_price":"20.00"}
```

```json
{"supplier_id":"<returned supplier id>","product_id":"<returned product id>","supplier_cost":"12.50"}
```

POST `/orders` with actual IDs replacing these placeholders:

```json
{
  "owner_id":"<owner staff id>",
  "supplier_id":"<supplier id>",
  "order_date":"2026-11-28",
  "items":[
    {"product_id":"<product id>","quantity":"2.5","unit_price":"12.50"}
  ]
}
```

The response includes `id`, header fields, `total_amount` and `items` with line
`id`, `product_id`, `product_name`, `quantity`, `unit_price` and `line_total`.
For this example the total is `31.25`; numeric formatting does not preserve
trailing zeroes. UnitPrice must be explicit; it is not defaulted from either cost
or retail price. A later catalogue price edit does not change saved order prices.

PATCH `/orders/{id}` can send just `{"order_date":"2026-11-29"}` or replace
the complete `items` array. Replacement generates new line IDs. Owner and supplier
cannot be changed through this endpoint. Repeated products on separate lines are
allowed. Removing the last item is rejected.

DELETE `/orders/{id}` with `{"confirm":true}` removes lines then header in one
transaction. A missing/false confirmation makes no change.

## Approved business validation

- Names: required, trimmed, at most 150 characters. Blank names fail.
- Phone: optional text, at most 30 characters; no invented country-specific format.
- Address: optional, at most 500 characters.
- Staff type on creation: general, owner or mechanic. Owner date/mechanic
  specialisation is required for that subtype. Existing subtypes are preserved.
- Supervisor: optional existing staff, no self-reference or hierarchy cycle.
- Catalogue: existing supplier/product, non-negative required cost and one pair
  per supplier/product. Catalogue deletion fails if that supplier has any order
  line for the product.
- Order: existing OWNER and supplier, valid date, at least one eligible product
  line, positive quantity and non-negative explicit UnitPrice.
- Fractional quantities and zero prices are permitted. Decimal inputs accept up
  to 38 digit characters excluding the decimal point; exponent notation is rejected.
- Referenced staff/suppliers/products cannot be deleted. Subtype rows themselves
  do not prevent otherwise permitted staff deletion.

## Errors

```json
{"error":{"message":"Product is not in the selected supplier catalogue.","details":{"product_id":"123"},"request_id":"..."}}
```

| Status | Meaning |
| --- | --- |
| 400 | Invalid JSON or non-object body |
| 403 | Non-local/unrecognized-host/cross-origin request |
| 404 | Route or record not found |
| 405 | Unsupported method |
| 409 | Duplicate catalogue pair, related-record deletion or competing lock |
| 413 | Body exceeds 1 MiB |
| 415 | Write payload is not application/json |
| 422 | Field, date, relationship or business validation fails |
| 500 | Unexpected internal/configuration/SQL failure; details not exposed |
| 503 | Driver, connection or database operation unavailable |

Reports, authentication, supplier transmission/receipt and persistent order
statuses have no endpoints in this phase. There is no implied permission model
based on staff subtype; an OWNER is an order relationship, not a logged-in user.
