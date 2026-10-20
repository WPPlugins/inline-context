<?php
/**
 * Glossary rendering for the Inline Context plugin.
 *
 * Lists reusable notes on a page the author chooses, grouped alphabetically or
 * by category. The notes are the same ones already explaining themselves inline
 * throughout the site, so a glossary built this way cannot drift out of date
 * with the prose the way a hand-maintained page does.
 *
 * Deliberately not a custom post type archive. `inline_context_note` is
 * registered private on purpose, and making it public would change URLs,
 * sitemaps and site search for every existing install. A block also lets the
 * author curate: a glossary is usually a chosen subset rather than every note
 * ever written, which an archive would force.
 *
 * @package InlineContext
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Inline_Context_Glossary
 */
class Inline_Context_Glossary {

	/**
	 * Anchors handed out for the response being rendered.
	 *
	 * @var array
	 */
	private static $anchors = array();

	/**
	 * The page those anchors belong to, so a new one starts clean.
	 *
	 * @var int|null
	 */
	private static $anchors_for = null;


	/**
	 * Register hooks.
	 */
	public function init() {
		add_shortcode( 'inline_context_glossary', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'localize_block_data' ) );
	}

	/**
	 * Register the glossary block.
	 */
	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		// Pre-register the block's editor stylesheet so it can depend on the
		// Dashicons font. The editor canvas is an iframe that receives only
		// the styles tied to a block, so a category still on a Dashicon drew
		// an empty box in the preview while looking right on the published
		// page. Registering under the handle register_block_type() would
		// generate makes it keep this registration instead of making its own.
		if ( is_admin() && Inline_Context_Icons::needs_dashicons_font() ) {
			wp_register_style(
				'inline-context-glossary-editor-style',
				plugins_url( 'build/glossary.css', __DIR__ ),
				array( 'dashicons' ),
				INLINE_CONTEXT_VERSION
			);
		}

		register_block_type(
			dirname( __DIR__ ) . '/blocks/glossary',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
	}

	/**
	 * Prepare the editor for the block's server-rendered preview.
	 *
	 * The block's editor script has its own handle, so it cannot read the data
	 * localised for the format toolbar.
	 */
	public function localize_block_data() {
		$categories = inline_context_get_categories();

		wp_localize_script(
			'inline-context-glossary-editor-script',
			'inlineContextGlossaryData',
			array( 'categories' => array_values( $categories ) )
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations(
				'inline-context-glossary-editor-script',
				'inline-context',
				plugin_dir_path( __DIR__ ) . 'languages'
			);
		}
	}

	/**
	 * Render the block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string Markup.
	 */
	public static function render_block( $attributes ) {
		$attributes = wp_parse_args(
			$attributes,
			array(
				'onlyReusable'   => true,
				'groupBy'        => 'letter',
				'categories'     => array(),
				'showUsage'      => false,
				'hideUnused'     => false,
				'showIcons'      => true,
				'showJumpBar'    => true,
				'structuredData' => true,
				'headingLevel'   => 2,
			)
		);

		$html = self::render(
			array(
				'only_reusable'      => (bool) $attributes['onlyReusable'],
				'group_by'           => $attributes['groupBy'],
				'categories'         => (array) $attributes['categories'],
				'show_usage'         => (bool) $attributes['showUsage'],
				'hide_unused'        => (bool) $attributes['hideUnused'],
				'show_icons'         => (bool) $attributes['showIcons'],
				'show_jump_bar'      => (bool) $attributes['showJumpBar'],
				'structured_data'    => (bool) $attributes['structuredData'],
				'heading_level'      => (int) $attributes['headingLevel'],
				'wrapper_attributes' => function_exists( 'get_block_wrapper_attributes' )
					? get_block_wrapper_attributes( array( 'class' => 'wp-inline-context-glossary' ) )
					: '',
			)
		);

		// Nothing to list: say so while editing, so the author can see the
		// block is working and their filters are simply too narrow, but print
		// nothing at all on the published page.
		if ( '' === $html && defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return sprintf(
				'<p class="wp-inline-context-glossary__empty">%s</p>',
				esc_html__( 'No notes match these settings yet. Mark notes as reusable, or widen the category filter.', 'inline-context' )
			);
		}

		return $html;
	}

	/**
	 * Default options.
	 *
	 * @return array Defaults.
	 */
	public static function defaults() {
		return array(
			// Only reusable notes: a one-off note written for a single sentence
			// is rarely glossary material.
			'only_reusable'      => true,
			// One of letter, category or none.
			'group_by'           => 'letter',
			// Category slugs to include; empty means all.
			'categories'         => array(),
			'show_usage'         => false,
			'hide_unused'        => false,
			'show_icons'         => true,
			// A jump bar only earns its place over a list long enough to scroll.
			'show_jump_bar'      => true,
			// DefinedTermSet markup for search engines.
			'structured_data'    => true,
			'heading_level'      => 2,
			// Escaped attribute string for the outer element, so the block can
			// pass through theme alignment and colour support.
			'wrapper_attributes' => '',
		);
	}

	/**
	 * Shortcode handler.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string Rendered glossary.
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'only_reusable'   => 'true',
				'group_by'        => 'letter',
				'categories'      => '',
				'show_usage'      => 'false',
				'hide_unused'     => 'false',
				'show_icons'      => 'true',
				'show_jump_bar'   => 'true',
				'structured_data' => 'true',
				'heading_level'   => '2',
			),
			is_array( $atts ) ? $atts : array(),
			'inline_context_glossary'
		);

		return self::render(
			array(
				'only_reusable'   => self::to_bool( $atts['only_reusable'] ),
				'group_by'        => $atts['group_by'],
				'categories'      => array_filter( array_map( 'trim', explode( ',', (string) $atts['categories'] ) ) ),
				'show_usage'      => self::to_bool( $atts['show_usage'] ),
				'hide_unused'     => self::to_bool( $atts['hide_unused'] ),
				'show_icons'      => self::to_bool( $atts['show_icons'] ),
				'show_jump_bar'   => self::to_bool( $atts['show_jump_bar'] ),
				'structured_data' => self::to_bool( $atts['structured_data'] ),
				'heading_level'   => (int) $atts['heading_level'],
			)
		);
	}

	/**
	 * Interpret a shortcode truthiness value.
	 *
	 * @param mixed $value Raw value.
	 * @return bool Parsed boolean.
	 */
	private static function to_bool( $value ) {
		return in_array( strtolower( (string) $value ), array( '1', 'true', 'yes', 'on' ), true );
	}

	/**
	 * Fetch the notes a glossary should list.
	 *
	 * @param array $args Options, see defaults().
	 * @return WP_Post[] Notes, ordered by title.
	 */
	public static function get_notes( $args = array() ) {
		$args = wp_parse_args( $args, self::defaults() );

		$query = array(
			'post_type'      => 'inline_context_note',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);

		if ( $args['only_reusable'] ) {
			$query['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A glossary is a deliberate, cached-by-the-page listing.
				array(
					'key'     => 'is_reusable',
					'value'   => '1',
					'compare' => '=',
				),
			);
		}

		if ( ! empty( $args['categories'] ) ) {
			$query['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filtering by category is the point of the option.
				array(
					'taxonomy' => 'inline_context_category',
					'field'    => 'slug',
					'terms'    => (array) $args['categories'],
				),
			);
		}

		/**
		 * Filters the query behind a glossary listing.
		 *
		 * A glossary lists everything by design, so the query is unbounded.
		 * On a site with thousands of notes that is a lot to load into one
		 * page, and this is the seam for capping it - with `posts_per_page`,
		 * or by paging it, without having to fork the renderer.
		 *
		 * @since 2.9.2
		 *
		 * @param array $query WP_Query arguments.
		 * @param array $args  Resolved glossary options, see defaults().
		 */
		$query = apply_filters( 'inline_context_glossary_query_args', $query, $args );

		$notes = get_posts( $query );

		if ( $args['hide_unused'] ) {
			$notes = array_values(
				array_filter(
					$notes,
					function ( $note ) {
						return (int) get_post_meta( $note->ID, 'usage_count', true ) > 0;
					}
				)
			);
		}

		return $notes;
	}

	/**
	 * Group notes for display.
	 *
	 * @param WP_Post[] $notes Notes.
	 * @param string    $group_by 'letter', 'category' or 'none'.
	 * @return array Heading => notes.
	 */
	public static function group( $notes, $group_by = 'letter' ) {
		if ( 'none' === $group_by ) {
			return array( '' => $notes );
		}

		$grouped = array();

		foreach ( $notes as $note ) {
			if ( 'category' === $group_by ) {
				// get_the_terms(), not wp_get_object_terms(): the latter goes
				// to the database for every note, while this reads the term
				// cache the note query has already filled. Measured over 15
				// notes that is 15 queries against none.
				$terms = get_the_terms( $note->ID, 'inline_context_category' );
				$keys  = $terms && ! is_wp_error( $terms )
					? wp_list_pluck( $terms, 'name' )
					: array( __( 'Uncategorised', 'inline-context' ) );
			} else {
				// First character, with accents folded so "Élan" files under E
				// rather than in a group of its own. Anything that is not a
				// letter is collected together, which is what a printed
				// glossary does with numerals and symbols.
				$title = remove_accents( $note->post_title );
				$first = strtoupper( substr( $title, 0, 1 ) );
				$keys  = array( preg_match( '/[A-Z]/', $first ) ? $first : '#' );
			}

			foreach ( $keys as $key ) {
				if ( ! isset( $grouped[ $key ] ) ) {
					$grouped[ $key ] = array();
				}
				$grouped[ $key ][] = $note;
			}
		}

		uksort( $grouped, 'strnatcasecmp' );

		return $grouped;
	}

	/**
	 * Render the glossary.
	 *
	 * @param array $args Options, see defaults().
	 * @return string Markup, empty when there is nothing to list.
	 */
	public static function render( $args = array() ) {
		$args  = wp_parse_args( $args, self::defaults() );
		$notes = self::get_notes( $args );

		if ( empty( $notes ) ) {
			return '';
		}

		$grouped = self::group( $notes, $args['group_by'] );
		$level   = min( 6, max( 2, (int) $args['heading_level'] ) );

		// Fetched once for the whole list rather than per note: a glossary is
		// the one place where every category is likely to appear.
		$categories = $args['show_icons'] ? inline_context_get_categories() : array();

		$has_icons = false;
		$out       = '';

		// Collected while rendering, so the markup search engines read and the
		// markup people read cannot describe different sets of terms.
		$terms = array();

		// Claimed before anything is printed, because the jump bar links to
		// the headings. Were each side to ask for its own anchor, the bar
		// would take `glossary-group-a` and the heading, finding it held,
		// would call itself `glossary-group-a-2` - and every link would miss.
		$group_anchors = array();
		foreach ( array_keys( $grouped ) as $heading ) {
			if ( '' !== $heading ) {
				$group_anchors[ $heading ] = self::group_anchor( $heading );
			}
		}

		// Only over letter groups: a handful of category names is already a
		// list you can take in at a glance, and repeating them above the
		// glossary would just be the same list twice.
		if ( $args['show_jump_bar'] && 'letter' === $args['group_by'] && count( $grouped ) > 1 ) {
			$out .= self::render_jump_bar( $group_anchors );
		}

		foreach ( $grouped as $heading => $group_notes ) {
			if ( '' !== $heading ) {
				$out .= sprintf(
					'<h%1$d class="wp-inline-context-glossary__heading" id="%2$s">%3$s</h%1$d>',
					$level,
					esc_attr( $group_anchors[ $heading ] ),
					esc_html( $heading )
				);
			}

			$out .= '<dl class="wp-inline-context-glossary__list">';

			foreach ( $group_notes as $note ) {
				$anchor = self::term_anchor( $note );
				$icon   = self::render_icon( $note, $categories );

				if ( '' !== $icon ) {
					$has_icons = true;
				}

				$terms[] = array(
					'title'   => $note->post_title,
					'anchor'  => $anchor,
					'content' => $note->post_content,
				);

				$out .= sprintf(
					'<dt class="wp-inline-context-glossary__term" id="%s">%s%s</dt>',
					esc_attr( $anchor ),
					$icon,
					esc_html( $note->post_title )
				);

				$out .= '<dd class="wp-inline-context-glossary__definition">';
				$out .= wp_kses_post( wpautop( $note->post_content ) );

				if ( $args['show_usage'] ) {
					$out .= self::render_usage( $note );
				}

				$out .= '</dd>';
			}

			$out .= '</dl>';
		}

		// Only indent for the icon gutter when something will stand in it.
		// Without this, a note that has no category starts a few pixels to the
		// left of its neighbours and the column of terms looks ragged.
		$modifier = $has_icons ? 'wp-inline-context-glossary--with-icons' : '';

		if ( $args['structured_data'] ) {
			$out .= self::render_schema( $terms );
		}

		// Already escaped: either built here, or the output of
		// get_block_wrapper_attributes().
		return '<div ' . self::wrapper( $args['wrapper_attributes'], $modifier ) . '>' . $out . '</div>';
	}

	/**
	 * Attributes for the outer element.
	 *
	 * The block passes the output of get_block_wrapper_attributes(), which is
	 * escaped and carries the theme's alignment and colour support. render()
	 * is public, though, so a caller could pass anything. An attribute string
	 * is not something esc_attr() can repair - escaping it would break the
	 * block's own markup - so anything able to close the tag and open another
	 * is refused outright and the plain class is used instead.
	 *
	 * @param string $attributes Attribute string supplied by the caller.
	 * @param string $modifier   Extra class this listing needs, or ''.
	 * @return string Attribute string, safe to place inside a tag.
	 */
	private static function wrapper( $attributes, $modifier ) {
		if ( '' === $attributes || ! is_string( $attributes ) || preg_match( '/[<>]/', $attributes ) ) {
			$classes = trim( 'wp-inline-context-glossary ' . $modifier );

			return sprintf( 'class="%s"', esc_attr( $classes ) );
		}

		// The caller's attributes already carry the base class; only the
		// modifier has to be folded in.
		if ( '' === $modifier ) {
			return $attributes;
		}

		if ( false !== strpos( $attributes, 'class="' ) ) {
			return preg_replace( '/class="/', 'class="' . esc_attr( $modifier ) . ' ', $attributes, 1 );
		}

		return $attributes . sprintf( ' class="%s"', esc_attr( $modifier ) );
	}

	/**
	 * Anchor for one entry, unique within the page.
	 *
	 * Two notes may carry the same title, and a title made only of
	 * punctuation sanitises to nothing at all. Either produced a duplicate or
	 * empty id, which is invalid HTML and leaves a deep link reaching only the
	 * first of them.
	 *
	 * @param WP_Post $note Note.
	 * @return string Anchor id.
	 */
	private static function term_anchor( $note ) {
		$slug = sanitize_title( $note->post_title );

		if ( '' === $slug ) {
			$slug = 'note-' . $note->ID;
		}

		return self::reserve_anchor( 'glossary-' . $slug );
	}

	/**
	 * Render the glossary as DefinedTermSet markup.
	 *
	 * A glossary page is the one place where this vocabulary earns its place.
	 * Scattered across inline notes, a DefinedTerm says little: the note is an
	 * aside inside an article about something else. Gathered on a page the
	 * author built as a reference, the same notes are exactly what the
	 * vocabulary describes, and a search engine can present them as a glossary
	 * rather than guessing from a definition list.
	 *
	 * Emitted on the front end only. In the editor preview it would be noise,
	 * and there is no canonical URL there to anchor the terms to.
	 *
	 * @param array $terms Collected entries: title, anchor, content.
	 * @return string Script tag, or an empty string when there is nothing to say.
	 */
	private static function render_schema( $terms ) {
		if ( empty( $terms ) || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return '';
		}

		$page = get_permalink();
		if ( ! $page ) {
			return '';
		}

		// A page may hold more than one glossary - a definitions list and a
		// sources list, say - and each needs an id of its own.
		static $sequence = 0;
		++$sequence;
		$set_id = $page . '#inline-context-glossary-' . $sequence;

		$defined = array();
		foreach ( $terms as $term ) {
			$url = $page . '#' . $term['anchor'];

			// Schema wants prose, not markup. wpautop() is deliberately not
			// applied first: the paragraphs would only become the newlines
			// that are stripped on the next line.
			$description = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $term['content'] ) ) );

			$defined[] = array(
				'@type'            => 'DefinedTerm',
				// The anchor is unique across the whole page, including where
				// two glossaries list the same note, so it identifies the
				// node on its own.
				'@id'              => $url,
				'name'             => $term['title'],
				'description'      => $description,
				'url'              => $url,
				'inDefinedTermSet' => $set_id,
			);
		}

		$schema = array(
			'@context'       => 'https://schema.org',
			'@type'          => 'DefinedTermSet',
			'@id'            => $set_id,
			'name'           => get_the_title(),
			'url'            => $page,
			'inLanguage'     => get_bloginfo( 'language' ),
			'hasDefinedTerm' => $defined,
		);

		/**
		 * Filters the glossary's structured data before it is printed.
		 *
		 * Return an empty array to print nothing - useful where an SEO plugin
		 * already describes the page and two DefinedTermSets would compete.
		 *
		 * @since 2.10.0
		 *
		 * @param array $schema The schema.org structure.
		 * @param array $terms  The entries it was built from.
		 */
		$schema = apply_filters( 'inline_context_glossary_schema', $schema, $terms );

		if ( empty( $schema ) ) {
			return '';
		}

		// The HEX flags matter more than readability here: without them a note
		// containing </script> would end the tag and the rest would be parsed
		// as markup.
		$json = wp_json_encode(
			$schema,
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);

		if ( false === $json ) {
			return '';
		}

		return '<script type="application/ld+json">' . $json . '</script>';
	}

	/**
	 * Render the A-Z jump bar.
	 *
	 * Only the letters that have entries are listed. Offering the whole
	 * alphabet would mean most of the links lead nowhere, which is worse than
	 * a shorter bar.
	 *
	 * @param array $group_anchors Heading => anchor, in display order.
	 * @return string Markup.
	 */
	private static function render_jump_bar( $group_anchors ) {
		$links = array();

		foreach ( $group_anchors as $heading => $anchor ) {
			$links[] = sprintf(
				'<li><a href="#%s">%s</a></li>',
				esc_attr( $anchor ),
				esc_html( $heading )
			);
		}

		return sprintf(
			'<nav class="wp-inline-context-glossary__jump" aria-label="%s"><ul>%s</ul></nav>',
			esc_attr__( 'Jump to a letter', 'inline-context' ),
			implode( '', $links )
		);
	}

	/**
	 * Forget the anchors handed out so far.
	 *
	 * Anchors have to be unique within one response, not within one call: a
	 * page may hold two glossaries - a definitions list and a sources list,
	 * say - and a note listed in both would otherwise carry the same id twice.
	 * So the registry outlives a single render().
	 *
	 * Rendering resets it by itself when the page being rendered changes. A
	 * process that produces several responses without that changing - a test
	 * suite, or WP-CLI rendering in a loop - has to say so itself.
	 */
	public static function reset_anchors() {
		self::$anchors     = array();
		self::$anchors_for = null;
	}

	/**
	 * Claim an anchor, numbering it if it is already taken.
	 *
	 * @param string $base Anchor without a suffix.
	 * @return string Anchor nothing else on the page is using.
	 */
	private static function reserve_anchor( $base ) {
		$page = (int) get_the_ID();

		if ( self::$anchors_for !== $page ) {
			self::reset_anchors();
			self::$anchors_for = $page;
		}

		// Numbered the way a file manager numbers a duplicate, so the first
		// one keeps the clean anchor. The loop also covers a base that is
		// already a number somebody else holds.
		$anchor = $base;
		$suffix = 1;
		while ( isset( self::$anchors[ $anchor ] ) ) {
			++$suffix;
			$anchor = $base . '-' . $suffix;
		}

		self::$anchors[ $anchor ] = true;

		return $anchor;
	}

	/**
	 * Anchor for a group heading.
	 *
	 * A heading like "#" is thrown away entirely by sanitize_title(), which
	 * would leave the numerals group with an empty, unlinkable id.
	 *
	 * @param string $heading Group heading.
	 * @return string Anchor id.
	 */
	private static function group_anchor( $heading ) {
		$slug = sanitize_title( $heading );

		if ( '' === $slug ) {
			$slug = 'other';
		}

		return self::reserve_anchor( 'glossary-group-' . $slug );
	}

	/**
	 * Render the category icon for one note.
	 *
	 * The same icon the note shows inline throughout the site, so a reader
	 * arriving at the glossary recognises the entries they have been clicking.
	 *
	 * @param WP_Post $note       Note.
	 * @param array   $categories Categories, keyed by slug.
	 * @return string Markup, empty when the note has no category.
	 */
	private static function render_icon( $note, $categories ) {
		if ( empty( $categories ) ) {
			return '';
		}

		// See group(): the cached read, not the per-note query.
		$terms = get_the_terms( $note->ID, 'inline_context_category' );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return '';
		}

		$terms = array_values( $terms );
		$slug  = $terms[0]->slug;
		if ( ! isset( $categories[ $slug ] ) ) {
			return '';
		}

		return sprintf(
			'<span class="wp-inline-context-glossary__icon">%s</span>',
			Inline_Context_Icons::render(
				$categories[ $slug ]['icon_closed'],
				array(
					'color' => $categories[ $slug ]['color'],
					'size'  => 16,
				)
			)
		);
	}

	/**
	 * Find where a note sits inside a post.
	 *
	 * The anchor lives only in the post's own markup - usage meta records
	 * which posts use a note and how often, not where - so the content is
	 * read once per post and remembered for the rest of the request. A
	 * glossary lists many notes across few posts, so parsing per note would
	 * read the same article over and over.
	 *
	 * @param int $post_id Post the note is used in.
	 * @param int $note_id Note.
	 * @return string Anchor id, or an empty string when the note is no longer
	 *                in that post's content.
	 */
	private static function find_anchor( $post_id, $note_id ) {
		static $anchors = array();

		if ( ! isset( $anchors[ $post_id ] ) ) {
			$anchors[ $post_id ] = self::map_anchors( $post_id );
		}

		return isset( $anchors[ $post_id ][ $note_id ] )
			? $anchors[ $post_id ][ $note_id ]
			: '';
	}

	/**
	 * Map every note in a post to its anchor.
	 *
	 * Matched with a regular expression rather than DOMDocument: the cached
	 * note content these tags carry is HTML-escaped in post content, so no
	 * angle bracket can appear inside the tag to break the match, and a
	 * glossary page would otherwise build a document tree per article just to
	 * read two attributes.
	 *
	 * @param int $post_id Post.
	 * @return array Note ID => anchor id.
	 */
	private static function map_anchors( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post || ! preg_match_all(
			'/<a\b[^>]*class="[^"]*wp-inline-context[^"]*"[^>]*>/i',
			$post->post_content,
			$tags
		) ) {
			return array();
		}

		$map = array();

		foreach ( $tags[0] as $tag ) {
			if ( ! preg_match( '/data-note-id="(\d+)"/', $tag, $note )
				|| ! preg_match( '/data-anchor-id="([^"]+)"/', $tag, $anchor ) ) {
				continue;
			}

			// First occurrence wins: a note used several times in one article
			// should take the reader to where they meet it first.
			$note_id = (int) $note[1];
			if ( ! isset( $map[ $note_id ] ) ) {
				$map[ $note_id ] = $anchor[1];
			}
		}

		return $map;
	}

	/**
	 * Render the "used in" line for one note.
	 *
	 * Reuses the data behind the Notes Library's Used In column rather than
	 * counting again.
	 *
	 * @param WP_Post $note Note.
	 * @return string Markup, empty when the note is unused.
	 */
	private static function render_usage( $note ) {
		$used_in = get_post_meta( $note->ID, 'used_in_posts', true );
		if ( ! is_array( $used_in ) || empty( $used_in ) ) {
			return '';
		}

		$links = array();
		foreach ( $used_in as $usage ) {
			$post_id = is_array( $usage ) ? ( $usage['post_id'] ?? 0 ) : (int) $usage;
			if ( ! $post_id || 'publish' !== get_post_status( $post_id ) ) {
				continue;
			}

			// Link to the note's own place in the article rather than the top
			// of it. The frontend script opens a note whose anchor matches the
			// hash and scrolls to it, and without JavaScript the same hash
			// lands on that note's endnote, so the reader arrives at the
			// passage either way instead of having to hunt for the term.
			$url    = get_permalink( $post_id );
			$anchor = self::find_anchor( $post_id, $note->ID );
			if ( '' !== $anchor ) {
				$url .= '#' . $anchor;
			}

			$links[] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( $url ),
				esc_html( get_the_title( $post_id ) )
			);
		}

		if ( empty( $links ) ) {
			return '';
		}

		return sprintf(
			'<p class="wp-inline-context-glossary__usage">%s %s</p>',
			esc_html__( 'Used in:', 'inline-context' ),
			wp_kses( implode( ', ', $links ), array( 'a' => array( 'href' => array() ) ) )
		);
	}
}
