<?php
/**
 * قیمت سایت دوم: گرد کردن پیشنهاد و تنظیمات.
 *
 * اجرا:  php tests/test-peer-price.php
 */

define('ABSPATH', '/fake/');
define('LOTUS_TG_PEER_PRICE_OPTION', 'lotus_tg_peer_price');
define('LOTUS_TG_PEER_PRICE_PERCENT', 'lotus_tg_peer_price_percent');

$OPT = ['lotus_tg_peer_price' => '1', 'lotus_tg_peer_price_percent' => '7'];
function get_option($k, $d = false) { return $GLOBALS['OPT'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['OPT'][$k] = $v; return true; }
function add_action() {}
function lotus_tg_peer_price_percent() { return (float) get_option('lotus_tg_peer_price_percent', 14); }

require __DIR__ . '/../flatsome-child/inc/dual-site-sync/includes/class-dss-peer-price.php';

$pass = 0; $fail = 0;
function line($l, $ok, $x = '') {
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    printf("  %-45s %s %s\n", $l, $ok ? '✔' : '✘ FAIL', $x);
}

echo "\n########## ۱) گرد کردن به بالا تا ۵۰ هزار ##########\n";
$cases = [
    ['3500000', 7, '3750000'],   // 3,745,000
    ['1000000', 7, '1100000'],   // 1,070,000
    ['6200000', 7, '6650000'],   // 6,634,000
    ['3500000', 0, '3500000'],   // عدد درست یک پله بالا نرود
    ['2803738', 7, '3000000'],   // 2,999,999.66
    ['3500000', -6.5, '3300000'],
    ['40000', 7, '42800'],       // زیر ۵۰ هزار فقط گرد
    ['', 7, ''],
    ['abc', 7, ''],
];
foreach ($cases as [$b, $p, $want]) {
    $got = DSS_Peer_Price::suggest($b, $p);
    line("$b با {$p}٪ ← $want", $got === $want, '→ ' . $got);
}

echo "\n########## ۲) تنظیمات ##########\n";
DSS_Peer_Price::save_settings(['peer_price_form' => '1', 'peer_price_percent' => '9.5']);
line('تیک برداشته شد: خاموش', $OPT['lotus_tg_peer_price'] === '0');
line('درصد ذخیره شد', $OPT['lotus_tg_peer_price_percent'] === '9.5');

DSS_Peer_Price::save_settings(['peer_price_form' => '1', 'peer_price_enabled' => 'yes', 'peer_price_percent' => '5000']);
line('روشن شد', $OPT['lotus_tg_peer_price'] === '1');
line('درصد بیش از حد محدود شد', $OPT['lotus_tg_peer_price_percent'] === '1000');

DSS_Peer_Price::save_settings(['peer_price_form' => '1', 'peer_price_enabled' => 'yes', 'peer_price_percent' => 'x']);
line('درصد نامعتبر: قبلی می ماند', $OPT['lotus_tg_peer_price_percent'] === '1000');

DSS_Peer_Price::save_settings([]);
line('بخش در فرم نبود: دست نخورد', $OPT['lotus_tg_peer_price'] === '1');

printf("\n  نتیجه: %d پاس، %d شکست\n", $pass, $fail);
exit($fail ? 1 : 0);
