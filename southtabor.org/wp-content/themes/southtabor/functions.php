<?php
/**
 * South Tabor theme setup.
 *
 * Design tokens live in theme.json; component styles live in style.css.
 * This file adds block styles, the next-meeting shortcodes and the
 * "Add to calendar" link.
 *
 * @package southtabor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load style.css on the front end and in the editor.
 */
function southtabor_setup() {
	add_theme_support( 'wp-block-styles' );
	add_theme_support( 'editor-styles' );
	add_editor_style( 'style.css' );
}
add_action( 'after_setup_theme', 'southtabor_setup' );

function southtabor_enqueue_styles() {
	wp_enqueue_style(
		'southtabor',
		get_stylesheet_uri(),
		array(),
		wp_get_theme()->get( 'Version' )
	);
}
add_action( 'wp_enqueue_scripts', 'southtabor_enqueue_styles' );

/**
 * Block styles editors can pick in the Styles panel.
 */
function southtabor_register_block_styles() {
	register_block_style( 'core/button', array( 'name' => 'secondary', 'label' => __( 'Secondary', 'southtabor' ) ) );
	register_block_style( 'core/button', array( 'name' => 'event', 'label' => __( 'Event', 'southtabor' ) ) );
	register_block_style( 'core/group', array( 'name' => 'meeting-card', 'label' => __( 'Meeting card', 'southtabor' ) ) );
	register_block_style( 'core/group', array( 'name' => 'panel', 'label' => __( 'Panel', 'southtabor' ) ) );
	register_block_style( 'core/group', array( 'name' => 'notice', 'label' => __( 'Notice: alert', 'southtabor' ) ) );
	register_block_style( 'core/group', array( 'name' => 'notice-info', 'label' => __( 'Notice: info', 'southtabor' ) ) );
	register_block_style( 'core/paragraph', array( 'name' => 'street', 'label' => __( 'Street label', 'southtabor' ) ) );
	register_block_style( 'core/list', array( 'name' => 'links', 'label' => __( 'Link list', 'southtabor' ) ) );
}
add_action( 'init', 'southtabor_register_block_styles' );

function southtabor_register_pattern_category() {
	register_block_pattern_category( 'southtabor', array( 'label' => __( 'South Tabor', 'southtabor' ) ) );
}
add_action( 'init', 'southtabor_register_pattern_category' );

/**
 * Board meeting schedule. Change it here, or from a plugin with the
 * `southtabor_meeting_settings` filter.
 *
 * @return array
 */
function southtabor_meeting_settings() {
	return apply_filters(
		'southtabor_meeting_settings',
		array(
			'title'      => 'STNA Board Meeting',
			'weekday'    => 4,          // ISO-8601: 4 = Thursday.
			'nth'        => 3,          // Third Thursday.
			'skip'       => array( 12 ), // No meeting in December.
			'start'      => '19:00',
			'end'        => '20:30',
			'location'   => "St. Mark's Church, 5415 SE Powell Blvd, Portland, OR 97206",
			'details'    => 'All are welcome at any STNA meeting. Enter from the north parking lot.',
		)
	);
}

/**
 * The next board meeting that hasn't ended yet.
 *
 * @return array{start: DateTimeImmutable, end: DateTimeImmutable}|null
 */
function southtabor_next_meeting() {
	$s     = southtabor_meeting_settings();
	$tz    = wp_timezone();
	$now   = new DateTimeImmutable( 'now', $tz );
	$month = $now->modify( 'first day of this month' )->setTime( 0, 0 );

	for ( $i = 0; $i < 14; $i++ ) {
		$m = $month->modify( "+{$i} months" );
		if ( in_array( (int) $m->format( 'n' ), $s['skip'], true ) ) {
			continue;
		}
		$offset = ( $s['weekday'] - (int) $m->format( 'N' ) + 7 ) % 7;
		$day    = $m->modify( '+' . ( $offset + 7 * ( $s['nth'] - 1 ) ) . ' days' );

		list( $sh, $sm ) = array_map( 'intval', explode( ':', $s['start'] ) );
		list( $eh, $em ) = array_map( 'intval', explode( ':', $s['end'] ) );
		$start = $day->setTime( $sh, $sm );
		$end   = $day->setTime( $eh, $em );

		if ( $end > $now ) {
			return array( 'start' => $start, 'end' => $end );
		}
	}
	return null;
}

/**
 * "7–8:30 p.m." in the site's house style.
 */
function southtabor_time_range( DateTimeImmutable $start, DateTimeImmutable $end ) {
	$fmt = function ( DateTimeImmutable $t ) {
		return '00' === $t->format( 'i' ) ? $t->format( 'g' ) : $t->format( 'g:i' );
	};
	$suffix = 'pm' === $end->format( 'a' ) ? 'p.m.' : 'a.m.';
	return $fmt( $start ) . '–' . $fmt( $end ) . ' ' . $suffix;
}

