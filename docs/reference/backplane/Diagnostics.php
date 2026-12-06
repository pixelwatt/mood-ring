<?php
/**
 * Diagnostics shared by the status panel, Site Health and admin notices.
 *
 * @package Backplane
 */

declare( strict_types=1 );

namespace Backplane\Admin;

use Backplane\Consent\ConsentMode;
use Backplane\Environment;
use Backplane\Integrations\Complianz;
use Backplane\Output\ContextBuilder;
use Backplane\Registry;
use Backplane\Settings;

/**
 * Answers one question: what will Backplane print on this site's front
 * end right now, and why?
 */
final class Diagnostics {

	public const GOOD    = 'good';
	public const INFO    = 'info';
	public const WARNING = 'warning';
	public const ERROR   = 'error';

	/**
	 * Sets up the service.
	 *
	 * @param Registry    $registry    Option set registry.
	 * @param Settings    $settings    Settings service.
	 * @param Environment $environment Output decision.
	 * @param ConsentMode $consent     Consent configuration.
	 */
	public function __construct(
		private Registry $registry,
		private Settings $settings,
		private Environment $environment,
		private ConsentMode $consent
	) {}

	/**
	 * Every status row.
	 *
	 * @return array<string,array{label:string,value:string,status:string,note:string}>
	 */
	public function checks(): array {
		return array(
			'output'    => $this->check_output(),
			'tag_ids'   => $this->check_tag_ids(),
			'hosts'     => $this->check_hosts(),
			'adapter'   => $this->check_adapter(),
			'complianz' => $this->check_complianz(),
			'plugins'   => $this->check_other_plugins(),
			'sets'      => $this->check_sets(),
			'context'   => $this->check_context(),
		);
	}

	/**
	 * Rows at error level: configurations that will produce wrong data.
	 *
	 * @return array<string,array{label:string,value:string,status:string,note:string}>
	 */
	public function errors(): array {
		return array_filter( $this->checks(), static fn( array $check ): bool => self::ERROR === $check['status'] );
	}

	/**
	 * Other active plugins that add Google tags.
	 *
	 * @return array<int,string> Plugin names.
	 */
	public function conflicting_plugins(): array {
		/**
		 * Filters the plugins Backplane treats as also adding Google tags.
		 * Each key is a name; each value is a constant, function or class
		 * that exists when the plugin is active.
		 *
		 * @param array<string,string> $plugins Name to marker.
		 */
		$known = apply_filters(
			'backplane_conflicting_plugins',
			array(
				'Site Kit by Google'               => 'GOOGLESITEKIT_VERSION',
				'GTM4WP'                           => 'GTM4WP_VERSION',
				'MonsterInsights'                  => 'MONSTERINSIGHTS_VERSION',
				'ExactMetrics'                     => 'EXACTMETRICS_VERSION',
				'Google Analytics for WooCommerce' => 'WC_GOOGLE_ANALYTICS_INTEGRATION_VERSION',
			)
		);

		$active = array();
		foreach ( (array) $known as $name => $marker ) {
			if ( is_string( $marker ) && ( defined( $marker ) || function_exists( $marker ) || class_exists( $marker ) ) ) {
				$active[] = (string) $name;
			}
		}

		// Rank Math adds a Google tag only when its "Install analytics code" option is on.
		$rank_math = get_option( 'rank_math_google_analytic_options' );
		if ( defined( 'RANK_MATH_VERSION' ) && is_array( $rank_math ) && ! empty( $rank_math['install_code'] ) ) {
			$active[] = 'Rank Math (Install analytics code)';
		}

		return $active;
	}

	/**
	 * The output decision row.
	 *
	 * @return array{label:string,value:string,status:string,note:string}
	 */
	private function check_output(): array {
		$decision = $this->environment->site_decision();
		return self::row(
			__( 'Output decision', 'backplane' ),
			$decision['output'] ? __( 'Tags print for visitors', 'backplane' ) : __( 'Tags do not print', 'backplane' ),
			$decision['output'] ? self::GOOD : self::WARNING,
			$decision['detail']
		);
	}

