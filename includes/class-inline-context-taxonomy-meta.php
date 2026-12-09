<?php
/**
 * Taxonomy meta fields for Inline Context categories.
 *
 * Handles adding icon and color meta fields to the inline_context_category taxonomy.
 *
 * @package InlineContext
 * @since 2.0.1
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Inline_Context_Taxonomy_Meta
 *
 * Manages taxonomy meta fields for categories.
 */
class Inline_Context_Taxonomy_Meta {



	/**
	 * Initialize taxonomy meta functionality.
	 */
	public function init() {
		// Register hooks directly - taxonomy should be registered by now.
		// CPT class registers taxonomy at priority 9, so we hook at default 10.

		// Add form fields for add/edit term screens.
		add_action( 'inline_context_category_add_form_fields', array( $this, 'add_category_fields' ) );
		add_action( 'inline_context_category_edit_form_fields', array( $this, 'edit_category_fields' ), 10, 2 );

		// Save term meta.
		add_action( 'created_inline_context_category', array( $this, 'save_category_meta' ), 10, 2 );
		add_action( 'edited_inline_context_category', array( $this, 'save_category_meta' ), 10, 2 );

		// Add color picker assets.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		// Opt-in switch from Dashicons to the plugin's SVG icons.
		add_action( 'admin_notices', array( $this, 'maybe_offer_svg_conversion' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_conversion_result' ) );
		add_action( 'admin_post_inline_context_convert_icons', array( $this, 'handle_svg_conversion' ) );

		// Add custom columns to category list.
		add_filter( 'manage_edit-inline_context_category_columns', array( $this, 'add_category_columns' ) );
		add_filter( 'manage_inline_context_category_custom_column', array( $this, 'populate_category_columns' ), 10, 3 );
	}

	/**
	 * Enqueue admin assets for color picker and icon selector.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		// Only load on taxonomy edit screens.
		if ( 'edit-tags.php' !== $hook && 'term.php' !== $hook ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'inline_context_category' !== $screen->taxonomy ) {
			return;
		}

		// Enqueue WordPress color picker.
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );

		// Enqueue Dashicons for icon preview.
		wp_enqueue_style( 'dashicons' );

		// Add inline script for color picker initialization.
		wp_add_inline_script(
			'wp-color-picker',
			'jQuery(document).ready(function($) {
				$(".inline-context-color-picker").wpColorPicker();
			});'
		);

		// Hand the curated SVGs to the preview script so it can render either
		// kind of icon without another request.
		$icon_data = array(
			'supportsSvg' => Inline_Context_Icons::supports_svg(),
			'collection'  => Inline_Context_Icons::COLLECTION,
			'icons'       => array(),
		);
		foreach ( Inline_Context_Icons::get_curated() as $name => $icon ) {
			$icon_data['icons'][] = array(
				'value' => Inline_Context_Icons::COLLECTION . '/' . $name,
				'label' => $icon['label'],
				'svg'   => $icon['svg'],
			);
		}

		wp_add_inline_script(
			'wp-color-picker',
			'var inlineContextIconData = ' . wp_json_encode( $icon_data ) . ';',
			'before'
		);

		// Preview and picker. A value containing a slash is one of the plugin's
		// SVGs; anything else is treated as a Dashicons class, so the free-text
		// field keeps working for the hundreds of Dashicons not in the set.
		$icon_preview_script = "
			jQuery(document).ready(function(\$) {
				var data = window.inlineContextIconData || { icons: [] };

				function svgFor(value) {
					for (var i = 0; i < data.icons.length; i++) {
						if (data.icons[i].value === value) { return data.icons[i].svg; }
					}
					return null;
				}

				function renderPreview(value, \$preview) {
					var svg = value.indexOf('/') !== -1 ? svgFor(value) : null;
					if (svg) {
						\$preview.attr('class', 'inline-context-icon-preview is-svg')
							.attr('style', 'width:20px;height:20px;display:inline-block;vertical-align:middle')
							.html(svg);
						return;
					}
					\$preview.empty();
					if (value) {
						\$preview.attr('class', 'inline-context-icon-preview dashicons ' + value)
							.attr('style', 'font-size:20px;width:20px;height:20px;display:inline-block;vertical-align:middle');
					} else {
						\$preview.attr('class', 'inline-context-icon-preview').attr('style', '');
					}
				}

				function wireField(inputId, previewId) {
					var \$input = \$('#' + inputId);
					var \$preview = \$('#' + previewId);
					if (!\$input.length) { return; }

					function syncSelection(value) {
						\$('.inline-context-icon-choice[data-target=\"' + inputId + '\"]').each(function() {
							\$(this).toggleClass('is-selected', \$(this).data('value') === value);
						});
					}

					\$input.on('input change', function() {
						// Not \$.trim(): jQuery 4 removes it, and Migrate warns from WordPress 7.2.
						var value = String(\$(this).val() || '').trim();
						renderPreview(value, \$preview);
						// The highlight has to follow the field, not the last
						// click: typing a Dashicons class by hand must clear it,
						// or the grid claims a selection that is not the value.
						syncSelection(value);
					});

					\$(document).on('click', '.inline-context-icon-choice[data-target=\"' + inputId + '\"]', function(e) {
						e.preventDefault();
						\$input.val(\$(this).data('value')).trigger('input');
					});

					\$input.trigger('input');
				}

				wireField('icon_closed', 'icon-closed-preview');
				wireField('icon_open', 'icon-open-preview');
			});
		";

		wp_add_inline_script( 'wp-color-picker', $icon_preview_script );

		wp_register_style( 'inline-context-icon-picker', false, array(), INLINE_CONTEXT_VERSION );
		wp_enqueue_style( 'inline-context-icon-picker' );
		wp_add_inline_style(
			'inline-context-icon-picker',
			'.inline-context-icon-grid{display:flex;flex-wrap:wrap;gap:4px;margin:6px 0 0;max-width:420px}
			.inline-context-icon-choice{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;padding:0;border:1px solid #c3c4c7;border-radius:3px;background:#fff;cursor:pointer}
			.inline-context-icon-choice:hover{border-color:#2271b1}
			.inline-context-icon-choice.is-selected{border-color:#2271b1;box-shadow:0 0 0 1px #2271b1}
			.inline-context-icon-choice svg{width:20px;height:20px;fill:currentColor;color:#1d2327}
			.inline-context-icon-preview.is-svg svg{width:100%;height:100%;fill:currentColor}'
		);
	}

	/**
	 * Offer to switch categories to SVG icons, on the category screen.
	 *
	 * Deliberately an offer rather than an upgrade routine. The icon field is
	 * free text, most Dashicons have no equivalent in a curated set, and
	 * swapping one for an approximation would change a choice somebody made.
	 * So this reports exactly what it would do and what it cannot do, and does
	 * nothing until asked.
	 */
	public function maybe_offer_svg_conversion() {
		if ( ! Inline_Context_Icons::supports_svg() || ! current_user_can( 'manage_categories' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'edit-inline_context_category' !== $screen->id ) {
			return;
		}

		$plan = Inline_Context_Icons::plan_conversion();

		// Only speak up when there is something to do. Categories whose icons
		// have no equivalent are listed below as context for the offer, but
		// once nothing is convertible this notice has no action left in it and
		// would just be a permanent nag about icons the author may well have
		// picked on purpose.
		if ( empty( $plan['convertible'] ) ) {
			return;
		}

		$convertible = count( $plan['convertible'] );
		?>
		<div class="notice notice-info">
			<p>
				<strong><?php esc_html_e( 'SVG category icons are available', 'inline-context' ); ?></strong><br>
				<?php
				esc_html_e(
					'This site renders category icons with the Dashicons font. WordPress 7.1 can draw them as SVG instead, which removes the font download and the baseline alignment it brings with it.',
					'inline-context'
				);
				?>
			</p>

			<?php if ( $convertible ) : ?>
				<p>
					<?php
					printf(
						esc_html(
							/* translators: %d: number of categories. */
							_n(
								'%d category can switch over with an exact match:',
								'%d categories can switch over with exact matches:',
								$convertible,
								'inline-context'
							)
						),
						(int) $convertible
					);
					?>
				</p>
				<ul style="list-style:disc;margin-left:20px">
					<?php foreach ( $plan['convertible'] as $entry ) : ?>
						<li>
							<strong><?php echo esc_html( $entry['name'] ); ?></strong>
							<?php foreach ( $entry['changes'] as $from_key => $to ) : ?>
								<code><?php echo esc_html( $from_key ); ?></code>
								&rarr; <code><?php echo esc_html( $to ); ?></code>
							<?php endforeach; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( ! empty( $plan['blocked'] ) ) : ?>
				<p>
					<?php
					esc_html_e(
						'These keep their Dashicons, because the icons they use have no equivalent in the curated set. Nothing about them changes; pick a replacement by hand if you want to move them over:',
						'inline-context'
					);
					?>
				</p>
				<ul style="list-style:disc;margin-left:20px">
					<?php foreach ( $plan['blocked'] as $entry ) : ?>
						<li>
							<strong><?php echo esc_html( $entry['name'] ); ?></strong>
							<?php echo esc_html( implode( ', ', $entry['values'] ) ); ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( $convertible ) : ?>
				<p>
					<a class="button button-primary"
						href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=inline_context_convert_icons' ), 'inline_context_convert_icons' ) ); ?>">
						<?php esc_html_e( 'Switch these categories to SVG icons', 'inline-context' ); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Confirm how many categories were switched, after the redirect.
	 */
	public function maybe_show_conversion_result() {
		if ( ! isset( $_GET['inline_context_switched'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice following a nonce-checked redirect.
			return;
		}

		// No screen guard: the button appears on the Note Categories screen and
		// in Settings, so the confirmation has to follow it back to either one.
		$changed = absint( wp_unslash( $_GET['inline_context_switched'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice following a nonce-checked redirect.
		?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				printf(
					esc_html(
						/* translators: %d: number of categories. */
						_n(
							'%d category now uses SVG icons.',
							'%d categories now use SVG icons.',
							$changed,
							'inline-context'
						)
					),
					(int) $changed
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Apply the conversion and return to the category screen.
	 */
	public function handle_svg_conversion() {
		if ( ! current_user_can( 'manage_categories' ) ) {
			wp_die( esc_html__( 'You are not allowed to change category icons.', 'inline-context' ) );
		}

		check_admin_referer( 'inline_context_convert_icons' );

		$changed = Inline_Context_Icons::apply_conversion( Inline_Context_Icons::plan_conversion() );

		// Return to wherever the button was pressed. It appears both on the
		// Note Categories screen and in Settings, and landing somewhere other
		// than where you started is disorienting.
		$back = wp_get_referer();
		if ( ! $back ) {
			$back = add_query_arg(
				array(
					'taxonomy'  => 'inline_context_category',
					'post_type' => 'inline_context_note',
				),
				admin_url( 'edit-tags.php' )
			);
		}

		wp_safe_redirect( add_query_arg( 'inline_context_switched', (int) $changed, $back ) );
		exit;
	}

	/**
	 * Print the curated icon grid for one of the icon fields.
	 *
	 * Shown only where the registry exists. The text input stays either way:
	 * the icon field has always accepted any Dashicons class, installs rely on
	 * that, and the curated set is deliberately small.
	 *
	 * @param string $input_id ID of the text input the grid writes into.
	 * @param string $current  Currently stored value, used to mark a choice.
	 */
	private function render_icon_picker( $input_id, $current = '' ) {
		if ( ! Inline_Context_Icons::supports_svg() ) {
			return;
		}
		?>
		<div class="inline-context-icon-grid">
			<?php foreach ( Inline_Context_Icons::get_curated() as $name => $icon ) : ?>
				<?php $value = Inline_Context_Icons::COLLECTION . '/' . $name; ?>
				<button type="button"
					class="inline-context-icon-choice<?php echo $value === $current ? ' is-selected' : ''; ?>"
					data-target="<?php echo esc_attr( $input_id ); ?>"
					data-value="<?php echo esc_attr( $value ); ?>"
					title="<?php echo esc_attr( $icon['label'] ); ?>"
					aria-label="<?php echo esc_attr( $icon['label'] ); ?>">
					<?php echo wp_kses( $icon['svg'], Inline_Context_Icons::allowed_svg_tags() ); ?>
				</button>
			<?php endforeach; ?>
		</div>
		<p class="description">
			<?php esc_html_e( 'Pick one of these, or type any Dashicons class in the field above.', 'inline-context' ); ?>
		</p>
		<?php
	}

	/**
	 * Add fields to the "Add New Category" form.
	 */
	public function add_category_fields() {
		wp_nonce_field( 'inline_context_category_meta', 'inline_context_category_meta_nonce' );
		?>
		<div class="form-field term-icon-closed-wrap">
			<label for="icon_closed"><?php esc_html_e( 'Icon (Closed State)', 'inline-context' ); ?></label>
			<input type="text"
				name="icon_closed"
				id="icon_closed"
				value="<?php echo esc_attr( Inline_Context_Icons::default_value( 'closed' ) ); ?>"
				class="inline-context-icon-field"
				placeholder="dashicons-info">
			<p class="description">
				<?php
				printf(
					/* translators: %s: URL to Dashicons reference */
					wp_kses_post( __( 'Enter a Dashicon class (e.g., <code>dashicons-info</code>). See <a href="%s" target="_blank">Dashicons reference</a>.', 'inline-context' ) ),
					'https://developer.wordpress.org/resource/dashicons/'
				);
				?>
			</p>
			<p class="description">
				<span id="icon-closed-preview" class="inline-context-icon-preview"></span>
			</p>
			<?php $this->render_icon_picker( 'icon_closed', Inline_Context_Icons::default_value( 'closed' ) ); ?>
		</div>

		<div class="form-field term-icon-open-wrap">
			<label for="icon_open"><?php esc_html_e( 'Icon (Open State)', 'inline-context' ); ?></label>
			<input type="text"
				name="icon_open"
				id="icon_open"
				value="<?php echo esc_attr( Inline_Context_Icons::default_value( 'open' ) ); ?>"
				class="inline-context-icon-field"
				placeholder="dashicons-info-outline">
			<p class="description">
				<?php esc_html_e( 'Icon to display when the note is expanded.', 'inline-context' ); ?>
			</p>
			<p class="description">
				<span id="icon-open-preview" class="inline-context-icon-preview"></span>
			</p>
			<?php $this->render_icon_picker( 'icon_open', Inline_Context_Icons::default_value( 'open' ) ); ?>
		</div>

		<div class="form-field term-color-wrap">
			<label for="color"><?php esc_html_e( 'Icon Color', 'inline-context' ); ?></label>
			<input type="text"
				name="color"
				id="color"
				value="#0073aa"
				class="inline-context-color-picker">
			<p class="description">
				<?php esc_html_e( 'Color for the category icon.', 'inline-context' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Add fields to the "Edit Category" form.
	 *
	 * @param WP_Term $term Current taxonomy term object.
	 * @param string  $taxonomy Current taxonomy slug.
	 */
	public function edit_category_fields( $term, $taxonomy ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $taxonomy is required by the WordPress hook signature.
		$icon_closed = get_term_meta( $term->term_id, 'icon_closed', true );
		$icon_open   = get_term_meta( $term->term_id, 'icon_open', true );
		$color       = get_term_meta( $term->term_id, 'color', true );

		// Set defaults if empty.
		$icon_closed = $icon_closed ? $icon_closed : 'dashicons-info';
		$icon_open   = $icon_open ? $icon_open : 'dashicons-info-outline';
		$color       = $color ? $color : '#0073aa';

		wp_nonce_field( 'inline_context_category_meta', 'inline_context_category_meta_nonce' );
		?>
		<tr class="form-field term-icon-closed-wrap">
			<th scope="row">
				<label for="icon_closed"><?php esc_html_e( 'Icon (Closed State)', 'inline-context' ); ?></label>
			</th>
			<td>
				<input type="text"
					name="icon_closed"
					id="icon_closed"
					value="<?php echo esc_attr( $icon_closed ); ?>"
					class="regular-text inline-context-icon-field">
				<p class="description">
					<?php
					printf(
						/* translators: %s: URL to Dashicons reference */
						wp_kses_post( __( 'Enter a Dashicon class (e.g., <code>dashicons-info</code>). See <a href="%s" target="_blank">Dashicons reference</a>.', 'inline-context' ) ),
						'https://developer.wordpress.org/resource/dashicons/'
					);
					?>
				</p>
				<p class="description">
					<span id="icon-closed-preview" class="inline-context-icon-preview"></span>
				</p>
				<?php $this->render_icon_picker( 'icon_closed', $icon_closed ); ?>
			</td>
		</tr>

		<tr class="form-field term-icon-open-wrap">
			<th scope="row">
				<label for="icon_open"><?php esc_html_e( 'Icon (Open State)', 'inline-context' ); ?></label>
			</th>
			<td>
				<input type="text"
					name="icon_open"
					id="icon_open"
					value="<?php echo esc_attr( $icon_open ); ?>"
					class="regular-text inline-context-icon-field">
				<p class="description">
					<?php esc_html_e( 'Icon to display when the note is expanded.', 'inline-context' ); ?>
				</p>
				<p class="description">
					<span id="icon-open-preview" class="inline-context-icon-preview"></span>
				</p>
				<?php $this->render_icon_picker( 'icon_open', $icon_open ); ?>
			</td>
		</tr>

		<tr class="form-field term-color-wrap">
			<th scope="row">
				<label for="color"><?php esc_html_e( 'Icon Color', 'inline-context' ); ?></label>
			</th>
			<td>
				<input type="text"
					name="color"
					id="color"
					value="<?php echo esc_attr( $color ); ?>"
					class="inline-context-color-picker">
				<p class="description">
					<?php esc_html_e( 'Color for the category icon.', 'inline-context' ); ?>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save category meta fields.
	 *
	 * @param int $term_id  Term ID.
	 * @param int $tt_id    Term taxonomy ID.
	 */
	public function save_category_meta( $term_id, $tt_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $tt_id is required by the WordPress hook signature.
		// Verify nonce.
		if (
			! isset( $_POST['inline_context_category_meta_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['inline_context_category_meta_nonce'] ) ), 'inline_context_category_meta' )
		) {
			return;
		}

		// Save icon_closed.
		if ( isset( $_POST['icon_closed'] ) ) {
			$icon_closed = Inline_Context_Icons::sanitize_value( sanitize_text_field( wp_unslash( $_POST['icon_closed'] ) ) );
			update_term_meta( $term_id, 'icon_closed', $icon_closed );
		}

		// Save icon_open.
		if ( isset( $_POST['icon_open'] ) ) {
			$icon_open = Inline_Context_Icons::sanitize_value( sanitize_text_field( wp_unslash( $_POST['icon_open'] ) ) );
			update_term_meta( $term_id, 'icon_open', $icon_open );
		}

		// Save color.
		if ( isset( $_POST['color'] ) ) {
			$color = sanitize_hex_color( wp_unslash( $_POST['color'] ) );
			if ( $color ) {
				update_term_meta( $term_id, 'color', $color );
			}
		}
	}

	/**
	 * Add custom columns to category list table.
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_category_columns( $columns ) {
		// Add after name column.
		$new_columns = array();
		foreach ( $columns as $key => $value ) {
			$new_columns[ $key ] = $value;
			if ( 'name' === $key ) {
				$new_columns['icon_preview'] = __( 'Icons', 'inline-context' );
				$new_columns['color']        = __( 'Color', 'inline-context' );
			}
		}
		return $new_columns;
	}

	/**
	 * Populate custom columns in category list table.
	 *
	 * @param string $content     Column content.
	 * @param string $column_name Column name.
	 * @param int    $term_id     Term ID.
	 * @return string Modified column content.
	 */
	public function populate_category_columns( $content, $column_name, $term_id ) {
		switch ( $column_name ) {
			case 'icon_preview':
				$icon_closed = get_term_meta( $term_id, 'icon_closed', true );
				$icon_open   = get_term_meta( $term_id, 'icon_open', true );
				$color       = get_term_meta( $term_id, 'color', true );

				if ( $icon_closed || $icon_open ) {
					$icon_closed = $icon_closed ? $icon_closed : 'dashicons-info';
					$icon_open   = $icon_open ? $icon_open : 'dashicons-info-outline';
					$color       = $color ? $color : '#0073aa';

					// Through the shared renderer, so an SVG value shows its icon
					// here rather than an empty box.
					$content = Inline_Context_Icons::render( $icon_closed, array( 'color' => $color ) )
						. ' / '
						. Inline_Context_Icons::render( $icon_open, array( 'color' => $color ) );
				} else {
					$content = '<span style="color: #999;">—</span>';
				}
				break;

			case 'color':
				$color = get_term_meta( $term_id, 'color', true );
				if ( $color ) {
					$content = sprintf(
						'<span style="display: inline-block; width: 20px; height: 20px; background-color: %s; border: 1px solid #ddd; border-radius: 3px; vertical-align: middle;"></span> <code>%s</code>',
						esc_attr( $color ),
						esc_html( $color )
					);
				} else {
					$content = '<span style="color: #999;">—</span>';
				}
				break;
		}

		return $content;
	}
}
