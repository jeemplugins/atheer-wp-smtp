<?php
/**
 * Settings field rendering.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Admin;

use Atheer_SMTP\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Renders one settings field as a table row.
 */
class Fields {

	/**
	 * Settings.
	 *
	 * @var Options
	 */
	private $options;

	/**
	 * Constructor.
	 *
	 * @param Options $options Settings.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
	}

	/**
	 * Print a form-table row for a field.
	 *
	 * @param string $key      Setting key.
	 * @param array  $field    Field definition.
	 * @param array  $settings Current effective settings for the scope.
	 * @param string $scope    Scope being edited.
	 */
	public function row( $key, array $field, array $settings, $scope ) {
		$id       = 'atheer-smtp-' . str_replace( '_', '-', $key );
		$name     = 'atheer_smtp[' . $key . ']';
		$value    = isset( $settings[ $key ] ) ? $settings[ $key ] : $field['default'];
		$constant = $this->options->is_constant( $key );
		$disabled = $constant ? ' disabled' : '';

		echo '<tr><th scope="row">';
		if ( 'checkbox' !== $field['type'] ) {
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
		}
		echo '</th><td>';

		switch ( $field['type'] ) {
			case 'checkbox':
				printf(
					'<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s%4$s> %5$s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( ! empty( $value ), true, false ),
					esc_attr( $disabled ),
					esc_html( $field['label'] )
				);
				break;

			case 'select':
				printf( '<select id="%1$s" name="%2$s"%3$s>', esc_attr( $id ), esc_attr( $name ), esc_attr( $disabled ) );
				foreach ( $field['choices'] as $choice => $label ) {
					printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $choice ), selected( (string) $value, (string) $choice, false ), esc_html( $label ) );
				}
				echo '</select>';
				break;

			case 'secret':
				$saved = $this->options->has_secret( $key, $scope );
				if ( $constant ) {
					echo '<input type="password" class="regular-text" id="' . esc_attr( $id ) . '" value="" placeholder="' . esc_attr__( 'Set in wp-config.php', 'atheer-smtp' ) . '" disabled>';
				} else {
					printf(
						'<input type="password" class="regular-text" id="%1$s" name="%2$s" value="" autocomplete="new-password" spellcheck="false" placeholder="%3$s">',
						esc_attr( $id ),
						esc_attr( $name ),
						esc_attr( $saved ? __( 'Saved. Leave blank to keep it.', 'atheer-smtp' ) : '' )
					);
					if ( $saved ) {
						printf(
							'<br><label><input type="checkbox" name="atheer_smtp[_clear][]" value="%1$s"> %2$s</label>',
							esc_attr( $key ),
							esc_html__( 'Remove the saved value', 'atheer-smtp' )
						);
					}
				}
				break;

			default:
				$type = 'email' === $field['type'] ? 'email' : ( 'number' === $field['type'] ? 'number' : 'text' );
				if ( 'emails' === $field['type'] ) {
					$type = 'email';
				}
				printf(
					'<input type="%1$s" class="%2$s" id="%3$s" name="%4$s" value="%5$s" placeholder="%6$s"%7$s%8$s>',
					esc_attr( $type ),
					esc_attr( 'number' === $type ? 'small-text' : 'regular-text' ),
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_attr( isset( $field['placeholder'] ) ? $field['placeholder'] : '' ),
					'number' === $type ? ' min="' . esc_attr( isset( $field['min'] ) ? $field['min'] : 0 ) . '" max="' . esc_attr( isset( $field['max'] ) ? $field['max'] : '' ) . '"' : '',
					esc_attr( $disabled ) . ( 'emails' === $field['type'] ? ' multiple' : '' )
				);
		}

		if ( $constant ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %s: PHP constant name. */
					__( 'Set by the %s constant in wp-config.php.', 'atheer-smtp' ),
					$this->options->constant_name( $key )
				)
			) . '</p>';
		} elseif ( ! empty( $field['help'] ) ) {
			echo '<p class="description">' . esc_html( $field['help'] ) . '</p>';
		}

		echo '</td></tr>';
	}
}
