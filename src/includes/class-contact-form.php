<?php
/**
 * Class Contact_Form
 *
 * @package immonex\KickstartTeam
 */

namespace immonex\Kickstart\Team;

/**
 * Contact form rendering and processing
 */
class Contact_Form {

	const OBFUSCATION_KEY      = 'yu9$K';
	const HONEYPOT_FIELD_NAME  = 'fname';
	const HONEYPOT_FIELD_NAME2 = 'alternative-email';
	const TS_CHECK_FIELD_NAME  = 'form_msg_id';
	const TS_CHECK_THRESHOLD   = 8;

	/**
	 * Various component configuration data
	 *
	 * @var mixed[]
	 */
	protected $config;

	/**
	 * Helper/Utility objects
	 *
	 * @var object[]
	 */
	protected $utils;

	/**
	 * Obfuscated (current) timestamp
	 *
	 * @var string
	 */
	private $obfuscated_timestamp;

	/**
	 * Constructor
	 *
	 * @since 1.0.0
	 *
	 * @param mixed[]  $config Various component configuration data.
	 * @param object[] $utils Helper/Utility objects.
	 */
	public function __construct( $config, $utils ) {
		$this->config = $config;
		$this->utils  = $utils;
		// phpcs:ignore
		$this->obfuscated_timestamp = base64_encode( $this->utils['string']->xor_string( (string) time(), self::OBFUSCATION_KEY ) );
	} // __construct

	/**
	 * Render a contact form (PHP template).
	 *
	 * @since 1.0.0
	 *
	 * @param string  $template Template file name (without suffix; optional).
	 * @param mixed[] $atts Rendering attributes.
	 *
	 * @return string Rendered contents (HTML).
	 */
	public function render( $template = '', $atts = [] ) {
		if ( ! $template ) {
			$template = 'contact-form';
		}

		$core_options = apply_filters( 'inx_options', [], 'core' );

		$scope            = $this->get_scope( $atts );
		$origin_post_id   = ! empty( $atts['origin_post_id'] ) ? $atts['origin_post_id'] : false;
		$post_id          = $this->utils['general']->get_the_ID();
		$property_post_id = apply_filters(
			'inx_current_property_post_id',
			$post_id
		);
		$is_demo          = $this->is_demo_context( $origin_post_id, $property_post_id );
		$fields           = $this->get_fields( false, $scope );
		$property         = get_post( $property_post_id );

		if ( $property_post_id && $property && ! isset( $fields['message']['default_value'] ) ) {
			$external_id                        = get_post_meta( $property_post_id, '_inx_property_id', true );
			$fields['message']['default_value'] = wp_sprintf(
				/* translators: %1$s = property title, %2$s = property ID */
				__( 'I am interested in the property &quot;%1$s&quot; (%2$s).', 'immonex-kickstart-team' ),
				$property->post_title,
				$external_id
			);
		}

		$recipients_enc         = $this->get_obfuscated_recipients( $atts );
		$mandatory_consent_text = $this->get_consent_text( 'mandatory' );

		$template_data = array_merge(
			$this->config,
			$atts,
			[
				'instance'                  => $this,
				'scope'                     => $scope,
				'is_demo'                   => $is_demo,
				'post_type'                 => get_post_type(),
				'origin_post_id'            => $origin_post_id,
				'post_id'                   => $post_id,
				'property_post_id'          => $property_post_id ? $property_post_id : 0,
				'fields'                    => $fields,
				'consent_text'              => $this->get_consent_text(),
				'privacy_consent_text'      => $this->get_consent_text( 'privacy' ),
				'mandatory_consent_text'    => $mandatory_consent_text,
				'cancellation_consent_text' => $mandatory_consent_text, // DEPRECATED – only included for compatibility reasons.
				'recipients_enc'            => $recipients_enc['recipients'],
				'cc_enc'                    => $recipients_enc['cc'],
				'honeypot_field_name'       => self::HONEYPOT_FIELD_NAME,
				'honeypot_field_name2'      => self::HONEYPOT_FIELD_NAME2,
				'ts_check_field_name'       => self::TS_CHECK_FIELD_NAME,
				'obfuscated_timestamp'      => $this->obfuscated_timestamp,
				'turnstile_sitekey'         => ! empty( $core_options['turnstile_sitekey'] ) ? $core_options['turnstile_sitekey'] : '',
				'is_preview'                => ! empty( $atts['is_preview'] ),
			]
		);

		$template_content = $this->utils['template']->render_php_template(
			$template,
			$template_data,
			$this->utils
		);

		return $template_content;
	} // render

	/**
	 * Send the frontend form data.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed[] $form_data Frontend form data (user inputs, meta data).
	 *
	 * @return mixed[] Send Result (status, user message).
	 */
	public function send( $form_data ) {
		$core_options = apply_filters( 'inx_options', [], 'core' );

		if ( ! empty( $form_data['autofilled'] ) ) {
			foreach ( $form_data['autofilled'] as $field_name ) {
				if (
					self::HONEYPOT_FIELD_NAME === $field_name
					|| self::HONEYPOT_FIELD_NAME2 === $field_name
				) {
					$form_data[ $field_name ] = '';
				}
			}
		}

		if (
			$this->config['spam_prot_enable_turnstile']
			&& $core_options['turnstile_sitekey']
			&& $core_options['turnstile_secret_key']
		) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verification is performed later to allow for a more generic error message in case of failed Turnstile verification.
			$token = ! empty( $_POST['cf-turnstile-response'] ) ?
				sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) : '';
			// phpcs:enable

