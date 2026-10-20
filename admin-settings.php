<?php
/**
 * Admin Settings Page for Inline Context
 *
 * @package InlineContext
 */

defined( 'ABSPATH' ) || exit;

// Only load admin UI functions in WordPress admin.
if ( ! is_admin() ) {
	return;
}

/**
 * Report how category icons are drawn, and offer the switch to SVG.
 *
 * The offer also appears on the Note Categories screen, but only when
 * something is convertible, and only to someone who happens to open it. This
 * is the place a person looks when they go searching for the setting on
 * purpose, so it states the position either way rather than staying silent.
 */
function inline_context_render_icon_format_row() {
	if ( ! Inline_Context_Icons::supports_svg() ) {
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'Category icons are drawn with the Dashicons font. WordPress 7.1 or later can draw them as SVG instead.', 'inline-context' )
		);
		return;
	}

	$plan        = Inline_Context_Icons::plan_conversion();
	$convertible = count( $plan['convertible'] );
	$blocked     = count( $plan['blocked'] );
	$done        = count( $plan['done'] );

	echo '<p>';
	if ( $done && ! $convertible && ! $blocked ) {
		esc_html_e( 'Every category uses SVG icons.', 'inline-context' );
	} else {
		printf(
			/* translators: 1: categories on SVG, 2: categories on Dashicons. */
			esc_html__( '%1$d using SVG, %2$d using the Dashicons font.', 'inline-context' ),
			(int) $done,
			(int) ( $convertible + $blocked )
		);
	}
	echo '</p>';

	if ( $convertible ) {
		printf(
			'<p><a class="button" href="%1$s">%2$s</a></p>',
			esc_url(
				wp_nonce_url(
					admin_url( 'admin-post.php?action=inline_context_convert_icons' ),
					'inline_context_convert_icons'
				)
			),
			esc_html(
				sprintf(
					/* translators: %d: number of categories. */
					_n(
						'Switch %d category to SVG icons',
						'Switch %d categories to SVG icons',
						$convertible,
						'inline-context'
					),
					$convertible
				)
			)
		);
	}

	if ( $blocked ) {
		printf(
			'<p class="description">%s</p>',
			esc_html(
				sprintf(
					/* translators: %d: number of categories. */
					_n(
						'%d category uses an icon with no equivalent in the curated set, and keeps its Dashicon. Choose a replacement on its own screen if you want to move it over.',
						'%d categories use icons with no equivalent in the curated set, and keep their Dashicons. Choose replacements on their own screens if you want to move them over.',
						$blocked,
						'inline-context'
					),
					$blocked
				)
			)
		);
	}

	printf(
		'<p class="description"><a href="%1$s">%2$s</a></p>',
		esc_url( admin_url( 'edit-tags.php?taxonomy=inline_context_category&post_type=inline_context_note' ) ),
		esc_html__( 'Manage note categories', 'inline-context' )
	);
}

/**
 * Export plugin settings as JSON file
 */
function inline_context_export_settings() {
	// Get all plugin options.
	$settings = array(
		'version'                          => '1.0',
		'inline_context_display_mode'      => get_option( 'inline_context_display_mode', 'inline' ),
		'inline_context_tooltip_hover'     => get_option( 'inline_context_tooltip_hover', false ),
		'inline_context_enable_animations' => get_option( 'inline_context_enable_animations', true ),
		'inline_context_search_highlight'  => get_option( 'inline_context_search_highlight', true ),
		'inline_context_link_style'        => get_option( 'inline_context_link_style', 'text' ),
		'inline_context_icon_placement'    => get_option( 'inline_context_icon_placement', 'middle' ),
		'inline_context_allow_images'      => get_option( 'inline_context_allow_images', true ),
		'inline_context_css_variables'     => get_option( 'inline_context_css_variables', inline_context_get_default_css_variables() ),
		'inline_context_active_preset'     => get_option( 'inline_context_active_preset', 'modern-blue' ),
		'export_date'                      => gmdate( 'Y-m-d H:i:s' ),
		'export_site'                      => get_bloginfo( 'name' ),
	);

	// Create filename.
	$filename = 'inline-context-settings-' . gmdate( 'Y-m-d-His' ) . '.json';

	// Send headers for download.
	header( 'Content-Type: application/json' );
	header( 'Content-Disposition: attachment; filename=' . $filename );
	header( 'Cache-Control: no-cache, must-revalidate' );
	header( 'Expires: 0' );

	// Output JSON.
	echo wp_json_encode( $settings, JSON_PRETTY_PRINT );
	exit;
}

/**
 * Import plugin settings from JSON file
 *
 * @param string $file_path Path to the uploaded file.
 * @return true|WP_Error True on success, WP_Error on failure.
 */
function inline_context_import_settings( $file_path ) {
	// Check if file exists.
	if ( ! file_exists( $file_path ) ) {
		return new WP_Error( 'file_not_found', __( 'Import file not found.', 'inline-context' ) );
	}

	// Read file contents.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading uploaded file.
	$json_content = file_get_contents( $file_path );

	if ( false === $json_content ) {
		return new WP_Error( 'read_error', __( 'Could not read import file.', 'inline-context' ) );
	}

	// Decode JSON.
	$settings = json_decode( $json_content, true );

	if ( null === $settings || ! is_array( $settings ) ) {
		return new WP_Error( 'invalid_json', __( 'Invalid JSON format in import file.', 'inline-context' ) );
	}

	// Verify it's an Inline Context settings file.
	if ( ! isset( $settings['version'] ) ) {
		return new WP_Error( 'invalid_format', __( 'This does not appear to be a valid Inline Context settings file.', 'inline-context' ) );
	}

	// Import settings.
	$imported_count = 0;

	// Map of option names to sanitize callbacks.
	$options_map = array(
		'inline_context_display_mode'      => 'inline_context_sanitize_display_mode',
		'inline_context_tooltip_hover'     => 'rest_sanitize_boolean',
		'inline_context_enable_animations' => 'rest_sanitize_boolean',
		'inline_context_search_highlight'  => 'rest_sanitize_boolean',
		'inline_context_link_style'        => 'inline_context_sanitize_link_style',
		'inline_context_icon_placement'    => 'inline_context_sanitize_icon_placement',
		'inline_context_allow_images'      => 'rest_sanitize_boolean',
		'inline_context_css_variables'     => 'inline_context_sanitize_css_variables',
		'inline_context_active_preset'     => 'sanitize_key',
	);

	foreach ( $options_map as $option_name => $sanitize_callback ) {
		if ( isset( $settings[ $option_name ] ) ) {
			$sanitized_value = call_user_func( $sanitize_callback, $settings[ $option_name ] );
			update_option( $option_name, $sanitized_value );
			++$imported_count;
		}
	}

	if ( 0 === $imported_count ) {
		return new WP_Error( 'no_settings', __( 'No valid settings found in import file.', 'inline-context' ) );
	}

	return true;
}

