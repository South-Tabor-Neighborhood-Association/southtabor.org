<?php
/**
 * The sidebar's link sections, edited on the Sidebar page in wp-admin.
 *
 * Each section has a heading and a list of links. A link points at a page
 * (and is hidden while that page isn't published) or at any address. The
 * southtabor/sidebar-links block renders them all.
 *
 * Stored in the southtabor_sidebar option. Until that is saved, the sidebar
 * uses southtabor_sidebar_defaults(), which matches the old fixed sidebar, so a
 * fresh production dump gets the same sidebar again.
 *
 * @package southtabor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SOUTHTABOR_SIDEBAR_OPTION = 'southtabor_sidebar';

/**
 * The old fixed sidebar. Links go to the page at each path, or to the path
 * itself when there is no such page.
 */
function southtabor_sidebar_defaults() {
	$sections = array(
		'Resources & Directory' => array(
			array( 'neighborhood-resources/neighborhood-directory', 'Neighborhood Directory' ),
			array( 'neighborhood-resources/borrow', 'Items That Can Be Borrowed' ),
			array( '/?s=kiosk', 'Info Kiosks' ),
			array( 'calendar', 'Calendar' ),
			array( 'newsletter', 'South Tabor Newsletter' ),
		),
		'Board & Committees'    => array(
			array( 'board-and-committees', 'Board & Committees' ),
			array( 'land-use', 'Land Use Committee' ),
			array( 'land-use/land-use-transportation-resources', 'Land Use and Transportation Resources' ),
		),
	);
	$out = array( 'sections' => array() );
	foreach ( $sections as $heading => $links ) {
		$section = array( 'heading' => $heading, 'links' => array() );
		foreach ( $links as $l ) {
			$page = '/' === $l[0][0] ? null : get_page_by_path( $l[0] );
			$section['links'][] = array(
				'page'  => $page ? $page->ID : 0,
				'url'   => $page ? '' : ( '/' === $l[0][0] ? $l[0] : '/' . $l[0] . '/' ),
				// Keep the link text only where it differs from the page title.
				'label' => $page && $page->post_title === $l[1] ? '' : $l[1],
			);
		}
		$out['sections'][] = $section;
	}
	return $out;
}

/**
 * The saved sidebar, or the defaults if it has never been saved.
 */
function southtabor_sidebar_settings() {
	$saved = get_option( SOUTHTABOR_SIDEBAR_OPTION, null );
	$s     = is_array( $saved ) && isset( $saved['sections'] ) ? $saved : southtabor_sidebar_defaults();
	return apply_filters( 'southtabor_sidebar_settings', $s );
}

/**
 * A link's address and text, or null if it shouldn't be shown (its page is
 * missing, not published or password-protected).
 */
function southtabor_sidebar_link( $link ) {
	if ( ! empty( $link['page'] ) ) {
		$page = get_post( $link['page'] );
		if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status || post_password_required( $page ) ) {
			return null;
		}
		return array(
			'url'     => get_permalink( $page ),
			'label'   => '' !== $link['label'] ? $link['label'] : get_the_title( $page ),
			'current' => is_page( $page->ID ),
		);
	}
	if ( empty( $link['url'] ) ) {
		return null;
	}
	return array(
		'url'     => $link['url'],
		'label'   => '' !== $link['label'] ? $link['label'] : $link['url'],
		'current' => false,
	);
}

/**
 * The southtabor/sidebar-links block: every section with at least one link
 * to show.
 */
function southtabor_render_sidebar_links() {
	$html = '';
	foreach ( southtabor_sidebar_settings()['sections'] as $section ) {
		$items = '';
		foreach ( $section['links'] as $link ) {
			$l = southtabor_sidebar_link( $link );
			if ( $l ) {
				$items .= sprintf(
					'<li><a href="%s"%s>%s</a></li>',
					esc_url( $l['url'] ),
					$l['current'] ? ' aria-current="page"' : '',
					esc_html( $l['label'] )
				);
			}
		}
		if ( ! $items ) {
			continue;
		}
		$heading = '' !== $section['heading'] ? '<p class="is-style-street">' . esc_html( $section['heading'] ) . '</p>' : '';
		$html   .= '<section class="wp-block-group st-sidebar-links">' . $heading . '<ul class="wp-block-list is-style-links">' . $items . '</ul></section>';
	}
	return $html;
}

function southtabor_register_sidebar_links_block() {
	register_block_type(
		get_theme_file_path( 'blocks/sidebar-links' ),
		array( 'render_callback' => 'southtabor_render_sidebar_links' )
	);
}
add_action( 'init', 'southtabor_register_sidebar_links_block' );

