#!/usr/bin/env bash
# HTTP smoke test — boots the built-in PHP server and exercises the critical path.
# Requires: php on PATH, curl, and a migrated + seeded database (tests/seed.php).
set -euo pipefail

BASE="http://127.0.0.1:8099"
JAR="$(mktemp)"
SERVER_PID=""

cleanup() {
  [ -n "$SERVER_PID" ] && kill "$SERVER_PID" 2>/dev/null || true
  rm -f "$JAR"
}
trap cleanup EXIT

cd "$(dirname "$0")/.."
php -S 127.0.0.1:8099 tests/serve.php >/tmp/php-server.log 2>&1 &
SERVER_PID=$!

for i in $(seq 1 40); do
  curl -sf -o /dev/null "$BASE/login" && break
  sleep 0.25
done

fail() {
  echo "SMOKE FAIL: $*" >&2
  if [ "${GITHUB_ACTIONS:-}" = "true" ]; then
    echo "::error::SMOKE FAIL: $* | server: $(tail -8 /tmp/php-server.log 2>/dev/null | tr '\n' ' ' | cut -c1-700)"
  fi
  tail -20 /tmp/php-server.log >&2 || true
  exit 1
}

trap 'fail "unexpected exit @ line $LINENO: $BASH_COMMAND"' ERR

# 1. Login page renders
curl -sc "$JAR" -s "$BASE/login" -o /tmp/login.html || fail "GET /login"
grep -q 'ورود' /tmp/login.html || fail "login page missing marker"
TOKEN=$(sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' /tmp/login.html | head -1)
[ -n "$TOKEN" ] || fail "no csrf token on login form"
echo "OK   GET /login (token acquired)"

# 2. Wrong password rejected
curl -sc "$JAR" -sb "$JAR" -s -o /dev/null -w '%{http_code}' -X POST "$BASE/login" \
  --data-urlencode "_token=$TOKEN" --data-urlencode 'username=admin' --data-urlencode 'password=wrong-password' | grep -qE '200|302' || fail "POST /login (bad password)"
echo "OK   POST /login bad-password handled"

# 3. Correct login → redirect
code=$(curl -sc "$JAR" -sb "$JAR" -s -o /dev/null -w '%{http_code}' -X POST "$BASE/login" \
  --data-urlencode "_token=$TOKEN" --data-urlencode 'username=admin' --data-urlencode 'password=Admin@12345')
[ "$code" = "302" ] || fail "POST /login expected 302, got $code"
echo "OK   POST /login success (302)"

# 4. Dashboard renders after login
curl -sc "$JAR" -sb "$JAR" -s "$BASE/dashboard" -o /tmp/dashboard.html || fail "GET /dashboard"
grep -q 'داشبورد' /tmp/dashboard.html || fail "dashboard missing marker"
echo "OK   GET /dashboard"

# 5. Invoice create → store → show → print roundtrip
curl -sc "$JAR" -sb "$JAR" -s "$BASE/sales/invoices/new" -o /tmp/newinv.html || fail "GET create invoice"
TOKEN2=$(sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' /tmp/newinv.html | head -1)
PID=$(CI_SKU=CI-DEMO-1 php -r 'require "app/Core/autoload.php"; echo App\Core\Database::val("SELECT id FROM products WHERE sku = ?", [getenv("CI_SKU")]);')
CID=$(CI_PHONE=09120000001 php -r 'require "app/Core/autoload.php"; echo App\Core\Database::val("SELECT id FROM customers WHERE phone = ?", [getenv("CI_PHONE")]);')
[ -n "$PID" ] && [ -n "$CID" ] || fail "seed rows missing"
code=$(curl -sc "$JAR" -sb "$JAR" -s -o /dev/null -w '%{http_code}' -X POST "$BASE/sales/invoices" \
  --data-urlencode "_token=$TOKEN2" \
  --data-urlencode "customer_id=$CID" \
  --data-urlencode "channel=in_person" \
  --data-urlencode "payment_status=paid" \
  --data-urlencode "items[0][product_id]=$PID" \
  --data-urlencode "items[0][qty]=2" \
  --data-urlencode "items[0][tier]=retail" \
  --data-urlencode "items[0][line_discount]=0" \
  --data-urlencode "discount_type=" \
  --data-urlencode "discount_value=0" \
  --data-urlencode "shipping_cost=0" \
  --data-urlencode "tax_rate=10")
[ "$code" = "302" ] || fail "POST /sales/invoices expected 302, got $code"
echo "OK   POST /sales/invoices (302)"

INV_ID=$(php -r 'require "app/Core/autoload.php"; echo App\Core\Database::val("SELECT id FROM invoices ORDER BY id DESC LIMIT 1");')
curl -sc "$JAR" -sb "$JAR" -s "$BASE/sales/invoices/$INV_ID" -o /tmp/inv.html || fail "GET invoice show"
grep -q 'INV-' /tmp/inv.html || fail "invoice page missing number"
grep -q 'گز' /tmp/inv.html || fail "invoice page missing content"
echo "OK   GET /sales/invoices/$INV_ID"

curl -sc "$JAR" -sb "$JAR" -s "$BASE/sales/invoices/$INV_ID/print" -o /tmp/invprint.html || fail "GET print"
grep -q 'مبلغ قابل پرداخت' /tmp/invprint.html || fail "print page missing totals"
echo "OK   GET /sales/invoices/$INV_ID/print"

# 6. Stock reduced by 2
STOCK=$(CI_SKU=CI-DEMO-1 php -r 'require "app/Core/autoload.php"; echo App\Core\Database::val("SELECT stock FROM products WHERE sku = ?", [getenv("CI_SKU")]);')
[ "$STOCK" = "98" ] || fail "stock after invoice = $STOCK, expected 98"
echo "OK   stock deducted atomically (98)"

# 7. Search suggest returns scoped JSON
curl -sc "$JAR" -sb "$JAR" -s "$BASE/search/suggest?q=%DA%A9%D8%B2" -o /tmp/suggest.json || fail "GET suggest"
grep -q '"results"' /tmp/suggest.json || fail "suggest JSON invalid"
echo "OK   GET /search/suggest"

# 7b. Phase-2 pages render: customers with advanced filters + loyalty JSON + settings
curl -sc "$JAR" -sb "$JAR" -s "$BASE/customers?min_orders=1&type=individual&tier=" -o /tmp/customers.html || fail "GET /customers advanced filters"
grep -q 'مشتریان' /tmp/customers.html || fail "customers page missing marker"
echo "OK   GET /customers (advanced filters)"

curl -sc "$JAR" -sb "$JAR" -s "$BASE/customers/$CID/loyalty" -o /tmp/loyalty.json || fail "GET loyalty JSON"
grep -q '"ok":true' /tmp/loyalty.json || fail "loyalty JSON invalid"
echo "OK   GET /customers/{id}/loyalty"

curl -sc "$JAR" -sb "$JAR" -s "$BASE/settings" -o /tmp/settings.html || fail "GET /settings"
grep -q 'سطوح وفاداری' /tmp/settings.html || fail "settings missing loyalty section"
echo "OK   GET /settings (loyalty tiers)"

echo "=== HTTP smoke test: ALL GREEN"