/**
 * Register settings page
 */
function inline_context_add_settings_page() {
	add_options_page(
		__( 'Inline Context Settings', 'inline-context' ),
		__( 'Inline Context', 'inline-context' ),
		'manage_options',
		'inline-context-settings',
		'inline_context_render_settings_page'
	);
}
add_action( 'admin_menu', 'inline_context_add_settings_page' );

/**
 * Handle export/import actions early, before any HTML output
 */
function inline_context_handle_export_import() {
	// Only run on our settings page.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below for each action.
	if ( ! isset( $_GET['page'] ) || 'inline-context-settings' !== $_GET['page'] ) {
		return;
	}

	// Handle export action.
	if ( isset( $_POST['inline_context_export_settings'] ) ) {
		check_admin_referer( 'inline_context_export_settings' );
		inline_context_export_settings();
		exit; // This is in inline_context_export_settings() but be explicit.
	}

	// Handle import action.
	if ( isset( $_POST['inline_context_import_settings'] ) && isset( $_FILES['inline_context_import_file'] ) ) {
		check_admin_referer( 'inline_context_import_settings' );

		if ( empty( $_FILES['inline_context_import_file']['tmp_name'] ) ) {
			add_settings_error(
				'inline_context_messages',
				'inline_context_import_error',
				__( 'Please select a file to import.', 'inline-context' ),
				'error'
			);
		} else {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File path sanitized by WordPress core.
			$tmp_file = wp_unslash( $_FILES['inline_context_import_file']['tmp_name'] );
			$result   = inline_context_import_settings( $tmp_file );

			if ( is_wp_error( $result ) ) {
				add_settings_error(
					'inline_context_messages',
					'inline_context_import_error',
					$result->get_error_message(),
					'error'
				);
			} else {
				add_settings_error(
					'inline_context_messages',
					'inline_context_import_success',
					__( 'Settings imported successfully!', 'inline-context' ),
					'success'
				);
			}
		}
	}
}
add_action( 'admin_init', 'inline_context_handle_export_import', 5 );

/**
 * Register settings
 */
