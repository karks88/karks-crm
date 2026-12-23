<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Business logic shared between the wp-admin and front-end Invoices
 * screens (KCRM_Admin_Invoices / KCRM_Front_Invoices). Rendering is
 * left to those subclasses.
 */
abstract class KCRM_Invoices_Controller extends KCRM_Controller_Base {

	/** wp-admin menu slug, used by KCRM_Admin_Screen_Trait. */
	const PAGE = 'karks-crm-invoices';

	/** Front-end rewrite endpoint, used by KCRM_Front_Screen_Trait. */
	const ENDPOINT = 'invoices';

	public function handle_actions() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- action name only; save() verifies the nonce itself.
		if ( isset( $_POST['kcrm_action'] ) && 'save_invoice' === $_POST['kcrm_action'] ) {
			$this->save();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- action name only; add_payment() verifies the nonce itself.
		if ( isset( $_POST['kcrm_action'] ) && 'add_payment' === $_POST['kcrm_action'] ) {
			$this->add_payment();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- action name only; send_invoice_email() verifies the nonce itself.
		if ( isset( $_POST['kcrm_action'] ) && 'send_invoice_email' === $_POST['kcrm_action'] ) {
			$this->send_invoice_email();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- action name only; handle_invoice_import_upload() verifies the nonce itself.
		if ( isset( $_POST['kcrm_action'] ) && 'import_invoices_upload' === $_POST['kcrm_action'] ) {
			$this->handle_invoice_import_upload();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- action name only; handle_invoice_import_run() verifies the nonce itself.
		if ( isset( $_POST['kcrm_action'] ) && 'import_invoices_run' === $_POST['kcrm_action'] ) {
			$this->handle_invoice_import_run();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- action name only; handle_payment_import_upload() verifies the nonce itself.
		if ( isset( $_POST['kcrm_action'] ) && 'import_payments_upload' === $_POST['kcrm_action'] ) {
			$this->handle_payment_import_upload();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- action name only; handle_payment_import_run() verifies the nonce itself.
		if ( isset( $_POST['kcrm_action'] ) && 'import_payments_run' === $_POST['kcrm_action'] ) {
			$this->handle_payment_import_run();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- action name only; delete() verifies the nonce itself.
		if ( isset( $_GET['action'], $_GET['id'] ) && 'delete' === $_GET['action'] ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- action name only; delete() verifies the nonce itself.
			$this->delete( absint( $_GET['id'] ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- action name only; delete_payment() verifies the nonce itself.
		if ( isset( $_GET['action'], $_GET['payment_id'] ) && 'delete_payment' === $_GET['action'] ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- action name only; delete_payment() verifies the nonce itself.
			$this->delete_payment( absint( $_GET['payment_id'] ) );
		}
	}

	private function save() {
		check_admin_referer( 'kcrm_save_invoice' );

		$id         = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$existing   = $id ? KCRM_Invoice::find( $id ) : null;
		$company_id = $this->current_company_id();

		if ( ! $company_id ) {
			$this->redirect( array( 'kcrm_notice' => 'no_company' ) );
		}

		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$customer    = $customer_id ? KCRM_Customer::find( $customer_id ) : null;

		if ( ! $customer || (int) $customer->company_id !== $company_id ) {
			$this->redirect( array( 'view' => $id ? 'edit' : 'add', 'id' => $id, 'kcrm_notice' => 'error' ) );
		}

		$status = $this->field_or_existing( 'status', function ( $v ) { return sanitize_key( wp_unslash( $v ) ); }, $existing, KCRM_Invoice::STATUS_OPEN );
		if ( ! array_key_exists( $status, KCRM_Invoice::statuses() ) ) {
			$status = KCRM_Invoice::STATUS_OPEN;
		}

		$invoice_type = $this->field_or_existing( 'invoice_type', function ( $v ) { return sanitize_key( wp_unslash( $v ) ); }, $existing, KCRM_Invoice::TYPE_OTHER );
		if ( ! array_key_exists( $invoice_type, KCRM_Invoice::types() ) ) {
			$invoice_type = KCRM_Invoice::TYPE_OTHER;
		}

		$data = array(
			'company_id'         => $company_id,
			'customer_id'        => $customer_id,
			'status'             => $status,
			'issue_date'         => $this->field_or_existing( 'issue_date', function ( $v ) { return $this->sanitize_date( $v ); }, $existing ),
			'due_date'           => $this->field_or_existing( 'due_date', function ( $v ) { return $this->sanitize_date( $v ); }, $existing ),
			'invoice_type'       => $invoice_type,
			'invoice_type_month' => KCRM_Invoice::TYPE_MONTH_YEAR === $invoice_type ? $this->sanitize_month_year_fields( $existing ) : null,
			'invoice_type_other' => KCRM_Invoice::TYPE_OTHER === $invoice_type ? $this->field_or_existing( 'invoice_type_other', function ( $v ) { return sanitize_text_field( wp_unslash( $v ) ); }, $existing ) : null,
			'notes'              => $this->field_or_existing( 'notes', function ( $v ) { return sanitize_textarea_field( wp_unslash( $v ) ); }, $existing ),
			'tax_rate'           => $this->field_or_existing( 'tax_rate', function ( $v ) { return (float) $v; }, $existing, 0 ),
		);

		if ( $id ) {
			unset( $data['company_id'] );
			KCRM_Invoice::save( $id, $data );
		} else {
			$data['invoice_number'] = KCRM_Company::next_invoice_number( $company_id );
			$id                     = KCRM_Invoice::create( $data );
		}

		$this->save_line_items( $id );
		KCRM_Invoice::recalculate_totals( $id );

		KCRM_Activity::log_invoice( $existing ? 'invoice.updated' : 'invoice.created', KCRM_Invoice::find( $id ) );
		if ( $existing ) {
			KCRM_Activity::log_status_change( $id, $existing->status );
		}

		$this->redirect( array( 'view' => 'edit', 'id' => $id, 'kcrm_notice' => 'saved' ) );
	}

	private function save_line_items( $invoice_id ) {
		// A real form submission always includes item_description (the
		// form always renders at least one, blank, row) -- if it's absent
		// entirely, this is a partial/malformed request, so leave the
		// invoice's existing line items alone instead of wiping them with
		// nothing to replace them.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified in save() (the only caller) before this is called.
		if ( ! isset( $_POST['item_description'] ) ) {
			return;
		}

		KCRM_Invoice_Item::delete_for_invoice( $invoice_id );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce already verified in save(); each value is sanitized per-row below (sanitize_text_field).
		$descriptions = isset( $_POST['item_description'] ) ? (array) wp_unslash( $_POST['item_description'] ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce already verified in save(); each value is sanitized per-row below (sanitize_key).
		$types = isset( $_POST['item_type'] ) ? (array) wp_unslash( $_POST['item_type'] ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce already verified in save(); each value is cast to float per-row below.
		$quantities = isset( $_POST['item_quantity'] ) ? (array) wp_unslash( $_POST['item_quantity'] ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce already verified in save(); each value is cast to float per-row below.
		$rates = isset( $_POST['item_rate'] ) ? (array) wp_unslash( $_POST['item_rate'] ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce already verified in save(); each value is cast with absint() per-row below.
		$service_ids = isset( $_POST['item_service_id'] ) ? (array) wp_unslash( $_POST['item_service_id'] ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce already verified in save(); each value is compared to '1' per-row below. A hidden input paired with each row's checkbox guarantees one array entry per row regardless of checked state.
		$is_taxable_flags = isset( $_POST['item_is_taxable'] ) ? (array) wp_unslash( $_POST['item_is_taxable'] ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce already verified in save(); each value is compared to '1' per-row below. Same hidden-input-per-row pairing as item_is_taxable.
		$is_reimbursable_flags = isset( $_POST['item_is_reimbursable'] ) ? (array) wp_unslash( $_POST['item_is_reimbursable'] ) : array();

		$sort = 0;
		foreach ( $descriptions as $index => $description ) {
			$description = sanitize_text_field( $description );
			$quantity    = isset( $quantities[ $index ] ) ? (float) $quantities[ $index ] : 0;
			$rate        = isset( $rates[ $index ] ) ? (float) $rates[ $index ] : 0;

			if ( '' === $description && 0.0 === $quantity && 0.0 === $rate ) {
				continue; // Skip blank rows.
			}

			$type = isset( $types[ $index ] ) ? sanitize_key( $types[ $index ] ) : KCRM_Service::TYPE_PROJECT;
			if ( ! array_key_exists( $type, KCRM_Service::types() ) ) {
				$type = KCRM_Service::TYPE_PROJECT;
			}

			$service_id = isset( $service_ids[ $index ] ) ? absint( $service_ids[ $index ] ) : 0;
			$is_taxable = isset( $is_taxable_flags[ $index ] ) && '1' === (string) $is_taxable_flags[ $index ] ? 1 : 0;
			$is_reimbursable = isset( $is_reimbursable_flags[ $index ] ) && '1' === (string) $is_reimbursable_flags[ $index ] ? 1 : 0;

			KCRM_Invoice_Item::insert(
				array(
					'invoice_id'  => $invoice_id,
					'service_id'  => $service_id ?: null,
					'description' => $description,
					'type'        => $type,
					'quantity'    => $quantity,
					'rate'        => $rate,
					'amount'      => round( $quantity * $rate, 2 ),
					'is_taxable'  => $is_taxable,
					'is_reimbursable' => $is_reimbursable,
					'sort_order'  => $sort++,
				)
			);
		}
	}

	private function add_payment() {
		check_admin_referer( 'kcrm_add_payment' );

		$invoice_id = isset( $_POST['invoice_id'] ) ? absint( $_POST['invoice_id'] ) : 0;
		$invoice    = $invoice_id ? KCRM_Invoice::find( $invoice_id ) : null;

		if ( ! $invoice || (int) $invoice->company_id !== $this->current_company_id() ) {
			$this->redirect( array( 'kcrm_notice' => 'error' ) );
		}

		$method = sanitize_text_field( wp_unslash( $_POST['method'] ?? '' ) );
		if ( '__other__' === $method ) {
			$method = sanitize_text_field( wp_unslash( $_POST['method_other'] ?? '' ) );
		}

		$amount = isset( $_POST['amount'] ) ? (float) $_POST['amount'] : 0;
		if ( $amount > 0 ) {
			$payment_id = KCRM_Payment::create(
				array(
					'invoice_id'   => $invoice_id,
					'customer_id'  => $invoice->customer_id,
					'company_id'   => $invoice->company_id,
					'amount'       => $amount,
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_date() unslashes and validates internally.
					'payment_date' => $this->sanitize_date( $_POST['payment_date'] ?? '' ),
					'method'       => $method,
					'note'         => sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) ),
				)
			);

			if ( $payment_id ) {
				KCRM_Activity::log_payment( 'payment.created', $payment_id, $amount, $invoice );
				KCRM_Activity::log_status_change( $invoice_id, $invoice->status );
			}
		}

		$this->redirect( array( 'view' => 'edit', 'id' => $invoice_id, 'kcrm_notice' => 'saved' ) );
	}

	/**
	 * Emails the invoice as an HTML message with the same PDF that
	 * "Download PDF Invoice" generates attached (built fresh via
	 * KCRM_PDF::invoice_pdf_bytes()), plus any add-on attachments the
	 * sender ticked (kcrm_invoice_email_attachments) and any files they
	 * uploaded. Delivery itself goes through wp_mail(), so it's handled by
	 * whatever SMTP plugin is configured, same as every other WordPress email.
	 */
	private function send_invoice_email() {
		$invoice_id = isset( $_POST['invoice_id'] ) ? absint( $_POST['invoice_id'] ) : 0;
		check_admin_referer( 'kcrm_send_invoice_email_' . $invoice_id );

		if ( ! current_user_can( KCRM_CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'karks-crm' ) );
		}

		$invoice = $invoice_id ? KCRM_Invoice::find( $invoice_id ) : null;

		if ( ! $invoice || (int) $invoice->company_id !== $this->current_company_id() ) {
			$this->redirect( array( 'kcrm_notice' => 'error' ) );
		}

		$to_email = isset( $_POST['email_to'] ) ? sanitize_email( wp_unslash( $_POST['email_to'] ) ) : '';
		$to_name  = isset( $_POST['email_to_name'] ) ? sanitize_text_field( wp_unslash( $_POST['email_to_name'] ) ) : '';
		$subject  = isset( $_POST['email_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['email_subject'] ) ) : '';
		$body     = isset( $_POST['email_body'] ) ? wp_kses_post( wp_unslash( $_POST['email_body'] ) ) : '';
		/*
		 * The "Email Invoice Template" field is now a plain Quicktags editor
		 * (TinyMCE, which used to auto-wrap typed paragraphs in <p> tags, was
		 * disabled to fix a smart-quote corruption bug), so a hand-typed
		 * template with blank lines between paragraphs is just plain text with
		 * \n in it -- wpautop() turns that into <p>/<br> markup for the actual
		 * text/html email. Safe to run on a template that already has its own
		 * <p>/<div>/etc. tags too; wpautop() won't double-wrap those.
		 */
		$body     = wpautop( $body );

		// Comma-separated CC list -- silently drops anything that isn't a valid address rather than blocking the send over a typo, and never duplicates the To address.
		$cc_raw = isset( $_POST['email_cc'] ) ? sanitize_text_field( wp_unslash( $_POST['email_cc'] ) ) : '';
		$cc     = array();
		foreach ( explode( ',', $cc_raw ) as $address ) {
			$address = sanitize_email( trim( $address ) );
			if ( is_email( $address ) && $address !== $to_email && ! in_array( $address, $cc, true ) ) {
				$cc[] = $address;
			}
		}

		if ( ! is_email( $to_email ) || '' === $subject || '' === $body ) {
			$this->redirect( array( 'view' => 'edit', 'id' => $invoice_id, 'kcrm_notice' => 'email_error' ) );
		}

		// The company's own BCC setting (off by default) -- skipped if it'd just duplicate the To or a Cc address.
		$company    = KCRM_Company::find( $invoice->company_id );
		$bcc_email  = KCRM_Company::invoice_bcc_email( $company );
		$bcc        = ( $bcc_email && $bcc_email !== $to_email && ! in_array( $bcc_email, $cc, true ) ) ? $bcc_email : '';

		/*
		 * Every attachment is gathered -- and every upload validated -- before
		 * anything is written to disk or sent. A rejected upload, or a ticked
		 * add-on attachment that fails to build, stops the whole send rather
		 * than emailing the customer without a file the sender meant to include.
		 */
		$customer = KCRM_Customer::find( $invoice->customer_id );
		$extras   = $this->generated_email_attachments( $invoice, $customer );
		$uploads  = $this->uploaded_email_attachments();
		if ( null === $extras || null === $uploads ) {
			$this->redirect( array( 'view' => 'edit', 'id' => $invoice_id, 'kcrm_notice' => 'email_attachment_error' ) );
		}

		$pdf_bytes   = KCRM_PDF::invoice_pdf_bytes( $invoice );
		$attachments = array_merge(
			array(
				array(
					'filename' => $this->invoice_pdf_filename( $invoice ),
					'bytes'    => $pdf_bytes,
					'size'     => strlen( $pdf_bytes ),
				),
			),
			$extras,
			$uploads
		);

		if ( array_sum( wp_list_pluck( $attachments, 'size' ) ) > self::email_attachments_max_bytes() ) {
			$this->redirect( array( 'view' => 'edit', 'id' => $invoice_id, 'kcrm_notice' => 'email_attachment_error' ) );
		}

		/*
		 * Attached via wp_mail()'s native $attachments param (real file paths)
		 * rather than a phpmailer_init hook adding string attachments -- some
		 * wp_mail() replacements (e.g. the Mailgun plugin active on this site)
		 * send through their own HTTP API entirely, bypassing PHPMailer, so an
		 * attachment added via $phpmailer->addStringAttachment() was silently
		 * dropped for every recipient. The temp files live in their own
		 * throwaway directory (not just get_temp_dir() directly) so their
		 * basenames -- which Mailgun and PHPMailer both use as the display
		 * filename -- can be the exact attachment filenames without risking a
		 * collision with another concurrent send.
		 */
		$tmp_dir = trailingslashit( get_temp_dir() ) . uniqid( 'kcrm-invoice-', true ) . '/';
		wp_mkdir_p( $tmp_dir );

		$attachment_paths = array();
		foreach ( $attachments as $attachment ) {
			$path = $tmp_dir . self::unique_attachment_filename( $attachment['filename'], $attachment_paths );

			$written = isset( $attachment['bytes'] )
				? false !== file_put_contents( $path, $attachment['bytes'] ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a throwaway temp file for this one email send, not a WP filesystem-API-managed file.
				: move_uploaded_file( $attachment['tmp_name'], $path );

			if ( ! $written ) {
				self::delete_email_tmp_dir( $tmp_dir, array_merge( $attachment_paths, array( $path ) ) );
				$this->redirect( array( 'view' => 'edit', 'id' => $invoice_id, 'kcrm_notice' => 'email_attachment_error' ) );
			}
			$attachment_paths[] = $path;
		}

		$to      = $to_name ? "$to_name <$to_email>" : $to_email;
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		foreach ( $cc as $address ) {
			$headers[] = "Cc: $address";
		}
		if ( $bcc ) {
			$headers[] = "Bcc: $bcc";
		}

		$sent = wp_mail( $to, $subject, $body, $headers, $attachment_paths );

		self::delete_email_tmp_dir( $tmp_dir, $attachment_paths );

		if ( $sent ) {
			KCRM_Invoice_Email::create(
				array(
					'invoice_id'    => $invoice_id,
					'sent_to_name'  => $to_name,
					'sent_to_email' => $to_email,
					'sent_cc'       => implode( ', ', $cc ),
					'sent_bcc'      => $bcc,
					'attachments'   => implode( ', ', array_map( 'basename', $attachment_paths ) ),
					'sent_by'       => get_current_user_id(),
				)
			);
			// Recipient's name only -- the log deliberately doesn't keep email addresses.
			KCRM_Activity::log_invoice( 'invoice.emailed', $invoice, array( 'recipient_name' => $to_name ) );
		}

		$this->redirect(
			array(
				'view'        => 'edit',
				'id'          => $invoice_id,
				'kcrm_notice' => $sent ? 'email_sent' : 'email_error',
			)
		);
	}

	/**
	 * Combined size limit for every attachment on one invoice email (the
	 * invoice PDF included). 15 MB leaves headroom under common provider
	 * caps (Mailgun's 25 MB, Gmail's 25 MB) once base64 encoding adds ~33%.
	 */
	public static function email_attachments_max_bytes() {
		return (int) apply_filters( 'kcrm_invoice_email_attachments_max_bytes', 15 * MB_IN_BYTES );
	}

	/** The invoice PDF's filename, shared by the email send and the email modal's attachment list. */
	protected function invoice_pdf_filename( $invoice ) {
		return sanitize_file_name( KCRM_Invoice::display_title( $invoice ) ) . '.pdf';
	}

	/**
	 * Add-on-provided attachments offered in the email modal (see
	 * kcrm_invoice_email_attachments in wiki/Hooks-and-Filters.md), with
	 * malformed entries dropped.
	 *
	 * @return array slug => array( 'label' => string, 'checked' => bool, 'generate' => callable ).
	 */
	protected function email_attachment_options( $invoice, $customer ) {
		$options = apply_filters( 'kcrm_invoice_email_attachments', array(), $invoice, $customer );

		$valid = array();
		foreach ( is_array( $options ) ? $options : array() as $slug => $option ) {
			$slug = sanitize_key( $slug );
			if ( '' === $slug || ! is_array( $option ) || empty( $option['label'] ) || ! is_string( $option['label'] ) || empty( $option['generate'] ) || ! is_callable( $option['generate'] ) ) {
				continue;
			}
			$valid[ $slug ] = array(
				'label'    => $option['label'],
				'checked'  => ! empty( $option['checked'] ),
				'generate' => $option['generate'],
			);
		}
		return $valid;
	}

	/**
	 * Builds the add-on attachments ticked in the email modal. The filter is
	 * re-run here rather than trusting anything posted beyond the slugs, and
	 * only slugs it offers for *this* invoice are generated -- so a forged
	 * slug can't pull in an attachment the modal never offered.
	 *
	 * @return array|null List of array( 'filename', 'bytes', 'size' ), or null if a ticked attachment failed to build.
	 */
	private function generated_email_attachments( $invoice, $customer ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- send_invoice_email() already verified the nonce before calling this.
		$requested = isset( $_POST['email_attachments'] ) && is_array( $_POST['email_attachments'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['email_attachments'] ) ) : array();
		if ( empty( $requested ) ) {
			return array();
		}

		$attachments = array();
		foreach ( $this->email_attachment_options( $invoice, $customer ) as $slug => $option ) {
			if ( ! in_array( $slug, $requested, true ) ) {
				continue;
			}

			$file = call_user_func( $option['generate'], $invoice );
			if ( ! is_array( $file ) || empty( $file['filename'] ) || ! is_string( $file['filename'] ) || ! isset( $file['bytes'] ) || ! is_string( $file['bytes'] ) || '' === $file['bytes'] ) {
				return null;
			}

			$attachments[] = array(
				'filename' => $file['filename'],
				'bytes'    => $file['bytes'],
				'size'     => strlen( $file['bytes'] ),
			);
		}
		return $attachments;
	}

	/**
	 * File types the email modal accepts as uploads, in the same
	 * extension-regex => MIME format as WordPress's own get_allowed_mime_types().
	 */
	public static function email_upload_mimes() {
		return apply_filters(
			'kcrm_invoice_email_upload_mimes',
			array(
				'pdf'          => 'application/pdf',
				'jpg|jpeg|jpe' => 'image/jpeg',
				'png'          => 'image/png',
				'gif'          => 'image/gif',
				'webp'         => 'image/webp',
				'doc'          => 'application/msword',
				'docx'         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'xls'          => 'application/vnd.ms-excel',
				'xlsx'         => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				'csv'          => 'text/csv',
				'txt'          => 'text/plain',
			)
		);
	}

	/**
	 * Validates the files uploaded in the email modal. They are only ever
	 * moved into the per-send temp directory and deleted after sending --
	 * never added to the Media Library, so they never get a public URL.
	 *
	 * @return array|null List of array( 'filename', 'tmp_name', 'size' ), or null if any upload is rejected.
	 */
	private function uploaded_email_attachments() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.NonceVerification.Missing -- $_FILES is never magic-quotes-slashed by WordPress, so wp_unslash() would strip backslashes out of a Windows tmp_name path; send_invoice_email() already verified the nonce, and each file's tmp_name, error, size and type are validated below before use.
		$files = isset( $_FILES['email_files'] ) && is_array( $_FILES['email_files']['name'] ?? null ) ? $_FILES['email_files'] : null;
		if ( ! $files ) {
			return array();
		}

		$mimes   = self::email_upload_mimes();
		$uploads = array();
		foreach ( array_keys( $files['name'] ) as $i ) {
			$error = isset( $files['error'][ $i ] ) ? (int) $files['error'][ $i ] : UPLOAD_ERR_NO_FILE;
			if ( UPLOAD_ERR_NO_FILE === $error ) {
				continue; // An empty file input still submits one blank entry.
			}

			$tmp_name = isset( $files['tmp_name'][ $i ] ) ? (string) $files['tmp_name'][ $i ] : '';
			$name     = isset( $files['name'][ $i ] ) ? (string) $files['name'][ $i ] : '';
			if ( UPLOAD_ERR_OK !== $error || '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
				return null;
			}

			$check = wp_check_filetype_and_ext( $tmp_name, $name, $mimes );
			if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
				return null;
			}

			$uploads[] = array(
				'filename' => ! empty( $check['proper_filename'] ) ? $check['proper_filename'] : $name,
				'tmp_name' => $tmp_name,
				'size'     => (int) filesize( $tmp_name ),
			);
		}
		return $uploads;
	}

	/**
	 * A sanitized filename that doesn't clash (case-insensitively) with any
	 * attachment already written for this send. Two "report.pdf" files would
	 * otherwise overwrite each other, so the second becomes "report-2.pdf".
	 *
	 * @param string   $filename
	 * @param string[] $existing_paths Paths already written to the temp directory.
	 */
	private static function unique_attachment_filename( $filename, array $existing_paths ) {
		$filename = sanitize_file_name( $filename );
		if ( '' === $filename ) {
			$filename = 'attachment';
		}

		$taken = array_map( 'strtolower', array_map( 'basename', $existing_paths ) );
		$ext   = pathinfo( $filename, PATHINFO_EXTENSION );
		$base  = '' === $ext ? $filename : substr( $filename, 0, -( strlen( $ext ) + 1 ) );
		$ext   = '' === $ext ? '' : '.' . $ext;

		$candidate = $filename;
		for ( $n = 2; in_array( strtolower( $candidate ), $taken, true ); $n++ ) {
			$candidate = $base . '-' . $n . $ext;
		}
		return $candidate;
	}

	/** Removes a send's temp files and their throwaway directory. */
	private static function delete_email_tmp_dir( $tmp_dir, array $paths ) {
		foreach ( $paths as $path ) {
			wp_delete_file( $path );
		}
		rmdir( $tmp_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- cleaning up the same throwaway per-send temp directory created in send_invoice_email() with wp_mkdir_p(), not a WP filesystem-API-managed location.
	}

	private function delete_payment( $payment_id ) {
		check_admin_referer( 'kcrm_delete_payment_' . $payment_id );

		$payment = KCRM_Payment::find( $payment_id );
		$invoice = $payment ? KCRM_Invoice::find( $payment->invoice_id ) : null;
		KCRM_Payment::delete_and_refresh( $payment_id );

		if ( $payment && $invoice ) {
			KCRM_Activity::log_payment( 'payment.deleted', $payment_id, $payment->amount, $invoice );
			KCRM_Activity::log_status_change( $invoice->id, $invoice->status );
		}

		$this->redirect( array( 'view' => 'edit', 'id' => $payment ? $payment->invoice_id : 0, 'kcrm_notice' => 'deleted' ) );
	}

	/** Nonce-protected admin-post URL for the Invoices list CSV export, carrying over the status filter so the export matches what's currently on screen. */
	public function export_invoices_csv_url( $selected_statuses, $status_filtered ) {
		$args = array( 'action' => 'kcrm_export_invoices_csv' );
		if ( $status_filtered ) {
			$args['kcrm_status_filtered'] = 1;
			$args['kcrm_status']          = $selected_statuses;
		}
		$url = add_query_arg( $args, admin_url( 'admin-post.php' ) );
		return wp_nonce_url( $url, 'kcrm_export_invoices_csv' );
	}

	/** admin-post handler: streams a CSV of the current company's invoices, respecting the status filter from the Invoices list (defaulting to Draft/Open/Partially Paid, same as the list, when no filter is active). */
	public function handle_export_invoices_csv() {
		if ( ! current_user_can( KCRM_CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'karks-crm' ) );
		}
		check_admin_referer( 'kcrm_export_invoices_csv' );

		$company_id = $this->current_company_id();
		$company    = $company_id ? KCRM_Company::find( $company_id ) : null;
		if ( ! $company ) {
			wp_die( esc_html__( 'Please create a company first.', 'karks-crm' ) );
		}

		$statuses = KCRM_Invoice::statuses();
		list( $selected_statuses, ) = $this->resolve_status_filter( 'kcrm_status', $statuses, KCRM_Invoice::default_customer_statuses() );

		$invoices  = KCRM_Invoice::for_company_with_statuses( $company_id, $selected_statuses );
		$balances  = KCRM_Invoice::balances_for( $invoices );
		$customers = KCRM_Customer::find_many( wp_list_pluck( $invoices, 'customer_id' ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $company->name . '-invoices-' . gmdate( 'Y-m-d' ) ) . '.csv"' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a CSV download to php://output, not a real file; WP_Filesystem has no equivalent.
		$out = fopen( 'php://output', 'w' );
		$this->put_csv( $out, array( __( 'Invoice #', 'karks-crm' ), __( 'Customer', 'karks-crm' ), __( 'Issue Date', 'karks-crm' ), __( 'Due Date', 'karks-crm' ), __( 'Total', 'karks-crm' ), __( 'Balance Due', 'karks-crm' ), __( 'Status', 'karks-crm' ) ) );

		foreach ( $invoices as $invoice ) {
			$customer = $customers[ (int) $invoice->customer_id ] ?? null;
			$this->put_csv(
				$out,
				array(
					$invoice->invoice_number,
					$customer ? KCRM_Customer::display_name( $customer ) : '',
					$invoice->issue_date,
					$invoice->due_date,
					number_format( (float) $invoice->total, 2, '.', '' ),
					number_format( $balances[ $invoice->id ], 2, '.', '' ),
					$statuses[ $invoice->status ] ?? $invoice->status,
				)
			);
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing the php://output stream handle opened above, not a real file.
		exit;
	}

	private function delete( $invoice_id ) {
		check_admin_referer( 'kcrm_delete_invoice_' . $invoice_id );
		$invoice = KCRM_Invoice::find( $invoice_id );
		// Snapshot taken before the delete -- afterward there's nothing left to read the number/customer from.
		$details = $invoice ? KCRM_Activity::invoice_details( $invoice ) : array();
		KCRM_Invoice_Item::delete_for_invoice( $invoice_id );
		KCRM_Payment::delete_for_invoice( $invoice_id );
		KCRM_Invoice::delete( $invoice_id );
		if ( $invoice ) {
			KCRM_Activity::log(
				'invoice.deleted',
				array(
					'company_id'  => $invoice->company_id,
					'customer_id' => $invoice->customer_id,
					'object_id'   => $invoice->id,
					'details'     => $details,
				)
			);
		}
		$this->redirect( array( 'kcrm_notice' => 'deleted' ) );
	}

	private function handle_invoice_import_upload() {
		check_admin_referer( 'kcrm_import_invoices_upload' );

		if ( ! $this->current_company_id() ) {
			$this->redirect( array( 'kcrm_notice' => 'no_company' ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- $_FILES is never magic-quotes-slashed by WordPress (wp_magic_quotes() only touches $_GET/$_POST/$_COOKIE/$_SERVER), so wp_unslash() here would incorrectly strip backslashes out of a Windows tmp_name path; KCRM_CSV_Import::store_upload() validates tmp_name, error, size, and extension before use.
		$file  = isset( $_FILES['import_file'] ) ? $_FILES['import_file'] : array();
		$token = KCRM_CSV_Import::store_upload( $file );

		if ( is_wp_error( $token ) ) {
			$this->redirect( array( 'view' => 'import_invoices', 'kcrm_notice' => 'error' ) );
		}

		$this->redirect( array( 'view' => 'import_invoices', 'stage' => 'map', 'file' => $token ) );
	}

	/**
	 * Rows sharing the same (mapped) Invoice Number are grouped into one
	 * invoice with a line item per row -- e.g. an hourly client's invoice
	 * broken out by day/task in the source export. A row with no invoice
	 * number mapped, or blank on that row, has nothing to group it with,
	 * so it becomes its own single-line invoice (auto-assigned a number)
	 * exactly like before. Status is left Open (or Draft/Void, if mapped)
	 * — Open/Partial/Paid are always derived from actual payments, so
	 * historical invoices only reach "Paid" once their payments are
	 * imported via the payments importer below, same as they would from a
	 * payment recorded by hand.
	 */
	private function handle_invoice_import_run() {
		check_admin_referer( 'kcrm_import_invoices_run' );

		$company_id = $this->current_company_id();
		if ( ! $company_id ) {
			$this->redirect( array( 'kcrm_notice' => 'no_company' ) );
		}

		$token = isset( $_POST['file'] ) ? sanitize_text_field( wp_unslash( $_POST['file'] ) ) : '';
		$path  = KCRM_CSV_Import::path_for_token( $token );

		if ( ! $path ) {
			$this->redirect( array( 'view' => 'import_invoices', 'kcrm_notice' => 'error' ) );
		}

		$map = isset( $_POST['map'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['map'] ) ) : array();

		if ( ( $map['customer_name'] ?? -1 ) < 0 || ( $map['issue_date'] ?? -1 ) < 0 || ( $map['amount'] ?? -1 ) < 0 ) {
			$this->redirect( array( 'view' => 'import_invoices', 'stage' => 'map', 'file' => $token, 'kcrm_notice' => 'error' ) );
		}

		$rows = KCRM_CSV_Import::read_rows( $path );

		$customers_by_name      = array();
		$customers_by_norm_name = array();
		$jobs_by_parent         = array();
		foreach ( KCRM_Customer::for_company( $company_id ) as $customer ) {
			$customers_by_name[ strtolower( trim( $customer->company_name ) ) ]                 = (int) $customer->id;
			$customers_by_norm_name[ $this->normalize_company_name( $customer->company_name ) ] = (int) $customer->id;

			if ( $customer->parent_customer_id ) {
				$jobs_by_parent[ (int) $customer->parent_customer_id ][ $this->normalize_company_name( $customer->company_name ) ] = (int) $customer->id;
			}
		}

		$existing_numbers = array();
		foreach ( KCRM_Invoice::for_company( $company_id ) as $invoice ) {
			if ( '' !== trim( (string) $invoice->invoice_number ) ) {
				$existing_numbers[ strtolower( trim( $invoice->invoice_number ) ) ] = true;
			}
		}

		$services_by_name = array();
		foreach ( KCRM_Service::for_company( $company_id ) as $service ) {
			$services_by_name[ strtolower( trim( $service->name ) ) ] = array(
				'id'         => (int) $service->id,
				'is_taxable' => (int) $service->is_taxable,
				'is_reimbursable' => (int) $service->is_reimbursable,
			);
		}

		// Group rows sharing a mapped invoice number into one invoice; a
		// row with no number mapped/present is its own single-row group,
		// since there's nothing to group it with.
		$groups      = array();
		$group_order = array();
		foreach ( $rows as $i => $row ) {
			$invoice_number = $this->mapped_cell( $row, $map, 'invoice_number' );
			$group_key      = '' !== $invoice_number ? 'num:' . strtolower( $invoice_number ) : 'row:' . $i;

			if ( ! isset( $groups[ $group_key ] ) ) {
				$groups[ $group_key ] = array();
				$group_order[]        = $group_key;
			}
			$groups[ $group_key ][] = $row;
		}

		$imported            = 0;
		$skipped_missing     = 0;
		$skipped_no_customer = 0;
		$skipped_duplicate   = 0;
		$skipped_lines       = 0;
		$services_created    = 0;
		$seen_numbers        = array();

		foreach ( $group_order as $group_key ) {
			$group_rows = $groups[ $group_key ];
			$first_row  = $group_rows[0];

			$customer_name = $this->mapped_cell( $first_row, $map, 'customer_name' );
			$issue_date    = $this->sanitize_date( $this->mapped_cell( $first_row, $map, 'issue_date' ) );

			if ( '' === $customer_name || ! $issue_date ) {
				$skipped_missing++;
				continue;
			}

			$customer_id = $customers_by_name[ strtolower( $customer_name ) ] ?? 0;
			if ( ! $customer_id ) {
				$customer_id = $customers_by_norm_name[ $this->normalize_company_name( $customer_name ) ] ?? 0;
			}
			if ( ! $customer_id && false !== strpos( $customer_name, ':' ) ) {
				$customer_id = $this->match_parent_child_customer( $customer_name, $customers_by_name, $customers_by_norm_name, $jobs_by_parent );
			}
			if ( ! $customer_id ) {
				$skipped_no_customer++;
				continue;
			}

			$invoice_number = $this->mapped_cell( $first_row, $map, 'invoice_number' );
			if ( '' !== $invoice_number ) {
				$key = strtolower( $invoice_number );
				if ( isset( $existing_numbers[ $key ] ) || isset( $seen_numbers[ $key ] ) ) {
					$skipped_duplicate++;
					continue;
				}
				$seen_numbers[ $key ] = true;
			} else {
				$invoice_number = KCRM_Company::next_invoice_number( $company_id );
			}

			// Build one line item per row in the group -- malformed
			// individual lines (unparseable amount) are dropped rather
			// than discarding the whole invoice over one bad row.
			$items = array();
			foreach ( $group_rows as $row ) {
				$amount = $this->mapped_amount( $row, $map, 'amount' );
				if ( null === $amount ) {
					$skipped_lines++;
					continue;
				}

				$service_name = $this->mapped_cell( $row, $map, 'service_name' );

				$description = $this->mapped_cell( $row, $map, 'description' );
				if ( '' === $description ) {
					$description = '' !== $service_name ? $service_name : __( 'Imported Invoice', 'karks-crm' );
				}

				// A line whose service/description names it as a discount
				// is recorded as a negative amount here, so it actually
				// reduces the invoice total -- regardless of how the
				// source export represented its sign. (QuickBooks itself
				// isn't consistent about this: a normal revenue line's
				// credit-side "Sales" row exports negative -- already
				// normalized to positive by mapped_amount() above -- while
				// a "Discounts Given"-account discount line exports
				// positive, the opposite of what it needs to be here.)
				if ( false !== stripos( $service_name, 'discount' ) || false !== stripos( $description, 'discount' ) ) {
					$amount = -$amount;
				}

				// An optional Quantity/Hours column preserves the real
				// breakdown (e.g. "0.25 hrs" against a maintenance
				// package's allotted hours) instead of collapsing every
				// line to a flat quantity of 1 -- the rate is derived by
				// dividing the mapped amount back out, so the invoice
				// total is identical either way.
				$quantity_raw = $this->mapped_amount( $row, $map, 'quantity' );
				$quantity     = ( null !== $quantity_raw && $quantity_raw > 0 ) ? $quantity_raw : 1.0;
				$rate         = round( $amount / $quantity, 2 );
				$item_type    = ( null !== $quantity_raw && $quantity_raw > 0 ) ? KCRM_Service::TYPE_HOURLY : KCRM_Service::TYPE_PROJECT;

				$service_id      = null;
				$item_is_taxable = 0;
				$item_is_reimbursable = 0;
				if ( '' !== $service_name ) {
					$service_key = strtolower( $service_name );
					if ( isset( $services_by_name[ $service_key ] ) ) {
						$service_id      = $services_by_name[ $service_key ]['id'];
						$item_is_taxable = $services_by_name[ $service_key ]['is_taxable'];
						$item_is_reimbursable = $services_by_name[ $service_key ]['is_reimbursable'];
					} else {
						$service_id = KCRM_Service::create(
							array(
								'company_id' => $company_id,
								'name'       => sanitize_text_field( $service_name ),
								'type'       => $item_type,
								'rate'       => $rate,
							)
						);
						$services_by_name[ $service_key ] = array(
							'id'         => $service_id,
							'is_taxable' => 0,
							'is_reimbursable' => 0,
						);
						$services_created++;
					}
				}

				$items[] = array(
					'description' => $description,
					'service_id'  => $service_id,
					'type'        => $item_type,
					'quantity'    => $quantity,
					'rate'        => $rate,
					'amount'      => $amount,
					'is_taxable'  => $item_is_taxable,
					'is_reimbursable' => $item_is_reimbursable,
				);
			}

			if ( empty( $items ) ) {
				$skipped_missing++;
				continue;
			}

			$tax_rate = $this->mapped_amount( $first_row, $map, 'tax_rate' );

			// A single line's description doubles as the invoice's own
			// label (matches the previous one-row-one-invoice behavior);
			// a multi-line grouped invoice uses a generic label instead
			// of arbitrarily picking one line's description for the whole
			// invoice.
			$invoice_label = 1 === count( $items ) ? $items[0]['description'] : __( 'Imported Invoice', 'karks-crm' );

			$invoice_id = KCRM_Invoice::create(
				array(
					'company_id'         => $company_id,
					'customer_id'        => $customer_id,
					'invoice_number'     => $invoice_number,
					'status'             => $this->parse_invoice_status( $this->mapped_cell( $first_row, $map, 'status_source' ) ),
					'issue_date'         => $issue_date,
					'due_date'           => $this->sanitize_date( $this->mapped_cell( $first_row, $map, 'due_date' ) ),
					'invoice_type'       => KCRM_Invoice::TYPE_OTHER,
					'invoice_type_other' => $invoice_label,
					'notes'              => sanitize_textarea_field( $this->mapped_cell( $first_row, $map, 'notes' ) ),
					'tax_rate'           => $tax_rate ?? 0,
				)
			);

			$sort = 0;
			foreach ( $items as $item ) {
				KCRM_Invoice_Item::insert(
					array(
						'invoice_id'  => $invoice_id,
						'service_id'  => $item['service_id'],
						'description' => $item['description'],
						'type'        => $item['type'],
						'quantity'    => $item['quantity'],
						'rate'        => $item['rate'],
						'amount'      => $item['amount'],
						'is_taxable'  => $item['is_taxable'],
						'is_reimbursable' => $item['is_reimbursable'],
						'sort_order'  => $sort++,
					)
				);
			}

			KCRM_Invoice::recalculate_totals( $invoice_id );

			$imported++;
		}

		KCRM_CSV_Import::delete( $token );

		if ( $imported ) {
			KCRM_Activity::log( 'import.invoices', array( 'company_id' => $company_id, 'details' => array( 'count' => $imported ) ) );
		}

		$this->redirect(
			array(
				'view'                => 'import_invoices',
				'stage'               => 'done',
				'imported'            => $imported,
				'skipped_no_customer' => $skipped_no_customer,
				'skipped_duplicate'   => $skipped_duplicate,
				'skipped_missing'     => $skipped_missing,
				'skipped_lines'       => $skipped_lines,
				'services_created'    => $services_created,
			)
		);
	}

	private function parse_invoice_status( $value ) {
		$value = strtolower( trim( $value ) );
		if ( false !== strpos( $value, 'void' ) ) {
			return KCRM_Invoice::STATUS_VOID;
		}
		if ( false !== strpos( $value, 'draft' ) ) {
			return KCRM_Invoice::STATUS_DRAFT;
		}
		return KCRM_Invoice::STATUS_OPEN;
	}

	private function handle_payment_import_upload() {
		check_admin_referer( 'kcrm_import_payments_upload' );

		if ( ! $this->current_company_id() ) {
			$this->redirect( array( 'kcrm_notice' => 'no_company' ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- $_FILES is never magic-quotes-slashed by WordPress (wp_magic_quotes() only touches $_GET/$_POST/$_COOKIE/$_SERVER), so wp_unslash() here would incorrectly strip backslashes out of a Windows tmp_name path; KCRM_CSV_Import::store_upload() validates tmp_name, error, size, and extension before use.
		$file  = isset( $_FILES['import_file'] ) ? $_FILES['import_file'] : array();
		$token = KCRM_CSV_Import::store_upload( $file );

		if ( is_wp_error( $token ) ) {
			$this->redirect( array( 'view' => 'import_payments', 'kcrm_notice' => 'error' ) );
		}

		$this->redirect( array( 'view' => 'import_payments', 'stage' => 'map', 'file' => $token ) );
	}

	private function handle_payment_import_run() {
		check_admin_referer( 'kcrm_import_payments_run' );

		$company_id = $this->current_company_id();
		if ( ! $company_id ) {
			$this->redirect( array( 'kcrm_notice' => 'no_company' ) );
		}

		$token = isset( $_POST['file'] ) ? sanitize_text_field( wp_unslash( $_POST['file'] ) ) : '';
		$path  = KCRM_CSV_Import::path_for_token( $token );

		if ( ! $path ) {
			$this->redirect( array( 'view' => 'import_payments', 'kcrm_notice' => 'error' ) );
		}

		$map = isset( $_POST['map'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['map'] ) ) : array();

		if ( ( $map['invoice_number'] ?? -1 ) < 0 || ( $map['amount'] ?? -1 ) < 0 || ( $map['payment_date'] ?? -1 ) < 0 ) {
			$this->redirect( array( 'view' => 'import_payments', 'stage' => 'map', 'file' => $token, 'kcrm_notice' => 'error' ) );
		}

		$rows = KCRM_CSV_Import::read_rows( $path );

		$invoices_by_number = array();
		foreach ( KCRM_Invoice::for_company( $company_id ) as $invoice ) {
			if ( '' !== trim( (string) $invoice->invoice_number ) ) {
				$invoices_by_number[ strtolower( trim( $invoice->invoice_number ) ) ] = $invoice;
			}
		}

		$imported           = 0;
		$skipped_missing    = 0;
		$skipped_no_invoice = 0;
		$skipped_duplicate  = 0;

		foreach ( $rows as $row ) {
			$invoice_number = $this->mapped_cell( $row, $map, 'invoice_number' );
			$payment_date   = $this->sanitize_date( $this->mapped_cell( $row, $map, 'payment_date' ) );
			$amount         = $this->mapped_amount( $row, $map, 'amount' );

			if ( '' === $invoice_number || ! $payment_date || null === $amount || $amount <= 0 ) {
				$skipped_missing++;
				continue;
			}

			$invoice = $invoices_by_number[ strtolower( $invoice_number ) ] ?? null;
			if ( ! $invoice ) {
				$skipped_no_invoice++;
				continue;
			}

			if ( KCRM_Payment::exists_duplicate( $invoice->id, $payment_date, $amount ) ) {
				$skipped_duplicate++;
				continue;
			}

			KCRM_Payment::create(
				array(
					'invoice_id'   => $invoice->id,
					'customer_id'  => $invoice->customer_id,
					'company_id'   => $company_id,
					'amount'       => $amount,
					'payment_date' => $payment_date,
					'method'       => $this->mapped_cell( $row, $map, 'method' ),
					'note'         => $this->mapped_cell( $row, $map, 'note' ),
				)
			);

			$imported++;
		}

		KCRM_CSV_Import::delete( $token );

		if ( $imported ) {
			KCRM_Activity::log( 'import.payments', array( 'company_id' => $company_id, 'details' => array( 'count' => $imported ) ) );
		}

		$this->redirect(
			array(
				'view'               => 'import_payments',
				'stage'              => 'done',
				'imported'           => $imported,
				'skipped_no_invoice' => $skipped_no_invoice,
				'skipped_duplicate'  => $skipped_duplicate,
				'skipped_missing'    => $skipped_missing,
			)
		);
	}

	protected function mapped_cell( array $row, array $map, $field ) {
		$index = $map[ $field ] ?? -1;
		if ( $index < 0 || ! isset( $row[ $index ] ) ) {
			return '';
		}
		return sanitize_text_field( trim( (string) $row[ $index ] ) );
	}

	/**
	 * @return string Lowercased company name with a trailing entity suffix
	 * (Inc/LLC/Corp/Co/Ltd, with or without a comma/period) and periods
	 * within initials stripped, so e.g. "Center for Spiritual Formation"
	 * and "Center for Spiritual Formation, Inc." -- or "E.W. Mainhart LLC"
	 * and "EW Mainhart LLC" -- match. QuickBooks Desktop's own reports are
	 * inconsistent about including a customer's full legal suffix, so
	 * matching import rows to existing customers by exact name is too
	 * strict for real-world exports.
	 */
	protected function normalize_company_name( $name ) {
		$name = preg_replace( '/\s*,?\s*(Inc\.?|LLC\.?|Corp\.?|Co\.?|Ltd\.?)\s*$/i', '', trim( $name ) );
		$name = str_replace( '.', '', $name );
		$name = preg_replace( '/\s+/', ' ', trim( $name ) );
		return strtolower( $name );
	}

	/**
	 * Matches QuickBooks "Parent:Child" sub-customer naming (e.g.
	 * "Kessler Freedman, Inc.:AAA Federation") to the corresponding Job --
	 * a child customer record whose own company_name is just "AAA
	 * Federation" (Karks CRM's own convention; see
	 * KCRM_Customer::display_name()) -- by splitting on the last colon,
	 * finding the parent customer, then matching the remainder against
	 * that parent's own Jobs specifically, not a global name search, so
	 * two different parents' same-named Jobs can't collide.
	 *
	 * @param array $jobs_by_parent Parent customer id => [ normalized Job company_name => Job customer id ].
	 * @return int Matched Job's customer id, or 0 if no match.
	 */
	private function match_parent_child_customer( $customer_name, array $customers_by_name, array $customers_by_norm_name, array $jobs_by_parent ) {
		$parts       = explode( ':', $customer_name );
		$job_part    = trim( array_pop( $parts ) );
		$parent_part = trim( implode( ':', $parts ) );

		if ( '' === $job_part || '' === $parent_part ) {
			return 0;
		}

		$parent_id = $customers_by_name[ strtolower( $parent_part ) ] ?? $customers_by_norm_name[ $this->normalize_company_name( $parent_part ) ] ?? 0;
		if ( ! $parent_id || ! isset( $jobs_by_parent[ $parent_id ] ) ) {
			return 0;
		}

		return $jobs_by_parent[ $parent_id ][ $this->normalize_company_name( $job_part ) ] ?? 0;
	}

	/**
	 * @return float|null Parsed numeric value (currency symbols/commas
	 * stripped), or null if blank/non-numeric. Always non-negative --
	 * QuickBooks-style exports commonly show the credit side of a
	 * transaction as negative (e.g. a "Sales" account row on an invoice
	 * whose "Accounts Receivable" row carries the same amount positive),
	 * and this plugin has no concept of a negative invoice/line/payment
	 * amount, so the sign is normalized away here rather than per caller.
	 */
	protected function mapped_amount( array $row, array $map, $field ) {
		$raw = $this->mapped_cell( $row, $map, $field );
		if ( '' === $raw ) {
			return null;
		}
		$clean = preg_replace( '/[^0-9.\-]/', '', $raw );
		return is_numeric( $clean ) ? abs( (float) $clean ) : null;
	}

	/** Header label for column $i, falling back to "Column N" (1-based) when the CSV header cell is blank. */
	protected function column_label( $label, $i ) {
		if ( '' !== trim( (string) $label ) ) {
			return $label;
		}
		/* translators: %d: 1-based CSV column number. */
		return sprintf( __( 'Column %d', 'karks-crm' ), $i + 1 );
	}

	/** Finds the first header column matching any candidate (exact match first, then substring). */
	protected function guess_column( array $header, array $candidates ) {
		foreach ( $candidates as $candidate ) {
			foreach ( $header as $i => $label ) {
				if ( strtolower( trim( $label ) ) === $candidate ) {
					return $i;
				}
			}
		}
		foreach ( $candidates as $candidate ) {
			foreach ( $header as $i => $label ) {
				if ( '' !== $candidate && false !== strpos( strtolower( $label ), $candidate ) ) {
					return $i;
				}
			}
		}
		return -1;
	}

	/** Target invoice fields for the CSV importer, with candidate header names (lowercase) used to guess a default column mapping. */
	protected function import_invoice_fields() {
		return array(
			'customer_name'  => array(
				'label'    => __( 'Customer / Company Name', 'karks-crm' ),
				'required' => true,
				'guess'    => array( 'customer name', 'customer', 'company name', 'company' ),
			),
			'invoice_number' => array(
				'label' => __( 'Invoice Number (rows sharing a number become one invoice with a line per row; leave unmapped to auto-assign a separate number to every row instead)', 'karks-crm' ),
				'guess' => array( 'invoice #', 'invoice no', 'invoice number', 'number' ),
			),
			'issue_date'     => array(
				'label'    => __( 'Issue Date', 'karks-crm' ),
				'required' => true,
				'guess'    => array( 'issue date', 'invoice date', 'date' ),
			),
			'due_date'       => array(
				'label' => __( 'Due Date', 'karks-crm' ),
				'guess' => array( 'due date' ),
			),
			'amount'         => array(
				'label'    => __( 'Amount (pre-tax)', 'karks-crm' ),
				'required' => true,
				'guess'    => array( 'amount', 'subtotal', 'total' ),
			),
			'quantity'       => array(
				'label' => __( 'Quantity / Hours (optional; preserves the real hours/quantity per line -- e.g. "0.25 hrs" -- with the rate derived from Amount, instead of every line showing quantity 1)', 'karks-crm' ),
				'guess' => array( 'qty', 'quantity', 'hours' ),
			),
			'tax_rate'       => array(
				'label' => __( 'Tax Rate (%)', 'karks-crm' ),
				'guess' => array( 'tax rate', 'tax %', 'tax' ),
			),
			'description'    => array(
				'label' => __( "Description (each row's line item label; also becomes the invoice's own label, for single-line invoices)", 'karks-crm' ),
				'guess' => array( 'description', 'memo' ),
			),
			'service_name'   => array(
				'label' => __( "Service (matched by name; created automatically if it doesn't exist yet)", 'karks-crm' ),
				'guess' => array( 'product/service', 'service', 'item' ),
			),
			'status_source'  => array(
				'label' => __( 'Status column (only Draft/Void are recognized)', 'karks-crm' ),
				'guess' => array( 'status' ),
			),
			'notes'          => array(
				'label' => __( 'Notes', 'karks-crm' ),
				'guess' => array( 'notes' ),
			),
		);
	}

	/** Target payment fields for the CSV importer, with candidate header names (lowercase) used to guess a default column mapping. */
	protected function import_payment_fields() {
		return array(
			'invoice_number' => array(
				'label'    => __( 'Invoice Number', 'karks-crm' ),
				'required' => true,
				'guess'    => array( 'invoice #', 'invoice no', 'invoice number', 'number' ),
			),
			'amount'         => array(
				'label'    => __( 'Amount', 'karks-crm' ),
				'required' => true,
				'guess'    => array( 'amount', 'payment amount', 'payment' ),
			),
			'payment_date'   => array(
				'label'    => __( 'Payment Date', 'karks-crm' ),
				'required' => true,
				'guess'    => array( 'payment date', 'date' ),
			),
			'method'         => array(
				'label' => __( 'Method', 'karks-crm' ),
				'guess' => array( 'method', 'payment method' ),
			),
			'note'           => array(
				'label' => __( 'Note', 'karks-crm' ),
				'guess' => array( 'note', 'memo' ),
			),
		);
	}

	/**
	 * @return string|null A 'Y-m-d' date, or null if $value isn't a
	 * recognized date. Accepts the plugin's own ISO 'Y-m-d' (what every
	 * `<input type=date>` submits, regardless of the visitor's locale)
	 * and, for CSV imports, US-style 'M/D/Y' or 'MM/DD/YYYY' -- what
	 * QuickBooks Desktop exports by default.
	 */
	protected function sanitize_date( $value ) {
		$value = sanitize_text_field( wp_unslash( $value ) );

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return $value;
		}

		if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $matches ) ) {
			list( , $month, $day, $year ) = $matches;
			if ( checkdate( (int) $month, (int) $day, (int) $year ) ) {
				return sprintf( '%04d-%02d-%02d', $year, $month, $day );
			}
		}

		return null;
	}

	/**
	 * Options for the Month/Year invoice type's month <select> -- '01' => 'January', etc.
	 * Kept as a plain <select> pair (see year_options()) rather than an
	 * <input type="month"> because Firefox and desktop Safari don't support
	 * that input type at all: it silently falls back to plain text with no
	 * format hint, so whatever gets typed fails sanitize_month_year()'s
	 * validation and is discarded -- invisibly, since nothing errors.
	 *
	 * @return array<string,string>
	 */
	protected function month_options() {
		$months = array();
		for ( $m = 1; $m <= 12; $m++ ) {
			$key             = sprintf( '%02d', $m );
			$months[ $key ] = date_i18n( 'F', mktime( 0, 0, 0, $m, 1 ) );
		}
		return $months;
	}

	/**
	 * @return int[] A reasonable year range for the Month/Year invoice type picker.
	 */
	protected function year_options() {
		$current = (int) gmdate( 'Y' );
		return range( $current - 5, $current + 2 );
	}

	/**
	 * Combines the invoice_type_month_month/invoice_type_month_year <select>
	 * fields into the stored 'YYYY-MM' format, falling back to the existing
	 * invoice's value if the fields aren't present in the request at all
	 * (matching field_or_existing()'s convention).
	 */
	protected function sanitize_month_year_fields( $existing ) {
		if ( ! array_key_exists( 'invoice_type_month_month', $_POST ) && ! array_key_exists( 'invoice_type_month_year', $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified by the caller before this is used.
			return ( $existing && isset( $existing->invoice_type_month ) ) ? $existing->invoice_type_month : null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified by the caller before this is used.
		$month = isset( $_POST['invoice_type_month_month'] ) ? sanitize_text_field( wp_unslash( $_POST['invoice_type_month_month'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified by the caller before this is used.
		$year = isset( $_POST['invoice_type_month_year'] ) ? sanitize_text_field( wp_unslash( $_POST['invoice_type_month_year'] ) ) : '';

		if ( ! preg_match( '/^(0[1-9]|1[0-2])$/', $month ) || ! preg_match( '/^\d{4}$/', $year ) ) {
			return null;
		}

		return $year . '-' . $month;
	}

	/**
	 * admin-post handler: streams the invoice as a PDF download. Registered
	 * once (in KCRM_Plugin) regardless of whether the download link that
	 * pointed here was rendered in wp-admin or on the front end -- admin-post.php
	 * works the same either way.
	 */
	public function handle_pdf_download() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only to build the nonce action name; check_admin_referer() verifies it on the next line.
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'kcrm_download_invoice_pdf_' . $id );

		if ( ! current_user_can( KCRM_CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'karks-crm' ) );
		}

		$invoice = $id ? KCRM_Invoice::find( $id ) : null;
		if ( ! $invoice ) {
			wp_die( esc_html__( 'Invoice not found.', 'karks-crm' ) );
		}

		KCRM_PDF::stream_invoice( $invoice );
	}

	/**
	 * admin-post handler: streams the invoice as a plain HTML page (same
	 * layout as the PDF) for an internal preview. Same auth model as
	 * handle_pdf_download() -- not yet a customer-facing shareable link.
	 */
	public function handle_html_preview() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only to build the nonce action name; check_admin_referer() verifies it on the next line.
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'kcrm_preview_invoice_html_' . $id );

		if ( ! current_user_can( KCRM_CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'karks-crm' ) );
		}

		$invoice = $id ? KCRM_Invoice::find( $id ) : null;
		if ( ! $invoice ) {
			wp_die( esc_html__( 'Invoice not found.', 'karks-crm' ) );
		}

		KCRM_PDF::stream_invoice_preview( $invoice );
	}
}
