<?php
/**
 * پل ماژول «موجودی مشترک متغیرها» (inc/shared-stock).
 *
 * موجودیِ وریشنی که عضو گروه است در خودِ وریشن نیست؛ در گروهِ محصول است. پس
 * «همگام‌سازی کامل» بدون گروه‌ها، موجودی را ناقص می‌برد.
 *
 * انتخابِ «انبار دو سایت» در تنظیمات همان ماژول محترم است: در حالت «جدا» عددِ
 * این سایت می‌ماند، و kept_own_stock() این را به کاربر می‌گوید.
 *
 * ساختن و خواندن گروه‌ها با توابع ربات تلگرام (telegram/sync/extras-sync.php)
 * است؛ اگر هر کدام نصب نباشد این بخش خاموش می‌ماند.
 *
 * @package DualSiteSync
 */

defined( 'ABSPATH' ) || exit;

class DSS_Stock_Groups {

	/**
	 * هر دو ماژول هستند؟
	 *
	 * @return bool
	 */
	private static function available() {
		return function_exists( 'atomic_groups' )
			&& function_exists( 'atomic_group_stock_set' )
			&& function_exists( 'atomic_sync_group_variations' )
			&& function_exists( 'lotus_extras_groups' )
			&& function_exists( 'lotus_extras_apply_groups' );
	}

	/**
	 * یک انبار برای هر دو سایت؟ آن‌وقت خودِ ماژول «چند تا کم یا زیاد شد» را می‌برد
	 * و نوشتنِ عدد از اینجا فروشِ در راه را پاک می‌کند.
	 *
	 * @return bool
	 */
	private static function is_one_stock() {
		return function_exists( 'atomic_peer_is_shared' ) && atomic_peer_is_shared();
	}

	/**
	 * گروه‌های محصول، با SKU وریشن‌ها.
	 *
	 * @param WC_Product $product محصول متغیر.
	 *
	 * @return array|null null یعنی چیزی در بسته نگذار.
	 */
	public static function export( $product ) {
		if ( ! self::available() || self::is_one_stock() ) {
			return null;
		}

		$manual = array();

		foreach ( $product->get_children() as $variation_id ) {
			$sku = (string) get_post_meta( $variation_id, '_sku', true );

			if ( '' !== $sku && 'yes' === get_post_meta( $variation_id, ATOMIC_MANUAL_OOS_META, true ) ) {
				$manual[] = $sku;
			}
		}

		return array(
			'groups'            => lotus_extras_groups( $product ),
			'manual_outofstock' => $manual,
		);
	}

	/**
	 * نوشتن گروه‌های رسیده.
	 *
	 * @param int   $product_id محصول.
	 * @param array $data       خروجی export() در سایت مقابل.
	 *
	 * @return string شرح نتیجه؛ خالی یعنی کاری لازم نبود.
	 */
	public static function import( $product_id, array $data ) {
		if ( self::is_one_stock() ) {
			return '';
		}

		$groups = isset( $data['groups'] ) && is_array( $data['groups'] ) ? array_values( $data['groups'] ) : array();

		if ( ! self::available() ) {
			return $groups ? '⚠ گروه‌های موجودی نرفت (ماژول «موجودی مشترک» یا ربات محصول در سایت مقصد نیست)' : '';
		}

		$current = atomic_groups( $product_id );

		// حذفِ گروه، انبارِ سایت مقصد را پاک می‌کند؛ خودکار انجام نمی‌شود.
		if ( ! $groups ) {
			return $current ? '⚠ این محصول در سایت مقصد گروه موجودی دارد ولی در سایت مبدأ ندارد؛ گروه‌ها دست نخورد' : '';
		}

		$keeps = self::keeps_own_numbers();
		$ids   = self::ids_by_sku( $product_id );

		if ( ! $keeps ) {
			$manual = isset( $data['manual_outofstock'] ) ? array_map( 'strval', (array) $data['manual_outofstock'] ) : array();

			foreach ( $ids as $sku => $variation_id ) {
				if ( in_array( (string) $sku, $manual, true ) ) {
					update_post_meta( $variation_id, ATOMIC_MANUAL_OOS_META, 'yes' );
				} else {
					delete_post_meta( $variation_id, ATOMIC_MANUAL_OOS_META );
				}
			}
		}

		$pairs = self::same_groups( $current, $groups, $ids );

		// همان گروه‌ها از قبل هستند: فقط عدد، تا وصل بودنشان به محصول‌های دیگر و تاریخچه بماند.
		if ( null !== $pairs ) {
			if ( $keeps ) {
				return '';
			}

			foreach ( $pairs as $index => $group ) {
				atomic_group_stock_set( $product_id, $index, max( 0, (int) $group['stock'] ) );
				atomic_sync_group_variations( $product_id, $index );
			}

			return sprintf( 'گروه‌های موجودی (%d گروه)', count( $pairs ) );
		}

		foreach ( $current as $group ) {
			if ( ! empty( $group['linked_to'] ) ) {
				return '⚠ گروه‌های موجودی نرفت: چیدمانشان در دو سایت فرق دارد و در مقصد به محصول دیگری وصل‌اند؛ دستی یکی کنید';
			}
		}

		return 'گروه‌های موجودی: ' . lotus_extras_apply_groups( $product_id, $groups );
	}