function inline_context_register_settings() {
	// Register display mode setting.
	register_setting(
		'inline_context_general_settings',
		'inline_context_display_mode',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'inline_context_sanitize_display_mode',
			'default'           => 'inline',
		)
	);

	// Register tooltip hover setting.
	register_setting(
		'inline_context_general_settings',
		'inline_context_tooltip_hover',
		array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		)
	);

	// Register search highlighting setting.
	register_setting(
		'inline_context_general_settings',
		'inline_context_search_highlight',
		array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => true,
		)
	);

	// Register animation setting.
	register_setting(
		'inline_context_general_settings',
		'inline_context_enable_animations',
		array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => true,
		)
	);

	// Register link style setting.
	register_setting(
		'inline_context_general_settings',
		'inline_context_link_style',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'inline_context_sanitize_link_style',
			'default'           => 'text',
		)
	);

	// Register icon placement setting.
	register_setting(
		'inline_context_general_settings',
		'inline_context_icon_placement',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'inline_context_sanitize_icon_placement',
			'default'           => 'middle',
		)
	);

	// Register allow-images setting.
	register_setting(
		'inline_context_general_settings',
		'inline_context_allow_images',
		array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => true,
		)
	);

	// Register CSS variables setting.
	register_setting(
		'inline_context_general_settings',
		'inline_context_enable_animations',
		array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => true,
		)
	);

	// Register CSS variables setting.
	register_setting(
		'inline_context_styling_settings',
		'inline_context_css_variables',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'inline_context_sanitize_css_variables',
			'default'           => inline_context_get_default_css_variables(),
		)
	);

	// Register uninstall setting.
	register_setting(
		'inline_context_uninstall_settings',
		'inline_context_cleanup_on_uninstall',
		array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		)
	);

	// Styling tab sections.
	// First: Shared settings for both modes.
	add_settings_section(
		'inline_context_link_section',
		__( 'Trigger Link Styling', 'inline-context' ),
		'inline_context_link_section_callback',
		'inline-context-settings-styling'
	);

	add_settings_section(
		'inline_context_pill_section',
		__( 'Pill Style Settings', 'inline-context' ),
		'inline_context_pill_section_callback',
		'inline-context-settings-styling'
	);

	add_settings_section(
		'inline_context_note_section',
		__( 'Note Appearance', 'inline-context' ),
		'inline_context_note_section_callback',
		'inline-context-settings-styling'
	);

	add_settings_section(
		'inline_context_chevron_section',
		__( 'Chevron Icon', 'inline-context' ),
		'inline_context_chevron_section_callback',
		'inline-context-settings-styling'
	);

	// Then: Mode-specific settings.
	add_settings_section(
		'inline_context_inline_section',
		__( 'Inline Mode Specific', 'inline-context' ),
		'inline_context_inline_section_callback',
		'inline-context-settings-styling'
	);

	// Link settings.
	$link_fields = array(
		'link-scroll-margin'      => array(
			'label'       => __( 'Scroll Margin', 'inline-context' ),
			'default'     => '80px',
			'type'        => 'text',
			'description' => __( 'Space from top of screen when jumping to anchor links. Useful for fixed headers.', 'inline-context' ),
		),
		'link-hover-color'        => array(
			'label'       => __( 'Hover Color', 'inline-context' ),
			'default'     => '#2271b1',
			'type'        => 'color',
			'description' => __( 'Text color when hovering over the link.', 'inline-context' ),
		),
		'link-focus-color'        => array(
			'label'       => __( 'Focus Color', 'inline-context' ),
			'default'     => '#2271b1',
			'type'        => 'color',
			'description' => __( 'Text color when the link is focused (keyboard navigation).', 'inline-context' ),
		),
		'link-focus-border-color' => array(
			'label'       => __( 'Focus Border Color', 'inline-context' ),
			'default'     => '#2271b1',
			'type'        => 'color',
			'description' => __( 'Border color of the focus outline (accessibility feature).', 'inline-context' ),
		),
		'link-open-color'         => array(
			'label'       => __( 'Open State Color', 'inline-context' ),
			'default'     => '#2271b1',
			'type'        => 'color',
			'description' => __( 'Text color when the note is currently revealed.', 'inline-context' ),
		),
	);

	foreach ( $link_fields as $key => $field ) {
		add_settings_field(
			'inline_context_' . $key,
			$field['label'],
			'inline_context_render_field',
			'inline-context-settings-styling',
			'inline_context_link_section',
			array(
				'key'         => $key,
				'type'        => $field['type'],
				'default'     => $field['default'],
				'description' => $field['description'] ?? '',
			)
		);
	}

	// Pill style settings (only applicable when pill style is selected).
	$pill_fields = array(
		'pill-border-color'       => array(
			'label'       => __( 'Border Color', 'inline-context' ),
			'default'     => '#d4850a',
			'type'        => 'color',
			'description' => __( 'Color of the border around the link button.', 'inline-context' ),
		),
		'pill-border-width'       => array(
			'label'       => __( 'Border Width', 'inline-context' ),
			'default'     => '1.5px',
			'type'        => 'text',
			'description' => __( 'Thickness of the border. Use 0 for no border.', 'inline-context' ),
		),
		'pill-border-radius'      => array(
			'label'       => __( 'Border Radius', 'inline-context' ),
			'default'     => '0.25rem',
			'type'        => 'text',
			'description' => __( 'Roundness of corners. Higher values create more rounded pills.', 'inline-context' ),
		),
		'pill-padding-y'          => array(
			'label'       => __( 'Vertical Padding', 'inline-context' ),
			'default'     => '2px',
			'type'        => 'text',
			'description' => __( 'Internal spacing at top and bottom of the link button.', 'inline-context' ),
		),
		'pill-padding-x'          => array(
			'label'       => __( 'Horizontal Padding', 'inline-context' ),
			'default'     => '8px',
			'type'        => 'text',
			'description' => __( 'Internal spacing at left and right of the link button.', 'inline-context' ),
		),
		'pill-background'         => array(
			'label'       => __( 'Background Color', 'inline-context' ),
			'default'     => '#FFF4E6',
			'type'        => 'color',
			'description' => __( 'Background color of the link button.', 'inline-context' ),
		),
		'pill-hover-background'   => array(
			'label'       => __( 'Hover Background Color', 'inline-context' ),
			'default'     => 'rgba(212, 133, 10, 0.08)',
			'type'        => 'text',
			'description' => __( 'Background color when hovering. Supports HEX (#FFF0D6), RGB (rgb(255,240,214)), or RGBA with transparency (rgba(212,133,10,0.08)).', 'inline-context' ),
		),
		'pill-hover-border-color' => array(
			'label'       => __( 'Hover Border Color', 'inline-context' ),
			'default'     => '#b87409',
			'type'        => 'color',
			'description' => __( 'Border color when hovering over the link button.', 'inline-context' ),
		),
	);

	foreach ( $pill_fields as $key => $field ) {
		add_settings_field(
			'inline_context_' . $key,
			$field['label'],
			'inline_context_render_field',
			'inline-context-settings-styling',
			'inline_context_pill_section',
			array(
				'key'         => $key,
				'type'        => $field['type'],
				'default'     => $field['default'],
				'description' => $field['description'] ?? '',
			)
		);
	}

	// Note settings (shared between both inline and tooltip modes).
	$note_fields = array(
		'note-padding-y'      => array(
			'label'       => __( 'Vertical Padding', 'inline-context' ),
			'default'     => '12px',
			'type'        => 'text',
			'description' => __( 'Internal spacing at top and bottom of note content.', 'inline-context' ),
		),
		'note-padding-x'      => array(
			'label'       => __( 'Horizontal Padding', 'inline-context' ),
			'default'     => '16px',
			'type'        => 'text',
			'description' => __( 'Internal spacing at left and right of note content.', 'inline-context' ),
		),
		'note-background'     => array(
			'label'       => __( 'Background Color', 'inline-context' ),
			'default'     => '#f9f9f9',
			'type'        => 'color',
			'description' => __( 'Background color of the note block.', 'inline-context' ),
		),
		'note-border-color'   => array(
			'label'       => __( 'Border Color', 'inline-context' ),
			'default'     => '#e0e0e0',
			'type'        => 'color',
			'description' => __( 'Color of the border around the note.', 'inline-context' ),
		),
		'note-radius'         => array(
			'label'       => __( 'Border Radius', 'inline-context' ),
			'default'     => '4px',
			'type'        => 'text',
			'description' => __( 'Roundness of note corners. Use 0px for square corners.', 'inline-context' ),
		),
		'note-shadow'         => array(
			'label'       => __( 'Box Shadow', 'inline-context' ),
			'default'     => '0 2px 4px rgba(0,0,0,0.1)',
			'type'        => 'text',
			'description' => __( 'Drop shadow effect. Use CSS box-shadow format. Tooltips use enhanced shadow.', 'inline-context' ),
		),
		'note-font-size'      => array(
			'label'       => __( 'Font Size', 'inline-context' ),
			'default'     => '0.95em',
			'type'        => 'text',
			'description' => __( 'Text size within the note. Use em or px units.', 'inline-context' ),
		),
		'note-text-color'     => array(
			'label'       => __( 'Text Color', 'inline-context' ),
			'default'     => 'inherit',
			'type'        => 'text',
			'description' => __( 'Color of text within the note. Use color keywords, hex codes, or "inherit" to use the default text color.', 'inline-context' ),
		),
		'note-link-color'     => array(
			'label'       => __( 'Link Color', 'inline-context' ),
			'default'     => '#2271b1',
			'type'        => 'color',
			'description' => __( 'Color of links within the note content.', 'inline-context' ),
		),
		'note-link-underline' => array(
			'label'       => __( 'Link Underline', 'inline-context' ),
			'default'     => 'underline',
			'type'        => 'select',
			'options'     => array(
				'none'      => 'None',
				'underline' => 'Underline',
			),
			'description' => __( 'Whether links in notes should be underlined.', 'inline-context' ),
		),
	);

	foreach ( $note_fields as $key => $field ) {
		add_settings_field(
			'inline_context_' . $key,
			$field['label'],
			'inline_context_render_field',
			'inline-context-settings-styling',
			'inline_context_note_section',
			array(
				'key'         => $key,
				'type'        => $field['type'],
				'default'     => $field['default'],
				'options'     => $field['options'] ?? array(),
				'description' => $field['description'] ?? '',
			)
		);
	}

	// Chevron settings (shared between both inline and tooltip modes).
	$chevron_fields = array(
		'chevron-default-color' => array(
			'label'       => __( 'Default Color', 'inline-context' ),
			'default'     => '#666',
			'type'        => 'color',
			'description' => __( 'Color of the chevron in its normal state.', 'inline-context' ),
		),
		'chevron-hover-color'   => array(
			'label'       => __( 'Hover Color', 'inline-context' ),
			'default'     => '#2271b1',
			'type'        => 'color',
			'description' => __( 'Color of the chevron when hovering over the link.', 'inline-context' ),
		),
		'chevron-size'          => array(
			'label'       => __( 'Size', 'inline-context' ),
			'default'     => '0.7em',
			'type'        => 'text',
			'description' => __( 'Size of the chevron icon relative to text.', 'inline-context' ),
		),
		'chevron-margin-left'   => array(
			'label'       => __( 'Left Margin', 'inline-context' ),
			'default'     => '0.25em',
			'type'        => 'text',
			'description' => __( 'Space between the link text and the icon.', 'inline-context' ),
		),
		'chevron-margin-right'  => array(
			'label'       => __( 'Right Margin', 'inline-context' ),
			'default'     => '0.25em',
			'type'        => 'text',
			'description' => __( 'Space after the icon.', 'inline-context' ),
		),
		'chevron-opacity'       => array(
			'label'       => __( 'Opacity', 'inline-context' ),
			'default'     => '0.7',
			'type'        => 'text',
			'description' => __( 'Transparency in normal state (0 = invisible, 1 = solid).', 'inline-context' ),
		),
		'chevron-hover-opacity' => array(
			'label'       => __( 'Hover Opacity', 'inline-context' ),
			'default'     => '1',
			'type'        => 'text',
			'description' => __( 'Transparency when hovering (0 = invisible, 1 = solid).', 'inline-context' ),
		),
	);

	foreach ( $chevron_fields as $key => $field ) {
		add_settings_field(
			'inline_context_' . $key,
			$field['label'],
			'inline_context_render_field',
			'inline-context-settings-styling',
			'inline_context_chevron_section',
			array(
				'key'         => $key,
				'type'        => $field['type'],
				'default'     => $field['default'],
				'description' => $field['description'] ?? '',
			)
		);
	}

	// Inline mode specific settings.
	$inline_fields = array(
		'note-margin-y'     => array(
			'label'       => __( 'Vertical Margin', 'inline-context' ),
			'default'     => '8px',
			'type'        => 'text',
			'description' => __( 'Space above and below the inline note block. Not used in tooltip mode.', 'inline-context' ),
		),
		'note-accent-width' => array(
			'label'       => __( 'Accent Bar Width', 'inline-context' ),
			'default'     => '4px',
			'type'        => 'text',
			'description' => __( 'Width of the colored accent bar on the left side. Not used in tooltip mode.', 'inline-context' ),
		),
		'note-accent-color' => array(
			'label'       => __( 'Accent Bar Color', 'inline-context' ),
			'default'     => '#2271b1',
			'type'        => 'color',
			'description' => __( 'Color of the accent bar on the left side. Not used in tooltip mode.', 'inline-context' ),
		),
	);

	foreach ( $inline_fields as $key => $field ) {
		add_settings_field(
			'inline_context_' . $key,
			$field['label'],
			'inline_context_render_field',
			'inline-context-settings-styling',
			'inline_context_inline_section',
			array(
				'key'         => $key,
				'type'        => $field['type'],
				'default'     => $field['default'],
				'description' => $field['description'] ?? '',
			)
		);
	}
}
add_action( 'admin_init', 'inline_context_register_settings' );