/**
 * [stna_next_meeting] — roundel date stamp, label, date and time.
 */
function southtabor_next_meeting_shortcode() {
	$next = southtabor_next_meeting();
	if ( ! $next ) {
		return '';
	}
	$start = $next['start'];
	ob_start();
	?>
	<div class="st-meeting__head">
		<div class="st-roundel" aria-hidden="true">
			<b><?php echo esc_html( $start->format( 'j' ) ); ?></b>
			<span><?php echo esc_html( $start->format( 'M' ) ); ?></span>
		</div>
		<div>
			<p class="is-style-street"><?php esc_html_e( 'Next board meeting', 'southtabor' ); ?></p>
			<h2 class="st-meeting__date">
				<time datetime="<?php echo esc_attr( $start->format( 'c' ) ); ?>"><?php echo esc_html( $start->format( 'l, M j' ) ); ?></time>
			</h2>
		</div>
	</div>
	<p class="st-meeting__when"><?php echo esc_html( southtabor_time_range( $start, $next['end'] ) ); ?></p>
	<?php
	return trim( ob_get_clean() );
}
add_shortcode( 'stna_next_meeting', 'southtabor_next_meeting_shortcode' );

/**
 * Google Calendar link for the next board meeting.
 */
function southtabor_calendar_url() {
	$next = southtabor_next_meeting();
	if ( ! $next ) {
		return '';
	}
	$s = southtabor_meeting_settings();
	return add_query_arg(
		array(
			'action'   => 'TEMPLATE',
			'text'     => rawurlencode( $s['title'] ),
			'dates'    => $next['start']->format( 'Ymd\THis' ) . '/' . $next['end']->format( 'Ymd\THis' ),
			'ctz'      => rawurlencode( wp_timezone_string() ),
			'location' => rawurlencode( $s['location'] ),
			'details'  => rawurlencode( $s['details'] ),
		),
		'https://calendar.google.com/calendar/render'
	);
}

/**
 * A Button block with the extra class `stna-add-to-calendar` links to the
 * next meeting, whatever URL was typed into it.
 */
function southtabor_calendar_button( $block_content ) {
	if ( false === strpos( $block_content, 'stna-add-to-calendar' ) ) {
		return $block_content;
	}
	$url = southtabor_calendar_url();
	if ( ! $url ) {
		return '';
	}
	$tags = new WP_HTML_Tag_Processor( $block_content );
	if ( $tags->next_tag( 'a' ) ) {
		$tags->set_attribute( 'href', esc_url_raw( $url ) );
		$tags->set_attribute( 'target', '_blank' );
		$tags->set_attribute( 'rel', 'noopener' );
	}
	return $tags->get_updated_html();
}
add_filter( 'render_block_core/button', 'southtabor_calendar_button' );

/**
 * Block templates run shortcodes before patterns and template parts are
 * expanded, so a Shortcode block inside one would print its raw text.
 * Run shortcodes when the Shortcode block itself renders.
 */
function southtabor_render_shortcode_block( $block_content ) {
	return do_shortcode( $block_content );
}
add_filter( 'render_block_core/shortcode', 'southtabor_render_shortcode_block' );

/**
 * Many older posts open with their featured image in the post body, so the
 * single-post template would show it twice. Skip the template's copy when
 * the body already has it.
 */
function southtabor_skip_duplicate_featured_image( $block_content, $parsed_block, $block ) {
	if ( '' === $block_content || ! is_singular() || isset( $block->context['queryId'] ) ) {
		return $block_content;
	}
	$post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : 0;
	if ( $post_id !== get_queried_object_id() ) {
		return $block_content;
	}
	$thumb_id = get_post_thumbnail_id( $post_id );
	$file     = $thumb_id ? get_attached_file( $thumb_id ) : '';
	if ( ! $file ) {
		return $block_content;
	}
	$content = get_post_field( 'post_content', $post_id );
	// Sized copies share the original's name: photo.jpg, photo-1024x512.jpg, photo-scaled.jpg.
	$name = preg_replace( '/-scaled$/', '', pathinfo( $file, PATHINFO_FILENAME ) );
	if ( false !== strpos( $content, 'wp-image-' . $thumb_id . '"' ) || false !== strpos( $content, '/' . $name ) ) {
		return '';
	}
	return $block_content;
}
add_filter( 'render_block_core/post-featured-image', 'southtabor_skip_duplicate_featured_image', 10, 3 );

/**
 * Next-meeting block: the same output as [stna_next_meeting], but the
 * editor shows a live preview instead of a Shortcode box.
 */
