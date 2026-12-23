<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KCRM_Company extends KCRM_Model_Base {

	public static function table() {
		return KCRM_DB::companies();
	}

	protected static function columns() {
		return array(
			'name'                 => '%s',
			'email'                => '%s',
			'phone'                => '%s',
			'address_street'       => '%s',
			'address_street_2'     => '%s',
			'address_city'         => '%s',
			'address_state'        => '%s',
			'address_postal_code'  => '%s',
			'address_country'      => '%s',
			'logo_attachment_id'   => '%d',
			'invoice_prefix'       => '%s',
			'next_invoice_number'  => '%d',
			'default_tax_rate'     => '%f',
			'currency'             => '%s',
			'invoice_footer'       => '%s',
			'accepted_payment_types' => '%s',
			'payment_links'        => '%s',
			'check_payable_to'     => '%s',
			'other_payment_instructions' => '%s',
			'pdf_accent_color'     => '%s',
			'email_template'       => '%s',
			'invoice_bcc_enabled'  => '%d',
			'invoice_bcc_email'    => '%s',
			'created_at'           => '%s',
			'updated_at'           => '%s',
		);
	}

	public static function all_ordered() {
		return self::where( array(), 'name ASC' );
	}

	/** Fixed list of payment types offerable in "Accepted Payment Types". */
	public static function payment_types() {
		return array(
			'credit_card' => __( 'Credit Card', 'karks-crm' ),
			'ach'         => __( 'ACH / Bank Transfer', 'karks-crm' ),
			'paypal'      => __( 'PayPal', 'karks-crm' ),
			'venmo'       => __( 'Venmo', 'karks-crm' ),
			'zelle'       => __( 'Zelle', 'karks-crm' ),
			'check'       => __( 'Check', 'karks-crm' ),
			'cash'        => __( 'Cash', 'karks-crm' ),
			'other'       => __( 'Other', 'karks-crm' ),
		);
	}

	/** @return string[] The subset of payment_types() keys this company accepts. */
	public static function accepted_payment_type_keys( $company ) {
		if ( ! $company || empty( $company->accepted_payment_types ) ) {
			return array();
		}
		$keys = array_map( 'trim', explode( ',', $company->accepted_payment_types ) );
		return array_values( array_intersect( $keys, array_keys( self::payment_types() ) ) );
	}

	/** @return array[] List of ['label' => string, 'url' => string] payment links for this company. */
	public static function payment_links( $company ) {
		if ( ! $company || empty( $company->payment_links ) ) {
			return array();
		}
		$decoded = json_decode( $company->payment_links, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/** @return string This company's PDF accent color, falling back to the global Appearance setting's Primary color if unset. */
	public static function pdf_accent_color( $company ) {
		if ( $company && ! empty( $company->pdf_accent_color ) ) {
			return $company->pdf_accent_color;
		}
		return KCRM_Colors::get()['primary'];
	}

	/** @return string This company's Currency Symbol setting, falling back to 'USD' if unset -- the same fallback the PDFs use. */
	public static function currency_symbol( $company ) {
		return $company && ! empty( $company->currency ) ? $company->currency : 'USD';
	}

	/**
	 * An amount with this company's currency symbol, for on-screen display:
	 * "$1,234.00", or "USD 1,234.00" (a space only when the symbol ends in a
	 * letter). Negatives get KCRM_Invoice::format_money()'s accounting-style
	 * parentheses around the whole thing: "($12.00)". Not for CSV exports,
	 * which stay plain numbers. assets/js/admin.js's formatMoney() mirrors
	 * this for the front-end totals it redraws live.
	 */
	public static function format_money( $amount, $company, $decimals = 2 ) {
		$amount    = round( (float) $amount, $decimals );
		$symbol    = self::currency_symbol( $company );
		$separator = preg_match( '/\p{L}$/u', $symbol ) ? "\u{00A0}" : '';
		$formatted = $symbol . $separator . number_format_i18n( abs( $amount ), $decimals );
		return $amount < 0 ? "($formatted)" : $formatted;
	}

	/**
	 * @return string A sensible starting point for the Email Invoice template, shown until a company writes their own.
	 * Plain text with blank lines between paragraphs, matching what the Quicktags template editor produces --
	 * send_invoice_email() runs wpautop() on the body, which turns these into <p> markup in the sent email.
	 */
	public static function default_email_template() {
		return "Hi {{first_name}},\n\nPlease find attached your invoice for {{service}}, totaling {{invoice_amount}}.\n\nThank you for your business!";
	}

	/** @return string This company's Email Invoice template (raw HTML with merge tags), falling back to default_email_template() if unset. */
	public static function email_template( $company ) {
		if ( $company && ! empty( $company->email_template ) ) {
			return $company->email_template;
		}
		return self::default_email_template();
	}

	/** @return string The address to BCC on every "Email Invoice" send, or '' if the company hasn't enabled/set one. */
	public static function invoice_bcc_email( $company ) {
		if ( $company && ! empty( $company->invoice_bcc_enabled ) && ! empty( $company->invoice_bcc_email ) ) {
			return $company->invoice_bcc_email;
		}
		return '';
	}

	public static function create( $data ) {
		$now                 = current_time( 'mysql' );
		$data['created_at']  = $now;
		$data['updated_at']  = $now;
		return self::insert( $data );
	}

	public static function save( $id, $data ) {
		$data['updated_at'] = current_time( 'mysql' );
		return self::update( $id, $data );
	}

	/**
	 * Reserve and return the next invoice number for this company,
	 * formatted with its prefix (e.g. "INV-0007"), and increment the counter.
	 */
	public static function next_invoice_number( $company_id ) {
		global $wpdb;
		$table = self::table();

		$company = self::find( $company_id );
		if ( ! $company ) {
			return null;
		}

		$number = (int) $company->next_invoice_number;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table CRUD helper; $wpdb->update() already escapes values.
		$wpdb->update(
			$table,
			array( 'next_invoice_number' => $number + 1 ),
			array( 'id' => $company_id ),
			array( '%d' ),
			array( '%d' )
		);

		return $company->invoice_prefix . str_pad( $number, 4, '0', STR_PAD_LEFT );
	}
}
