"""Exercise the actual local HTTP API and Oracle, then remove only records created here."""
import json
import subprocess
import urllib.request
import urllib.error
import uuid
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
BASE = "http://127.0.0.1:8000"
created = {name: [] for name in ["staff", "suppliers", "products", "catalogue", "orders"]}
checks = 0
prefix = "TEST_" + uuid.uuid4().hex[:10]


def request(method, path, body=None, expected=200, headers=None, raw=None):
    global checks
    data = raw if raw is not None else (json.dumps(body).encode() if body is not None else None)
    h = {"Content-Type": "application/json"} if data is not None else {}
    h.update(headers or {})
    req = urllib.request.Request(BASE + path, data=data, method=method, headers=h)
    try:
        response = urllib.request.urlopen(req, timeout=30)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        status = response.status
        payload = response.read().decode()
    if status != expected:
        raise AssertionError(f"{method} {path}: expected {expected}, got {status}: {payload}")
    checks += 1
    result = json.loads(payload) if payload else None
    if expected >= 400:
        assert "error" in result
        assert "ORA-" not in payload and "DB_PASSWORD" not in payload and "SELECT " not in payload
    return result


def create(resource, body):
    row = request("POST", "/api/" + resource, body, 201)["data"]
    created[resource].append(row["id"])
    return row


def remove(resource, row_id):
    body = {"confirm": True} if resource == "orders" else None
    request("DELETE", f"/api/{resource}/{row_id}", body, 204)
    created[resource].remove(row_id)