/*
 * Sidebar admin page -----------------------------------------------------------
 */

/**
 * Who can change the sidebar: Editors and Administrators.
 */
function southtabor_sidebar_capability() {
	return apply_filters( 'southtabor_sidebar_capability', 'edit_pages' );
}
add_filter( 'option_page_capability_southtabor_sidebar', 'southtabor_sidebar_capability' );

function southtabor_sidebar_admin_menu() {
	add_menu_page(
		__( 'Sidebar', 'southtabor' ),
		__( 'Sidebar', 'southtabor' ),
		southtabor_sidebar_capability(),
		'southtabor-sidebar',
		'southtabor_sidebar_page',
		'dashicons-list-view',
		22
	);
}
add_action( 'admin_menu', 'southtabor_sidebar_admin_menu' );

function southtabor_register_sidebar_setting() {
	register_setting(
		'southtabor_sidebar',
		SOUTHTABOR_SIDEBAR_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'southtabor_sanitize_sidebar',
		)
	);
}
add_action( 'admin_init', 'southtabor_register_sidebar_setting' );

/**
 * Cleans the submitted sections. Safe to run twice (WordPress does that the
 * first time the option is saved).
 */
function southtabor_sanitize_sidebar( $in ) {
	if ( ! is_array( $in ) || ! isset( $in['sections'] ) ) {
		return southtabor_sidebar_settings();
	}
	if ( ! is_array( $in['sections'] ) ) {
		$in['sections'] = array(); // Every section was removed.
	}
	$out     = array( 'sections' => array() );
	$dropped = 0;
	foreach ( $in['sections'] as $section ) {
		if ( ! is_array( $section ) ) {
			continue;
		}
		$heading = isset( $section['heading'] ) ? sanitize_text_field( $section['heading'] ) : '';
		$links   = array();
		$raw     = isset( $section['links'] ) && is_array( $section['links'] ) ? $section['links'] : array();
		foreach ( $raw as $link ) {
			$page  = isset( $link['page'] ) ? absint( $link['page'] ) : 0;
			$page  = $page && 'page' === get_post_type( $page ) ? $page : 0;
			$url   = ! $page && isset( $link['url'] ) ? esc_url_raw( trim( $link['url'] ) ) : '';
			$label = isset( $link['label'] ) ? sanitize_text_field( $link['label'] ) : '';
			if ( ! $page && ! $url ) {
				$dropped += '' !== $label ? 1 : 0;
				continue;
			}
			$links[] = array( 'page' => $page, 'url' => $url, 'label' => $label );
		}
		if ( '' === $heading && ! $links ) {
			continue;
		}
		$out['sections'][] = array( 'heading' => $heading, 'links' => $links );
	}
	if ( $dropped ) {
		add_settings_error(
			SOUTHTABOR_SIDEBAR_OPTION,
			'southtabor-sidebar-dropped',
			sprintf(
				/* translators: %d: number of links */
				_n( '%d link had no page or address, so it was left out.', '%d links had no page or address, so they were left out.', $dropped, 'southtabor' ),
				$dropped
			),
			'warning'
		);
	}
	return $out;
}

/**
 * All pages for the link dropdowns, in page order and indented under their
 * parents. Unpublished pages are included (marked), so a link can stay in the
 * sidebar while its page is a draft.
 */
function southtabor_sidebar_page_choices() {
	$pages = get_pages(
		array(
			'post_status' => 'publish,draft,pending,private,future',
			'sort_column' => 'menu_order,post_title',
		)
	);
	$choices = array();
	foreach ( $pages as $page ) {
		$title  = '' !== $page->post_title ? $page->post_title : __( '(no title)', 'southtabor' );
		$status = 'publish' === $page->post_status ? '' : get_post_status_object( $page->post_status )->label;
		$choices[ $page->ID ] = array(
			'label'  => str_repeat( '— ', count( get_post_ancestors( $page ) ) ) . $title . ( $status ? " ($status)" : '' ),
			'title'  => $title,
			'hidden' => 'publish' !== $page->post_status || '' !== $page->post_password,
		);
	}
	return $choices;
}

/**
 * One link row. Field names are set by the page's script before saving, so
 * rows and sections can be added and moved.
 */
