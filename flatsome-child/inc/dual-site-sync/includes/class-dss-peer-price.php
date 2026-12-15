<?php
/**
 * قیمت سایت دوم، از صفحه ویرایش محصول.
 *
 * ربات تلگرام بعد از همگام سازی با قیمت، قیمت سایت دوم را با درصد
 * پیشنهادی (مثلا ۷٪) می پرسد. از پیشخوان وردپرس این پرسش نبود: دکمه
 * «همگام سازی کامل» قیمت سایت اول را عینا روی سایت دوم می نشاند و
 * راهی برای دادن قیمت جدا نمی ماند.
 *
 * این کلاس همان کار را در متاباکس انجام می دهد و چیزی از خودش نگه
 * نمی دارد: ذخیره، پیشنهاد و فرستادن همه از بخش «قیمت جدا برای سایت
 * دوم» ربات می آید (inc/lotus-buttons/telegram/peer-price.php). پس عدد
 * همان جایی می نشیند که ربات می گذارد، روی کارت ربات هم دیده می شود، و
 * همگام سازی های بعدی همان قاعده ربات را دارند.
 *
 * اگر آن بخش روی سایت نباشد یا در تنظیمات ربات خاموش باشد، این کلاس
 * هیچ چیزی نشان نمی دهد.
 *
 * @package DualSiteSync
 */

defined( 'ABSPATH' ) || exit;