	/**
	 * گروه‌های رسیده همان گروه‌های این سایت‌اند؟
	 *
	 * @param array $current گروه‌های این سایت.
	 * @param array $groups  گروه‌های رسیده.
	 * @param array $ids     SKU => شناسه‌ی وریشن.
	 *
	 * @return array|null شماره‌ی گروه این سایت => گروه رسیده؛ null یعنی چیدمان فرق دارد.
	 */
	private static function same_groups( array $current, array $groups, array $ids ) {
		if ( count( $current ) !== count( $groups ) ) {
			return null;
		}

		$incoming = array();

		foreach ( $groups as $group ) {
			$members = array();

			foreach ( isset( $group['skus'] ) ? (array) $group['skus'] : array() as $sku ) {
				if ( ! isset( $ids[ (string) $sku ] ) ) {
					return null;
				}

				$members[] = $ids[ (string) $sku ];
			}

			$incoming[ self::members_key( $members ) ] = $group;
		}

		$pairs = array();

		foreach ( $current as $index => $group ) {
			$key = self::members_key( isset( $group['variations'] ) ? (array) $group['variations'] : array() );

			if ( ! isset( $incoming[ $key ] ) ) {
				return null;
			}

			$pairs[ $index ] = $incoming[ $key ];
		}

		return count( $pairs ) === count( $incoming ) ? $pairs : null;
	}

	private static function members_key( array $ids ) {
		$ids = array_unique( array_map( 'intval', $ids ) );
		sort( $ids );

		return implode( ',', $ids );
	}

	/**
	 * SKU => شناسه، فقط وریشن‌های همین محصول.
	 */
	private static function ids_by_sku( $product_id ) {
		$product = wc_get_product( $product_id );
		$out     = array();

		foreach ( $product && $product->is_type( 'variable' ) ? $product->get_children() : array() as $variation_id ) {
			$sku = (string) get_post_meta( $variation_id, '_sku', true );

			if ( '' !== $sku ) {
				$out[ $sku ] = (int) $variation_id;
			}
		}

		return $out;
	}

	private static function keeps_own_numbers() {
		return function_exists( 'atomic_peer_keeps_own_stock' ) && atomic_peer_keeps_own_stock();
	}

	/**
	 * بعد از واردات: ماژول موجودی عددِ رسیده را کنار گذاشت؟
	 *
	 * آن ماژول هنگام ذخیره بی‌صدا عددِ قبلی را برمی‌گرداند. بدون این بررسی گزارش
	 * می‌گفت «موجودی» به‌روز شد در حالی که چیزی عوض نشده بود.
	 *
	 * @param int    $product_id  محصول.
	 * @param array  $payload     بسته‌ی رسیده.
	 * @param string $source_site سایت مبدأ.
	 *
	 * @return bool
	 */
	public static function kept_own_stock( $product_id, array $payload, $source_site ) {
		if ( ! self::keeps_own_numbers() ) {
			return false;
		}

		$rows = array( array( $product_id, isset( $payload['product'] ) ? (array) $payload['product'] : array() ) );

		foreach ( isset( $payload['variations'] ) ? (array) $payload['variations'] : array() as $row ) {
			$source_id = isset( $row['source_variation_id'] ) ? absint( $row['source_variation_id'] ) : 0;
			$rows[]    = array( DSS_Importer::find_linked_product( $source_id, $source_site ), $row );
		}

		foreach ( $rows as $pair ) {
			$product = $pair[0] ? wc_get_product( $pair[0] ) : null;

			if ( $product && self::differs( $product, $pair[1] ) ) {
				return true;
			}
		}

		foreach ( isset( $payload['stock_groups']['groups'] ) && self::available() ? $payload['stock_groups']['groups'] : array() as $group ) {
			$ids = self::ids_by_sku( $product_id );

			foreach ( (array) $group['skus'] as $sku ) {
				$index = isset( $ids[ (string) $sku ] ) ? atomic_variation_group( $ids[ (string) $sku ] ) : 0;

				if ( $index && atomic_group_stock( $product_id, $index ) !== (int) $group['stock'] ) {
					return true;
				}
			}
		}

		return false;
	}

	private static function differs( $product, array $row ) {
		if ( ! array_key_exists( 'manage_stock', $row ) ) {
			return false;
		}

		$managed = true === $product->get_manage_stock( 'edit' );

		if ( $managed !== (bool) $row['manage_stock'] ) {
			return true;
		}

		if ( $managed ) {
			return (float) $product->get_stock_quantity( 'edit' ) !== (float) $row['stock_quantity'];
		}

		// وضعیتِ محصول متغیر از وریشن‌هایش حساب می‌شود، نه از بسته.
		return ! $product->is_type( 'variable' )
			&& ! empty( $row['stock_status'] )
			&& $product->get_stock_status( 'edit' ) !== $row['stock_status'];
	}
}
