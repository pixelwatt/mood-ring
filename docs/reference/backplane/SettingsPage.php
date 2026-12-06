<?php
/**
 * Settings screens.
 *
 * @package Backplane
 */

declare( strict_types=1 );

namespace Backplane\Admin;

use Backplane\OptionSet;
use Backplane\Plugin;
use Backplane\Registry;
use Backplane\Settings;

/**
 * Settings → Backplane, the network defaults screen, saving, and notices.
 */
final class SettingsPage {

	public const SLUG   = 'backplane';
	public const ACTION = 'backplane_save';

	private NativeRenderer $renderer;

	/**
	 * Sets up the screen.
	 *
	 * @param Registry    $registry    Option set registry.
	 * @param Settings    $settings    Settings service.
	 * @param Diagnostics $diagnostics Diagnostics service.
	 */
	public function __construct( private Registry $registry, private Settings $settings, private Diagnostics $diagnostics ) {
		$this->renderer = new NativeRenderer( $settings );
	}

	/**
	 * Registers admin hooks.
	 */
	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'network_admin_menu', array( $this, 'add_network_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'conflict_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BACKPLANE_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Adds the site settings page.
	 */
	public function add_page(): void {
		add_options_page( 'Backplane', 'Backplane', Plugin::capability(), self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Adds the network defaults page.
	 */
	public function add_network_page(): void {
		add_submenu_page( 'settings.php', 'Backplane', 'Backplane', 'manage_network_options', self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param mixed $links Existing links.
	 * @return mixed
	 */
	public function action_links( $links ) {
		if ( is_array( $links ) ) {
			array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ), esc_html__( 'Settings', 'backplane' ) ) );
		}
		return $links;
	}

	/**
	 * Loads the screen's small script and stylesheet.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue( $hook ): void {
		if ( ! is_string( $hook ) || false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
		wp_enqueue_script( 'backplane-admin', BACKPLANE_URL . 'assets/js/admin' . $suffix . '.js', array(), BACKPLANE_VERSION, true );
		wp_enqueue_style( 'backplane-admin', BACKPLANE_URL . 'assets/css/admin.css', array(), BACKPLANE_VERSION );
	}

	/**
	 * The tabs and the sets each one holds.
	 *
	 * @param bool $network Whether this is the network defaults screen.
	 * @return array<string,array{label:string,sets:array<int,string>}>
	 */
	public function tabs( bool $network ): array {
		$tabs = array(
			'tags'      => array(
				'label' => __( 'Tags', 'backplane' ),
				'sets'  => array( 'core/tags' ),
			),
			'consent'   => array(
				'label' => __( 'Consent', 'backplane' ),
				'sets'  => array( 'core/consent' ),
			),
			'datalayer' => array(
				'label' => __( 'Data layer', 'backplane' ),
				'sets'  => array( 'core/context', 'core/events' ),
			),
			'loading'   => array(
				'label' => __( 'Loading', 'backplane' ),
				'sets'  => array( 'core/loading' ),
			),
		);

		$registered = array();
		foreach ( $this->registry->registrants() as $sets ) {
			foreach ( $sets as $id => $set ) {
				$registered[] = $id;
			}
		}
		if ( $registered ) {
			$tabs['registered'] = array(
				'label' => __( 'Registered', 'backplane' ),
				'sets'  => $registered,
			);
		}

		$tabs['status'] = array(
			'label' => __( 'Status', 'backplane' ),
			'sets'  => array( 'core/diagnostics' ),
		);

		if ( $network ) {
			unset( $tabs['status'] );
			foreach ( $tabs as $key => $tab ) {
				$tabs[ $key ]['sets'] = array_values(
					array_filter(
						$tab['sets'],
						fn( string $id ): bool => (bool) $this->registry->get( $id )?->network
					)
				);
				if ( ! $tabs[ $key ]['sets'] ) {
					unset( $tabs[ $key ] );
				}
			}
		}

		return $tabs;
	}

	/**
	 * Prints the screen.
	 */
	public function render(): void {
		$network = is_network_admin();
		if ( ! current_user_can( $network ? 'manage_network_options' : Plugin::capability() ) ) {
			return;
		}

		$tabs = $this->tabs( $network );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab switch.
		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : '';
		if ( ! isset( $tabs[ $current ] ) ) {
			$current = (string) array_key_first( $tabs );
		}
		$base = $network ? network_admin_url( 'settings.php?page=' . self::SLUG ) : admin_url( 'options-general.php?page=' . self::SLUG );

		echo '<div class="wrap backplane-wrap">';
		printf( '<h1>%s</h1>', esc_html( $network ? __( 'Backplane network defaults', 'backplane' ) : 'Backplane' ) );
		if ( $network ) {
			printf( '<p>%s</p>', esc_html__( 'Values saved here apply to every site on the network that has not saved its own.', 'backplane' ) );
		}

		$this->render_messages();

		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $tab ) {
			printf(
				'<a href="%s" class="nav-tab%s">%s</a>',
				esc_url( add_query_arg( 'tab', $key, $base ) ),
				$key === $current ? ' nav-tab-active' : '',
				esc_html( $tab['label'] )
			);
		}
		echo '</nav>';

		if ( 'status' === $current ) {
			$this->render_status();
		}

		$sets = array();
		foreach ( $tabs[ $current ]['sets'] ?? array() as $id ) {
			$set = $this->registry->get( $id );
			if ( $set && current_user_can( $set->capability ) ) {
				$sets[] = $set;
			}
		}

		if ( $sets ) {
			printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
			printf( '<input type="hidden" name="action" value="%s">', esc_attr( self::ACTION ) );
			printf( '<input type="hidden" name="backplane_tab" value="%s">', esc_attr( $current ) );
			printf( '<input type="hidden" name="backplane_network" value="%s">', $network ? '1' : '0' );
			wp_nonce_field( self::ACTION, '_backplane_nonce' );

			$owner = '';
			foreach ( $sets as $set ) {
				if ( 'registered' === $current && $set->owner !== $owner ) {
					$owner = $set->owner;
					printf( '<h2 class="backplane-owner">%s</h2>', esc_html( $owner ) );
				}
				echo '<div class="backplane-section">';
				$this->renderer->render_set( $set, $network );
				if ( 'registered' === $current ) {
					printf(
						'<p class="description">%s</p>',
						/* translators: 1: set ID, 2: consent category */
						esc_html( sprintf( __( 'Set %1$s · waits for "%2$s" consent', 'backplane' ), $set->id, $set->consent ) )
					);
				}
				echo '</div>';
			}

			submit_button();
			echo '</form>';
		}

		echo '</div>';
	}

	/**
	 * Saves a submitted tab.
	 */
	public function handle_save(): void {
		check_admin_referer( self::ACTION, '_backplane_nonce' );

		$network = ! empty( $_POST['backplane_network'] ) && is_multisite();
		if ( ! current_user_can( $network ? 'manage_network_options' : Plugin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'backplane' ), 403 );
		}

		$tabs = $this->tabs( $network );
		$tab  = isset( $_POST['backplane_tab'] ) ? sanitize_key( wp_unslash( (string) $_POST['backplane_tab'] ) ) : '';
		if ( ! isset( $tabs[ $tab ] ) ) {
			wp_die( esc_html__( 'Unknown settings tab.', 'backplane' ), 400 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized by type in Settings::save().
		$data = wp_unslash( $_POST );

		$submitted = array();
		$inherit   = array();
		foreach ( $tabs[ $tab ]['sets'] as $id ) {
			$set = $this->registry->get( $id );
			if ( ! $set instanceof OptionSet || ! current_user_can( $set->capability ) ) {
				continue;
			}
			$read             = $this->renderer->read_submission( $set, is_array( $data ) ? $data : array() );
			$submitted[ $id ] = $read['values'];
			$inherit[ $id ]   = $network ? array() : $read['inherit'];
		}

		$errors   = $this->settings->save( $submitted, $inherit, $network );
		$messages = array();
		foreach ( $errors as $error ) {
			$messages[] = $error->get_error_message();
		}
		set_transient( 'backplane_notice_' . get_current_user_id(), $messages, MINUTE_IN_SECONDS );

		$base = $network ? network_admin_url( 'settings.php' ) : admin_url( 'options-general.php' );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::SLUG,
					'tab'     => $tab,
					'updated' => $errors ? 'partial' : 'true',
				),
				$base
			)
		);
		exit;
	}

	/**
	 * Shows a notice on the Dashboard and Plugins screens when another
	 * plugin would also send consent defaults or load Google tags.
	 */
	public function conflict_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		if ( ! current_user_can( Plugin::capability() ) || ! $this->settings->get( 'core/diagnostics', 'admin_notices', true ) ) {
			return;
		}
		foreach ( $this->diagnostics->errors() as $check ) {
			printf(
				'<div class="notice notice-error"><p><strong>Backplane:</strong> %s. %s <a href="%s">%s</a></p></div>',
				esc_html( $check['value'] ),
				esc_html( $check['note'] ),
				esc_url( admin_url( 'options-general.php?page=' . self::SLUG . '&tab=status' ) ),
				esc_html__( 'Open the status panel', 'backplane' )
			);
		}
	}

	/**
	 * Prints the result of the last save.
	 */
	private function render_messages(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$updated = isset( $_GET['updated'] ) ? sanitize_key( wp_unslash( (string) $_GET['updated'] ) ) : '';
		if ( '' === $updated ) {
			return;
		}
		$key      = 'backplane_notice_' . get_current_user_id();
		$messages = get_transient( $key );
		delete_transient( $key );

		if ( 'true' === $updated ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html__( 'Settings saved.', 'backplane' ) );
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Some settings were not saved:', 'backplane' ) . '</p><ul class="ul-disc">';
		foreach ( is_array( $messages ) ? $messages : array() as $message ) {
			printf( '<li>%s</li>', esc_html( is_scalar( $message ) ? (string) $message : '' ) );
		}
		echo '</ul></div>';
	}

	/**
	 * Prints the status panel.
	 */
	private function render_status(): void {
		$icons = array(
			Diagnostics::GOOD    => array( 'yes-alt', __( 'OK', 'backplane' ) ),
			Diagnostics::INFO    => array( 'info', __( 'Info', 'backplane' ) ),
			Diagnostics::WARNING => array( 'warning', __( 'Check', 'backplane' ) ),
			Diagnostics::ERROR   => array( 'dismiss', __( 'Problem', 'backplane' ) ),
		);

		printf( '<h2>%s</h2>', esc_html__( 'Status', 'backplane' ) );
		printf( '<p>%s</p>', esc_html__( 'What Backplane prints on this site\'s front end right now, and why.', 'backplane' ) );
		echo '<table class="widefat striped backplane-status"><tbody>';
		foreach ( $this->diagnostics->checks() as $check ) {
			list( $icon, $word ) = $icons[ $check['status'] ] ?? $icons[ Diagnostics::INFO ];
			printf(
				'<tr class="backplane-status-%1$s"><th scope="row">%2$s</th><td><span class="dashicons dashicons-%3$s" aria-hidden="true"></span> <span class="screen-reader-text">%4$s:</span> %5$s%6$s</td></tr>',
				esc_attr( $check['status'] ),
				esc_html( $check['label'] ),
				esc_attr( $icon ),
				esc_html( $word ),
				esc_html( $check['value'] ),
				'' !== $check['note'] ? '<p class="description">' . esc_html( $check['note'] ) . '</p>' : ''
			);
		}
		echo '</tbody></table>';
	}
}
