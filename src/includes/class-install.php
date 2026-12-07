<?php
/**
 * Class Install
 *
 * @package immonex\KickstartTeam
 */

namespace immonex\Kickstart\Team;

/**
 * Plugin installation/activation related methods.
 */
class Install {

	/**
	 * Bootstrap Data
	 *
	 * @var mixed[]
	 */
	private $data;

	/**
	 * Utility Objects
	 *
	 * @var object[]
	 */
	private $utils;

	/**
	 * Prefix for Hook Names etc.
	 *
	 * @var string
	 */
	private $prefix;

	/**
	 * Constructor
	 *
	 * @since 1.0.0
	 *
	 * @param mixed[]  $bootstrap_data Plugin bootstrap data.
	 * @param object[] $utils          Utility objects.
	 */
	public function __construct( $bootstrap_data, $utils ) {
		$this->data   = $bootstrap_data;
		$this->prefix = $bootstrap_data['plugin_prefix'];
		$this->utils  = $utils;
	} // __construct

	/**
	 * Set theme/plugin-specific option values that contain content to be translated.
	 *
	 * @since 1.18.0
	 *
	 * @param mixed[] $plugin_options Plugin options.
	 */
	public function insert_translated_default_option_values( &$plugin_options ) {
		if ( empty( $plugin_options ) ) {
			return;
		}

		$defaults = [
			'agency_archive_title'            => __( 'Real Estate Agencies', 'immonex-kickstart-team' ),
			'agent_archive_title'             => __( 'Real Estate Agents', 'immonex-kickstart-team' ),
			'consent_text_privacy'            => __( 'The transmitted data will be processed and stored for specific purposes in accordance with the [privacy_policy]. The corresponding consent may be revoked at any time.', 'immonex-kickstart-team' ),
			'submit_button_text'              => __( 'Send', 'immonex-kickstart-team' ),
			'form_mail_subject_general'       => wp_sprintf(
				'[{{ site_title }}] %s',
				__( 'Inquiry', 'immonex-kickstart-team' )
			),
			'form_mail_subject_property'      => wp_sprintf(
				'[{{ site_title }}] %s %s',
				__( 'Inquiry for', 'immonex-kickstart-team' ),
				'{{ property_title_ext_id }}'
			),
			'form_confirmation_message'       => __( 'Thank you for the inquiry!', 'immonex-kickstart-team' ),
			'agency_post_type_slug_rewrite'   => _x( 'real-estate-agencies', 'Custom Post Type Slug (plural only!)', 'immonex-kickstart-team' ),
			'agent_post_type_slug_rewrite'    => _x( 'real-estate-agents', 'Custom Post Type Slug (plural only!)', 'immonex-kickstart-team' ),
			'rcpt_conf_mail_subject_general'  => wp_sprintf(
				'[{{ site_title }}] %s',
				__( 'Confirmation of receipt', 'immonex-kickstart-team' )
			),
			'rcpt_conf_mail_subject_property' => wp_sprintf(
				'[{{ site_title }}] %s %s',
				__( 'Your inquiry for the property', 'immonex-kickstart-team' ),
				'{{ property_title_ext_id }}'
			),
			'rcpt_conf_mail_template'         => wp_sprintf(
				'%1$s

{%% if is_property_inquiry %%}
%2$s

{{ property_title_ext_id_url }}
{%% else %%}
%3$s
{%% endif %%}

{%% if confirmation_sender == \'agent\' %%}
%4$s

%5$s

{{ sender_info.name }}
{{ sender_info.company }}
{%% else %%}
%6$s

%5$s

{{ sender_info.company }}
{%% endif %%}',
				__( 'Good day!', 'immonex-kickstart-team' ),
				__( 'Thanks for the inquiry on the following property:', 'immonex-kickstart-team' ),
				__( 'Thanks for the message!', 'immonex-kickstart-team' ),
				__( 'I will get in touch with you as soon as possible.', 'immonex-kickstart-team' ),
				__( 'Best regards,', 'immonex-kickstart-team' ),
				__( 'We will get in touch with you as soon as possible.', 'immonex-kickstart-team' )
			),
		];

		$deprecated_defaults = [
			'consent_text_privacy' => [
				__( 'By submitting I consent to my data being processed and stored in accordance with the [privacy_policy] in order to answer my request. This consent can be revoked at any time.', 'immonex-kickstart-team' ),
				__( 'I consent to my data being processed and stored in accordance with the [privacy_policy] in order to answer my request. This consent can be revoked at any time.', 'immonex-kickstart-team' ),
				// Typo in a previous version!
				'Mit dem Absenden stimme der Verarbeitung und Speicherung meiner Daten gemäß der [privacy_policy] zwecks Beantwortung meiner Anfrage zu. Diese Einwilligung kann jederzeit widerrufen werden.',
			],
		];

		$option_string_translated = false;

		foreach ( $defaults as $key => $value ) {
			if ( ! isset( $plugin_options[ $key ] ) ) {
				continue;
			}

			if ( 'INSERT_TRANSLATED_DEFAULT_VALUE' === $plugin_options[ $key ] ) {
				$plugin_options[ $key ]   = $value;
				$option_string_translated = true;
			} elseif ( isset( $deprecated_defaults[ $key ] ) ) {
				foreach ( $deprecated_defaults[ $key ] as $deprecated_value ) {
					if ( $deprecated_value === $plugin_options[ $key ] ) {
						$plugin_options[ $key ]   = $value;
						$option_string_translated = true;
						break;
					}
				}
			}
		}

		if ( $option_string_translated ) {
			update_option( $this->data['plugin_options_name'], $plugin_options );
		}
	} // insert_translated_default_option_values

} // class Install