	/**
	 * The tag IDs row.
	 *
	 * @return array{label:string,value:string,status:string,note:string}
	 */
	private function check_tag_ids(): array {
		$ids   = $this->environment->tag_ids();
		$mode  = $this->environment->mode();
		$parts = array();
		$notes = array();

		$sources = array(
			'constant' => __( 'constant', 'backplane' ),
			'site'     => __( 'site setting', 'backplane' ),
			'network'  => __( 'network default', 'backplane' ),
			'default'  => __( 'not set', 'backplane' ),
		);

		if ( 'gtag' !== $mode ) {
			$raw     = (string) $this->settings->get( 'core/tags', 'gtm_id', '' );
			$parts[] = sprintf( 'GTM: %s (%s)', '' !== $ids['gtm'] ? $ids['gtm'] : '—', $sources[ $this->settings->source( 'core/tags', 'gtm_id' ) ] );
			if ( '' !== $raw && '' === $ids['gtm'] ) {
				$notes[] = __( 'The stored GTM container ID is not valid and will not be printed.', 'backplane' );
			}
		}
		if ( 'gtm' !== $mode ) {
			$raw     = (string) $this->settings->get( 'core/tags', 'ga4_id', '' );
			$parts[] = sprintf( 'Google tag: %s (%s)', $ids['gtag'] ? implode( ', ', $ids['gtag'] ) : '—', $sources[ $this->settings->source( 'core/tags', 'ga4_id' ) ] );
			if ( '' !== $raw && ! $ids['gtag'] ) {
				$notes[] = __( 'The stored Google tag ID is not valid and will not be printed.', 'backplane' );
			}
		}

		$status = $notes ? self::ERROR : self::GOOD;
		if ( 'both' === $mode ) {
			$notes[] = __( '"Both" mode is on. If the container also holds a GA4 tag for this ID, page views are counted twice.', 'backplane' );
			$status  = self::ERROR === $status ? $status : self::WARNING;
		}

		return self::row( __( 'Tag IDs', 'backplane' ), implode( ' · ', $parts ), $status, implode( ' ', $notes ) );
	}

	/**
	 * The production hosts row.
	 *
	 * @return array{label:string,value:string,status:string,note:string}
	 */
	private function check_hosts(): array {
		$hosts = $this->environment->production_hosts();
		$host  = $this->environment->request_host();

		if ( ! $hosts ) {
			return self::row(
				__( 'Production hosts', 'backplane' ),
				__( 'None set', 'backplane' ),
				self::WARNING,
				/* translators: 1: hostname, 2: environment type */
				sprintf( __( 'This host is %1$s and the environment type is "%2$s". Without a hosts list, a copy of this database on another host prints the same tags whenever its environment type reads "production", which is WordPress\'s fallback.', 'backplane' ), $host, wp_get_environment_type() )
			);
		}

		return self::row(
			__( 'Production hosts', 'backplane' ),
			implode( ', ', $hosts ),
			self::GOOD,
			/* translators: %s: hostname */
			sprintf( __( 'This host is %s.', 'backplane' ), $host )
		);
	}

	/**
	 * The consent adapter row.
	 *
	 * @return array{label:string,value:string,status:string,note:string}
	 */
	private function check_adapter(): array {
		$adapter = $this->consent->adapter();
		$version = $adapter->version();
		$value   = $adapter->label() . ( '' !== $version ? ' ' . $version : '' );
		$mode    = 'basic' === $this->consent->mode() ? __( 'basic mode', 'backplane' ) : __( 'advanced mode', 'backplane' );

		if ( 'none' === $adapter->id() ) {
			$granted = 'denied' !== $this->settings->get( 'core/consent', 'no_cmp_behavior', 'granted' );
			return self::row(
				__( 'Consent source', 'backplane' ),
				$value,
				self::WARNING,
				$granted
					? __( 'No consent plugin was detected, so every Consent Mode signal is granted for every visitor.', 'backplane' )
					: __( 'No consent plugin was detected, so every Consent Mode signal stays denied.', 'backplane' )
			);
		}

		return self::row(
			__( 'Consent source', 'backplane' ),
			$value . ' · ' . $mode,
			self::GOOD,
			'' === $adapter->cookie_prefix()
				? __( 'The cookie prefix could not be read, so a stored choice applies a moment later, once the consent plugin has loaded.', 'backplane' )
				: ''
		);
	}