			if ( $token ) {
				$ts_verify = Turnstile::verify( $token );

				if ( ! $ts_verify ) {
					return [
						'valid'        => false,
						'message'      => __( 'Your submission could not be verified.', 'immonex-kickstart-team' ),
						'field_errors' => [],
					];
				}
			} else {
				return [
					'valid'        => false,
					'spam_check'   => true,
					'message'      => __( 'Please confirm the anti-spam check above and then click the submit button again.', 'immonex-kickstart-team' ),
					'field_errors' => [],
				];
			}
		}

		$result = $this->validate( $form_data );
		if ( ! $result['valid'] ) {
			return $result;
		}

		$origin_post_id   = isset( $form_data['origin_post_id'] ) ?
			(int) $form_data['origin_post_id'] :
			false;
		$property_post_id = isset( $form_data['property_post_id'] ) ?
			(int) $form_data['property_post_id'] :
			false;

		if ( $this->config['form_confirmation_page'] ) {
			if ( intval( $this->config['form_confirmation_page'] ) ) {
				$confirmation_page_id = apply_filters( 'inx_element_translation_id', intval( $this->config['form_confirmation_page'] ) );
				$redirect_url         = get_permalink( $confirmation_page_id );
			} else {
				$redirect_url = $this->config['form_confirmation_page'];
			}

			if ( $redirect_url ) {
				$result['redirect_url'] = $redirect_url;
			}
		}

		if ( $this->is_demo_context( $origin_post_id, $property_post_id ) ) {
			// Don't submit data when in demo context.
			return [
				'valid'        => true,
				'message'      => __( "If this wasn't a demo form, the inquiry would have been sent now!", 'immonex-kickstart-team' ),
				'field_errors' => [],
			];
		}

		if (
			$this->config['spam_prot_enable_honeypot']
			&& (
				! empty( $form_data[ self::HONEYPOT_FIELD_NAME ] )
				|| ! empty( $form_data[ self::HONEYPOT_FIELD_NAME2 ] )
			)
		) {
			// Don't submit data if honeypot fields are filled.
			return [
				'valid'        => false,
				'message'      => __( 'A problem occured while processing your inquiry data. Please try again later!', 'immonex-kickstart-team' ),
				'field_errors' => [],
			];
		}

		if ( $this->config['spam_prot_enable_time_threshold'] && ! $this->timestamp_check( $form_data ) ) {
			// Don't submit data if the timestamp check threshold has not been exceeded yet.
			return [
				'valid'        => false,
				'message'      => __( 'Uh-oh! A problem occured while processing your inquiry data. Please try again later!', 'immonex-kickstart-team' ),
				'field_errors' => [],
			];
		}

		$scope         = $this->get_scope( $form_data );
		$site_title    = get_bloginfo( 'name' );
		$fields        = $this->get_fields( false, $scope );
		$template_data = [
			'site_title'              => $this->utils['string']->get_excerpt( $site_title, 32, '…' ),
			'form_data'               => [],
			'inline_oi_feedback'      => '',
			'admin_mails_as_html'     => $this->config['admin_mails_as_html'],
			'rcpt_conf_mails_as_html' => $this->config['rcpt_conf_mails_as_html'],
		];

		if (
			empty( $form_data['name'] )
			&& isset( $form_data['first_name'] )
			&& isset( $form_data['last_name'] )
		) {
			$form_data['name'] = trim( $form_data['first_name'] . ' ' . $form_data['last_name'] );
		}

		if ( count( $fields ) > 0 ) {
			foreach ( $fields as $field_name => $field ) {
				if ( isset( $form_data[ $field_name ] ) ) {
					$field['value']                            = $form_data[ $field_name ];
					$template_data['form_data'][ $field_name ] = $field;
				}
			}

			if ( ! isset( $template_data['form_data']['name'] ) ) {
				$template_data['form_data']['name'] = [
					'value' => $form_data['name'],
				];
			}
		}

		$property_data = $property_post_id ?
			$this->get_property_data( $property_post_id ) :
			false;

		$template_data['property'] = $property_data;

		$form_post_type        = $form_data['post_type'];
		$form_post_id          = (int) $form_data['post_id'];
		$origin_form_post_type = $origin_post_id ? get_post_type( $origin_post_id ) : '';

		if (
			'inx_' === substr( $origin_form_post_type, 0, 4 )
			|| 'inx_' !== substr( $form_post_type, 0, 4 )
		) {
			$form_post_type = $origin_form_post_type;
			$form_post_id   = $origin_post_id;

			if (
				'inx_agent' === $form_post_type
				&& ! empty( $property_data['agent_ids'] )
				&& $form_post_id !== (int) $property_data['agent_ids'][0]
			) {
				$property_data['mail_recipients'] = [];
			}
		}

		$recipient_lists = $this->compose_recipient_lists(
			$form_post_type,
			$form_post_id,
			$form_data,
			$property_data
		);

		$send_result                  = false;
		$template_data['sender_info'] = $recipient_lists['receipt_conf_sender_info'];
		$sender                       = ! empty( $this->config['form_mail_sender_email'] ) ?
			$this->config['form_mail_sender_email'] :
			get_option( 'admin_email' );

		if ( ! empty( $this->config['form_mail_sender_name'] ) ) {
			$sender = wp_sprintf(
				'%s <%s>',
				$this->config['form_mail_sender_name'],
				$sender
			);
		}

		$subject = ! empty( $template_data['property'] ) ?
			$this->config['form_mail_subject_property'] :
			$this->config['form_mail_subject_general'];
		$subject = apply_filters(
			'inx_team_contact_form_notification_subject',
			htmlspecialchars( $subject, ENT_NOQUOTES ),
			'admin',
			$template_data
		);

		if ( ! trim( $subject ) ) {
			/**
			 * Fallback subject
			 */
			$subject = "[{$site_title}] " . __( 'Inquiry', 'immonex-kickstart-team' );
			if ( $property_data ) {
				$subject .= ' ' . __( 'for', 'immonex-kickstart-team' ) . ' ' . $property_data['title'];
				if ( $property_data['external_id'] ) {
					$subject .= ' (' . $property_data['external_id'] . ')';
				}
			}
		}

		// This type of variable replacement is DEPRECATED, see Twig variant below.
		$subject = $this->replace_vars( $subject, 'admin', $template_data );

		$headers = [ "From: {$sender}" ];

		if ( ! empty( $form_data['email'] ) ) {
			$recipient_name = ! empty( $form_data['name'] ) ? $form_data['name'] : '';

			if ( $recipient_name ) {
				$receipt_conf_recipient = wp_sprintf(
					'%s <%s>',
					$recipient_name,
					$form_data['email']
				);
			} else {
				$receipt_conf_recipient = $form_data['email'];
			}

			$headers[] = "Reply-To: {$receipt_conf_recipient}";
		}

		if ( count( $recipient_lists['cc'] ) > 0 ) {
			$headers[] = wp_sprintf(
				'CC: %s',
				implode( ', ', $recipient_lists['cc'] )
			);
		}

		$headers = apply_filters(
			'inx_team_contact_form_mail_headers',
			$headers,
			'admin'
		);

		$attachments = [];

		if ( $this->config['oi_feedback_type'] && ! empty( $property_data ) ) {
			$qoi_feedback = new Quick_Openimmo_Feedback( $this->config, $this->utils );
			$qoi_feedback->set_property_post_id( $property_data['post_id'] );
			$qoi_feedback->set_prospect_data( $form_data );
			$oi_feedback_xml_source = $qoi_feedback->get_oi_feedback_xml_source();

			if ( 'body' === $this->config['oi_feedback_type'] ) {
				$inline_oi_feedback  = PHP_EOL . PHP_EOL . '--- OpenImmo-Feedback ---' . PHP_EOL . PHP_EOL;
				$inline_oi_feedback .= $oi_feedback_xml_source;

				$template_data['inline_oi_feedback'] = $inline_oi_feedback;
			} else {
				$oi_feedback_file = $qoi_feedback->create_temp_file( $oi_feedback_xml_source );
				if ( $oi_feedback_file ) {
					$attachments[] = $oi_feedback_file;
				}
			}
		}

		$this->add_prerendered_data( $template_data );

		// In future plugin versions, (only) Twig is used for template rendering.
		$subject = $this->utils['template']->render_twig_template_string(
			$subject,
			$template_data['prerendered']
		);

		if ( trim( $this->config['admin_contact_form_mail_template'] ) ) {
			// Render Twig-based template (plugin options).
			$twig_template = $this->config['admin_contact_form_mail_template'];

			$body = [
				'txt'  => $this->utils['template']->render_twig_template_string(
					$twig_template,
					$template_data['prerendered']
				),
				'html' => $this->utils['template']->render_twig_template_string(
					$twig_template,
					$template_data['prerendered_html']
				),
			];
		} else {
			/**
			 * Fallback: PHP-based template (skin)
			 * (Grotesque template data array mangling is required to ensure
			 * compatibility with older plugin versions.)
			 */
			$template_data_html                = $template_data;
			$template_data_html['prerendered'] = $template_data['prerendered_html'];

			$body = [
				'txt'  => $this->utils['template']->render_php_template(
					'mail/contact-form-to-admin',
					$template_data,
					$this->utils
				),
				'html' => $this->utils['template']->render_php_template(
					'mail/contact-form-to-admin',
					$template_data_html,
					$this->utils
				),
			];
		}

		if (
			'body' === $this->config['oi_feedback_type']
			&& ! empty( $template_data['inline_oi_feedback'] )
		) {
			$body['txt']  .= $template_data['prerendered']['inline_oi_feedback'];
			$body['html'] .= $template_data['prerendered_html']['inline_oi_feedback'];
		}

		// Strip tags and slashes and add HTML line breaks to textarea form inputs.
		$body['html'] = preg_replace_callback(
			'/(?<=\<span).*?(?=\<\/span\>)/s',
			function ( $matches ) {
				$span_attrs    = substr( $matches[0], 0, strpos( $matches[0], '>' ) + 1 );
				$inner_content = substr( $matches[0], strlen( $span_attrs ) );

				return $span_attrs . str_replace( PHP_EOL, '[BR]', wp_strip_all_tags( $inner_content ) );
			},
			stripslashes( $body['html'] )
		);

		$body['html'] = wpautop( $body['html'] );
		$body['html'] = str_replace( '[BR]', '<br>' . PHP_EOL, $body['html'] );

		$html_frame_template_data = [];

		if ( $this->config['admin_mails_as_html'] ) {
			$html_frame_template_data['preset'] = 'admin_info';
		} else {
			$body['html'] = false;
		}

		if ( ! empty( $body ) ) {
			$send_result = $this->utils['mail']->send(
				$recipient_lists['recipients'],
				$subject,
				$body,
				$headers,
				$attachments,
				$html_frame_template_data
			);
		}

		if ( $this->config['save_inquiries'] ) {
			$inquiry = new Inquiry( $this->config, $form_data );
			$inquiry->save( $send_result );
		}

		if ( ! $send_result ) {
			$result['valid']   = false;
			$result['message'] = __( 'Uh-oh! A problem occured while sending your inquiry data. Please try again later!', 'immonex-kickstart-team' );
		} elseif (
			$this->config['send_receipt_confirmation']
			&& ! empty( $receipt_conf_recipient )
		) {
			$this->send_receipt_confirmation( $sender, $recipient_lists['receipt_conf_sender_info'], $receipt_conf_recipient, $template_data );
		}

		if ( isset( $qoi_feedback ) && ! empty( $oi_feedback_file ) ) {
			$qoi_feedback->delete_temp_file( $oi_feedback_file );
		}

		return $result;
	} // send

	/**
	 * Perform a form submission timestamp check.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed[] $form_data User-submitted form data.
	 *
	 * @return bool Check status (true = valid data/false = spam submission).
	 */
	public function timestamp_check( $form_data ) {
		if ( ! isset( $form_data[ self::TS_CHECK_FIELD_NAME ] ) || false === $form_data[ self::TS_CHECK_FIELD_NAME ] ) {
			// No form rendering time field available (possibly older/custom template): skip check.
			return true;
		}

		$timestamp_check_threshold = (int) apply_filters(
			'inx_team_contact_form_timestamp_check_threshold',
			$this->config['spam_prot_enable_time_threshold']
		);

		if ( ! $timestamp_check_threshold ) {
			// Threshold must have been zeroed by a filter function: skip check.
			return true;
		}

		$form_creation_timestamp = (int) $this->utils['string']->xor_string(
			// phpcs:ignore
			base64_decode( $form_data[ self::TS_CHECK_FIELD_NAME ] ),
			self::OBFUSCATION_KEY
		);

		if (
			! $form_creation_timestamp
			|| time() - $form_creation_timestamp <= $timestamp_check_threshold
		) {
			// Check timeframe has not been exceeded yet: high probability of spam.
			return false;
		}

		return true;
	} // timestamp_check

	/**
	 * Get the contact form field elements.
	 *
	 * @since 1.0.0
	 *
	 * @param bool        $names_only Indicate if only the element names shall be returned.
	 * @param string|bool $scope      Scope of fields: "basic"/false (default) or "extended".
	 *
	 * @return mixed[] Full field data or names only.
	 */
	public function get_fields( $names_only = false, $scope = false ) {
		if ( ! $scope ) {
			$scope = $this->get_scope();
		}

		$variable_fields = [
			'salutation'  => [
				'type'        => 'radio',
				'required'    => false,
				'caption'     => __( 'Salutation', 'immonex-kickstart-team' ),
				'options'     => [
					''                                    => __( 'not specified', 'immonex-kickstart-team' ),
					__( 'Ms.', 'immonex-kickstart-team' ) => __( 'Ms.', 'immonex-kickstart-team' ),
					__( 'Mr.', 'immonex-kickstart-team' ) => __( 'Mr.', 'immonex-kickstart-team' ),
				],
				'layout_type' => 'full',
				'scope'       => [ 'extended' ],
				'order'       => 10,
			],
			'first_name'  => [
				'type'        => 'text',
				'required'    => true,
				'caption'     => __( 'First Name', 'immonex-kickstart-team' ),
				'placeholder' => __( 'First Name', 'immonex-kickstart-team' ),
				'scope'       => [ 'extended' ],
				'order'       => 20,
			],
			'last_name'   => [
				'type'        => 'text',
				'required'    => true,
				'caption'     => __( 'Last Name', 'immonex-kickstart-team' ),
				'placeholder' => __( 'Last Name', 'immonex-kickstart-team' ),
				'scope'       => [ 'extended' ],
				'order'       => 30,
			],
			'street'      => [
				'type'        => 'text',
				'required'    => true,
				'caption'     => __( 'Street', 'immonex-kickstart-team' ),
				'placeholder' => __( 'Street', 'immonex-kickstart-team' ),
				'scope'       => [ 'extended' ],
				'layout_type' => 'full',
				'order'       => 40,
			],
			'postal_code' => [
				'type'        => 'text',
				'required'    => true,
				'caption'     => __( 'Postal Code', 'immonex-kickstart-team' ),
				'placeholder' => __( 'Postal Code', 'immonex-kickstart-team' ),
				'layout_type' => 'half',
				'scope'       => [ 'extended' ],
				'order'       => 50,
			],
			'city'        => [
				'type'        => 'text',
				'required'    => true,
				'caption'     => __( 'City', 'immonex-kickstart-team' ),
				'placeholder' => __( 'City', 'immonex-kickstart-team' ),
				'layout_type' => 'half',
				'scope'       => [ 'extended' ],
				'order'       => 60,
			],
			'name'        => [
				'type'         => 'text',
				'required'     => true,
				'caption'      => __( 'Name', 'immonex-kickstart-team' ),
				'caption_mail' => __( 'Prospect', 'immonex-kickstart-team' ),
				'placeholder'  => __( 'Name', 'immonex-kickstart-team' ),
				'scope'        => [ 'basic' ],
				'order'        => 70,
			],
			'phone'       => [
				'type'        => 'text',
				'required'    => false,
				'required_or' => 'email',
				'caption'     => __( 'Phone', 'immonex-kickstart-team' ),
				'placeholder' => __( 'Phone', 'immonex-kickstart-team' ),
				'scope'       => [ 'basic', 'extended' ],
				'order'       => 80,
			],
			'email'       => [
				'type'        => 'email',
				'required'    => false,
				'required_or' => 'phone',
				'caption'     => __( 'Email Address', 'immonex-kickstart-team' ),
				'placeholder' => __( 'Email Address', 'immonex-kickstart-team' ),
				'scope'       => [ 'basic', 'extended' ],
				'order'       => 90,
			],
			'message'     => [
				'type'        => 'textarea',
				'required'    => true,
				'caption'     => __( 'Message', 'immonex-kickstart-team' ),
				'placeholder' => __( 'Message', 'immonex-kickstart-team' ),
				'layout_type' => 'full',
				'scope'       => [ 'basic', 'extended' ],
				'order'       => 100,
			],
		];

		$mandatory_fields = [
			'consent' => [
				'type'     => 'checkbox',
				'required' => trim( $this->config['consent_text_mandatory'] ) ? true : false,
				'order'    => 200,
			],
		];

		$fields = apply_filters(
			'inx_team_contact_form_fields',
			$variable_fields,
			$names_only,
			$scope
		);

		if ( empty( $fields ) || ! is_array( $fields ) ) {
			$fields = $variable_fields;
		}

		$default_scope   = $this->get_scope();
		$filtered_fields = [];
		foreach ( $fields as $field_name => $field ) {
			if ( empty( $field['scope'] ) ) {
				$field['scope'] = [ $default_scope ];
			}
			if ( in_array( $scope, $field['scope'], true ) ) {
				$filtered_fields[ $field_name ] = $field;
			}
		}

		$fields = array_merge( $filtered_fields, $mandatory_fields );
		uasort(
			$fields,
			function ( $a, $b ) {
				if (
					! isset( $a['order'] )
					|| ! isset( $b['order'] )
					|| $a['order'] === $b['order']
				) {
					return 0;
				}

				return $a['order'] < $b['order'] ? -1 : 1;
			}
		);

		return $names_only ? array_keys( $fields ) : $fields;
	} // get_fields

	/**
	 * Validate the submitted frontend form data.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $form_data Frontend form data (user inputs, meta data).
	 *
	 * @return mixed[] Validation result (status, user messages, errors).
	 */
	public function validate( $form_data ) {
		$scope  = $this->get_scope( $form_data );
		$fields = $this->get_fields( false, $scope );
		$result = [
			'valid'        => true,
			'message'      => $this->config['form_confirmation_message'],
			'field_errors' => [],
		];

		if ( count( $fields ) > 0 ) {
			foreach ( $fields as $field_name => $field ) {
				if (
					! empty( $field['required'] )
					&& empty( $form_data[ $field_name ] )
				) {
					$result['field_errors'][ $field_name ] = __( 'This is a required field!', 'immonex-kickstart-team' );
				} elseif (
					! empty( $field['required_or'] )
					&& empty( $form_data[ $field_name ] )
					&& empty( $form_data[ $field['required_or'] ] )
				) {
					$result['field_errors'][ $field_name ] = wp_sprintf(
						/* translators: %s = caption of an alternative required field */
						__( 'Please fill out this or the alternative field <strong>%s</strong>.', 'immonex-kickstart-team' ),
						$fields[ $field['required_or'] ]['caption']
					);
				}
			}
		}

		if ( count( $result['field_errors'] ) > 0 ) {
			$result['valid']   = false;
			$result['message'] = __( 'Please check the inputs!', 'immonex-kickstart-team' );
		} elseif (
			empty( $form_data['nonce']['value'] )
			|| ! wp_verify_nonce( $form_data['nonce']['value'], $form_data['nonce']['context'] )
		) {
			$result['valid']   = false;
			$result['message'] = __( 'Your data could not be submitted. Please reload the page and try again!', 'immonex-kickstart-team' );
		}

		return $result;
	} // validate

	/**
	 * Collect and sanitize the user inputs from the POST data.
	 *
	 * @since 1.0.0
	 *
	 * @return mixed[] User form data.
	 */
	public function get_user_form_data() {
		$form_data = [];

		// phpcs:ignore
		$scope  = $this->get_scope( $_POST );
		$fields = $this->get_fields( false, $scope );

		foreach ( [ self::HONEYPOT_FIELD_NAME, self::HONEYPOT_FIELD_NAME2, self::TS_CHECK_FIELD_NAME ] as $hp_field_name ) {
			// Add a honeypot/spam check field if missing.
			if ( ! isset( $fields[ $hp_field_name ] ) ) {
				$fields[ $hp_field_name ] = [
					'is_honeypot' => true,
				];
			}
		}

		if ( count( $fields ) > 0 ) {
			foreach ( $fields as $field_name => $field ) {
				// phpcs:ignore
				$value = isset( $_POST[ $field_name ] ) ?
					// phpcs:ignore
					wp_unslash( $_POST[ $field_name ] ) : '';

				if ( ! empty( $field['is_honeypot'] ) ) {
					$form_data[ $field_name ] = ! $value && self::TS_CHECK_FIELD_NAME === $field_name ?
						false : $value;
					continue;
				}

				$has_options       = isset( $field['options'] );
				$has_assoc_options = $has_options && array_values( $field['options'] ) !== $field['options'];

				if (
					$has_options
					&& ( $value && ! $has_assoc_options )
					&& isset( $field['options'][ $value ] )
				) {
					$value = $field['options'][ $value ];
				}

				if (
					( isset( $field['type'] ) && 'textarea' === $field['type'] )
					|| false !== strpos( $value, PHP_EOL )
				) {
					$value = sanitize_textarea_field( $value );
				} elseif (
					( isset( $field['type'] ) && 'email' === $field['type'] )
					|| 'email' === $field_name
				) {
					$value = sanitize_email( $value );
				} else {
					$value = sanitize_text_field( $value );
				}

				$form_data[ $field_name ] = $value;
			}
		}

		return apply_filters( 'inx_team_contact_form_user_data', $form_data );
	} // get_user_form_data

	/**
	 * Send a receipt confirmation mail.
	 *
	 * @since 1.1.0
	 *
	 * @param string   $sender Real Sender mail address.
	 * @param string[] $sender_info Sender type, name/company and reply-to address.
	 * @param string   $recipient Recipient name and mail address.
	 * @param mixed[]  $template_data Property and form data.
	 *
	 * @return bool Send Result.
	 */
	private function send_receipt_confirmation( $sender, $sender_info, $recipient, $template_data ) {
		$subject = ! empty( $template_data['property'] ) ?
			$this->config['rcpt_conf_mail_subject_property'] :
			$this->config['rcpt_conf_mail_subject_general'];
		$subject = apply_filters(
			'inx_team_contact_form_notification_subject',
			htmlspecialchars( $subject, ENT_NOQUOTES ),
			'prospect',
			$template_data
		);

		if ( ! trim( $subject ) ) {
			/**
			 * Fallback subject
			 */
			if ( ! empty( $template_data['property'] ) ) {
				$subject = wp_sprintf(
					'[%s] %s %s',
					$template_data['prerendered']['site_title'],
					__( 'Your inquiry for the property', 'immonex-kickstart-team' ),
					$template_data['prerendered']['property_title_ext_id']
				);
			} else {
				$subject = wp_sprintf(
					'[%s] %s',
					$template_data['prerendered']['site_title'],
					__( 'Confirmation of receipt', 'immonex-kickstart-team' )
				);
			}
		}

		// This type of variable replacement is DEPRECATED.
		$subject = $this->replace_vars( $subject, 'prospect', $template_data );

		// In future plugin versions, (only) Twig is used instead for template rendering.
		$subject = $this->utils['template']->render_twig_template_string(
			$subject,
			$template_data['prerendered']
		);

		$headers = [ "From: {$sender}" ];

		if ( ! empty( $sender_info['email'] ) ) {
			$replyto_recipient = wp_sprintf(
				'%s <%s>',
				$sender_info['name'],
				$sender_info['email']
			);

			$headers[] = "Reply-To: {$replyto_recipient}";
		}

		$headers = apply_filters(
			'inx_team_contact_form_mail_headers',
			$headers,
			'prospect'
		);

		if ( trim( $this->config['rcpt_conf_mail_template'] ) ) {
			// Render Twig-based template (plugin options).
			$twig_template = $this->config['rcpt_conf_mail_template'];

			$body = [
				'txt'  => $this->utils['template']->render_twig_template_string(
					$twig_template,
					$template_data['prerendered']
				),
				'html' => $this->utils['template']->render_twig_template_string(
					$twig_template,
					$template_data['prerendered_html']
				),
			];
		} else {
			/**
			 * Fallback: PHP-based template (skin)
			 * (Grotesque template data array mangling is required to ensure
			 * compatibility with older plugin versions.)
			 */
			$template_data_html                = $template_data;
			$template_data_html['prerendered'] = $template_data['prerendered_html'];

			$body = [
				'txt'  => $this->utils['template']->render_php_template(
					'mail/receipt-confirmation',
					$template_data,
					$this->utils
				),
				'html' => $this->utils['template']->render_php_template(
					'mail/receipt-confirmation',
					$template_data_html,
					$this->utils
				),
			];
		}

		$body['txt']  = $this->utils['string']->html_to_plain_text( $body['txt'] );
		$body['html'] = $this->config['rcpt_conf_mails_as_html'] ?
			wpautop( stripslashes( $body['html'] ) ) : false;

		$signature = trim(
			$this->utils['template']->render_twig_template_string(
				$this->config['rcpt_conf_mail_signature'],
				$template_data['prerendered_html']
			)
		);

		if ( $signature ) {
			$body['txt'] = wp_sprintf(
				'%s%s--%s',
				trim( $body['txt'] ),
				PHP_EOL . PHP_EOL,
				PHP_EOL . $this->utils['string']->html_to_plain_text( $signature )
			);
			$signature   = wpautop( stripslashes( $signature ) );
		}

		$pdf_atts = [];
		$att_ids  = ! empty( $this->config['rcpt_conf_attachment_ids'] ) ?
			explode( ',', $this->config['rcpt_conf_attachment_ids'] ) : [];

		if ( ! empty( $att_ids ) ) {
			foreach ( $att_ids as $att_id ) {
				if ( 'application/pdf' === get_post_mime_type( (int) $att_id ) ) {
					$pdf_atts[] = get_attached_file( (int) $att_id );
				}
			}
		}

		$attachments = apply_filters(
			'inx_team_contact_form_rcpt_conf_attachments',
			$pdf_atts
		);

		$html_frame_template_data = apply_filters(
			'inx_team_contact_form_rcpt_conf_html_frame_params',
			[
				'logo'          => $this->config['rcpt_conf_logo_id'] ?
					wp_get_attachment_url( $this->config['rcpt_conf_logo_id'] ) : '',
				'logo_link_url' => $this->config['rcpt_conf_logo_id'] ?
					home_url() : '',
				'footer_text'   => $signature,
				'layout'        => [
					'logo_position' => $this->config['rcpt_conf_logo_position'],
				],
			]
		);

		if ( ! empty( $body ) ) {
			return $this->utils['mail']->send(
				$recipient,
				$subject,
				$body,
				$headers,
				$attachments,
				$html_frame_template_data
			);
		}

		return false;
	} // send_receipt_confirmation

	/**
	 * Assemble the form consent text (privacy/mandatory policies).
	 *
	 * @since 1.0.0
	 *
	 * @param string|bool $type Consent text type (privacy, mandatory or false
	 *                          for a combined version due to compatibility).
	 *
	 * @return string Requested consent text.
	 */
	private function get_consent_text( $type = false ) {
		$core_options   = apply_filters( 'inx_options', [], 'core' );
		$privacy_text   = '';
		$mandatory_text = '';
		$privacy_url    = get_privacy_policy_url();
		$lang           = isset( $_GET['inx-force-lang'] ) ?
			strtolower( substr( sanitize_key( wp_unslash( $_GET['inx-force-lang'] ), 0, 2 ) ) ) :
			false;

		if ( 'privacy' === $type || ! $type ) {
			$privacy_text = $this->config['consent_text_privacy'];
		}

		if ( 'mandatory' === $type || ! $type ) {
			$mandatory_text = $this->config['consent_text_mandatory'];
		}

		if ( $this->config['spam_prot_enable_turnstile'] ) {
			Turnstile::add_consent_note( $privacy_text );
		}

		$combined_text = trim( $privacy_text . PHP_EOL . $mandatory_text );

		if ( false !== strpos( $combined_text, '[privacy_policy]' ) ) {
			$privacy_policy_link = $privacy_url ?
				wp_sprintf(
					'<a href="%s" target="_blank">%s</a>',
					$privacy_url,
					__( 'Privacy Policy', 'immonex-kickstart-team' )
				) :
				__( 'Privacy Policy', 'immonex-kickstart-team' );

			$privacy_text   = str_replace( '[privacy_policy]', $privacy_policy_link, $privacy_text );
			$mandatory_text = str_replace( '[privacy_policy]', $privacy_policy_link, $mandatory_text );
			$combined_text  = str_replace( '[privacy_policy]', $privacy_policy_link, $combined_text );
		}

		if ( false !== strpos( $combined_text, '[cancellation_policy]' ) ) {
			$cancellation_page_id = apply_filters(
				'inx_element_translation_id',
				(int) $this->config['cancellation_page_id'],
				'page',
				$lang
			);

			$cancellation_policy_link = $cancellation_page_id ?
				wp_sprintf(
					'<a href="%s" target="_blank">%s</a>',
					get_permalink( $cancellation_page_id ),
					__( 'Cancellation Policy', 'immonex-kickstart-team' )
				) :
				__( 'Cancellation Policy', 'immonex-kickstart-team' );

			$privacy_text   = str_replace( '[cancellation_policy]', $cancellation_policy_link, $privacy_text );
			$mandatory_text = str_replace( '[cancellation_policy]', $cancellation_policy_link, $mandatory_text );
			$combined_text  = str_replace( '[cancellation_policy]', $cancellation_policy_link, $combined_text );
		}

		if ( 'privacy' === $type ) {
			return apply_filters( 'inx_the_content', $privacy_text );
		} elseif ( 'mandatory' === $type ) {
			return apply_filters( 'inx_the_content', $mandatory_text );
		}

		return apply_filters( 'inx_the_content', $combined_text );
	} // get_consent_text

	/**
	 * Generate an obfuscated list of recipients for use in a hidden form field.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $atts Recipient names/addresses (regular recipients and CC).
	 *
	 * @return string[] Encoded list strings.
	 */
	private function get_obfuscated_recipients( $atts ) {
		$recipients_enc = '';
		if ( ! empty( $atts['recipients'] ) ) {
			$recipients = $this->utils['string']->split_mail_address_string( $atts['recipients'] );
			if ( count( $recipients ) > 0 ) {
				// phpcs:ignore
				$recipients_enc = base64_encode( $this->utils['string']->xor_string( implode( ',', $recipients ), self::OBFUSCATION_KEY ) );
			}
		}

		$cc_enc = '';
		if ( ! empty( $atts['cc'] ) ) {
			$cc_recipients = $this->utils['string']->split_mail_address_string( $atts['cc'] );
			if ( count( $cc_recipients ) > 0 ) {
				// phpcs:ignore
				$cc_enc = base64_encode( $this->utils['string']->xor_string( implode( ',', $cc_recipients ), self::OBFUSCATION_KEY ) );
			}
		}

		return [
			'recipients' => $recipients_enc,
			'cc'         => $cc_enc,
		];
	} // get_obfuscated_recipients

	/**
	 * Retrieve the data of the property with the given ID to be used in the
	 * form mails.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $property_id Property post ID.
	 *
	 * @return string[] Property data.
	 */
	private function get_property_data( $property_id ) {
		if ( ! $property_id ) {
			return false;
		}

		$property      = get_post( $property_id );
		$property_data = [
			'post_id'               => $property->ID,
			'external_id'           => get_post_meta( $property->ID, '_inx_property_id', true ),
			'obid'                  => get_post_meta( $property->ID, '_openimmo_obid', true ),
			'title'                 => $property->post_title,
			'url'                   => get_permalink( $property->ID ),
			'agent_ids'             => Agent::fetch_agent_ids( $property->ID ),
			'primary_agent_name'    => '',
			'primary_agent_company' => '',
			'primary_agent_email'   => '',
		];

		/**
		 * Retrieve recipient mail addresses from related agent/agency records.
		 */

		if ( ! empty( $property_data['agent_ids'] ) ) {
			foreach ( $property_data['agent_ids'] as $i => $agent_id ) {
				$agent = new Agent( $agent_id, $this->config, $this->utils );

				if ( 0 === $i ) {
					$property_data['primary_agent_name']    = $agent->get_element_value( 'full_name_incl_title' );
					$property_data['primary_agent_company'] = $agent->get_element_value( 'company' );
				}

				// Prioritize a dedicated feedback mail address if existent.
				$email = sanitize_email( $agent->get_element_value( 'email_feedback' ) );

				if ( ! $email ) {
					$email = sanitize_email( $agent->get_element_value( 'email_auto_select' ) );
				}

				if ( $email ) {
					if ( 0 === $i ) {
						$property_data['primary_agent_email'] = $email;
					}

					$mail_recipients[] = $email;
					continue;
				}
			}
		}

		/**
		 * Fallback: Retrieve recipient mail addresses from property details.
		 */

		if ( 0 === count( $mail_recipients ) ) {
			$email_mapping_names = [
				'kontaktperson.email_direkt',
				'kontaktperson.email_zentrale',
				'kontaktperson.email_sonstige.emailart.em_direkt',
				'kontaktperson.email_sonstige.emailart.em_zentrale',
			];

			foreach ( $email_mapping_names as $mapping_name ) {
				$email = apply_filters(
					'inx_get_custom_field_value_by_name',
					'',
					$mapping_name,
					$property->ID
				);
				$email = sanitize_email( $email );

				if ( $email ) {
					$mail_recipients[] = $email;
					break;
				}
			}
		}

		$property_data['mail_recipients'] = array_unique( $mail_recipients );

		return $property_data;
	} // get_property_data

	/**
	 * Compose recipient lists based on the context the contact form is used in.
	 *
	 * @since 1.0.0
	 *
	 * @param post_type     $post_type Type of the post (output) the form is embedded in.
	 * @param int|string    $post_id Post ID.
	 * @param mixed[]       $form_data Frontend form data (user inputs, meta data).
	 * @param string[]|bool $property_data Related property data or false on non-property-related
	 *                      inquiries.
	 *
	 * @return string[] Two recipient arrays (regular recipients and CC).
	 */
	private function compose_recipient_lists( $post_type, $post_id, $form_data, $property_data ) {
		$default_addresses  = $this->get_default_recipients();
		$property_addresses = isset( $property_data['mail_recipients'] ) ? $property_data['mail_recipients'] : [];
		$mail_addresses     = [
			'recipients' => [],
			'cc'         => $default_addresses['cc'],
		];

		// Encoded recipient string submitted with the form data.
		$form_recipient_string = ! empty( $form_data['recipients_enc'] ) ? $form_data['recipients_enc'] : '';

		// Encoded CC recipients string submitted with the form data.
		$form_cc_string = ! empty( $form_data['cc_enc'] ) ? $form_data['cc_enc'] : '';

		if ( isset( $form_data['nonce'] ) ) {
			unset( $form_data['nonce'] );
		}

		if ( $form_recipient_string || $form_cc_string ) {
			/**
			 * Recipient/CC addresses submitted in the form data
			 * (via render attribute) have priority.
			 */
			$override_addresses = $this->get_override_recipients( $form_recipient_string, $form_cc_string );

			if ( count( $override_addresses['recipients'] ) > 0 ) {
				$mail_addresses['recipients'] = $override_addresses['recipients'];
			}

			if ( count( $override_addresses['cc'] ) > 0 ) {
				$mail_addresses['cc'] = $override_addresses['cc'];
			}
		}

		switch ( $post_type ) {
			case 'inx_agent':
				$agent = new Agent( $post_id, $this->config, $this->utils );
				$email = sanitize_email( $agent->get_element_value( 'email_auto_select' ) );

				$receipt_conf_sender_info = [
					'type'    => 'agent',
					'name'    => $agent->get_element_value( 'full_name_incl_title' ),
					'company' => $agent->get_element_value( 'company' ),
					'email'   => $email,
				];

				if ( $email ) {
					if ( empty( $mail_addresses['recipients'] ) ) {
						$mail_addresses['recipients'][] = $email;
					}
				}
				break;
			case 'inx_agency':
				$agency = new Agency( $post_id, $this->config, $this->utils );
				$email  = sanitize_email( $agency->get_element_value( 'email' ) );

				$receipt_conf_sender_info = [
					'type'    => 'agency',
					'name'    => $agency->get_element_value( 'company' )['raw'],
					'company' => $agency->get_element_value( 'company' )['raw'],
					'email'   => $email,
				];

				if ( $email ) {
					if ( empty( $mail_addresses['recipients'] ) ) {
						$mail_addresses['recipients'][] = $email;
					}
				}
				break;
			default:
				$receipt_conf_sender_info = [
					'type'    => 'agent',
					'name'    => ! empty( $property_data['primary_agent_name'] ) ? $property_data['primary_agent_name'] : '',
					'company' => ! empty( $property_data['primary_agent_company'] ) ? $property_data['primary_agent_company'] : '',
					'email'   => ! empty( $property_data['primary_agent_email'] ) ? $property_data['primary_agent_email'] : '',
				];

				if (
					empty( $mail_addresses['recipients'] )
					&& ! empty( $property_addresses )
				) {
					/**
					 * Use the property related address of the primary agent
					 * if no override address is given.
					 */
					$primary_agent_address        = array_shift( $property_addresses );
					$mail_addresses['recipients'] = [ $primary_agent_address ];
				}
		}

		if (
			empty( $override_addresses['cc'] )
			&& count( $property_addresses ) > 0
		) {
			/**
			 * Add the remaining property related addresses (probably
			 * additional assigned agents) as CC recipients,
			 * if no overwrite CCs are given.
			 */
			$mail_addresses['cc'] = array_merge(
				$mail_addresses['cc'],
				$property_addresses
			);
		}

		if ( empty( $mail_addresses['recipients'] ) ) {
			// Use default address(es) as fallback option.
			$mail_addresses['recipients'] = $default_addresses['recipients'];
		}

		if ( count( $mail_addresses['cc'] ) > 0 ) {
			$mail_addresses['cc'] = array_diff( $mail_addresses['cc'], $mail_addresses['recipients'] );
		}

		return apply_filters(
			'inx_team_contact_form_notification_recipients',
			[
				'recipients'               => array_unique( $mail_addresses['recipients'] ),
				'cc'                       => array_unique( $mail_addresses['cc'] ),
				'receipt_conf_sender_info' => $receipt_conf_sender_info,
			],
			$form_data,
			$property_data
		);
	} // compose_recipient_lists

	/**
	 * Get recipients that may override other data.
	 *
	 * @since 1.0.0
	 *
	 * @param string $form_recipient_string Encoded recipient string submitted
	 *                                      with the form data.
	 * @param string $form_cc_string Encoded CC recipients string submitted
	 *                               with the form data.
	 *
	 * @return string[] Two recipient arrays (regular recipients and CC).
	 */
	private function get_override_recipients( $form_recipient_string, $form_cc_string ) {
		$override_recipients    = [];
		$override_cc_recipients = [];

		if ( $form_recipient_string ) {
			$form_recipients_string_decode = $this->utils['string']->xor_string(
				// phpcs:ignore
				base64_decode( $form_recipient_string ),
				self::OBFUSCATION_KEY
			);
			$override_recipients = $this->utils['string']->split_mail_address_string(
				$form_recipients_string_decode
			);
		}

		if ( $form_cc_string ) {
			$form_cc_string_decode = $this->utils['string']->xor_string(
				// phpcs:ignore
				base64_decode( $form_cc_string ),
				self::OBFUSCATION_KEY
			);
			$override_cc_recipients = $this->utils['string']->split_mail_address_string(
				$form_cc_string_decode
			);
		}

		return [
			'recipients' => $override_recipients,
			'cc'         => $override_cc_recipients,
		];
	} // get_override_recipients

	/**
	 * Get default/fallback recipients.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Two recipient arrays (regular recipients and CC).
	 */
	private function get_default_recipients() {
		$fallback_recipients = [];
		$cc_recipients       = [];

		if ( ! empty( $this->config['fallback_form_mail_recipients'] ) ) {
			$fallback_recipients = $this->utils['string']->split_mail_address_string(
				$this->config['fallback_form_mail_recipients']
			);
		}

		if ( ! empty( $this->config['form_mail_cc_recipients'] ) ) {
			$cc_recipients = $this->utils['string']->split_mail_address_string(
				$this->config['form_mail_cc_recipients']
			);
		}

		if ( empty( $fallback_recipients ) ) {
			$fallback_recipients[] = apply_filters(
				'inx_team_fallback_recipient_admin_email',
				get_option( 'admin_email' )
			);
		}

		return [
			'recipients' => $fallback_recipients,
			'cc'         => $cc_recipients,
		];
	} // get_default_recipients

	/**
	 * Replace variables/placeholders (e.g. {property_title}) in the given text
	 * by the corresponding template data values.
	 *
	 * @since 1.1.0
	 * @deprecated Replaced by Twig-based variables/rendering.
	 *
	 * @param string  $text Source text.
	 * @param string  $context Mail context/recipient (admin or prospect).
	 * @param mixed[] $template_data Template data.
	 *
	 * @return string Modified or original content.
	 */
	private function replace_vars( $text, $context, $template_data ) {
		if ( false === strpos( $text, '{' ) ) {
			return $text;
		}

		$replace = apply_filters(
			'inx_team_contact_form_notification_subject_variables',
			[
				'site_title'     => $template_data['site_title'],
				'post_id'        => ! empty( $template_data['property']['post_id'] ) ?
					$template_data['property']['post_id'] : '',
				'obid'           => ! empty( $template_data['property']['obid'] ) ?
					$template_data['property']['obid'] : '',
				'external_id'    => ! empty( $template_data['property']['external_id'] ) ?
					$template_data['property']['external_id'] : '',
				'property_title' => ! empty( $template_data['property']['title'] ) ?
					$template_data['property']['title'] : '',
			],
			$context
		);

		if ( is_array( $replace ) && count( $replace ) > 0 ) {
			foreach ( $replace as $key => $value ) {
				$text = str_replace( '{' . $key . '}', $value, $text );
			}
		}

		return trim( $text );
	} // replace_vars

	/**
	 * Determine if the form has been embedded in a demo/example context.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $origin_post_id Origin post ID.
	 * @param int|string $property_post_id Property post ID.
	 *
	 * @return bool True if in demo context.
	 */
	private function is_demo_context( $origin_post_id, $property_post_id ) {
		if ( $origin_post_id && get_post_meta( $origin_post_id, '_immonex_is_demo', true ) ) {
			return true;
		}

		if ( $property_post_id && $property_post_id !== $origin_post_id ) {
			return get_post_meta( $property_post_id, '_immonex_is_demo', true ) ? true : false;
		}

		return false;
	} // is_demo_context

	/**
	 * Prerender property/form data for output in PHP templates.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $template_data Template source data.
	 */
	private function add_prerendered_data( &$template_data ) {
		$data = [
			'site_title'                => $template_data['site_title'],
			'site_url'                  => home_url(),
			'is_property_inquiry'       => false,
			'confirmation_sender'       => ! empty( $template_data['sender_info']['type'] ) ?
				$template_data['sender_info']['type'] : 'agency',
			'property_title'            => '',
			'external_id'               => '',
			'property_title_ext_id'     => '',
			'property_title_ext_id_url' => '',
			'property_url'              => '',
			'form_data'                 => '',
			'merged_form_data'          => '',
			'inline_oi_feedback'        => $template_data['inline_oi_feedback'],
			'admin_mails_as_html'       => $template_data['admin_mails_as_html'],
			'rcpt_conf_mails_as_html'   => $template_data['rcpt_conf_mails_as_html'],
			'sender_info'               => ! empty( $template_data['sender_info'] ) ?
				$template_data['sender_info'] : [],
		];

		$data_html                       = [ 'merged_form_data' => '' ];
		$data_html['inline_oi_feedback'] = htmlspecialchars( $data['inline_oi_feedback'], ENT_XML1 );

		if ( ! empty( $template_data['property'] ) ) {
			$data['is_property_inquiry'] = true;
			$data['property_title']      = $template_data['property']['title'];
			$data['property_url']        = $template_data['property']['url'];

			if ( ! empty( $template_data['property']['external_id'] ) ) {
				$data['external_id']           = $template_data['property']['external_id'];
				$data['property_title_ext_id'] = wp_sprintf(
					'%s (%s)',
					$data['property_title'],
					$data['external_id']
				);
			} else {
				$data['property_title_ext_id'] = $data['property_title'];
			}

			$data['property_title_ext_id_url']      = $data['property_title_ext_id']
				. PHP_EOL . $data['property_url'];
			$data_html['property_title_ext_id_url'] = wp_sprintf(
				'<a href="%s">%s</a>',
				$data['property_url'],
				$data['property_title_ext_id']
			);
		}

		if ( ! empty( $template_data['form_data'] ) ) {
			$max_caption_length = $this->get_max_field_caption_length( $template_data['form_data'] );
			$fields_inserted    = 0;

			foreach ( $template_data['form_data'] as $field_name => $field ) {
				if (
					'consent' === $field_name
					|| empty( $field['value'] )
				) {
					continue;
				}

				if ( ! isset( $field['type'] ) ) {
					$field['type'] = 'text';
				}

				$rendered_field      = '';
				$rendered_field_html = '';
				$caption             = $this->get_field_caption( $field );

				if ( 'textarea' === $field['type'] ) {
					$divider = PHP_EOL . str_repeat( '-', strlen( $field['caption'] ) + 1 );

					if ( $fields_inserted > 0 ) {
						$data['merged_form_data'] .= PHP_EOL;
					}
					if ( $caption ) {
						$rendered_field = $caption . ':';
					}

					$rendered_field_html  = PHP_EOL . $rendered_field;
					$rendered_field      .= wp_sprintf(
						'%2$s%1$s%2$s',
						PHP_EOL . $field['value'],
						$divider
					);
					$rendered_field_html .= wp_sprintf(
						'<span style="display:block; width:100%%; box-sizing:border-box; padding:16px; background:rgba(0, 0, 0, .10)">%s</span>',
						$field['value'] . PHP_EOL
					);
				} else {
					if ( $caption ) {
						$rendered_field      = $this->utils['string']->mb_str_pad( $caption . ':', $max_caption_length );
						$rendered_field_html = $caption . ': ';
					}
					$rendered_field      .= $field['value'];
					$rendered_field_html .= wp_sprintf( '<strong>%s</strong>', $field['value'] );
				}

				$data[ $field_name ]                   = $field['value'];
				$data[ "{$field_name}_rendered" ]      = $rendered_field;
				$data_html[ $field_name ]              = $field['value'];
				$data_html[ "{$field_name}_rendered" ] = $rendered_field_html;
				if ( $caption || 'textarea' === $field['type'] ) {
					$data['merged_form_data']      .= $rendered_field . PHP_EOL;
					$data_html['merged_form_data'] .= $rendered_field_html . PHP_EOL;
				}

				++$fields_inserted;
			}

			$data['merged_form_data'] = trim( $data['merged_form_data'] );
			$data['form_data']        = $data['merged_form_data'];
			$data_html['form_data']   = $data_html['merged_form_data'];
		}

		$template_data['prerendered']      = $data;
		$template_data['prerendered_html'] = array_merge( $data, $data_html );
	} // add_prerendered_data

	/**
	 * Get the most suitable caption for the given field (plain text mail rendering).
	 *
	 * @since 1.1.0
	 *
	 * @param string $field Field key (name).
	 *
	 * @return string Caption.
	 */
	private function get_field_caption( $field ) {
		$caption = '';

		if ( ! empty( $field['caption_mail'] ) ) {
			$caption = $field['caption_mail'];
		} elseif ( ! empty( $field['caption'] ) ) {
			$caption = $field['caption'];
		}

		return $caption;
	} // get_field_caption

	/**
	 * Get the maximum field caption length (plain text mail rendering).
	 *
	 * @since 1.1.0
	 *
	 * @param mixed[] $form_data Form data.
	 *
	 * @return int Max. caption length.
	 */
	private function get_max_field_caption_length( $form_data ) {
		$max_caption_length = 4;

		foreach ( $form_data as $field_name => $field ) {
			$caption = $this->get_field_caption( $field );

			if (
				$caption
				&& 'textarea' !== $field['type']
				&& 'consent' !== $field_name
			) {
				$max_caption_length = strlen( $caption ) + 2;
			}
		}

		return $max_caption_length;
	} // get_max_field_caption_length

	/**
	 * Get the form scope from an array of elements (e.g. user form data)
	 * or the default value.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed[]|bool $elements Form data or false for default value.
	 *
	 * @return string Form scope (basic or extended).
	 */
	private function get_scope( $elements = false ) {
		$valid_scopes  = [ 'basic', 'extended' ];
		$default_scope = $this->config['extended_form'] ?
			'extended' : $valid_scopes[0];
		if ( empty( $elements ) ) {
			return $default_scope;
		}

		foreach ( [ 'scope', 'contact_form_scope' ] as $scope_key ) {
			$scope = isset( $elements[ $scope_key ] ) ?
				trim( strtolower( $elements[ $scope_key ] ) ) : '';

			if ( in_array( $scope, $valid_scopes, true ) ) {
				return $scope;
			}
		}

		return $default_scope;
	} // get_scope

} // Contact_Form
