<?php
/**
 * The South Tabor Crow: the neighborhood newsletter.
 *
 * The southtabor/crow-issues block lists every issue, newest first, with its
 * cover. Issues are the PDFs in the Media Library whose file name has
 * "Crow-Issue" and a number, such as South-Tabor-Crow-Issue-12.pdf, so a
 * volunteer adds an issue by uploading its PDF; no page needs editing.
 * WordPress makes the cover image from the PDF's first page when it is uploaded.
 *
 * @package southtabor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Crow issues, newest first: arrays of id, number, url and date (the upload date).
 */
function southtabor_crow_issues() {
	$pdfs = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'application/pdf',
			'posts_per_page' => -1,
			'no_found_rows'  => true,
		)
	);

	$issues = array();
	foreach ( $pdfs as $pdf ) {
		$file = wp_basename( (string) get_attached_file( $pdf->ID ) );
		if ( ! preg_match( '/crow[-_ ]*issue[-_ ]*(\d+)/i', $file, $m ) ) {
			continue;
		}
		$number = (int) $m[1];
		// If an issue was uploaded twice, keep the newer upload.
		if ( isset( $issues[ $number ] ) && $issues[ $number ]['date'] > $pdf->post_date ) {
			continue;
		}
		$issues[ $number ] = array(
			'id'     => $pdf->ID,
			'number' => $number,
			'url'    => wp_get_attachment_url( $pdf->ID ),
			'date'   => $pdf->post_date,
		);
	}
	krsort( $issues );
	return array_values( $issues );
}

/**
 * Cover image for an issue, or a plain placeholder if WordPress couldn't make one.
 * PDF covers come in the thumbnail, medium and large sizes only.
 */
function southtabor_crow_cover( $issue, $size ) {
	$img = wp_get_attachment_image(
		$issue['id'],
		$size,
		false,
		array(
			'alt'     => '',
			'loading' => 'lazy',
			'class'   => 'st-crow__cover',
		)
	);
	return $img ? $img : '<span class="st-crow__cover st-crow__cover--blank" aria-hidden="true">' . esc_html( $issue['number'] ) . '</span>';
}

function southtabor_render_crow_issues() {
	$issues = southtabor_crow_issues();
	if ( ! $issues ) {
		return '<p>' . esc_html__( 'No issues yet.', 'southtabor' ) . '</p>';
	}

	$latest = array_shift( $issues );
	/* translators: %d: issue number */
	$latest_title = sprintf( __( 'Issue %d', 'southtabor' ), $latest['number'] );
	$latest_date  = mysql2date( 'F Y', $latest['date'] );

	$html  = '<div class="st-crow">';
	$html .= '<section class="st-crow__latest" aria-labelledby="st-crow-latest">';
	$html .= '<a class="st-crow__latest-cover" href="' . esc_url( $latest['url'] ) . '" tabindex="-1" aria-hidden="true">' . southtabor_crow_cover( $latest, 'large' ) . '</a>';
	$html .= '<div class="st-crow__latest-text">';
	$html .= '<p class="is-style-street">' . esc_html__( 'Latest issue', 'southtabor' ) . '</p>';
	$html .= '<h2 id="st-crow-latest" class="st-crow__latest-title">' . esc_html( $latest_title ) . '</h2>';
	$html .= '<p class="st-crow__date">' . esc_html( $latest_date ) . '</p>';
	$html .= '<div class="wp-block-buttons"><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $latest['url'] ) . '">';
	/* translators: %d: issue number */
	$html .= esc_html( sprintf( __( 'Read issue %d (PDF)', 'southtabor' ), $latest['number'] ) );
	$html .= '</a></div></div></div></section>';

	if ( $issues ) {
		$html .= '<h2 class="st-crow__heading">' . esc_html__( 'Past issues', 'southtabor' ) . '</h2>';
		$html .= '<ul class="st-crow__grid">';
		foreach ( $issues as $issue ) {
			/* translators: %d: issue number */
			$title = sprintf( __( 'Issue %d', 'southtabor' ), $issue['number'] );
			$html .= '<li class="st-crow__issue"><a href="' . esc_url( $issue['url'] ) . '">';
			$html .= southtabor_crow_cover( $issue, 'medium' );
			$html .= '<span class="st-crow__issue-title">' . esc_html( $title ) . '<span class="screen-reader-text"> (PDF)</span></span>';
			$html .= '<span class="st-crow__date">' . esc_html( mysql2date( 'F Y', $issue['date'] ) ) . '</span>';
			$html .= '</a></li>';
		}
		$html .= '</ul>';
	}

	return $html . '</div>';
}

function southtabor_register_crow_issues_block() {
	register_block_type(
		get_theme_file_path( 'blocks/crow-issues' ),
		array( 'render_callback' => 'southtabor_render_crow_issues' )
	);
}
add_action( 'init', 'southtabor_register_crow_issues_block' );
