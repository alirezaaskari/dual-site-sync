<?php
/**
 * گروه‌های «موجودی مشترک متغیرها» در همگام‌سازی، و گزارشِ درستِ موجودی.
 *
 * اجرا:  php tests/test-stock-groups.php
 */

define('ABSPATH', '/fake/');
const ATOMIC_MANUAL_OOS_META = '_atomic_manual_outofstock';

/* ---------- شبیه‌ساز حداقلی ---------- */
$META = [11 => ['_sku' => 'A-1'], 12 => ['_sku' => 'A-2']];
$GROUPS = []; $STOCK = []; $KEEP = false; $SHARED = false; $REBUILT = 0; $OWN = [false, null, 'instock'];

function absint($v) { return abs((int) $v); }
function get_post_meta($id, $k, $s = false) { return $GLOBALS['META'][$id][$k] ?? ''; }
function update_post_meta($id, $k, $v) { $GLOBALS['META'][$id][$k] = $v; }
function delete_post_meta($id, $k) { unset($GLOBALS['META'][$id][$k]); }
function wc_get_product($id) { return new FakeProduct(); }
class FakeProduct {
    public function is_type($t) { return $t === 'variable'; }
    public function get_children() { return [11, 12]; }
    public function get_manage_stock($c = '') { return $GLOBALS['OWN'][0]; }
    public function get_stock_quantity($c = '') { return $GLOBALS['OWN'][1]; }
    public function get_stock_status($c = '') { return $GLOBALS['OWN'][2]; }
}
function atomic_groups($id) { return $GLOBALS['GROUPS']; }
function atomic_group_stock($id, $i) { return $GLOBALS['STOCK'][$i] ?? 0; }
function atomic_group_stock_set($id, $i, $v) { $GLOBALS['STOCK'][$i] = $v; }
function atomic_sync_group_variations($id, $i) {}
function atomic_variation_group($id) { return 0; }
function atomic_peer_is_shared() { return $GLOBALS['SHARED']; }
function atomic_peer_keeps_own_stock() { return $GLOBALS['KEEP']; }
function lotus_extras_groups($p) { return [['name' => 'g', 'stock' => 5, 'skus' => ['A-1', 'A-2']]]; }
function lotus_extras_apply_groups($id, $g) { $GLOBALS['REBUILT']++; return '1 گروه ساخته شد'; }

require __DIR__ . '/../flatsome-child/inc/dual-site-sync/includes/class-dss-stock-groups.php';

$pass = 0; $fail = 0;
function line($l, $ok) {
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    printf("  %-55s %s\n", $l, $ok ? '✔' : '✘ FAIL');
}

$META[12][ATOMIC_MANUAL_OOS_META] = 'yes';
$data = DSS_Stock_Groups::export(new FakeProduct());
line('گروه و «دستی ناموجود» می‌رود', count($data['groups']) === 1 && $data['manual_outofstock'] === ['A-2']);

$GROUPS = [3 => ['variations' => [12, 11], 'linked_to' => '90:1']];
DSS_Stock_Groups::import(10, $data);
line('چیدمان یکی است: فقط عدد عوض می‌شود', $STOCK === [3 => 5] && $REBUILT === 0);

$KEEP = true; $STOCK = [3 => 1];
DSS_Stock_Groups::import(10, $data);
line('حالت «جدا»: عددِ سایت مقصد می‌ماند', $STOCK === [3 => 1]);
$KEEP = false;

$GROUPS = [1 => ['variations' => [11], 'linked_to' => '']];
DSS_Stock_Groups::import(10, $data);
line('چیدمان فرق دارد: از نو ساخته می‌شود', $REBUILT === 1);

$GROUPS = [1 => ['variations' => [11], 'linked_to' => '90:1']];
$note = DSS_Stock_Groups::import(10, $data);
line('گروهِ وصل به محصول دیگر خراب نمی‌شود', $REBUILT === 1 && strpos($note, '⚠') === 0);

$note = DSS_Stock_Groups::import(10, ['groups' => []]);
line('گروهِ مقصد خودکار پاک نمی‌شود', $REBUILT === 1 && strpos($note, '⚠') === 0);

$SHARED = true;
line('حالت «مشترک»: از اینجا چیزی نمی‌رود', DSS_Stock_Groups::export(new FakeProduct()) === null && DSS_Stock_Groups::import(10, $data) === '');
$SHARED = false;

$payload = ['product' => ['manage_stock' => true, 'stock_quantity' => 0, 'stock_status' => 'outofstock']];
$KEEP = true;
line('عددِ برگردانده‌شده گزارش می‌شود', DSS_Stock_Groups::kept_own_stock(10, $payload, 'site_a') === true);
$OWN = [true, 0, 'outofstock'];
line('عددِ یکسان هشدار ندارد', DSS_Stock_Groups::kept_own_stock(10, $payload, 'site_a') === false);

printf("\n  نتیجه: %d پاس، %d شکست\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