function southtabor_sidebar_link_row( $link, $choices ) {
	$page   = (int) $link['page'];
	$hidden = $page && ( ! isset( $choices[ $page ] ) || $choices[ $page ]['hidden'] );
	?>
	<tr class="sts-link">
		<td>
			<select data-field="page" aria-label="<?php esc_attr_e( 'Page', 'southtabor' ); ?>">
				<option value="0"><?php esc_html_e( 'Other address…', 'southtabor' ); ?></option>
				<?php foreach ( $choices as $id => $c ) : ?>
					<option value="<?php echo (int) $id; ?>" data-title="<?php echo esc_attr( $c['title'] ); ?>"<?php echo $c['hidden'] ? ' data-hidden="1"' : ''; ?><?php selected( $page, $id ); ?>><?php echo esc_html( $c['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="text" data-field="url" class="regular-text sts-url" placeholder="<?php esc_attr_e( 'https://… or /path/', 'southtabor' ); ?>" aria-label="<?php esc_attr_e( 'Address', 'southtabor' ); ?>" value="<?php echo esc_attr( $link['url'] ); ?>"<?php echo $page ? ' hidden' : ''; ?>>
			<span class="sts-hidden-note"<?php echo $hidden ? '' : ' hidden'; ?>><?php esc_html_e( 'Hidden until the page is published', 'southtabor' ); ?></span>
		</td>
		<td>
			<input type="text" data-field="label" class="regular-text" aria-label="<?php esc_attr_e( 'Link text', 'southtabor' ); ?>" value="<?php echo esc_attr( $link['label'] ); ?>" placeholder="<?php echo esc_attr( $page && isset( $choices[ $page ] ) ? $choices[ $page ]['title'] : '' ); ?>">
		</td>
		<td class="sts-actions">
			<button type="button" class="button-link" data-action="up" aria-label="<?php esc_attr_e( 'Move link up', 'southtabor' ); ?>">↑</button>
			<button type="button" class="button-link" data-action="down" aria-label="<?php esc_attr_e( 'Move link down', 'southtabor' ); ?>">↓</button>
			<button type="button" class="button-link sts-remove" data-action="remove"><?php esc_html_e( 'Remove', 'southtabor' ); ?></button>
		</td>
	</tr>
	<?php
}

/**
 * One section: its heading, its links and its buttons.
 */
function southtabor_sidebar_section( $section, $choices ) {
	?>
	<div class="sts-section">
		<div class="sts-section-head">
			<label><?php esc_html_e( 'Heading', 'southtabor' ); ?>
				<input type="text" data-field="heading" class="regular-text" value="<?php echo esc_attr( $section['heading'] ); ?>">
			</label>
			<span class="sts-actions">
				<button type="button" class="button" data-action="up"><?php esc_html_e( 'Move up', 'southtabor' ); ?></button>
				<button type="button" class="button" data-action="down"><?php esc_html_e( 'Move down', 'southtabor' ); ?></button>
				<button type="button" class="button-link sts-remove" data-action="remove"><?php esc_html_e( 'Remove section', 'southtabor' ); ?></button>
			</span>
		</div>
		<table class="widefat sts-links">
			<thead><tr><th><?php esc_html_e( 'Page or address', 'southtabor' ); ?></th><th><?php esc_html_e( 'Link text (blank: the page title)', 'southtabor' ); ?></th><th></th></tr></thead>
			<tbody>
				<?php
				foreach ( $section['links'] as $link ) {
					southtabor_sidebar_link_row( $link, $choices );
				}
				?>
			</tbody>
		</table>
		<p><button type="button" class="button" data-action="add-link"><?php esc_html_e( 'Add link', 'southtabor' ); ?></button></p>
	</div>
	<?php
}

function southtabor_sidebar_page() {
	if ( ! current_user_can( southtabor_sidebar_capability() ) ) {
		return;
	}
	$s       = southtabor_sidebar_settings();
	$choices = southtabor_sidebar_page_choices();
	$blank   = array( 'page' => 0, 'url' => '', 'label' => '' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Sidebar', 'southtabor' ); ?></h1>
		<style>
			.sts-section { background: #fff; border: 1px solid #c3c4c7; margin: 0 0 12px; max-width: 960px; padding: 12px 16px 4px; }
			.sts-section-head { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; justify-content: space-between; margin-bottom: 10px; }
			.sts-section-head label { font-weight: 600; }
			.sts-section-head input { margin-left: 8px; font-weight: 400; }
			.sts-links { table-layout: fixed; }
			.sts-links th:last-child { width: 150px; }
			.sts-links td { vertical-align: top; }
			.sts-links select, .sts-links input[type=text] { width: 100%; max-width: none; }
			.sts-url { display: block; margin-top: 6px; }
			.sts-url[hidden], .sts-hidden-note[hidden] { display: none; }
			.sts-hidden-note { display: block; margin-top: 4px; color: #8a5a00; }
			.sts-actions { white-space: nowrap; }
			.sts-actions .button-link { padding: 0 4px; text-decoration: none; }
			.sts-remove { color: #b32d2e; }
		</style>
		<?php settings_errors(); ?>
		<p><?php esc_html_e( 'The link sections under the mailing list box, on every page with a sidebar. Links to pages that aren\'t published are kept here but hidden on the site.', 'southtabor' ); ?></p>

		<form method="post" action="options.php" id="sts-form">
			<?php settings_fields( 'southtabor_sidebar' ); ?>
			<div id="sts-sections">
				<?php
				foreach ( $s['sections'] as $section ) {
					southtabor_sidebar_section( $section, $choices );
				}
				?>
			</div>
			<p><button type="button" class="button" data-action="add-section"><?php esc_html_e( 'Add section', 'southtabor' ); ?></button></p>
			<?php submit_button(); ?>
		</form>

		<template id="sts-link-template"><?php southtabor_sidebar_link_row( $blank, $choices ); ?></template>
		<template id="sts-section-template"><?php southtabor_sidebar_section( array( 'heading' => '', 'links' => array( $blank ) ), $choices ); ?></template>

		<script>
		( function () {
			var form = document.getElementById( 'sts-form' );
			var sections = document.getElementById( 'sts-sections' );
			var opt = <?php echo wp_json_encode( SOUTHTABOR_SIDEBAR_OPTION ); ?>;

			function clone( id ) {
				return document.getElementById( id ).content.firstElementChild.cloneNode( true );
			}

			// Show the address box for "Other address…", the page title as the
			// link text hint, and the note for unpublished pages.
			function syncRow( row ) {
				var select = row.querySelector( '[data-field=page]' );
				var option = select.options[ select.selectedIndex ];
				row.querySelector( '.sts-url' ).hidden = select.value !== '0';
				row.querySelector( '.sts-hidden-note' ).hidden = ! option.dataset.hidden;
				row.querySelector( '[data-field=label]' ).placeholder = option.dataset.title || '';
			}

			form.addEventListener( 'change', function ( ev ) {
				if ( ev.target.dataset.field === 'page' ) {
					syncRow( ev.target.closest( '.sts-link' ) );
				}
			} );

			form.addEventListener( 'click', function ( ev ) {
				var button = ev.target.closest( '[data-action]' );
				if ( ! button ) {
					return;
				}
				var action = button.dataset.action;
				var item = button.closest( '.sts-link' ) || button.closest( '.sts-section' );
				if ( action === 'add-section' ) {
					sections.appendChild( clone( 'sts-section-template' ) );
					sections.lastElementChild.querySelector( '[data-field=heading]' ).focus();
				} else if ( action === 'add-link' ) {
					var row = clone( 'sts-link-template' );
					item.querySelector( 'tbody' ).appendChild( row );
					row.querySelector( 'select' ).focus();
				} else if ( action === 'up' && item.previousElementSibling ) {
					item.parentNode.insertBefore( item, item.previousElementSibling );
				} else if ( action === 'down' && item.nextElementSibling ) {
					item.parentNode.insertBefore( item.nextElementSibling, item );
				} else if ( action === 'remove' ) {
					if ( item.classList.contains( 'sts-section' ) && item.querySelectorAll( '.sts-link' ).length && ! window.confirm( <?php echo wp_json_encode( __( 'Remove this section and its links?', 'southtabor' ) ); ?> ) ) {
						return;
					}
					item.remove();
				}
			} );

			// Name the fields in their current order.
			form.addEventListener( 'submit', function () {
				sections.querySelectorAll( '.sts-section' ).forEach( function ( section, i ) {
					var base = opt + '[sections][' + i + ']';
					section.querySelector( '[data-field=heading]' ).name = base + '[heading]';
					section.querySelectorAll( '.sts-link' ).forEach( function ( row, j ) {
						row.querySelectorAll( '[data-field]' ).forEach( function ( field ) {
							field.name = base + '[links][' + j + '][' + field.dataset.field + ']';
						} );
					} );
				} );
				// With every section removed, still send something so the sidebar is saved empty.
				if ( ! sections.querySelector( '.sts-section' ) ) {
					var empty = document.createElement( 'input' );
					empty.type = 'hidden';
					empty.name = opt + '[sections]';
					empty.value = '';
					form.appendChild( empty );
				}
			} );
		} )();
		</script>
	</div>
	<?php
}
