<?php
/**
 * زمان ارسال (و هر متای ساده ی دیگر) همراه محتوای محصول منتقل می شود.
 *
 * اجرا:  php tests/test-meta-sync.php
 */

define('ABSPATH', '/fake/');
define('DSS_VERSION', '2.1.0');

/* ---------- شبیه ساز حداقلی ---------- */
$FILTERS = [];
function apply_filters($t, $v) { return isset($GLOBALS['FILTERS'][$t]) ? $GLOBALS['FILTERS'][$t]($v) : $v; }
function get_permalink($id) { return 'https://a.test/?p=' . $id; }
function get_edit_post_link($id, $c = '') { return 'https://a.test/edit/' . $id; }
function absint($v) { return abs((int) $v); }
$META = [];
function get_post_meta($id, $k, $s = false) { return $GLOBALS['META'][$id][$k] ?? ''; }
function update_post_meta($id, $k, $v) { $GLOBALS['META'][$id][$k] = stripslashes($v); }
function delete_post_meta($id, $k) { unset($GLOBALS['META'][$id][$k]); }
function sanitize_textarea_field($v) { return trim(strip_tags($v)); }
function wp_slash($v) { return addslashes($v); }

class DSS_Config {
    public static function is_on($k) { return false; }
    public static function current_key() { return 'siteA'; }
}
class DSS_Media {
    public static function featured_url($id) { return ''; }
    public static function url($id) { return ''; }
}

class WC_Product {
    protected $d;
    public function __construct($d) { $this->d = $d; }
    public function __call($m, $a) { return ''; }
    public function get_id() { return $this->d['id']; }
    public function get_type() { return 'simple'; }
    public function is_type($t) { return $t === 'simple'; }
    public function get_gallery_image_ids() { return []; }
    public function get_attributes() { return []; }
}

require __DIR__ . '/../flatsome-child/inc/dual-site-sync/includes/class-dss-exporter.php';
require __DIR__ . '/../flatsome-child/inc/dual-site-sync/includes/class-dss-importer.php';

$pass = 0; $fail = 0;
function line($l, $ok, $x = '') {
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    printf("  %-50s %s %s\n", $l, $ok ? '✔' : '✘ FAIL', $x);
}

echo "\n########## ۱) فرستادن ##########\n";
$META[20] = ['_delivery_time' => "۷ روز کاری\nبعد از تایید سفارش"];
$p = new WC_Product(['id' => 20]);

$full = DSS_Exporter::build($p, 'full');
line('کامل: زمان ارسال در بسته هست', ($full['meta']['_delivery_time'] ?? null) === "۷ روز کاری\nبعد از تایید سفارش");
foreach (['create', 'full_no_price', 'full_no_images'] as $m) {
    $b = DSS_Exporter::build($p, $m);
    line("$m: زمان ارسال هست", isset($b['meta']['_delivery_time']));
}
foreach (['partial', 'stock'] as $m) {
    $b = DSS_Exporter::build($p, $m);
    line("$m: زمان ارسال نیست", !isset($b['meta']));
}
$META[21] = [];
$empty = DSS_Exporter::build(new WC_Product(['id' => 21]), 'full');
line('خالی هم فرستاده می شود تا آن طرف پاک شود', array_key_exists('_delivery_time', $empty['meta'] ?? []) && $empty['meta']['_delivery_time'] === '');

echo "\n########## ۲) گرفتن ##########\n";
$META[50] = [];
$r = DSS_Importer::apply_meta(50, ['_delivery_time' => 'آماده ارسال']);
line('نوشته شد', ($META[50]['_delivery_time'] ?? '') === 'آماده ارسال');
line('در گزارش «زمان ارسال» آمد', $r === ['زمان ارسال'], '→ ' . json_encode($r, JSON_UNESCAPED_UNICODE));

$r = DSS_Importer::apply_meta(50, ['_delivery_time' => 'آماده ارسال']);
line('همان مقدار: گزارشی نیست', $r === []);

$r = DSS_Importer::apply_meta(50, ['_delivery_time' => '']);
line('خالی: پاک شد', !isset($META[50]['_delivery_time']) && $r === ['زمان ارسال']);

$r = DSS_Importer::apply_meta(50, ['_price' => '1', '_wp_page_template' => 'x', '_delivery_time' => ['آرایه']]);
line('کلید بیرون از فهرست نوشته نمی شود', !isset($META[50]['_price']) && !isset($META[50]['_wp_page_template']));
line('آرایه پذیرفته نمی شود', !isset($META[50]['_delivery_time']) && $r === []);

$r = DSS_Importer::apply_meta(50, ['_delivery_time' => "<b>۵</b> روز \"کاری\""]);
line('تگ پاک و نقل قول سالم می ماند', ($META[50]['_delivery_time'] ?? '') === '۵ روز "کاری"', '→ ' . ($META[50]['_delivery_time'] ?? ''));

echo "\n########## ۳) فیلتر ##########\n";
$FILTERS['dss_sync_meta_keys'] = function ($k) { $k[] = '_size_note'; $k[] = ''; return $k; };
line('کلید تازه از فیلتر اضافه می شود', DSS_Exporter::meta_keys() === ['_delivery_time', '_size_note']);

printf("\n  نتیجه: %d پاس، %d شکست\n", $pass, $fail);
exit($fail ? 1 : 0);
