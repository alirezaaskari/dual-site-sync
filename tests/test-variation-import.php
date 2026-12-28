<?php
/**
 * گرفتن حراج زمان‌دار وریشن، و پیوندِ محصول تکثیرشده.
 *
 * اجرا:  php tests/test-variation-import.php
 */

define('ABSPATH', '/fake/');

/* ---------- شبیه‌ساز حداقلی ---------- */
$META = []; $VARS = [];
function absint($v) { return abs((int) $v); }
function get_post_meta($id, $k, $s = false) { return $GLOBALS['META'][$id][$k] ?? ''; }
function update_post_meta($id, $k, $v) { $GLOBALS['META'][$id][$k] = $v; }
function wp_get_post_parent_id($id) { return 10; }
function sanitize_key($v) { return $v; }
function current_time($t) { return '2026-12-28 12:00:00'; }
function wc_get_product($id) {
    if ($id === 10) { return new class { public function get_children() { return [11]; } }; }
    return $GLOBALS['VARS'][$id] ?? null;
}

class DSS_Config { public static function is_on($k) { return false; } }

class WC_Product_Variation {
    public $p = [];
    public $id;
    public function __construct($id = 0) { $this->id = $id; }
    public function get_id() { return $this->id; }
    public function __call($m, $a) { if (strpos($m, 'set_') === 0) { $this->p[substr($m, 4)] = $a[0]; } return null; }
    public function set_regular_price($v) { $this->p['regular_price'] = $v; }
    public function set_sale_price($v) { $this->p['sale_price'] = $v; }
    public function save() { return $this->id; }
}

/** فقط دو کوئری لازم است: محصولِ متصل به یک شناسه، و محصولِ قدیمی‌تر با همان پیوند */
class FakeWpdb {
    public $postmeta = 'pm';
    public $posts    = 'p';
    public function prepare($sql, ...$args) { return [$sql, $args]; }
    public function get_var($q) {
        list($sql, $a) = $q;
        foreach ($GLOBALS['META'] as $id => $meta) {
            if ((string) ($meta[$a[0]] ?? '') !== (string) $a[1] || ($meta[$a[2]] ?? '') !== $a[3]) { continue; }
            if (strpos($sql, 'p.ID <') !== false && $id >= $a[4]) { continue; }
            return $id;
        }
        return null;
    }
}
$wpdb = new FakeWpdb();

require __DIR__ . '/../flatsome-child/inc/dual-site-sync/includes/class-dss-importer.php';

$pass = 0; $fail = 0;
function line($l, $ok, $x = '') {
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    printf("  %-50s %s %s\n", $l, $ok ? '✔' : '✘ FAIL', $x);
}

$sync = new ReflectionMethod('DSS_Importer', 'sync_variations');
if (PHP_VERSION_ID < 80100) { $sync->setAccessible(true); }

echo "\n########## ۱) تاریخ حراج وریشن ##########\n";
$META[11] = ['_dss_remote_id' => 511, '_dss_remote_site' => 'siteB'];
$VARS[11] = new WC_Product_Variation(11);
$row = ['source_variation_id' => 511, 'regular_price' => '1800000', 'sale_price' => '1500000'];

$sync->invoke(null, 10, [$row + ['date_on_sale_from' => 1700000000, 'date_on_sale_to' => 1800000000]], 'siteB', false, false);
line('تاریخ‌ها ذخیره می‌شوند', $VARS[11]->p['date_on_sale_from'] === 1700000000 && $VARS[11]->p['date_on_sale_to'] === 1800000000);

$VARS[11]->p = [];
$sync->invoke(null, 10, [$row + ['date_on_sale_from' => null, 'date_on_sale_to' => null]], 'siteB', false, false);
line('حراج بدون تاریخ، تاریخ قبلی را پاک می‌کند',
     array_key_exists('date_on_sale_from', $VARS[11]->p) && $VARS[11]->p['date_on_sale_from'] === null);

$VARS[11]->p = [];
$sync->invoke(null, 10, [$row], 'siteB', false, false);
line('بسته‌ی نسخه‌ی قدیمی به تاریخ دست نمی‌زند', !array_key_exists('date_on_sale_from', $VARS[11]->p));

echo "\n########## ۲) محصول تکثیرشده ##########\n";
$keys = DSS_Importer::exclude_link_from_duplicate(['_x']);
line('پیوند با «تکثیر» کپی نمی‌شود',
     in_array('_dss_remote_id', $keys, true) && in_array('_source_id', $keys, true) && in_array('_x', $keys, true));

$META[20] = ['_dss_remote_id' => 777, '_dss_remote_site' => 'siteB'];
$META[35] = $META[20];   // پیش از این اصلاح تکثیر شده
line('محصول اصلی متصل می‌ماند', DSS_Importer::own_remote_id(20) === 777);
line('کپیِ آن متصل حساب نمی‌شود', DSS_Importer::own_remote_id(35) === 0);
line('محصول بی‌پیوند هم صفر', DSS_Importer::own_remote_id(99) === 0);

printf("\n  نتیجه: %d پاس، %d شکست\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
