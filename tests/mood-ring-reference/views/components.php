<?php
/**
 * Every component of the spec's Components table, in the states its helpers can draw.
 *
 * Not here yet: the repeatable group, which is drawn through CMB2 (issue 7 of the mood-ring
 * repository).
 *
 * @package MoodRing
 */

declare( strict_types=1 );

namespace MoodRing\Reference;

use MoodRing\V1\NativeRenderer;
use MoodRing\V1\Page;
use MoodRing\V1\Schema;

require_once __DIR__ . '/../class-entries-table.php';

return static function ( string $address ): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- It only says which tab is marked as current.
	$current_tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';

	Page::header(
		array(
			'title'   => 'Mood Ring reference',
			'logo'    => plugins_url( 'logo.svg', __DIR__ ),
			'version' => '1.4.0',
		)
	);

	// Each tab leads back to this screen, with that tab marked as the current one.
	Page::tabs(
		array(
			'components' => 'Components',
			'settings'   => 'Settings',
			'status'     => 'Status',
		),
		array(
			'url'   => $address,
			'tab'   => $current_tab,
			'label' => 'Reference sections',
		)
	);

	Page::notice( 'success', 'The settings were saved.' );
	Page::notice( 'info', 'A new version of the reference is available.' );
	Page::notice( 'warning', 'The import finished, and two entries were skipped.' );
	Page::notice( 'error', 'The settings could not be saved.' );
	Page::notice( 'success', 'This notice can be dismissed.', array( 'dismissible' => true ) );

	Page::steps(
		array(
			'details' => 'Details',
			'payment' => 'Payment',
			'review'  => 'Review',
		),
		array(
			'step'  => 'payment',
			'label' => 'Setup steps',
		)
	);

	Page::section(
		array( 'description' => 'A section with no title has no band. This one holds a badge in each status.' ),
		static function (): void {
			foreach ( array(
				'success' => 'Published',
				'info'    => 'Scheduled',
				'warning' => 'Draft',
				'error'   => 'Failed',
			) as $status => $text ) {
				Page::badge( $status, $text );
				echo ' ';
			}
		}
	);

	Page::status_table(
		array(
			array(
				'label'  => 'Database',
				'status' => 'success',
				'value'  => 'Up to date',
			),
			array(
				'label'  => 'Scheduled tasks',
				'status' => 'info',
				'value'  => '12 waiting',
				'note'   => 'The next one runs in five minutes.',
			),
			array(
				'label'  => 'Memory limit',
				'status' => 'warning',
				'value'  => '64 MB',
				'note'   => 'At least 128 MB is recommended.',
			),
			array(
				'label'  => 'Payment service',
				'status' => 'error',
				'value'  => 'Not connected',
				'note'   => 'Check the secret key, then try again.',
			),
		)
	);

	$choices = array(
		'north' => 'North',
		'east'  => 'East',
		'south' => 'South',
	);

	$controls = array(
		'text'         => array(
			'type'  => 'text',
			'label' => 'Text',
		),
		'textarea'     => array(
			'type'  => 'textarea',
			'label' => 'Textarea',
		),
		'number'       => array(
			'type'  => 'number',
			'label' => 'Number',
			'min'   => 0.5,
			'max'   => 2.5,
		),
		'select'       => array(
			'type'    => 'select',
			'label'   => 'Select',
			'options' => $choices,
		),
		'multiselect'  => array(
			'type'    => 'multiselect',
			'label'   => 'Multiselect',
			'options' => $choices,
		),
		'checkbox'     => array(
			'type'  => 'checkbox',
			'label' => 'Checkbox, checked',
		),
		'checkbox_off' => array(
			'type'  => 'checkbox',
			'label' => 'Checkbox, not checked',
		),
		'radio'        => array(
			'type'    => 'radio',
			'label'   => 'Radio',
			'options' => $choices,
		),
		'toggle'       => array(
			'type'  => 'toggle',
			'label' => 'Toggle, on',
		),
		'toggle_off'   => array(
			'type'  => 'toggle',
			'label' => 'Toggle, off',
		),
		'pills'        => array(
			'type'    => 'pills',
			'label'   => 'Choice pills',
			'options' => $choices,
		),
	);

	$values = array(
		'text'         => 'Summer fair',
		'textarea'     => "Two lines\nof words",
		'number'       => 0.7,
		'select'       => 'east',
		'multiselect'  => array( 'north', 'south' ),
		'checkbox'     => true,
		'checkbox_off' => false,
		'radio'        => 'east',
		'toggle'       => true,
		'toggle_off'   => false,
		'pills'        => 'east',
	);

	// The same controls again, locked. The select holds a value that is not one of its choices.
	$locked_fields = array();
	$locked_values = array();
	foreach ( $controls as $name => $field ) {
		$locked_fields[ 'locked_' . $name ] = $field;
		$locked_values[ 'locked_' . $name ] = $values[ $name ];
	}
	$locked_values['locked_select'] = 'west';

	$schema = new Schema(
		array(
			'sections' => array(
				'controls' => array(
					'label'       => 'Controls',
					'description' => 'A section with a band, and a field row for each type of control.',
					'fields'      => $controls,
				),
				'states'   => array(
					'label'  => 'States of a field row',
					'fields' => array(
						'described'       => array(
							'type'        => 'text',
							'label'       => 'With a description',
							'description' => 'A few words that say what to enter.',
							'placeholder' => 'A placeholder',
						),
						'required'        => array(
							'type'     => 'text',
							'label'    => 'Text to fill in',
							'required' => true,
						),
						'required_radio'  => array(
							'type'     => 'radio',
							'label'    => 'Radio to choose from',
							'required' => true,
							'options'  => $choices,
						),
						'error'           => array(
							'type'        => 'text',
							'label'       => 'With an error',
							'description' => 'An address such as name@example.org.',
							'required'    => true,
						),
						'error_select'    => array(
							'type'    => 'select',
							'label'   => 'Select with an error',
							'options' => $choices,
						),
						'error_checkbox'  => array(
							'type'  => 'checkbox',
							'label' => 'Checkbox with an error',
						),
						'error_radio'     => array(
							'type'    => 'radio',
							'label'   => 'Radio with an error',
							'options' => $choices,
						),
						'inherited'       => array(
							'type'  => 'text',
							'label' => 'Inherited value',
						),
						'inherited_pills' => array(
							'type'    => 'pills',
							'label'   => 'Inherited pills',
							'options' => $choices,
						),
						'inheritable'     => array(
							'type'  => 'text',
							'label' => 'Could inherit, and does not',
						),
					),
				),
				'locked'   => array(
					'label'       => 'Locked fields',
					'description' => 'Each control again, disabled, with the words that say why.',
					'fields'      => $locked_fields,
				),
			),
		)
	);

	// The form is the product's own, and this one stores nothing, so it has no button that sends it.
	echo '<form method="post">';
	( new NativeRenderer() )->render(
		$schema,
		array(
			'name'        => 'reference',
			'values'      => $values + $locked_values + array(
				'error'           => 'name at example.org',
				'error_select'    => 'north',
				'inherited'       => 'From the network',
				'inherited_pills' => 'north',
				'inheritable'     => 'Set on this site',
			),
			'errors'      => array(
				'error'          => 'Enter an address with an @ in it.',
				'error_select'   => 'Choose another region. This one is closed.',
				'error_checkbox' => 'Check this box to go on.',
				'error_radio'    => 'Choose one of the three.',
				'locked_text'    => 'This value is not accepted any more.',
			),
			'inherited'   => array(
				'inherited'       => 'Inherited from the network.',
				'inherited_pills' => 'Inherited from the network.',
			),
			'inheritable' => array(
				'inherited'       => 'Use the network default',
				'inherited_pills' => 'Use the network default',
				'inheritable'     => 'Use the network default',
			),
			'locked'      => array_fill_keys( array_keys( $locked_fields ), 'Set by a constant in wp-config.php.' ),
		)
	);
	echo '</form>';

	// The four buttons: as a `button` element, as a disabled one and as a link. Each is drawn
	// straight after the one before it, as a product's own code draws two, with nothing between them.
	$styles = array(
		'primary'     => 'Primary',
		'secondary'   => 'Secondary',
		'destructive' => 'Destructive',
		'link'        => 'Link',
	);

	foreach ( array(
		'Buttons'                => array(),
		'Disabled buttons'       => array( 'disabled' => true ),
		'Buttons that are links' => array( 'url' => $address ),
	) as $title => $form ) {
		Page::section(
			array( 'title' => $title ),
			static function () use ( $styles, $form ): void {
				foreach ( $styles as $style => $label ) {
					Page::button(
						array(
							'label' => $label,
							'style' => $style,
						) + $form
					);
				}
			}
		);
	}

	$table = new Entries_Table( $address );
	$table->prepare_items();

	Page::list_table(
		array(),
		static function () use ( $table, $address ): void {
			$table->views();

			// A form that is sent with GET drops its address's query, so the page's name is sent as a field.
			wp_parse_str( (string) wp_parse_url( $address, PHP_URL_QUERY ), $query );
			$page = isset( $query['page'] ) && is_string( $query['page'] ) ? $query['page'] : '';
			echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( $page ) . '">';
			$table->search_box( 'Search entries', 'entry' );
			$table->display();
			echo '</form>';
		}
	);
};