class DSS_Peer_Price {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_dss_peer_rows', array( $this, 'ajax_rows' ) );
		add_action( 'wp_ajax_dss_peer_save', array( $this, 'ajax_save' ) );
	}

	/**
	 * آیا بخش قیمت جدای ربات روی این سایت هست و روشن است؟
	 *
	 * @return bool
	 */
	public static function available() {
		foreach ( array( 'lotus_tg_peer_price_enabled', 'lotus_tg_peer_price_get', 'lotus_tg_peer_price_save', 'lotus_tg_peer_push_now' ) as $fn ) {
			if ( ! function_exists( $fn ) ) {
				return false;
			}
		}

		return (bool) lotus_tg_peer_price_enabled();
	}

	/**
	 * درصد پیشنهادی از تنظیمات ربات.
	 *
	 * @return float
	 */
	public static function percent() {
		return function_exists( 'lotus_tg_peer_price_percent' ) ? (float) lotus_tg_peer_price_percent() : 0.0;
	}

	/* ---------------- تنظیمات ---------------- */

	/**
	 * آیا بخش ربات روی سایت هست که تنظیمش را اینجا نشان دهیم؟
	 *
	 * @return bool
	 */
	public static function bot_present() {
		return defined( 'LOTUS_TG_PEER_PRICE_OPTION' ) && defined( 'LOTUS_TG_PEER_PRICE_PERCENT' ) && function_exists( 'lotus_tg_peer_price_percent' );
	}

	/**
	 * بخش «قیمت سایت دوم» در صفحه تنظیمات همگام سازی.
	 *
	 * همان دو تنظیم ربات را نشان می دهد و همان جا ذخیره می کند؛ پس روشن
	 * و خاموش کردن اینجا پرسش ربات تلگرام را هم روشن و خاموش می کند و
	 * درصد هم در هر دو یکی است.
	 */
	public static function render_settings() {
		if ( ! self::bot_present() ) {
			return;
		}

		$on      = '1' === (string) get_option( LOTUS_TG_PEER_PRICE_OPTION, '0' );
		$percent = self::percent();
		$bot_off = function_exists( 'lotus_tg_sync_enabled' ) && ! lotus_tg_sync_enabled();
		?>
		<h2>قیمت سایت دوم</h2>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row">پرسیدن قیمت سایت دوم بعد از همگام سازی</th>
					<td>
						<input type="hidden" name="dss[peer_price_form]" value="1">
						<label>
							<input type="checkbox" name="dss[peer_price_enabled]" value="yes" <?php checked( $on ); ?>>
							فعال
						</label>
						<p class="description">
							بعد از «همگام سازی کامل» یا «ایجاد محصول»، در صفحه محصول و در ربات تلگرام قیمت سایت دوم
							با درصد پایین پیشنهاد می شود. خاموش کردن فقط پرسیدن را خاموش می کند؛ قیمت های جدایی که
							از قبل ثبت شده اند سر جایشان می مانند.
						</p>
						<?php if ( $on && $bot_off ) : ?>
							<p class="description" style="color:#b32d2e;">همگام سازی در تنظیمات ربات تلگرام خاموش است؛ تا روشن نشود، این بخش کار نمی کند.</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row">درصد نسبت به سایت اول</th>
					<td>
						<input type="number" name="dss[peer_price_percent]" value="<?php echo esc_attr( $percent ); ?>"
							step="0.1" min="-90" max="1000" class="small-text"> ٪
						<p class="description">
							مثلا ۷ یعنی ۷ درصد گران تر؛ عدد منفی یعنی سایت دوم ارزان تر. پیشنهاد به بالا تا ۵۰ هزار
							تومان گرد می شود و فقط پیشنهاد است: هر عددی بنویسید همان ثبت می شود.
						</p>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * ذخیره همان دو تنظیم، در گزینه های ربات.
	 *
	 * @param array $posted داده فرم تنظیمات.
	 */
	public static function save_settings( array $posted ) {
		// اگر این بخش در فرم نبود (ربات نیست)، به چیزی دست نزن
		if ( ! self::bot_present() || empty( $posted['peer_price_form'] ) ) {
			return;
		}

		update_option( LOTUS_TG_PEER_PRICE_OPTION, ! empty( $posted['peer_price_enabled'] ) ? '1' : '0', false );

		if ( isset( $posted['peer_price_percent'] ) && is_numeric( $posted['peer_price_percent'] ) ) {
			$percent = max( -90, min( 1000, round( (float) $posted['peer_price_percent'], 2 ) ) );
			update_option( LOTUS_TG_PEER_PRICE_PERCENT, (string) $percent, false );
		}
	}

	/**
	 * قیمت پیشنهادی؛ با همان گرد کردن ربات تا دو جا یک عدد بدهند.
	 *
	 * @param string $base    قیمت سایت اول.
	 * @param float  $percent درصد.
	 *
	 * @return string
	 */
	public static function suggest( $base, $percent ) {
		if ( function_exists( 'lotus_tg_peer_price_suggest' ) ) {
			return (string) lotus_tg_peer_price_suggest( $base, $percent );
		}

		if ( '' === $base || ! is_numeric( $base ) ) {
			return '';
		}

		$value = (float) $base * ( 1 + (float) $percent / 100 );

		if ( $value <= 0 ) {
			return '';
		}

		// همان قاعده ربات: اول عدد صحیح، بعد به بالا تا ۵۰ هزار
		$value = round( $value );

		return (string) (int) ( $value >= 50000 ? ceil( $value / 50000 ) * 50000 : $value );
	}

	/**
	 * ردیف هایی که می توانند قیمت سایت دوم بگیرند.
	 *
	 * سایت دوم قیمت را با SKU پیدا می کند، پس چیزی که SKU ندارد کنار
	 * می ماند و فقط شمرده می شود تا پنهان نماند.
	 *
	 * @param WC_Product $product محصول.
	 *
	 * @return array{rows:array,no_sku:int}
	 */
	public static function rows( $product ) {
		$items  = $product->is_type( 'variable' )
			? array_filter( array_map( 'wc_get_product', (array) $product->get_children() ) )
			: array( $product );
		$rows   = array();
		$no_sku = 0;

		foreach ( $items as $item ) {
			if ( '' === (string) $item->get_sku() ) {
				$no_sku++;
				continue;
			}

			$name = $item->is_type( 'variation' )
				? wc_get_formatted_variation( $item, true, false, false )
				: $item->get_name();

			$rows[] = array(
				'id'      => $item->get_id(),
				'name'    => wp_strip_all_tags( (string) $name ),
				'sku'     => (string) $item->get_sku(),
				'base'    => (string) $item->get_regular_price( 'edit' ),
				'current' => (string) lotus_tg_peer_price_get( $item->get_id() ),
			);
		}

		return array( 'rows' => $rows, 'no_sku' => $no_sku );
	}

	/**
	 * بررسی های مشترک دو درخواست.
	 *
	 * @return WC_Product
	 */
	private function product_from_request() {
		check_ajax_referer( DSS_Ajax::NONCE, 'nonce' );

		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;

		if ( ! $product_id || ! current_user_can( 'edit_post', $product_id ) ) {
			wp_send_json_error( 'برای این محصول دسترسی ویرایش ندارید.' );
		}

		if ( ! self::available() ) {
			wp_send_json_error( 'قیمت جدا برای سایت دوم در تنظیمات ربات خاموش است.' );
		}

		$product = wc_get_product( $product_id );

		if ( ! $product || $product->is_type( 'variation' ) ) {
			wp_send_json_error( 'محصول پیدا نشد.' );
		}

		if ( absint( get_post_meta( $product_id, DSS_Importer::META_REMOTE_ID, true ) ) <= 0 ) {
			wp_send_json_error( 'این محصول هنوز به سایت دوم وصل نیست؛ اول همگام سازی کنید.' );
		}

		return $product;
	}

	/**
	 * ردیف ها با پیشنهاد، برای ساختن فرم.
	 */
	public function ajax_rows() {
		$product = $this->product_from_request();
		$percent = self::percent();
		$data    = self::rows( $product );

		foreach ( $data['rows'] as &$row ) {
			$row['suggest'] = self::suggest( $row['base'], $percent );
		}
		unset( $row );

		$data['percent'] = $percent;

		wp_send_json_success( $data );
	}

	/**
	 * ذخیره عددها و فرستادن فوری به سایت دوم.
	 *
	 * خانه خالی یعنی «دست نزن»، نه «پاک کن»: پاک کردن قیمت جدا قیمت
	 * سایت دوم را برنمی گرداند و فقط گیج کننده بود.
	 */
	public function ajax_save() {
		$product = $this->product_from_request();
		$prices  = isset( $_POST['prices'] ) && is_array( $_POST['prices'] ) ? wp_unslash( $_POST['prices'] ) : array();
		$allowed = array();

		foreach ( self::rows( $product )['rows'] as $row ) {
			$allowed[ (int) $row['id'] ] = true;
		}

		$saved = 0;

		foreach ( $prices as $id => $value ) {
			$id    = (int) $id;
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';

			if ( ! isset( $allowed[ $id ] ) || '' === $value ) {
				continue;
			}

			if ( '' !== lotus_tg_peer_price_save( $id, $value ) ) {
				$saved++;
			}
		}

		if ( ! $saved ) {
			wp_send_json_error( 'عددی برای ثبت نبود.' );
		}

		$verdict = trim( wp_strip_all_tags( (string) lotus_tg_peer_push_now( $product->get_id() ) ) );

		DSS_Logger::log(
			'success',
			sprintf( 'قیمت سایت دوم از پیشخوان: %d مورد. %s', $saved, $verdict ),
			array( 'product_id' => $product->get_id() )
		);

		wp_send_json_success( array(
			'saved'   => $saved,
			'message' => sprintf( '%d قیمت ذخیره شد. %s', $saved, $verdict ),
			'ok'      => false === strpos( $verdict, '⚠' ),
		) );
	}
}