/**
 * Sanitize display mode setting
 *
 * @param string $input The input value to sanitize.
 * @return string The sanitized display mode ('inline' or 'tooltip').
 */
function inline_context_sanitize_display_mode( $input ) {
	$valid_modes = array( 'inline', 'tooltip' );
	return in_array( $input, $valid_modes, true ) ? $input : 'inline';
}

/**
 * Sanitize link style setting
 *
 * @param string $input The input value to sanitize.
 * @return string The sanitized link style ('text' or 'pill').
 */
function inline_context_sanitize_link_style( $input ) {
	$valid_styles = array( 'text', 'pill' );
	return in_array( $input, $valid_styles, true ) ? $input : 'text';
}

/**
 * Sanitize icon placement setting
 *
 * @param string $input The input value to sanitize.
 * @return string The sanitized icon placement ('top', 'middle', or 'bottom').
 */
function inline_context_sanitize_icon_placement( $input ) {
	$valid_placements = array( 'top', 'middle', 'bottom' );
	return in_array( $input, $valid_placements, true ) ? $input : 'middle';
}

/**
 * Detect which preset (if any) matches the current CSS variables
 *
 * @param array $variables CSS variables to check.
 * @return string|null Preset key if match found, null otherwise.
 */
function inline_context_detect_active_preset( $variables ) {
	$presets = Inline_Context_Utils::get_color_presets();

	foreach ( $presets as $preset_key => $preset_data ) {
		// Compare all variables with preset.
		$matches = true;
		foreach ( $preset_data['variables'] as $key => $value ) {
			if ( ! isset( $variables[ $key ] ) || $variables[ $key ] !== $value ) {
				$matches = false;
				break;
			}
		}

		if ( $matches ) {
			return $preset_key;
		}
	}

	return null; // No preset matches - custom values.
}

/**
 * Sanitize CSS variables
 *
 * @param array $input The input array of CSS variables to sanitize.
 * @return array The sanitized CSS variables.
 */
function inline_context_sanitize_css_variables( $input ) {
	$sanitized = array();
	$defaults  = inline_context_get_default_css_variables();

	foreach ( $defaults as $key => $default ) {
		if ( isset( $input[ $key ] ) ) {
			$sanitized[ $key ] = sanitize_text_field( $input[ $key ] );
		} else {
			$sanitized[ $key ] = $default;
		}
	}

	// Detect which preset (if any) matches the saved values.
	$detected_preset = inline_context_detect_active_preset( $sanitized );
	if ( $detected_preset ) {
		update_option( 'inline_context_active_preset', $detected_preset );
	} else {
		update_option( 'inline_context_active_preset', 'custom' );
	}

	return $sanitized;
}

/**
 * Section callbacks
 */

/**
 * Link section callback
 */
function inline_context_link_section_callback() {
	echo '<p>' . esc_html__( 'Customize how trigger links appear. These settings apply to both inline and tooltip display modes. Note: Some settings apply only to specific link styles.', 'inline-context' ) . '</p>';
}

/**
 * Pill style section callback
 */
function inline_context_pill_section_callback() {
	echo '<p>' . esc_html__( 'These settings only apply when the "Pill" link style is selected in the General tab.', 'inline-context' ) . '</p>';
}

/**
 * Note section callback
 */
function inline_context_note_section_callback() {
	echo '<p>' . esc_html__( 'Customize the appearance of note content. These settings apply to both inline notes and tooltips.', 'inline-context' ) . '</p>';
}

/**
 * Inline mode section callback
 */
function inline_context_inline_section_callback() {
	echo '<p>' . esc_html__( 'These settings only apply when Display Mode is set to "Inline notes". They are not used in tooltip mode.', 'inline-context' ) . '</p>';
}

/**
 * Chevron section callback
 */
function inline_context_chevron_section_callback() {
	echo '<p>' . esc_html__( 'Customize the chevron icon that appears next to trigger links. These settings apply to both display modes.', 'inline-context' ) . '</p>';
}

/**
 * Render field
 *
 * @param array $args The field arguments including key, type, default, and options.
 */