	/**
	 * The Complianz configuration row.
	 *
	 * @return array{label:string,value:string,status:string,note:string}
	 */
	private function check_complianz(): array {
		$label  = __( 'Complianz configuration', 'backplane' );
		$config = Complianz::configuration();

		if ( null === $config ) {
			return self::row( $label, __( 'Complianz is not active', 'backplane' ), self::INFO, '' );
		}
		if ( $config['consent_mode'] ) {
			return self::row(
				$label,
				__( 'Conflict: Complianz is running Consent Mode', 'backplane' ),
				self::ERROR,
				__( 'Both plugins would send consent defaults and load Google tags. In Complianz → Wizard → Consent → Statistics, answer "No" to "Do you want Complianz to add … to your website?".', 'backplane' )
			);
		}
		if ( $config['adds_tag'] ) {
			return self::row(
				$label,
				__( 'Conflict: Complianz is set to add the Google tag', 'backplane' ),
				self::ERROR,
				__( 'Both plugins would load Google tags. In Complianz → Wizard → Consent → Statistics, answer "No" to "Do you want Complianz to add … to your website?".', 'backplane' )
			);
		}
		if ( ! $config['declared'] ) {
			return self::row(
				$label,
				__( 'Google statistics are not declared', 'backplane' ),
				self::WARNING,
				__( 'Tell Complianz the site uses Google Analytics or Google Tag Manager (Wizard → Consent → Statistics), and that Complianz should not add it, so the cookie policy lists Google\'s cookies.', 'backplane' )
			);
		}
		return self::row( $label, __( 'Google statistics declared; Complianz adds no tag', 'backplane' ), self::GOOD, '' );
	}

	/**
	 * The other tag plugins row.
	 *
	 * @return array{label:string,value:string,status:string,note:string}
	 */
	private function check_other_plugins(): array {
		$active = $this->conflicting_plugins();
		if ( ! $active ) {
			return self::row( __( 'Other tag plugins', 'backplane' ), __( 'None detected', 'backplane' ), self::GOOD, '' );
		}
		return self::row(
			__( 'Other tag plugins', 'backplane' ),
			implode( ', ', $active ),
			self::WARNING,
			__( 'These can add their own Google tags. Make sure only one plugin loads each container or tag ID.', 'backplane' )
		);
	}

	/**
	 * The registered sets row.
	 *
	 * @return array{label:string,value:string,status:string,note:string}
	 */
	private function check_sets(): array {
		$lines = array();
		foreach ( $this->registry->all() as $set ) {
			$lines[] = sprintf( '%s (%s, %d)', $set->id, $set->consent, count( $set->fields ) );
		}

		$notes = array();
		foreach ( $this->registry->rejected() as $id => $reason ) {
			/* translators: 1: set ID, 2: reason */
			$notes[] = sprintf( __( 'Rejected "%1$s": %2$s', 'backplane' ), $id, $reason );
		}
		$errors = get_transient( ContextBuilder::ERRORS_TRANSIENT );
		if ( is_array( $errors ) ) {
			foreach ( $errors as $id => $message ) {
				/* translators: 1: set ID, 2: error message */
				$notes[] = sprintf( __( 'Context callback of "%1$s" failed: %2$s', 'backplane' ), (string) $id, is_scalar( $message ) ? (string) $message : '' );
			}
		}

		return self::row(
			__( 'Registered sets', 'backplane' ),
			implode( ', ', $lines ),
			$notes ? self::WARNING : self::GOOD,
			implode( ' ', $notes )
		);
	}

	/**
	 * The context payload row.
	 *
	 * @return array{label:string,value:string,status:string,note:string}
	 */
	private function check_context(): array {
		$record = get_transient( ContextBuilder::SIZE_TRANSIENT );
		if ( ! is_array( $record ) || empty( $record['size'] ) ) {
			return self::row(
				__( 'Context payload', 'backplane' ),
				__( 'No oversized payload in the last day', 'backplane' ),
				self::GOOD,
				''
			);
		}

		$dropped = isset( $record['dropped'] ) && is_array( $record['dropped'] ) ? array_map( 'strval', $record['dropped'] ) : array();
		return self::row(
			__( 'Context payload', 'backplane' ),
			(string) size_format( (int) $record['size'], 1 ),
			self::WARNING,
			$dropped
				/* translators: %s: list of set IDs */
				? sprintf( __( 'A page went over the 8 KB cap. These sets were left out of it: %s.', 'backplane' ), implode( ', ', $dropped ) )
				: __( 'A page came close to the 8 KB cap.', 'backplane' )
		);
	}

	/**
	 * Builds a row.
	 *
	 * @param string $label  Row label.
	 * @param string $value  What is shown.
	 * @param string $status One of the status constants.
	 * @param string $note   Explanation or fix.
	 * @return array{label:string,value:string,status:string,note:string}
	 */
	private static function row( string $label, string $value, string $status, string $note ): array {
		return array(
			'label'  => $label,
			'value'  => $value,
			'status' => $status,
			'note'   => $note,
		);
	}
}