try:
    assert request("GET", "/api/health")["data"]["database"] == "connected"
    request("GET", "/.env", expected=404)
    request("GET", "/api/unknown", expected=404)
    request("PUT", "/api/products", {}, 405)
    request("POST", "/api/products", raw=b"{broken", expected=400)
    request("POST", "/api/products", raw=b"[]", expected=400)
    request("POST", "/api/products", raw=b"{}", headers={"Content-Type": "text/plain"}, expected=415)
    request("POST", "/api/products", raw=b"x" * 1048577, expected=413)
    request("GET", "/api/products?limit=101", expected=422)
    request("GET", "/api/products?limit[]=1", expected=422)
    request("GET", "/api/products?bad=1", expected=422)
    request("GET", "/api/health", headers={"Host": "attacker.example"}, expected=403)
    request("POST", "/api/products", {}, 403, headers={"Origin": "https://attacker.example"})
    request("POST", "/api/products", {"product_name": "  "}, 422)
    request("POST", "/api/products", {"product_name": "x", "product_price": "-1"}, 422)

    owner = create("staff", {"staff_name": prefix + " owner", "staff_type": "owner", "owner_since": "2020-01-01"})
    mechanic = create("staff", {"staff_name": prefix + " mechanic", "staff_type": "mechanic", "specialisation": "Engine", "supervisor_id": owner["id"]})
    general = create("staff", {"staff_name": prefix + " general", "staff_type": "general"})
    request("PATCH", "/api/staff/" + owner["id"], {"supervisor_id": mechanic["id"]}, 422)
    request("PATCH", "/api/staff/" + owner["id"], {"supervisor_id": owner["id"]}, 422)
    request("PATCH", "/api/staff/" + general["id"], {"staff_type": "owner"}, 422)
    request("PATCH", "/api/staff/" + general["id"], {"owner_since": "2020-01-01"}, 422)
    request("PATCH", "/api/staff/" + mechanic["id"], {"specialisation": "Transmission"})
    request("PATCH", "/api/staff/" + owner["id"], {"owner_since": "2021-01-01"})
    before = request("GET", "/api/staff?limit=100")["data"]
    request("POST", "/api/staff", {"staff_name": prefix + " invalid", "staff_type": "owner", "owner_since": "2025-02-29"}, 422)
    assert len(request("GET", "/api/staff?limit=100")["data"]) == len(before)
    request("DELETE", "/api/staff/" + owner["id"], expected=409)
    assert request("GET", "/api/staff/" + owner["id"])["data"]["staff_type"] == "owner"

    supplier = create("suppliers", {"supplier_name": prefix + " supplier"})
    product = create("products", {"product_name": prefix + " product", "product_price": "12.50"})
    other = create("products", {"product_name": prefix + " not in catalogue"})
    injection = "Robert'); DROP TABLE PRODUCT;--"
    assert request("PATCH", "/api/products/" + product["id"], {"product_name": injection})["data"]["product_name"] == injection
    request("PATCH", "/api/suppliers/" + supplier["id"], {"supplier_address": "Test address"})
    catalogue = create("catalogue", {"supplier_id": supplier["id"], "product_id": product["id"], "supplier_cost": "10"})
    request("POST", "/api/catalogue", {"supplier_id": supplier["id"], "product_id": product["id"], "supplier_cost": "11"}, 409)
    request("PATCH", "/api/catalogue/" + catalogue["id"], {"supplier_cost": "9.50"})
    request("PATCH", "/api/catalogue/" + catalogue["id"], {"supplier_id": supplier["id"]}, 422)
    assert len(request("GET", "/api/catalogue?supplier_id=" + supplier["id"])["data"]) == 1
    request("DELETE", "/api/products/" + product["id"], expected=409)
    request("DELETE", "/api/suppliers/" + supplier["id"], expected=409)

    payload = {"owner_id": owner["id"], "supplier_id": supplier["id"], "order_date": "2026-11-28", "items": [
        {"product_id": product["id"], "quantity": "1.5", "unit_price": "10.25"},
        {"product_id": product["id"], "quantity": "2", "unit_price": "0.10"},
    ]}
    request("POST", "/api/orders", {**payload, "owner_id": general["id"]}, 422)
    request("POST", "/api/orders", {**payload, "items": []}, 422)
    request("POST", "/api/orders", {**payload, "items": [{"product_id": product["id"], "quantity": "0", "unit_price": "1"}]}, 422)
    before = request("GET", "/api/orders?limit=100")["data"]
    request("POST", "/api/orders", {**payload, "items": [payload["items"][0], {"product_id": other["id"], "quantity": "1", "unit_price": "1"}]}, 422)
    assert len(request("GET", "/api/orders?limit=100")["data"]) == len(before)
    order = create("orders", payload)
    assert order["total_amount"] == "15.575", order
    assert len(order["items"]) == 2
    assert order["items"][1]["unit_price"] == "0.1", order
    request("DELETE", "/api/catalogue/" + catalogue["id"], expected=409)
    request("DELETE", "/api/staff/" + owner["id"], expected=409)
    assert request("GET", "/api/orders?order_id=" + order["id"])["data"][0]["id"] == order["id"]
    assert any(x["id"] == order["id"] for x in request("GET", "/api/orders?order_date=2026-11-28")["data"])
    request("PATCH", "/api/orders/" + order["id"], {"supplier_id": supplier["id"]}, 422)
    request("PATCH", "/api/orders/" + order["id"], {"items": []}, 422)
    request("PATCH", "/api/orders/" + order["id"], {"order_date": "2026-11-27", "items": [{"product_id": other["id"], "quantity": "1", "unit_price": "1"}]}, 422)
    unchanged = request("GET", "/api/orders/" + order["id"])["data"]
    assert unchanged == order, (unchanged, order)
    updated = request("PATCH", "/api/orders/" + order["id"], {"order_date": "2026-11-27", "items": [{"product_id": product["id"], "quantity": "2", "unit_price": "5.25"}]})["data"]
    assert updated["total_amount"] == "10.5" and updated["order_date"] == "2026-11-27"
    request("DELETE", "/api/orders/" + order["id"], {"confirm": False}, 422)

    holder = subprocess.Popen(["sh", "bin/php", "tests/hold_catalogue_lock.php"], cwd=ROOT,
                              stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
    try:
        assert holder.stdout.readline().strip() == "locked", "Lock setup failed"
        request("POST", "/api/orders", payload, 409)
        request("DELETE", "/api/catalogue/" + catalogue["id"], expected=409)
    finally:
        holder.communicate("release\n", timeout=30)
    assert holder.returncode == 0

    remove("orders", order["id"])
    request("GET", "/api/orders/" + order["id"], expected=404)
    remove("catalogue", catalogue["id"])
    remove("products", product["id"])
    remove("products", other["id"])
    remove("suppliers", supplier["id"])
    remove("staff", mechanic["id"])
    remove("staff", general["id"])
    remove("staff", owner["id"])
    request("GET", "/api/staff/" + owner["id"], expected=404)
    print(f"PASS: {checks} HTTP checks plus decimal totals, transaction rollback, subtype preservation and lock-conflict assertions")
finally:
    # Never delete arbitrary database records; only IDs returned by this run.
    for resource in ["orders", "catalogue", "products", "suppliers", "staff"]:
        for row_id in list(reversed(created[resource])):
            try:
                remove(resource, row_id)
            except Exception as error:
                print(f"CLEANUP NEEDED: {resource}/{row_id}: {error}")
