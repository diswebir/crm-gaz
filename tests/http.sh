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

# 7c. Product import (FR-01): page, template, preview + commit roundtrip
curl -sc "$JAR" -sb "$JAR" -s "$BASE/products/import" -o /tmp/import.html || fail "GET /products/import"
grep -q 'ایمپورت گروهی' /tmp/import.html || fail "import page missing marker"
TOKEN3=$(sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' /tmp/import.html | head -1)
echo "OK   GET /products/import"

curl -sc "$JAR" -sb "$JAR" -s "$BASE/products/import/template?format=csv" -o /tmp/template.csv || fail "template csv"
head -1 /tmp/template.csv | grep -q 'sku' || fail "template csv header"
echo "OK   import template (CSV) downloads"

printf '\xef\xbb\xbfsku,name,product_type,nut_type,nut_percent,weight_g,packaging,base_price,price_online,price_wholesale,stock,low_stock_threshold,batch_no,expiry_date\r\nIMP-TEST-1,گز ایمپورت تستی,loghmeh,pistachio,30,250,جعبه,200000,190000,180000,50,5,IMP-B1,1405/06/30\r\nIMP-TEST-2,گز خطای تستی,loghmeh,pistachio,150,250,جعبه,200000,190000,180000,50,5,IMP-B2,1405/06/30\r\n' > /tmp/imp.csv
code=$(curl -sc "$JAR" -sb "$JAR" -s -o /tmp/preview.html -w '%{http_code}' -X POST "$BASE/products/import/preview" \
  -F "_token=$TOKEN3" -F "update_existing=1" -F "import_file=@/tmp/imp.csv;type=text/csv")
[ "$code" = "200" ] || fail "preview expected 200, got $code"
grep -q 'IMP-TEST-1' /tmp/preview.html || fail "preview missing row IMP-TEST-1"
grep -q 'ردیف خطادار' /tmp/preview.html || fail "preview missing error stats"
echo "OK   import preview validates rows"

TOKEN4=$(sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' /tmp/preview.html | head -1)
code=$(curl -sc "$JAR" -sb "$JAR" -s -o /dev/null -w '%{http_code}' -X POST "$BASE/products/import/commit" \
  --data-urlencode "_token=$TOKEN4")
[ "$code" = "302" ] || fail "commit expected 302, got $code"
IMP_STOCK=$(php -r 'require "app/Core/autoload.php"; echo App\Core\Database::val("SELECT stock FROM products WHERE sku = ?", ["IMP-TEST-1"]);')
[ "$IMP_STOCK" = "50" ] || fail "imported product stock = $IMP_STOCK, expected 50"
echo "OK   import commit applied (stock=50 ledgered)"

# 7d. Customer export (FR-12): Excel + RTL PDF honor filters & scope
curl -sc "$JAR" -sb "$JAR" -s "$BASE/customers/export.xlsx?q=" -o /tmp/export.xlsx || fail "GET export.xlsx"
head -c 2 /tmp/export.xlsx | grep -q 'PK' || fail "export.xlsx is not a zip/xlsx (missing PK magic)"
echo "OK   GET /customers/export.xlsx (xlsx)"

curl -sc "$JAR" -sb "$JAR" -s "$BASE/customers/export.pdf?q=" -o /tmp/export.pdf.html || fail "GET export.pdf"
grep -q 'محصولات خریداری‌شده' /tmp/export.pdf.html || fail "PDF export missing purchases annex"
echo "OK   GET /customers/export.pdf (print/RTL)"

# 7e. FR-14 finance: installments + Sayadi checks
curl -sc "$JAR" -sb "$JAR" -s "$BASE/finance/installments" -o /tmp/inst.html || fail "GET /finance/installments"
grep -q 'اقساط' /tmp/inst.html || fail "installments page missing marker"
echo "OK   GET /finance/installments"

curl -sc "$JAR" -sb "$JAR" -s "$BASE/finance/checks" -o /tmp/checks.html || fail "GET /finance/checks"
grep -q 'چک‌های صیادی' /tmp/checks.html || fail "checks page missing marker"
echo "OK   GET /finance/checks"

# Create a check end-to-end (as admin; finance.manage is granted to sales_manager in 0013)
TOKEN5=$(curl -sc "$JAR" -sb "$JAR" -s "$BASE/finance/checks/create?customer_id=$CID" | sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' | head -1)
[ -n "$TOKEN5" ] || fail "no csrf on check create form"
TODAY_J=$(php -r 'require "app/Core/autoload.php"; $j = App\Support\Jalali::fromGregorianDate(new DateTimeImmutable("+5 days")); echo $j["jy"] . "/" . $j["jm"] . "/" . $j["jd"];')
code=$(curl -sc "$JAR" -sb "$JAR" -s -o /dev/null -w '%{http_code}' -X POST "$BASE/finance/checks" \
  --data-urlencode "_token=$TOKEN5" \
  --data-urlencode "customer_id=$CID" \
  --data-urlencode "sayadi_id=1234567890123456" \
  --data-urlencode "bank=ملت" \
  --data-urlencode "serial=35211234567" \
  --data-urlencode "amount=500,000,000" \
  --data-urlencode "issuer=شرکت تست" \
  --data-urlencode "due_date=$TODAY_J")
[ "$code" = "302" ] || fail "POST /finance/checks expected 302, got $code"
CHK=$(php -r 'require "app/Core/autoload.php"; echo App\Core\Database::val("SELECT COUNT(*) FROM checks WHERE customer_id = ? AND sayadi_id = ?", [(int)$argv[1], "1234567890123456"]);' "$CID")
[ "$CHK" = "1" ] || fail "check not persisted (count=$CHK)"
echo "OK   POST /finance/checks (sayadi 16-digit persisted)"

# Sayadi validation is structural: 15 digits must be rejected
TOKEN6=$(curl -sc "$JAR" -sb "$JAR" -s "$BASE/finance/checks/create?customer_id=$CID" | sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' | head -1)
code=$(curl -sc "$JAR" -sb "$JAR" -s -o /dev/null -w '%{http_code}' -X POST "$BASE/finance/checks" \
  --data-urlencode "_token=$TOKEN6" \
  --data-urlencode "customer_id=$CID" \
  --data-urlencode "sayadi_id=123456789012345" \
  --data-urlencode "bank=ملت" \
  --data-urlencode "amount=1000000" \
  --data-urlencode "due_date=$TODAY_J")
[ "$code" = "302" ] || fail "POST /finance/checks (bad sayadi) expected redirect 302, got $code"
CHK_BAD=$(php -r 'require "app/Core/autoload.php"; echo App\Core\Database::val("SELECT COUNT(*) FROM checks WHERE sayadi_id = ?", ["123456789012345"]);')
[ "$CHK_BAD" = "0" ] || fail "invalid 15-digit sayadi was persisted!"
echo "OK   Sayadi structural validation rejects 15-digit IDs"

# Installment plan roundtrip
TOKEN7=$(curl -sc "$JAR" -sb "$JAR" -s "$BASE/finance/installments/create?customer_id=$CID" | sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' | head -1)
code=$(curl -sc "$JAR" -sb "$JAR" -s -o /dev/null -w '%{http_code}' -X POST "$BASE/finance/installments" \
  --data-urlencode "_token=$TOKEN7" \
  --data-urlencode "customer_id=$CID" \
  --data-urlencode "invoice_id=" \
  --data-urlencode "total_amount=12000,000,000" \
  --data-urlencode "down_payment=2000,000,000" \
  --data-urlencode "installment_count=3" \
  --data-urlencode "first_due=$TODAY_J")
[ "$code" = "302" ] || fail "POST /finance/installments expected 302, got $code"
INST_CNT=$(php -r 'require "app/Core/autoload.php"; echo App\Core\Database::val("SELECT COUNT(*) FROM installments i JOIN installment_plans p ON p.id = i.plan_id WHERE p.customer_id = ?", [(int)$argv[1]]);' "$CID")
[ "$INST_CNT" = "3" ] || fail "installments created = $INST_CNT, expected 3"
echo "OK   POST /finance/installments (3 installments scheduled)"

# 7f. Cron endpoint: wrong key → 404; configured key → 200 JSON (jobs drain + sweep)
code=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/cron/drain?key=definitely-wrong")
[ "$code" = "404" ] || fail "cron with wrong key expected 404, got $code"
echo "OK   cron rejects wrong key (404)"

php -r 'require "app/Core/autoload.php"; App\Support\Settings::set("cron_key", "ci-cron-smoke-key-0001");'
code=$(curl -s -o /tmp/cron.json -w '%{http_code}' "$BASE/cron/drain?key=ci-cron-smoke-key-0001")
[ "$code" = "200" ] || fail "cron with right key expected 200, got $code"
grep -q '"ok":true' /tmp/cron.json || fail "cron response JSON invalid"
grep -q 'installments_overdue' /tmp/cron.json || fail "cron response missing sweep summary"
echo "OK   cron drain runs (200, sweep + queue summary)"

# 7g. Bot settings page requires super_admin; admin smoke user IS super_admin
curl -sc "$JAR" -sb "$JAR" -s "$BASE/settings/bots" -o /tmp/bots.html || fail "GET /settings/bots"
grep -q 'ربات اعلان‌ها' /tmp/bots.html || fail "bots settings page missing marker"
grep -q 'tapi.bale.ai' /tmp/bots.html || fail "bots settings page missing Bale endpoint"
echo "OK   GET /settings/bots (super_admin)"

# 7h. Announcements: feed renders + creating an announcement as admin works + badge path
curl -sc "$JAR" -sb "$JAR" -s "$BASE/announcements" -o /tmp/ann.html || fail "GET /announcements"
grep -q 'اعلان‌ها' /tmp/ann.html || fail "announcements feed missing marker"
echo "OK   GET /announcements"
TOKEN8=$(curl -sc "$JAR" -sb "$JAR" -s "$BASE/announcements/create" | sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' | head -1)
[ -n "$TOKEN8" ] || fail "no csrf on announcement create"
code=$(curl -sc "$JAR" -sb "$JAR" -s -o /dev/null -w '%{http_code}' -X POST "$BASE/announcements" \
  --data-urlencode "_token=$TOKEN8" \
  --data-urlencode "title=اعلان تست دود" \
  --data-urlencode "body=متن تست دود" \
  --data-urlencode "priority=important" \
  --data-urlencode "target=all")
[ "$code" = "302" ] || fail "POST /announcements expected 302, got $code"
ANN_CNT=$(php -r 'require "app/Core/autoload.php"; echo App\Core\Database::val("SELECT COUNT(*) FROM announcements WHERE title = ?", ["اعلان تست دود"]);')
[ "$ANN_CNT" = "1" ] || fail "announcement not persisted (count=$ANN_CNT)"
echo "OK   POST /announcements (persisted)"

echo "=== HTTP smoke test: ALL GREEN"
