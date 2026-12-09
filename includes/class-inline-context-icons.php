<?php
/**
 * Category icon handling for the Inline Context plugin.
 *
 * Icons are stored as a single string in the `icon_closed` / `icon_open` term
 * meta, and that string says which kind of icon it is:
 *
 *   dashicons-book          a Dashicons font glyph (what every install has today)
 *   inline-context/document one of this plugin's curated SVGs
 *   core/external           an icon from WordPress core's registry
 *
 * Anything containing a slash is an SVG icon; anything starting `dashicons-`
 * is a font glyph. Nothing has to be migrated on upgrade, a site can hold both
 * kinds at once, and an author moves a category over when they choose to.
 *
 * The Dashicons path cannot be removed while the plugin supports WordPress
 * 6.0: the icon registry arrived in 7.1.
 *
 * @package InlineContext
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Inline_Context_Icons
 */
class Inline_Context_Icons {

	/**
	 * Collection slug this plugin registers its icons under.
	 *
	 * Core reserves the `core` collection for itself and asks third-party code
	 * to register its own, so these are addressed as `inline-context/<name>`.
	 */
	const COLLECTION = 'inline-context';

	/**
	 * Curated icons, keyed by short name.
	 *
	 * @var array|null
	 */
	private static $icons = null;

	/**
	 * Best replacement for each Dashicon the plugin has shipped or suggested.
	 *
	 * Used by the opt-in converter and to hint in the picker. Deliberately not
	 * applied automatically: the icon field is free text, so an install may
	 * hold any of the 300+ Dashicons, and silently swapping one for an
	 * approximation changes a choice the author made.
	 *
	 * @var array
	 */
	const LEGACY_MAP = array(
		'dashicons-info'           => 'info',
		'dashicons-info-outline'   => 'info',
		'dashicons-lightbulb'      => 'tip',
		'dashicons-external'       => 'external',
		'dashicons-admin-links'    => 'link',
		'dashicons-admin-page'     => 'document',
		'dashicons-book'           => 'document',
		'dashicons-book-alt'       => 'document',
		'dashicons-format-quote'   => 'quote',
		'dashicons-editor-quote'   => 'quote',
		'dashicons-warning'        => 'caution',
		'dashicons-editor-help'    => 'help',
		'dashicons-star-filled'    => 'star',
		'dashicons-tag'            => 'tag',
		'dashicons-admin-users'    => 'person',
		'dashicons-admin-comments' => 'comment',
	);

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'init', array( __CLASS__, 'register_icons' ) );
	}

	/**
	 * Whether this WordPress can render registry icons.
	 *
	 * @return bool True on WordPress 7.1 and later.
	 */
	public static function supports_svg() {
		return function_exists( 'wp_register_icon' ) && function_exists( 'wp_register_icon_collection' );
	}

	/**
	 * The admin menu icon for the Notes post type.
	 *
	 * WordPress 7.2 draws admin menu icons as inline SVG and accepts a
	 * registered icon name as `menu_icon`, so the menu can show the same
	 * glyph as the category picker. Earlier versions understand only
	 * Dashicons there. An unregistered name draws nothing and raises a
	 * notice, so the name is used only where this class registers it.
	 *
	 * @return string Registered icon name on 7.2+, otherwise a Dashicons class.
	 */
	public static function menu_icon() {
		if ( self::supports_svg() && function_exists( 'wp_is_valid_icon_name' ) ) {
			return self::COLLECTION . '/info';
		}
		return 'dashicons-info';
	}

	/**
	 * The curated icon set.
	 *
	 * @return array Icons keyed by short name, each with `label` and `svg`.
	 */
	public static function get_curated() {
		if ( null === self::$icons ) {
			self::$icons = require __DIR__ . '/icons.php';
		}
		return self::$icons;
	}

	/**
	 * Register the collection and its icons with core.
	 *
	 * No-op before WordPress 7.1, where the plugin keeps using Dashicons.
	 */
	public static function register_icons() {
		if ( ! self::supports_svg() ) {
			return;
		}

		// Core warns when a collection is registered twice, exactly as it does
		// for icons, so check before registering either.
		$collections = class_exists( 'WP_Icon_Collections_Registry' )
			? WP_Icon_Collections_Registry::get_instance()
			: null;

		if ( ! $collections || ! $collections->is_registered( self::COLLECTION ) ) {
			wp_register_icon_collection(
				self::COLLECTION,
				array( 'label' => __( 'Inline Context', 'inline-context' ) )
			);
		}

		$registry = class_exists( 'WP_Icons_Registry' ) ? WP_Icons_Registry::get_instance() : null;

		foreach ( self::get_curated() as $name => $icon ) {
			$icon_name = self::COLLECTION . '/' . $name;

			// Registering twice makes core emit an "already registered"
			// notice. Anything may run init more than once - another plugin,
			// a test, a late hook - so check first rather than rely on being
			// called exactly once.
			if ( $registry && $registry->is_registered( $icon_name ) ) {
				continue;
			}

			wp_register_icon(
				$icon_name,
				array(
					'label'   => $icon['label'],
					'content' => $icon['svg'],
				)
			);
		}
	}

	/**
	 * Whether a stored value refers to an SVG icon rather than a font glyph.
	 *
	 * @param string $value Stored icon value.
	 * @return bool True when the value names a registry icon.
	 */
	public static function is_svg_value( $value ) {
		return is_string( $value ) && false !== strpos( $value, '/' );
	}

	/**
	 * Resolve a stored value into something renderable.
	 *
	 * Falls back to the Dashicons glyph whenever the SVG cannot be produced -
	 * an older WordPress, an icon that is not registered, a value naming a
	 * collection this plugin does not ship - so a category always renders
	 * something rather than nothing.
	 *
	 * @param string $value Stored icon value.
	 * @return array {
	 *     @type string $type  Either 'svg' or 'dashicons'.
	 *     @type string $svg   SVG markup, when type is 'svg'.
	 *     @type string $class Dashicons class, when type is 'dashicons'.
	 * }
	 */
	public static function resolve( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';

		if ( self::is_svg_value( $value ) ) {
			list( $collection, $name ) = array_pad( explode( '/', $value, 2 ), 2, '' );

			if ( self::COLLECTION === $collection ) {
				$curated = self::get_curated();
				if ( isset( $curated[ $name ] ) ) {
					return array(
						'type' => 'svg',
						'svg'  => $curated[ $name ]['svg'],
					);
				}
			} elseif ( self::supports_svg() && class_exists( 'WP_Icons_Registry' ) ) {
				$icon = WP_Icons_Registry::get_instance()->get_registered_icon( $value );
				if ( $icon && ! empty( $icon['content'] ) ) {
					return array(
						'type' => 'svg',
						'svg'  => $icon['content'],
					);
				}
			}

			// Named an SVG icon we cannot produce; fall through to a glyph.
			return array(
				'type'  => 'dashicons',
				'class' => 'dashicons-info',
			);
		}

		return array(
			'type'  => 'dashicons',
			'class' => '' !== $value ? $value : 'dashicons-info',
		);
	}

	/**
	 * The icon a new category should start with.
	 *
	 * On WordPress 7.1 there is no reason to hand someone a font glyph they
	 * will then be offered a conversion out of.
	 *
	 * @param string $state Either 'closed' or 'open'.
	 * @return string Icon value.
	 */
	public static function default_value( $state = 'closed' ) {
		$dashicon = 'open' === $state ? 'dashicons-info-outline' : 'dashicons-info';

		if ( self::supports_svg() ) {
			$svg = self::suggest_replacement( $dashicon );
			if ( $svg ) {
				return $svg;
			}
		}

		return $dashicon;
	}

	/**
	 * Whether any category still needs the Dashicons font.
	 *
	 * Checks what each category actually resolves to rather than what is
	 * stored: a category with no icon set falls back to a glyph, and a value
	 * naming an SVG that cannot be produced does too.
	 *
	 * @param array|null $categories Categories from Inline_Context_Utils, or null to fetch.
	 * @return bool True when at least one icon is drawn with the font.
	 */
	public static function needs_dashicons_font( $categories = null ) {
		if ( null === $categories ) {
			$categories = Inline_Context_Utils::get_categories();
		}

		foreach ( $categories as $category ) {
			foreach ( array( 'closed', 'open' ) as $state ) {
				$type = $category['icons'][ $state ]['type'] ?? 'dashicons';
				if ( 'dashicons' === $type ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The icon meta keys a category holds.
	 */
	const META_KEYS = array( 'icon_closed', 'icon_open' );

	/**
	 * Work out what switching every category to SVG icons would do.
	 *
	 * A category is only offered for conversion when every icon it holds has a
	 * genuine equivalent. Converting one field and leaving the other on a font
	 * glyph would give a category two icons of different weight, and
	 * approximating the unmapped one would change a choice somebody made.
	 *
	 * @return array {
	 *     @type array $convertible Term ID => name and the meta changes to apply.
	 *     @type array $blocked     Term ID => name and the values with no equivalent.
	 *     @type array $done        Term ID => name, already entirely on SVG.
	 * }
	 */
	public static function plan_conversion() {
		$plan = array(
			'convertible' => array(),
			'blocked'     => array(),
			'done'        => array(),
		);

		$terms = get_terms(
			array(
				'taxonomy'   => 'inline_context_category',
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $terms ) ) {
			return $plan;
		}

		foreach ( $terms as $term ) {
			$changes = array();
			$blocked = array();
			$svg     = 0;
			$total   = 0;

			foreach ( self::META_KEYS as $key ) {
				$value = get_term_meta( $term->term_id, $key, true );
				if ( ! $value ) {
					continue;
				}
				++$total;

				if ( self::is_svg_value( $value ) ) {
					++$svg;
					continue;
				}

				$suggested = self::suggest_replacement( $value );
				if ( $suggested ) {
					$changes[ $key ] = $suggested;
				} else {
					$blocked[] = $value;
				}
			}

			if ( $total && $svg === $total ) {
				$plan['done'][ $term->term_id ] = $term->name;
				continue;
			}

			if ( $blocked ) {
				$plan['blocked'][ $term->term_id ] = array(
					'name'   => $term->name,
					'values' => array_values( array_unique( $blocked ) ),
				);
				continue;
			}

			if ( $changes ) {
				$plan['convertible'][ $term->term_id ] = array(
					'name'    => $term->name,
					'changes' => $changes,
				);
			}
		}

		return $plan;
	}

	/**
	 * Apply a conversion plan.
	 *
	 * Only the categories the plan marks convertible are touched; blocked ones
	 * are left exactly as they are.
	 *
	 * @param array $plan Plan from plan_conversion().
	 * @return int Number of categories changed.
	 */
	public static function apply_conversion( $plan ) {
		$changed = 0;

		foreach ( $plan['convertible'] as $term_id => $entry ) {
			foreach ( $entry['changes'] as $key => $value ) {
				update_term_meta( (int) $term_id, $key, $value );
			}
			++$changed;
		}

		return $changed;
	}

	/**
	 * Markup for one icon, whichever kind it is.
	 *
	 * Admin surfaces should use this rather than assembling a Dashicons span
	 * themselves: the term list column did, and so rendered an empty box for
	 * every category that had moved to an SVG icon.
	 *
	 * @param string $value Stored icon value.
	 * @param array  $args  Optional. {
	 *     Display options.
	 *
	 *     @type string $color Colour applied to the icon. Default ''.
	 *     @type int    $size  Pixel size. Default 20.
	 * }
	 * @return string Escaped markup, safe to echo.
	 */
	public static function render( $value, $args = array() ) {
		$args  = wp_parse_args(
			$args,
			array(
				'color' => '',
				'size'  => 20,
			)
		);
		$size  = absint( $args['size'] );
		$color = $args['color'] ? sprintf( 'color:%s;', sanitize_hex_color( $args['color'] ) ) : '';

		$resolved = self::resolve( $value );

		if ( 'svg' === $resolved['type'] ) {
			// Carry fill and size on the element itself. This markup is used in
			// admin screens that do not load the frontend stylesheet, and
			// without fill="currentColor" the paths default to black and the
			// category colour is silently ignored.
			$svg = preg_replace(
				'/^<svg /',
				sprintf( '<svg fill="currentColor" width="%d" height="%d" aria-hidden="true" focusable="false" ', $size, $size ),
				$resolved['svg'],
				1
			);

			return sprintf(
				'<span class="inline-context-icon is-svg" style="%sdisplay:inline-block;line-height:0;vertical-align:middle">%s</span>',
				esc_attr( $color ),
				wp_kses( $svg, self::allowed_svg_tags() )
			);
		}

		return sprintf(
			'<span class="dashicons %s" style="%sfont-size:%dpx;width:%dpx;height:%dpx;vertical-align:middle"></span>',
			esc_attr( $resolved['class'] ),
			esc_attr( $color ),
			$size,
			$size,
			$size
		);
	}

	/**
	 * Sanitise a submitted icon value.
	 *
	 * Icon values are either `dashicons-something` or `collection/name`, so the
	 * field has a narrow shape and anything else is a mistake. Storing junk is
	 * not merely untidy: the frontend passes a font-glyph value to
	 * classList.add(), which throws on a value containing whitespace and would
	 * take the whole icon pass down with it.
	 *
	 * @param string $value Raw submitted value.
	 * @return string The value when it has a valid shape, otherwise ''.
	 */
	public static function sanitize_value( $value ) {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';

		if ( '' === $value ) {
			return '';
		}

		return preg_match( '#^[a-z0-9_-]+(/[a-z0-9_-]+)?$#', $value ) ? $value : '';
	}

	/**
	 * Tags allowed when printing icon SVG through wp_kses().
	 *
	 * The markup comes from this plugin's own generated file, never from user
	 * input, but it is still passed through wp_kses so that output escaping is
	 * uniform and a future editable-icon feature cannot quietly become an
	 * injection point.
	 *
	 * @return array Allowed tags and attributes.
	 */
	public static function allowed_svg_tags() {
		$shared = array(
			'fill'         => true,
			'fill-rule'    => true,
			'clip-rule'    => true,
			'stroke'       => true,
			'stroke-width' => true,
			'opacity'      => true,
		);

		return array(
			'svg'    => array(
				'xmlns'       => true,
				'viewbox'     => true,
				'width'       => true,
				'height'      => true,
				'fill'        => true,
				'aria-hidden' => true,
				'focusable'   => true,
				'role'        => true,
				'class'       => true,
			),
			'path'   => array_merge( $shared, array( 'd' => true ) ),
			'g'      => $shared,
			'circle' => array_merge(
				$shared,
				array(
					'cx' => true,
					'cy' => true,
					'r'  => true,
				)
			),
			'rect'   => array_merge(
				$shared,
				array(
					'x'      => true,
					'y'      => true,
					'width'  => true,
					'height' => true,
					'rx'     => true,
				)
			),
		);
	}

	/**
	 * The curated icon that best replaces a given Dashicon, if any.
	 *
	 * @param string $dashicon Dashicons class, e.g. `dashicons-book`.
	 * @return string|null Value such as `inline-context/document`, or null when
	 *                     there is no sensible equivalent to offer.
	 */
	public static function suggest_replacement( $dashicon ) {
		$dashicon = is_string( $dashicon ) ? trim( $dashicon ) : '';
		if ( ! isset( self::LEGACY_MAP[ $dashicon ] ) ) {
			return null;
		}
		return self::COLLECTION . '/' . self::LEGACY_MAP[ $dashicon ];
	}
}