function southtabor_register_blocks() {
	register_block_type(
		get_theme_file_path( 'blocks/next-meeting' ),
		array( 'render_callback' => 'southtabor_next_meeting_shortcode' )
	);
}
add_action( 'init', 'southtabor_register_blocks' );

/**
 * [stna_copyright] — footer fine print with the current year.
 */
function southtabor_copyright_shortcode() {
	return sprintf(
		'<p class="st-footer__fine">Copyright © 2013–%s South Tabor Neighborhood Association. A member of SE Uplift Neighborhood Coalition.</p>',
		esc_html( wp_date( 'Y' ) )
	);
}
add_shortcode( 'stna_copyright', 'southtabor_copyright_shortcode' );

/**
 * Site icon: the theme's "ST under three trees" icon in assets/icons/, in place of
 * the Site Icon setting. WordPress builds the favicon, Apple touch icon, Android and
 * Windows tile tags and the /favicon.ico redirect from get_site_icon_url(), so
 * filtering it covers them all. Return false from `southtabor_use_theme_icon` to
 * use the Site Icon setting instead.
 */
function southtabor_icon_url( $file ) {
	return add_query_arg( 'ver', wp_get_theme()->get( 'Version' ), get_theme_file_uri( 'assets/icons/' . $file ) );
}

function southtabor_site_icon_url( $url, $size ) {
	if ( ! apply_filters( 'southtabor_use_theme_icon', true ) ) {
		return $url;
	}
	if ( 180 === (int) $size ) {
		return southtabor_icon_url( 'apple-touch-icon.png' ); // Square; iOS rounds the corners.
	}
	if ( $size <= 32 ) {
		return southtabor_icon_url( 'icon-32.png' );
	}
	return southtabor_icon_url( $size <= 192 ? 'icon-192.png' : 'icon-512.png' );
}
add_filter( 'get_site_icon_url', 'southtabor_site_icon_url', 10, 2 );

/**
 * Offer the SVG first, so browsers that support it get a sharp icon at any size.
 */
function southtabor_site_icon_svg( $meta_tags ) {
	if ( apply_filters( 'southtabor_use_theme_icon', true ) ) {
		array_unshift(
			$meta_tags,
			sprintf( '<link rel="icon" href="%s" type="image/svg+xml" />', esc_url( southtabor_icon_url( 'favicon.svg' ) ) )
		);
	}
	return $meta_tags;
}
add_filter( 'site_icon_meta_tags', 'southtabor_site_icon_svg' );

/**
 * Save the sized copies of uploaded JPEGs and PNGs as WebP, which is usually 25–35%
 * smaller. The original upload is kept as it is, and posts that link to an older
 * JPEG or PNG copy keep working; WordPress lists the WebP copies in each image's
 * srcset, so browsers download those.
 */
function southtabor_webp_output( $formats ) {
	$formats['image/jpeg'] = 'image/webp';
	$formats['image/png']  = 'image/webp';
	return $formats;
}
add_filter( 'image_editor_output_format', 'southtabor_webp_output' );

/**
 * WordPress saves WebP at quality 86, which is barely smaller than its JPEGs at 82.
 * At 80, WebP looks the same as those JPEGs and is about a quarter smaller.
 */
function southtabor_webp_quality( $quality, $mime_type ) {
	return 'image/webp' === $mime_type ? 80 : $quality;
}
add_filter( 'wp_editor_set_quality', 'southtabor_webp_quality', 10, 2 );

/**
 * No emoji script: every current browser draws emoji itself.
 */
function southtabor_disable_emoji() {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'embed_head', 'print_emoji_detection_script' );
	remove_action( 'enqueue_embed_scripts', 'wp_enqueue_emoji_styles' );
	add_filter( 'emoji_svg_url', '__return_false' );
}
add_action( 'init', 'southtabor_disable_emoji' );

/**
 * Load Contact Form 7's scripts and styles only on pages with a form.
 */
function southtabor_page_has_form() {
	if ( ! is_singular() ) {
		return false;
	}
	$post = get_queried_object();
	return $post instanceof WP_Post
		&& ( has_shortcode( $post->post_content, 'contact-form-7' )
			|| has_block( 'contact-form-7/contact-form-selector', $post ) );
}
add_filter( 'wpcf7_load_js', 'southtabor_page_has_form' );
add_filter( 'wpcf7_load_css', 'southtabor_page_has_form' );

/**
 * Preload the heading and body fonts, so the first view doesn't redraw when they arrive.
 */
function southtabor_preload_fonts() {
	foreach ( array( 'ZillaSlab-SemiBold.woff2', 'PublicSans-Variable.woff2' ) as $font ) {
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin />' . "\n",
			esc_url( get_theme_file_uri( 'assets/fonts/' . $font ) )
		);
	}
}
add_action( 'wp_head', 'southtabor_preload_fonts', 1 );