function inline_context_render_field( $args ) {
	$options = get_option( 'inline_context_css_variables', inline_context_get_default_css_variables() );
	$value   = $options[ $args['key'] ] ?? $args['default'];

	if ( 'color' === $args['type'] ) {
		printf(
			'<input type="color" name="inline_context_css_variables[%s]" value="%s" />',
			esc_attr( $args['key'] ),
			esc_attr( $value )
		);
	} elseif ( 'select' === $args['type'] ) {
		printf(
			'<select name="inline_context_css_variables[%s]">',
			esc_attr( $args['key'] )
		);
		foreach ( $args['options'] as $option_value => $option_label ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $option_value ),
				selected( $value, $option_value, false ),
				esc_html( $option_label )
			);
		}
		echo '</select>';
	} else {
		printf(
			'<input type="text" name="inline_context_css_variables[%s]" value="%s" class="regular-text" />',
			esc_attr( $args['key'] ),
			esc_attr( $value )
		);
	}

	if ( ! empty( $args['description'] ) ) {
		printf( '<p class="description">%s</p>', esc_html( $args['description'] ) );
	}
}

/**
 * Render settings page with tabs
 */
function inline_context_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Handle reset to defaults action.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below.
	if ( isset( $_POST['inline_context_reset_styles'] ) ) {
		check_admin_referer( 'inline_context_reset_styles' );

		// Reset CSS variables to defaults.
		update_option( 'inline_context_css_variables', inline_context_get_default_css_variables() );

		add_settings_error(
			'inline_context_messages',
			'inline_context_reset_success',
			__( 'Styling settings have been reset to defaults.', 'inline-context' ),
			'success'
		);
	}

	// Handle apply preset action.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below.
	if ( isset( $_POST['inline_context_apply_preset'] ) && isset( $_POST['inline_context_preset_name'] ) ) {
		check_admin_referer( 'inline_context_apply_preset' );

		$preset_name = sanitize_key( wp_unslash( $_POST['inline_context_preset_name'] ) );
		$presets     = Inline_Context_Utils::get_color_presets();

		if ( isset( $presets[ $preset_name ] ) ) {
			update_option( 'inline_context_css_variables', $presets[ $preset_name ]['variables'] );
			update_option( 'inline_context_active_preset', $preset_name );

			add_settings_error(
				'inline_context_messages',
				'inline_context_preset_success',
				sprintf(
					/* translators: %s: preset name */
					__( 'Preset "%s" applied successfully.', 'inline-context' ),
					$presets[ $preset_name ]['name']
				),
				'success'
			);
		} else {
			add_settings_error(
				'inline_context_messages',
				'inline_context_preset_error',
				__( 'Invalid preset selected.', 'inline-context' ),
				'error'
			);
		}
	}

	// Define tabs.
	$tabs = array(
		'general'       => __( 'General', 'inline-context' ),
		'styling'       => __( 'Styling', 'inline-context' ),
		'import_export' => __( 'Import/Export', 'inline-context' ),
		'uninstall'     => __( 'Uninstall', 'inline-context' ),
	);

	// Get current tab.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress handles nonce for settings page.
	$tab_param   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
	$current_tab = isset( $tabs[ $tab_param ] ) ? $tab_param : 'general';

	// WordPress Settings API automatically shows success message, no need to add it manually.
	settings_errors( 'inline_context_messages' );
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

		<nav class="nav-tab-wrapper">
			<?php
			foreach ( $tabs as $tab => $name ) {
				$current = $tab === $current_tab ? ' nav-tab-active' : '';
				$url     = add_query_arg(
					array(
						'page' => 'inline-context-settings',
						'tab'  => $tab,
					),
					admin_url( 'options-general.php' )
				);
				printf(
					'<a class="nav-tab%s" href="%s">%s</a>',
					esc_attr( $current ),
					esc_url( $url ),
					esc_html( $name )
				);
			}
			?>
		</nav>

		<?php if ( 'general' === $current_tab ) : ?>
			<h2><?php esc_html_e( 'Display Settings', 'inline-context' ); ?></h2>
			<p><?php esc_html_e( 'Choose how inline context notes appear to your visitors on the frontend.', 'inline-context' ); ?></p>

			<form action="options.php" method="post">
				<?php settings_fields( 'inline_context_general_settings' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<?php esc_html_e( 'Display Mode', 'inline-context' ); ?>
						</th>
						<td>
							<fieldset>
								<legend class="screen-reader-text">
									<span><?php esc_html_e( 'Display Mode', 'inline-context' ); ?></span>
								</legend>
								<?php
								$display_mode = get_option( 'inline_context_display_mode', 'inline' );
								?>
								<label>
									<input type="radio" name="inline_context_display_mode" value="inline" <?php checked( $display_mode, 'inline' ); ?>>
									<?php esc_html_e( 'Show notes as inline note (default)', 'inline-context' ); ?>
								</label>
								<br>
								<label>
									<input type="radio" name="inline_context_display_mode" value="tooltip" <?php checked( $display_mode, 'tooltip' ); ?>>
									<?php esc_html_e( 'Show notes as tooltips', 'inline-context' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Inline notes expand below the trigger link when clicked. Tooltips appear as a popup near the trigger link when clicked or activated with keyboard.', 'inline-context' ); ?>
								</p>
								<div id="tooltip-hover-option" style="margin-left: 25px; margin-top: 10px; <?php echo ( 'tooltip' !== $display_mode ? 'display: none;' : '' ); ?>">
									<label>
										<input type="checkbox" name="inline_context_tooltip_hover" value="1" <?php checked( get_option( 'inline_context_tooltip_hover', false ) ); ?>>
										<?php esc_html_e( 'Also display the tooltip on mouse hover', 'inline-context' ); ?>
									</label>
									<p class="description" style="margin-left: 25px;">
										<?php esc_html_e( 'When enabled, tooltips will appear when hovering over the link, in addition to click/keyboard activation.', 'inline-context' ); ?>
									</p>
								</div>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<?php esc_html_e( 'Link Style', 'inline-context' ); ?>
						</th>
						<td>
							<fieldset>
								<legend class="screen-reader-text">
									<span><?php esc_html_e( 'Link Style', 'inline-context' ); ?></span>
								</legend>
								<?php
								$link_style = get_option( 'inline_context_link_style', 'text' );
								?>
								<label>
									<input type="radio" name="inline_context_link_style" value="text" <?php checked( $link_style, 'text' ); ?>>
									<?php esc_html_e( 'Text style (default) - Link appears as regular text with a subtle indicator', 'inline-context' ); ?>
								</label>
								<br>
								<label>
									<input type="radio" name="inline_context_link_style" value="pill" <?php checked( $link_style, 'pill' ); ?>>
									<?php esc_html_e( 'Pill style - Link appears as a button-like element with border and background', 'inline-context' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Choose how trigger links appear in your content. The pill style makes links more prominent. You can customize the appearance of each style in the Styling tab.', 'inline-context' ); ?>
								</p>
							</fieldset>
						</td>
					</tr>
					<tr id="icon-placement-option" <?php echo ( 'pill' === $link_style ? 'style="display: none;"' : '' ); ?>>
						<th scope="row">
							<?php esc_html_e( 'Icon Placement', 'inline-context' ); ?>
						</th>
						<td>
							<fieldset>
								<legend class="screen-reader-text">
									<span><?php esc_html_e( 'Icon Placement', 'inline-context' ); ?></span>
								</legend>
								<?php
								$icon_placement = get_option( 'inline_context_icon_placement', 'middle' );
								?>
								<label>
									<input type="radio" name="inline_context_icon_placement" value="top" <?php checked( $icon_placement, 'top' ); ?>>
									<?php esc_html_e( 'Top - Icon appears above the text baseline (superscript)', 'inline-context' ); ?>
								</label>
								<br>
								<label>
									<input type="radio" name="inline_context_icon_placement" value="middle" <?php checked( $icon_placement, 'middle' ); ?>>
									<?php esc_html_e( 'Middle - Icon aligns with text center (default)', 'inline-context' ); ?>
								</label>
								<br>
								<label>
									<input type="radio" name="inline_context_icon_placement" value="bottom" <?php checked( $icon_placement, 'bottom' ); ?>>
									<?php esc_html_e( 'Bottom - Icon appears below the text baseline (subscript)', 'inline-context' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Controls the vertical position of both the chevron icon and category icons. Only applies to the Text link style.', 'inline-context' ); ?>
								</p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Category icons', 'inline-context' ); ?></th>
						<td>
							<?php inline_context_render_icon_format_row(); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Search', 'inline-context' ); ?></th>
						<td>
							<fieldset>
								<label>
									<input type="checkbox" name="inline_context_search_highlight" value="1" <?php checked( get_option( 'inline_context_search_highlight', true ) ); ?>>
									<?php esc_html_e( 'Open the note a reader searched for', 'inline-context' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Note text is stored in the post, so WordPress search already finds words that only appear inside a note. Without this, the reader lands on a page where the word they searched for is nowhere to be seen. With it, the note opens with the term marked.', 'inline-context' ); ?>
								</p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Animations', 'inline-context' ); ?></th>
						<td>
							<fieldset>
								<label>
									<input type="checkbox" name="inline_context_enable_animations" value="1" <?php checked( get_option( 'inline_context_enable_animations', true ) ); ?>>
									<?php esc_html_e( 'Enable subtle animations when notes appear', 'inline-context' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'When enabled, notes will smoothly fade and slide in. When disabled, notes appear instantly. Always respects user preference for reduced motion.', 'inline-context' ); ?>
								</p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Images in notes', 'inline-context' ); ?></th>
						<td>
							<fieldset>
								<label>
									<input type="checkbox" name="inline_context_allow_images" value="1" <?php checked( get_option( 'inline_context_allow_images', true ) ); ?>>
									<?php esc_html_e( 'Allow editors to embed images inside inline context notes', 'inline-context' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'When enabled, the note editor shows an image button that opens the WordPress Media Library. Images are sized to fit the note (smaller in tooltip mode). Disable to lock notes down to text-only formatting.', 'inline-context' ); ?>
								</p>
							</fieldset>
						</td>
					</tr>
				</table>
				<p class="submit">
					<input type="submit" name="submit" class="button button-primary" value="<?php esc_attr_e( 'Save Changes', 'inline-context' ); ?>">
				</p>
			</form>

		<?php elseif ( 'import_export' === $current_tab ) : ?>
			<?php inline_context_render_import_export_tab(); ?>

		<?php elseif ( 'styling' === $current_tab ) : ?>
			<p><?php esc_html_e( 'Customize the appearance of inline context notes. Settings are organized by what they apply to: both display modes, or inline mode only.', 'inline-context' ); ?></p>

			<div style="background: #fff; border: 1px solid #ccd0d4; padding: 20px; margin-bottom: 30px; border-radius: 4px;">
				<h2 style="margin-top: 0;"><?php esc_html_e( 'Color Presets', 'inline-context' ); ?></h2>
				<p><?php esc_html_e( 'Choose a pre-designed color scheme as a starting point. After applying a preset, you can customize any individual setting below.', 'inline-context' ); ?></p>

				<form method="post" action="">
					<?php wp_nonce_field( 'inline_context_apply_preset' ); ?>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">
								<label for="inline_context_preset_select">
									<?php esc_html_e( 'Select Preset', 'inline-context' ); ?>
								</label>
							</th>
							<td>
								<select name="inline_context_preset_name" id="inline_context_preset_select" class="regular-text">
									<?php
									$presets        = Inline_Context_Utils::get_color_presets();
									$active_preset  = get_option( 'inline_context_active_preset', 'modern-blue' );
									$current_values = get_option( 'inline_context_css_variables', inline_context_get_default_css_variables() );

									// Check if current values actually match the stored preset.
									$detected_preset = inline_context_detect_active_preset( $current_values );
									if ( $detected_preset !== $active_preset ) {
										$active_preset = $detected_preset ? $detected_preset : 'custom';
									}

									// Add Custom option first if currently active.
									if ( 'custom' === $active_preset ) {
										printf(
											'<option value="custom" selected data-description="%s">%s</option>',
											esc_attr__( 'You have customized the color settings', 'inline-context' ),
											esc_html__( 'Custom', 'inline-context' )
										);
									}

									// Add all presets.
									foreach ( $presets as $key => $preset ) {
										printf(
											'<option value="%s" data-description="%s"%s>%s</option>',
											esc_attr( $key ),
											esc_attr( $preset['description'] ),
											selected( $active_preset, $key, false ),
											esc_html( $preset['name'] )
										);
									}

									// Add Custom option at the end if not currently active.
									if ( 'custom' !== $active_preset ) {
										printf(
											'<option value="custom" data-description="%s">%s</option>',
											esc_attr__( 'You have customized the color settings', 'inline-context' ),
											esc_html__( 'Custom', 'inline-context' )
										);
									}
									?>
								</select>
								<p class="description" id="inline_context_preset_description" style="margin-top: 8px;"></p>
							</td>
						</tr>
					</table>

					<p class="submit" style="margin-top: 0; padding-top: 0;">
						<input type="submit" name="inline_context_apply_preset" class="button button-secondary" value="<?php esc_attr_e( 'Apply Preset', 'inline-context' ); ?>">
					</p>
				</form>
			</div>

			<form action="options.php" method="post">
				<?php
				settings_fields( 'inline_context_styling_settings' );
				do_settings_sections( 'inline-context-settings-styling' );
				?>

				<p class="submit">
					<input type="submit" name="submit" class="button button-primary" value="<?php esc_attr_e( 'Save Changes', 'inline-context' ); ?>">
				</p>
			</form>

			<hr style="margin-top: 40px; margin-bottom: 20px;">

			<h2><?php esc_html_e( 'Reset Styles', 'inline-context' ); ?></h2>
			<p><?php esc_html_e( 'Reset all styling options above to their default values.', 'inline-context' ); ?></p>

			<form method="post" action="" onsubmit="return confirm('<?php echo esc_js( __( 'Are you sure you want to reset all styling settings to defaults? This cannot be undone.', 'inline-context' ) ); ?>');">
				<?php wp_nonce_field( 'inline_context_reset_styles' ); ?>
				<input type="hidden" name="inline_context_reset_styles" value="1">
				<p class="submit">
					<input type="submit" name="submit" class="button button-secondary" value="<?php esc_attr_e( 'Reset to Defaults', 'inline-context' ); ?>">
				</p>
				<p class="description">
					<?php esc_html_e( 'This will reset colors, spacing, borders, and all other styling options to the plugin defaults.', 'inline-context' ); ?>
				</p>
			</form>

		<?php elseif ( 'uninstall' === $current_tab ) : ?>
			<?php inline_context_render_uninstall_tab(); ?>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Render the Import/Export tab content
 */
function inline_context_render_import_export_tab() {
	?>

	<?php settings_errors( 'inline_context_messages' ); ?>

	<h2><?php esc_html_e( 'Export Settings', 'inline-context' ); ?></h2>
	<p><?php esc_html_e( 'Export your plugin settings as a JSON file. This includes all display, styling, and general settings, but does not include your notes or categories.', 'inline-context' ); ?></p>

	<form method="post" action="">
		<?php wp_nonce_field( 'inline_context_export_settings' ); ?>
		<p class="submit">
			<input type="submit" name="inline_context_export_settings" class="button button-primary" value="<?php esc_attr_e( 'Export Settings', 'inline-context' ); ?>">
		</p>
	</form>

	<hr style="margin: 30px 0;">

	<h2><?php esc_html_e( 'Import Settings', 'inline-context' ); ?></h2>
	<p><?php esc_html_e( 'Import plugin settings from a previously exported JSON file. This will overwrite your current settings.', 'inline-context' ); ?></p>

	<div class="notice notice-warning inline" style="margin: 20px 0;">
		<p>
			<strong><?php esc_html_e( 'Warning:', 'inline-context' ); ?></strong>
			<?php esc_html_e( 'Importing will replace all current settings. Consider exporting your current settings first as a backup.', 'inline-context' ); ?>
		</p>
	</div>

	<form method="post" action="" enctype="multipart/form-data">
		<?php wp_nonce_field( 'inline_context_import_settings' ); ?>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row">
						<label for="inline_context_import_file">
							<?php esc_html_e( 'Select File', 'inline-context' ); ?>
						</label>
					</th>
					<td>
						<input type="file" name="inline_context_import_file" id="inline_context_import_file" accept=".json" required>
						<p class="description">
							<?php esc_html_e( 'Choose a JSON file exported from Inline Context plugin.', 'inline-context' ); ?>
						</p>
					</td>
				</tr>
			</tbody>
		</table>
		<p class="submit">
			<input type="submit" name="inline_context_import_settings" class="button button-primary" value="<?php esc_attr_e( 'Import Settings', 'inline-context' ); ?>">
		</p>
	</form>

	<?php
}

/**
 * Render the Uninstall tab content
 */
function inline_context_render_uninstall_tab() {
	// Count posts with inline context links.
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time count for display only.
	$posts_with_links = $wpdb->get_var(
		"SELECT COUNT(DISTINCT ID)
		FROM {$wpdb->posts}
		WHERE post_content LIKE '%class=\"wp-inline-context\"%'
		AND post_status IN ('publish', 'draft', 'pending', 'private', 'future', 'trash')"
	);

	// Get list of posts with inline context links.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time query for display only.
	$posts_list = $wpdb->get_results(
		"SELECT ID, post_title, post_type, post_status
		FROM {$wpdb->posts}
		WHERE post_content LIKE '%class=\"wp-inline-context\"%'
		AND post_status IN ('publish', 'draft', 'pending', 'private', 'future', 'trash')
		ORDER BY post_type, post_title
		LIMIT 100"
	);

	// Count total notes.
	$notes_count = wp_count_posts( 'inline_context_note' );
	$total_notes = $notes_count->publish + $notes_count->draft + $notes_count->pending + $notes_count->private;

	$cleanup_content = get_option( 'inline_context_cleanup_on_uninstall', false );
	?>

	<div class="notice notice-warning">
		<p>
			<strong><?php esc_html_e( 'Important:', 'inline-context' ); ?></strong>
			<?php esc_html_e( 'These settings determine what happens when you delete this plugin from WordPress.', 'inline-context' ); ?>
		</p>
	</div>

	<form action="options.php" method="post">
		<?php settings_fields( 'inline_context_uninstall_settings' ); ?>

		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row">
						<?php esc_html_e( 'Current Usage', 'inline-context' ); ?>
					</th>
					<td>
						<p>
							<strong><?php echo esc_html( number_format_i18n( $total_notes ) ); ?></strong>
							<?php echo esc_html( _n( 'note', 'notes', $total_notes, 'inline-context' ) ); ?>
						</p>
						<p>
							<strong><?php echo esc_html( number_format_i18n( $posts_with_links ) ); ?></strong>
							<?php echo esc_html( _n( 'post with inline context links', 'posts with inline context links', $posts_with_links, 'inline-context' ) ); ?>
						</p>
						<?php if ( ! empty( $posts_list ) ) : ?>
							<details style="margin-top: 10px;">
								<summary style="cursor: pointer; color: #2271b1;">
									<?php esc_html_e( 'View list of posts', 'inline-context' ); ?>
								</summary>
								<ul style="margin: 10px 0 0 20px; list-style: disc;">
									<?php foreach ( $posts_list as $post ) : ?>
										<li>
											<a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>">
												<?php echo esc_html( $post->post_title ? $post->post_title : __( '(no title)', 'inline-context' ) ); ?>
											</a>
											<span style="color: #646970;">
												(<?php echo esc_html( get_post_type_object( $post->post_type )->labels->singular_name ); ?>
												<?php if ( 'publish' !== $post->post_status ) : ?>
													— <?php echo esc_html( $post->post_status ); ?>
													<?php endif; ?>)
											</span>
										</li>
									<?php endforeach; ?>
								</ul>
								<?php if ( $posts_with_links > 100 ) : ?>
									<p style="margin-left: 20px; color: #646970; font-style: italic;">
										<?php
										printf(
											/* translators: %s: number of additional posts */
											esc_html__( '...and %s more', 'inline-context' ),
											esc_html( number_format_i18n( $posts_with_links - 100 ) )
										);
										?>
									</p>
								<?php endif; ?>
							</details>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<?php esc_html_e( 'When Plugin is Deleted', 'inline-context' ); ?>
					</th>
					<td>
						<p><?php esc_html_e( 'The following will always be removed:', 'inline-context' ); ?></p>
						<ul style="list-style: disc; margin-left: 25px;">
							<li><?php esc_html_e( 'All stored notes (Custom Post Type data)', 'inline-context' ); ?></li>
							<li><?php esc_html_e( 'All note categories', 'inline-context' ); ?></li>
							<li><?php esc_html_e( 'Plugin settings and options', 'inline-context' ); ?></li>
						</ul>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="inline_context_cleanup_on_uninstall">
							<?php esc_html_e( 'Clean Up Post Content', 'inline-context' ); ?>
						</label>
					</th>
					<td>
						<fieldset>
							<label>
								<input type="checkbox"
									name="inline_context_cleanup_on_uninstall"
									id="inline_context_cleanup_on_uninstall"
									value="1"
									<?php checked( $cleanup_content, true ); ?>>
								<?php esc_html_e( 'Remove inline context links from post content', 'inline-context' ); ?>
							</label>
							<p class="description">
								<?php
								esc_html_e(
									'If checked, when the plugin is deleted, all inline context links will be converted to plain text in your posts. The link text will remain, but the expandable functionality will be removed.',
									'inline-context'
								);
								?>
							</p>
							<p class="description" style="background: #fff8e5; padding: 10px; border-left: 4px solid #dba617;">
								<strong><?php esc_html_e( '⚠️ Important:', 'inline-context' ); ?></strong>
								<?php esc_html_e( 'Always create a complete database backup before uninstalling with this option enabled. This operation modifies your post content and cannot be automatically reversed.', 'inline-context' ); ?>
							</p>
							<?php if ( $posts_with_links > 0 ) : ?>
								<p class="description" style="color: #d63638;">
									<strong><?php esc_html_e( 'Warning:', 'inline-context' ); ?></strong>
									<?php
									printf(
										esc_html(
											/* translators: %s: number of posts */
											_n(
												'This will modify %s post in your database.',
												'This will modify %s posts in your database.',
												$posts_with_links,
												'inline-context'
											)
										),
										'<strong>' . esc_html( number_format_i18n( $posts_with_links ) ) . '</strong>'
									);
									?>
								</p>
							<?php endif; ?>
							<p class="description">
								<?php esc_html_e( 'If unchecked, the links will remain in your content but will no longer be functional since the plugin code will be removed.', 'inline-context' ); ?>
							</p>
						</fieldset>
					</td>
				</tr>
			</tbody>
		</table>

		<p class="submit">
			<input type="submit" name="submit" class="button button-primary" value="<?php esc_attr_e( 'Save Uninstall Settings', 'inline-context' ); ?>">
		</p>
	</form>

	<hr>

	<h2><?php esc_html_e( 'How Uninstall Works', 'inline-context' ); ?></h2>
	<ol>
		<li><?php esc_html_e( 'Configure the settings above to choose whether to clean up post content.', 'inline-context' ); ?></li>
		<li><?php esc_html_e( 'Deactivate the plugin (Plugins → Deactivate).', 'inline-context' ); ?></li>
		<li><?php esc_html_e( 'Delete the plugin (Plugins → Delete).', 'inline-context' ); ?></li>
		<li><?php esc_html_e( 'WordPress will automatically run the cleanup based on your settings above.', 'inline-context' ); ?></li>
	</ol>

	<div class="notice notice-info inline" style="margin-top: 20px;">
		<p>
			<strong><?php esc_html_e( 'Recommendation:', 'inline-context' ); ?></strong>
			<?php esc_html_e( 'Before deleting the plugin, we recommend exporting your content as a backup. Go to Tools → Export in your WordPress admin.', 'inline-context' ); ?>
		</p>
	</div>
	<?php
}

/**
 * Output admin scripts for settings page.
 */
function inline_context_admin_scripts() {
	$screen = get_current_screen();
	if ( ! $screen || 'settings_page_inline-context-settings' !== $screen->id ) {
		return;
	}
	?>
	<script>
	(function() {
		// Toggle tooltip hover option visibility based on display mode.
		var radios = document.querySelectorAll('input[name="inline_context_display_mode"]');
		var hoverOption = document.getElementById('tooltip-hover-option');

		if (hoverOption && radios.length) {
			var updateHoverOptionVisibility = function() {
				var selectedRadio = document.querySelector('input[name="inline_context_display_mode"]:checked');
				if (selectedRadio) {
					hoverOption.style.display = selectedRadio.value === 'tooltip' ? 'block' : 'none';
				}
			};

			radios.forEach(function(radio) {
				radio.addEventListener('change', updateHoverOptionVisibility);
			});

			updateHoverOptionVisibility();
		}

		// Toggle Icon Placement visibility based on Link Style.
		var linkStyleRadios = document.querySelectorAll('input[name="inline_context_link_style"]');
		var iconPlacementRow = document.getElementById('icon-placement-option');

		if (iconPlacementRow && linkStyleRadios.length) {
			var updateIconPlacementVisibility = function() {
				var selectedRadio = document.querySelector('input[name="inline_context_link_style"]:checked');
				if (selectedRadio) {
					iconPlacementRow.style.display = selectedRadio.value === 'pill' ? 'none' : '';
				}
			};

			linkStyleRadios.forEach(function(radio) {
				radio.addEventListener('change', updateIconPlacementVisibility);
			});

			updateIconPlacementVisibility();
		}

		// Preset description updater.
		var presetSelect = document.getElementById('inline_context_preset_select');
		var presetDescription = document.getElementById('inline_context_preset_description');

		if (presetSelect && presetDescription) {
			var initialPreset = presetSelect.value;

			var updatePresetDescription = function() {
				var selectedOption = presetSelect.options[presetSelect.selectedIndex];
				if (selectedOption) {
					presetDescription.textContent = selectedOption.getAttribute('data-description') || '';
				}
			};

			presetSelect.addEventListener('change', updatePresetDescription);
			updatePresetDescription();

			var presetForm = presetSelect.closest('form');
			if (presetForm) {
				presetForm.addEventListener('submit', function(e) {
					var selectedPreset = presetSelect.value;
					if (initialPreset === 'custom' && selectedPreset !== 'custom') {
						var confirmed = confirm(
							<?php echo wp_json_encode( __( 'Your custom settings will be lost. Are you sure you want to apply this preset?', 'inline-context' ) ); ?>
						);
						if (!confirmed) {
							e.preventDefault();
							return false;
						}
					}
				});
			}
		}
	})();
	</script>
	<?php
}
add_action( 'admin_footer', 'inline_context_admin_scripts' );
