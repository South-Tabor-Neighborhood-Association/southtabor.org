<?php
/**
 * Board meetings.
 *
 * Editors and administrators manage meetings on the Board Meetings page in
 * wp-admin: the regular schedule and venue, a row for each of the next
 * meetings (keep, change the date, time or place, put online, or cancel), and
 * special events on dates with no regular meeting. The meeting card (the
 * southtabor/next-meeting block and the [stna_next_meeting] shortcode) and the
 * "Add to calendar" button read the same settings, so they always agree.
 *
 * @package southtabor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SOUTHTABOR_MEETINGS_OPTION = 'southtabor_meetings';

/** How many upcoming regular meetings the admin page lists. */
const SOUTHTABOR_MEETINGS_LISTED = 7;

/**
 * Settings used until someone saves the Board Meetings page.
 */
function southtabor_meeting_defaults() {
	return array(
		'title'      => 'STNA Board Meeting', // Event name in calendars.
		'weekday'    => 4,                    // ISO-8601: 1 = Monday … 7 = Sunday.
		'nth'        => 3,                    // 1–4, or 5 for the last one in the month.
		'skip'       => array( 12 ),          // Months with no meeting.
		'start'      => '19:00',
		'end'        => '20:30',
		'place'      => "St. Mark's Church",
		'address'    => '5415 SE Powell Blvd, Portland, OR 97206',
		'directions' => 'Enter from the north parking lot.',
		'welcome'    => 'All are welcome at any STNA meeting.',
		// Changes to regular meetings, keyed by the meeting's regular date (Y-m-d).
		// See southtabor_meeting_entry_defaults().
		'changes'    => array(),
		// Special events on dates with no regular meeting (a list of entries).
		'events'     => array(),
	);
}

/**
 * One change or special event.
 */
function southtabor_meeting_entry_defaults() {
	return array(
		'status'     => 'changed', // changed | cancelled (regular meetings only).
		'label'      => '',        // Replaces "Next board meeting" on the card and names
		                           // the calendar event, e.g. "Holiday happy hour".
		'date'       => '',        // New date (Y-m-d); blank keeps the date. Required for events.
		'start'      => '',        // Blank keeps the regular time.
		'end'        => '',
		'location'   => 'regular', // regular | other | online.
		'place'      => '',
		'address'    => '',
		'online_url' => '',
		'note'       => '',
		'lights'     => false,     // Holiday lights on the meeting card.
	);
}

/**
 * Converts settings saved by theme 0.2.0–0.2.1, which held a single `change`
 * (a regular meeting's date in `replaces`, or 'extra' for a special event),
 * into `changes` and `events`. The next save stores the new form.
 */
function southtabor_upgrade_meeting_settings( $saved ) {
	$saved = is_array( $saved ) ? $saved : array();
	if ( ! isset( $saved['change'] ) ) {
		return $saved;
	}
	$old = is_array( $saved['change'] ) ? $saved['change'] : array();
	unset( $saved['change'] );
	$saved += array( 'changes' => array(), 'events' => array() );
	if ( empty( $old['replaces'] ) ) {
		return $saved;
	}
	$entry = array_intersect_key( $old, southtabor_meeting_entry_defaults() );
	$entry['status'] = ( isset( $old['status'] ) && 'cancelled' === $old['status'] ) ? 'cancelled' : 'changed';
	if ( 'extra' === $old['replaces'] ) {
		$saved['events'][] = $entry;
	} elseif ( southtabor_clean_date( $old['replaces'] ) ) {
		$saved['changes'][ $old['replaces'] ] = $entry;
	}
	return $saved;
}

/**
 * The saved settings over the defaults. A plugin can still adjust them with
 * the `southtabor_meeting_settings` filter.
 *
 * @return array
 */
function southtabor_meeting_settings() {
	$defaults = southtabor_meeting_defaults();
	$saved    = southtabor_upgrade_meeting_settings( get_option( SOUTHTABOR_MEETINGS_OPTION, array() ) );
	$settings = array_merge( $defaults, $saved );

	$entry               = southtabor_meeting_entry_defaults();
	$settings['changes'] = array_map(
		function ( $e ) use ( $entry ) {
			return array_merge( $entry, (array) $e );
		},
		is_array( $settings['changes'] ) ? $settings['changes'] : array()
	);
	$settings['events']  = array_map(
		function ( $e ) use ( $entry ) {
			return array_merge( $entry, (array) $e );
		},
		is_array( $settings['events'] ) ? array_values( $settings['events'] ) : array()
	);

	return apply_filters( 'southtabor_meeting_settings', $settings );
}

/**
 * The nth weekday of a month (nth 5 = the last one).
 */
function southtabor_nth_weekday( DateTimeImmutable $month, $weekday, $nth ) {
	if ( 5 === (int) $nth ) {
		$last = $month->modify( 'last day of this month' );
		return $last->modify( '-' . ( ( (int) $last->format( 'N' ) - $weekday + 7 ) % 7 ) . ' days' );
	}
	$offset = ( $weekday - (int) $month->format( 'N' ) + 7 ) % 7;
	return $month->modify( '+' . ( $offset + 7 * ( $nth - 1 ) ) . ' days' );
}

/**
 * A day at an "HH:MM" time.
 */
function southtabor_at( DateTimeImmutable $day, $time ) {
	list( $h, $m ) = array_map( 'intval', explode( ':', $time ) );
	return $day->setTime( $h, $m );
}

/**
 * Today at midnight in the site's time zone.
 */
function southtabor_today() {
	return new DateTimeImmutable( 'today', wp_timezone() );
}

/**
 * Regular meetings from the start of `$from_month`, for `$months` months.
 *
 * @param array|null $s Settings; the saved ones by default.
 * @return array[] Each with `start` and `end` (DateTimeImmutable).
 */
function southtabor_regular_meetings( DateTimeImmutable $from_month, $months, $s = null ) {
	$s   = $s ? $s : southtabor_meeting_settings();
	$out = array();
	for ( $i = 0; $i < $months; $i++ ) {
		$month = $from_month->modify( "+{$i} months" );
		if ( in_array( (int) $month->format( 'n' ), $s['skip'], true ) ) {
			continue;
		}
		$day   = southtabor_nth_weekday( $month, $s['weekday'], $s['nth'] );
		$out[] = array(
			'start' => southtabor_at( $day, $s['start'] ),
			'end'   => southtabor_at( $day, $s['end'] ),
		);
	}
	return $out;
}

/**
 * Regular meetings from two months back, so a meeting moved to a later date
 * still counts, through about a year ahead.
 */
function southtabor_meeting_window( $s = null ) {
	return southtabor_regular_meetings( southtabor_today()->modify( 'first day of this month' )->modify( '-2 months' ), 16, $s );
}

/**
 * Applies a change or special event to a meeting.
 */
function southtabor_apply_meeting_change( array $meeting, array $c, array $s ) {
	$day   = $c['date'] ? new DateTimeImmutable( $c['date'], wp_timezone() ) : $meeting['start']->setTime( 0, 0 );
	$start = southtabor_at( $day, $c['start'] ? $c['start'] : $s['start'] );
	$end   = southtabor_at( $day, $c['end'] ? $c['end'] : $s['end'] );
	if ( $end <= $start ) {
		$end = $start->modify( '+90 minutes' );
	}

	$meeting = array_merge(
		$meeting,
		array(
			'start'      => $start,
			'end'        => $end,
			'online_url' => $c['online_url'],
			'note'       => $c['note'],
			'lights'     => ! empty( $c['lights'] ),
			'label'      => $c['label'],
			'moved_from' => $start->format( 'Y-m-d' ) !== $meeting['start']->format( 'Y-m-d' ) ? $meeting['start'] : null,
		)
	);

	if ( 'other' === $c['location'] ) {
		$meeting['place']      = $c['place'];
		$meeting['address']    = $c['address'];
		$meeting['directions'] = '';
	} elseif ( 'online' === $c['location'] ) {
		$meeting['place']      = '';
		$meeting['address']    = '';
		$meeting['directions'] = '';
	}
	return $meeting;
}

/**
 * A regular meeting with the venue filled in from the settings.
 */
function southtabor_meeting_base( array $meeting, array $s ) {
	return $meeting + array(
		'place'      => $s['place'],
		'address'    => $s['address'],
		'directions' => $s['directions'],
		'online_url' => '',
		'note'       => '',
		'lights'     => false,
		'label'      => '',
		'moved_from' => null,
	);
}

/**
 * The next meeting or event that hasn't ended yet, with changes applied.
 *
 * @return array|null `start`, `end`, `place`, `address`, `directions`,
 *                    `online_url`, `note`, `lights`, `label`, `moved_from`
 *                    (DateTimeImmutable|null) and `cancelled` (the `start`
 *                    and `note` of each cancelled meeting before it).
 */
function southtabor_next_meeting() {
	$s         = southtabor_meeting_settings();
	$now       = new DateTimeImmutable( 'now', wp_timezone() );
	$meetings  = array();
	$cancelled = array();

	foreach ( southtabor_meeting_window( $s ) as $meeting ) {
		$meeting = southtabor_meeting_base( $meeting, $s );
		$key     = $meeting['start']->format( 'Y-m-d' );
		if ( isset( $s['changes'][ $key ] ) ) {
			$c = $s['changes'][ $key ];
			if ( 'cancelled' === $c['status'] ) {
				if ( $meeting['end'] > $now ) {
					$cancelled[] = array( 'start' => $meeting['start'], 'note' => $c['note'] );
				}
				continue;
			}
			$meeting = southtabor_apply_meeting_change( $meeting, $c, $s );
		}
		$meetings[] = $meeting;
	}

	foreach ( $s['events'] as $c ) {
		if ( $c['date'] ) {
			$day                 = new DateTimeImmutable( $c['date'], wp_timezone() );
			$event               = southtabor_apply_meeting_change( southtabor_meeting_base( array( 'start' => $day, 'end' => $day ), $s ), $c, $s );
			$event['moved_from'] = null;
			$meetings[]          = $event;
		}
	}

	usort(
		$meetings,
		function ( $a, $b ) {
			return $a['start'] <=> $b['start'];
		}
	);

	foreach ( $meetings as $meeting ) {
		if ( $meeting['end'] > $now ) {
			$meeting['cancelled'] = array_values(
				array_filter(
					$cancelled,
					function ( $x ) use ( $meeting ) {
						return $x['start'] < $meeting['start'];
					}
				)
			);
			return $meeting;
		}
	}
	return null;
}

/**
 * "7–8:30 p.m." in the site's house style.
 */
function southtabor_time_range( DateTimeImmutable $start, DateTimeImmutable $end ) {
	$fmt    = function ( DateTimeImmutable $t ) {
		return '00' === $t->format( 'i' ) ? $t->format( 'g' ) : $t->format( 'g:i' );
	};
	$suffix = 'pm' === $end->format( 'a' ) ? 'p.m.' : 'a.m.';
	if ( $start->format( 'a' ) !== $end->format( 'a' ) ) {
		return $fmt( $start ) . ( 'pm' === $start->format( 'a' ) ? ' p.m.' : ' a.m.' ) . '–' . $fmt( $end ) . ' ' . $suffix;
	}
	return $fmt( $start ) . '–' . $fmt( $end ) . ' ' . $suffix;
}

/**
 * Adds a full stop unless the text already ends with punctuation.
 */
function southtabor_sentence( $text ) {
	$text = trim( $text );
	return ( '' === $text || preg_match( '/[.!?]$/', $text ) ) ? $text : $text . '.';
}

/**
 * "Third Thursday of every month except December."
 */
function southtabor_meeting_schedule_text() {
	global $wp_locale;
	$s       = southtabor_meeting_settings();
	$ordinal = southtabor_meeting_ordinals();
	$text    = sprintf(
		/* translators: 1: "Third", 2: weekday name */
		__( '%1$s %2$s of every month', 'southtabor' ),
		$ordinal[ (int) $s['nth'] ],
		$wp_locale->get_weekday( (int) $s['weekday'] % 7 )
	);
	if ( $s['skip'] ) {
		$months = array_map( array( $wp_locale, 'get_month' ), $s['skip'] );
		$last   = array_pop( $months );
		$text  .= ' ' . __( 'except', 'southtabor' ) . ' ' . ( $months ? implode( ', ', $months ) . ' ' . __( 'and', 'southtabor' ) . ' ' : '' ) . $last;
	}
	return $text . '.';
}

function southtabor_meeting_ordinals() {
	return array(
		1 => __( 'First', 'southtabor' ),
		2 => __( 'Second', 'southtabor' ),
		3 => __( 'Third', 'southtabor' ),
		4 => __( 'Fourth', 'southtabor' ),
		5 => __( 'Last', 'southtabor' ),
	);
}

/**
 * Where the meeting is, as HTML: venue, address and directions, and the
 * online link when there is one.
 */
function southtabor_meeting_location_html( array $m ) {
	$parts = array();
	if ( $m['place'] || $m['address'] ) {
		$where = $m['place'] ? '<strong>' . esc_html( $m['place'] ) . '</strong>' : '';
		if ( $m['address'] ) {
			$where .= ( $where ? ', ' : '' ) . esc_html( $m['address'] );
		}
		$where = southtabor_sentence( $where );
		if ( $m['directions'] ) {
			$where .= ' ' . esc_html( southtabor_sentence( $m['directions'] ) );
		}
		$parts[] = $where;
	}
	$link = $m['online_url'] ? '<a href="' . esc_url( $m['online_url'] ) . '">' : '';
	if ( $parts && $link ) {
		$parts[] = $link . esc_html__( 'Or join online.', 'southtabor' ) . '</a>';
	} elseif ( ! $parts ) {
		$parts[] = '<strong>' . esc_html__( 'Online', 'southtabor' ) . '</strong>' . ( $link ? '. ' . $link . esc_html__( 'Join the meeting', 'southtabor' ) . '</a>' : '' );
	}
	return implode( ' ', $parts );
}

/**
 * The meeting card: notices for cancelled meetings, the roundel date stamp,
 * date and time, any change note, the venue and the regular schedule.
 */
function southtabor_next_meeting_shortcode() {
	$next = southtabor_next_meeting();
	if ( ! $next ) {
		return '';
	}
	$s     = southtabor_meeting_settings();
	$start = $next['start'];
	ob_start();
	if ( $next['lights'] ) {
		echo '<div class="st-lights" aria-hidden="true">' . str_repeat( '<span></span>', 40 ) . '</div>';
	}
	foreach ( $next['cancelled'] as $x ) :
		?>
		<p class="st-meeting__change"><strong><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'The %s meeting is cancelled.', 'southtabor' ), $x['start']->format( 'l, M j' ) ) ); ?></strong><?php echo $x['note'] ? ' ' . esc_html( southtabor_sentence( $x['note'] ) ) : ''; ?></p>
		<?php
	endforeach;
	?>
	<div class="st-meeting__head">
		<div class="st-roundel" aria-hidden="true">
			<b><?php echo esc_html( $start->format( 'j' ) ); ?></b>
			<span><?php echo esc_html( $start->format( 'M' ) ); ?></span>
		</div>
		<div>
			<p class="is-style-street"><?php echo esc_html( $next['label'] ? $next['label'] : __( 'Next board meeting', 'southtabor' ) ); ?></p>
			<h2 class="st-meeting__date">
				<time datetime="<?php echo esc_attr( $start->format( 'c' ) ); ?>"><?php echo esc_html( $start->format( 'l, M j' ) ); ?></time>
			</h2>
		</div>
	</div>
	<p class="st-meeting__when"><?php echo esc_html( southtabor_time_range( $start, $next['end'] ) ); ?></p>
	<?php if ( $next['moved_from'] || $next['note'] ) : ?>
		<p class="st-meeting__change"><?php
		if ( $next['moved_from'] ) {
			echo '<strong>' . esc_html( sprintf( /* translators: %s: date */ __( 'Moved from %s.', 'southtabor' ), $next['moved_from']->format( 'l, M j' ) ) ) . '</strong>' . ( $next['note'] ? ' ' : '' );
		}
		echo esc_html( southtabor_sentence( $next['note'] ) );
		?></p>
	<?php endif; ?>
	<p class="st-muted"><?php echo southtabor_meeting_location_html( $next ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped when built. ?></p>
	<p class="st-muted"><?php echo esc_html( trim( southtabor_meeting_schedule_text() . ' ' . southtabor_sentence( $s['welcome'] ) ) ); ?></p>
	<?php
	return trim( ob_get_clean() );
}
add_shortcode( 'stna_next_meeting', 'southtabor_next_meeting_shortcode' );

/**
 * The next-meeting block: the same output as [stna_next_meeting], with a
 * live preview in the editor.
 */
function southtabor_register_blocks() {
	register_block_type(
		get_theme_file_path( 'blocks/next-meeting' ),
		array( 'render_callback' => 'southtabor_next_meeting_shortcode' )
	);
}
add_action( 'init', 'southtabor_register_blocks' );

/**
 * Google Calendar link for the next meeting.
 */
function southtabor_calendar_url() {
	$next = southtabor_next_meeting();
	if ( ! $next ) {
		return '';
	}
	$s        = southtabor_meeting_settings();
	$location = implode( ', ', array_filter( array( $next['place'], $next['address'] ) ) );
	if ( ! $location && $next['online_url'] ) {
		$location = $next['online_url'];
	}
	// Sentences joined with spaces: esc_url_raw() on the button strips line breaks.
	$details = implode( ' ', array_filter( array_map( 'southtabor_sentence', array( $next['note'], $s['welcome'], $next['directions'] ) ) ) );
	if ( $next['online_url'] ) {
		$details .= ( $details ? ' ' : '' ) . 'Join online: ' . $next['online_url'];
	}
	return add_query_arg(
		array(
			'action'   => 'TEMPLATE',
			'text'     => rawurlencode( $next['label'] ? 'STNA ' . $next['label'] : $s['title'] ),
			'dates'    => $next['start']->format( 'Ymd\THis' ) . '/' . $next['end']->format( 'Ymd\THis' ),
			'ctz'      => rawurlencode( wp_timezone_string() ),
			'location' => rawurlencode( $location ),
			'details'  => rawurlencode( $details ),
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

/*
 * Board Meetings admin page --------------------------------------------------
 */

/**
 * Who can change meetings: Editors and Administrators.
 */
function southtabor_meetings_capability() {
	return apply_filters( 'southtabor_meetings_capability', 'edit_pages' );
}
add_filter( 'option_page_capability_southtabor_meetings', 'southtabor_meetings_capability' );

function southtabor_meetings_admin_menu() {
	add_menu_page(
		__( 'Board Meetings', 'southtabor' ),
		__( 'Board Meetings', 'southtabor' ),
		southtabor_meetings_capability(),
		'southtabor-meetings',
		'southtabor_meetings_page',
		'dashicons-calendar-alt',
		21
	);
}
add_action( 'admin_menu', 'southtabor_meetings_admin_menu' );

function southtabor_register_meetings_setting() {
	register_setting(
		'southtabor_meetings',
		SOUTHTABOR_MEETINGS_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'southtabor_sanitize_meetings',
		)
	);
}
add_action( 'admin_init', 'southtabor_register_meetings_setting' );

/**
 * "YYYY-MM-DD" if it is a real date, else ''.
 */
function southtabor_clean_date( $v ) {
	$v = is_string( $v ) ? $v : '';
	return ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) ? $v : '';
}

/**
 * "HH:MM" if it is a real time, else ''.
 */
function southtabor_clean_time( $v ) {
	$v = is_string( $v ) ? $v : '';
	return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $v ) ? $v : '';
}

/**
 * Cleans one submitted change or event.
 *
 * Regular meetings: status `scheduled`, or "Changed" with nothing filled in,
 * means no change and returns null. (On the page, editing a field selects
 * "Changed".) Events: need a date, and `remove` drops them.
 *
 * @param array    $in       Submitted fields.
 * @param bool     $is_event Whether this is a special event.
 * @param string   $what     Name for messages, e.g. "Thursday, January 21".
 * @return array|null
 */
function southtabor_sanitize_meeting_entry( $in, $is_event, $what ) {
	$in   = is_array( $in ) ? $in : array();
	$text = function ( $key ) use ( $in ) {
		return isset( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : '';
	};

	$e = array(
		'status'     => isset( $in['status'] ) && in_array( $in['status'], array( 'scheduled', 'changed', 'cancelled' ), true ) ? $in['status'] : 'changed',
		'label'      => $text( 'label' ),
		'date'       => southtabor_clean_date( isset( $in['date'] ) ? $in['date'] : '' ),
		'start'      => southtabor_clean_time( isset( $in['start'] ) ? $in['start'] : '' ),
		'end'        => southtabor_clean_time( isset( $in['end'] ) ? $in['end'] : '' ),
		'location'   => isset( $in['location'] ) && in_array( $in['location'], array( 'regular', 'other', 'online' ), true ) ? $in['location'] : 'regular',
		'place'      => $text( 'place' ),
		'address'    => $text( 'address' ),
		'online_url' => isset( $in['online_url'] ) ? esc_url_raw( $in['online_url'], array( 'http', 'https' ) ) : '',
		'note'       => $text( 'note' ),
		'lights'     => ! empty( $in['lights'] ),
	);

	if ( 'other' === $e['location'] && ! $e['place'] && ! $e['address'] ) {
		add_settings_error( SOUTHTABOR_MEETINGS_OPTION, 'place-' . sanitize_key( $what ), sprintf( /* translators: %s: meeting */ __( '%s: "Somewhere else" was chosen without a place or address, so it uses the regular place.', 'southtabor' ), $what ), 'warning' );
		$e['location'] = 'regular';
	}
	if ( 'other' !== $e['location'] ) {
		$e['place']   = '';
		$e['address'] = '';
	}

	$filled = $e['label'] || $e['date'] || $e['start'] || $e['end'] || 'regular' !== $e['location'] || $e['online_url'] || $e['note'] || $e['lights'];

	if ( $is_event ) {
		if ( ! empty( $in['remove'] ) || ( ! $filled ) ) {
			return null;
		}
		if ( ! $e['date'] ) {
			add_settings_error( SOUTHTABOR_MEETINGS_OPTION, 'event-date-' . sanitize_key( $what ), sprintf( /* translators: %s: event */ __( '%s needs a date, so it was not saved.', 'southtabor' ), $what ) );
			return null;
		}
		$e['status'] = 'changed';
		return $e;
	}

	if ( 'scheduled' === $e['status'] ) {
		return null;
	}
	if ( 'cancelled' === $e['status'] ) {
		return array_merge( southtabor_meeting_entry_defaults(), array( 'status' => 'cancelled', 'note' => $e['note'] ) );
	}
	if ( ! $filled ) {
		return null;
	}
	$e['status'] = 'changed';
	return $e;
}

/**
 * Cleans the submitted form. Safe to run twice (WordPress does when the
 * option is first created).
 */
function southtabor_sanitize_meetings( $in ) {
	$d  = southtabor_meeting_defaults();
	$in = is_array( $in ) ? $in : array();

	$text = function ( $key ) use ( $in ) {
		return isset( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : '';
	};

	$out = array(
		'title'      => $text( 'title' ) ? $text( 'title' ) : $d['title'],
		'weekday'    => min( 7, max( 1, isset( $in['weekday'] ) ? (int) $in['weekday'] : $d['weekday'] ) ),
		'nth'        => min( 5, max( 1, isset( $in['nth'] ) ? (int) $in['nth'] : $d['nth'] ) ),
		'skip'       => array_values( array_intersect( range( 1, 12 ), array_map( 'intval', isset( $in['skip'] ) ? (array) $in['skip'] : array() ) ) ),
		'start'      => southtabor_clean_time( isset( $in['start'] ) ? $in['start'] : '' ) ? $in['start'] : $d['start'],
		'end'        => southtabor_clean_time( isset( $in['end'] ) ? $in['end'] : '' ) ? $in['end'] : $d['end'],
		'place'      => $text( 'place' ),
		'address'    => $text( 'address' ),
		'directions' => $text( 'directions' ),
		'welcome'    => $text( 'welcome' ),
		'changes'    => array(),
		'events'     => array(),
	);
	if ( $out['end'] <= $out['start'] ) {
		add_settings_error( SOUTHTABOR_MEETINGS_OPTION, 'end', __( 'The end time was before the start time, so it was set to 90 minutes after the start.', 'southtabor' ) );
		$out['end'] = gmdate( 'H:i', min( strtotime( '1970-01-01 ' . $out['start'] . ' UTC' ) + 90 * 60, 86340 ) );
	}

	// Keep changes only for dates that are regular meetings under the schedule
	// being saved, and only while they matter (not more than a day past).
	$cutoff  = southtabor_today()->modify( '-1 day' )->format( 'Y-m-d' );
	$regular = array();
	foreach ( southtabor_meeting_window( $out ) as $m ) {
		$regular[ $m['start']->format( 'Y-m-d' ) ] = $m['start'];
	}
	$changes = isset( $in['changes'] ) && is_array( $in['changes'] ) ? $in['changes'] : array();
	foreach ( $changes as $key => $fields ) {
		$key = southtabor_clean_date( (string) $key );
		if ( ! $key ) {
			continue;
		}
		$what  = isset( $regular[ $key ] ) ? $regular[ $key ]->format( 'l, F j' ) : $key;
		$entry = southtabor_sanitize_meeting_entry( $fields, false, $what );
		if ( ! $entry ) {
			continue;
		}
		if ( ! isset( $regular[ $key ] ) ) {
			add_settings_error( SOUTHTABOR_MEETINGS_OPTION, 'gone-' . $key, sprintf( /* translators: %s: date */ __( 'The change for %s was dropped: it is no longer a regular meeting date.', 'southtabor' ), $key ), 'warning' );
			continue;
		}
		if ( max( $key, $entry['date'] ) < $cutoff ) {
			continue;
		}
		$out['changes'][ $key ] = $entry;
	}
	ksort( $out['changes'] );

	$events = isset( $in['events'] ) && is_array( $in['events'] ) ? array_values( $in['events'] ) : array();
	foreach ( $events as $i => $fields ) {
		/* translators: %d: number */
		$entry = southtabor_sanitize_meeting_entry( $fields, true, sprintf( __( 'Special event %d', 'southtabor' ), $i + 1 ) );
		if ( $entry && $entry['date'] >= $cutoff ) {
			$out['events'][] = $entry;
		}
	}
	usort(
		$out['events'],
		function ( $a, $b ) {
			return strcmp( $a['date'], $b['date'] );
		}
	);

	return $out;
}

/**
 * Short description of a change, for the admin page: "Cancelled", or
 * "Holiday happy hour · Tuesday, Jan 26 · 5–8 p.m. · Lay Low · and online".
 */
function southtabor_meeting_entry_summary( $e, array $s, $regular_start = null ) {
	if ( ! $e ) {
		return __( 'As scheduled', 'southtabor' );
	}
	if ( 'cancelled' === $e['status'] ) {
		return __( 'Cancelled', 'southtabor' ) . ( $e['note'] ? ' · ' . $e['note'] : '' );
	}
	$base  = $regular_start ? $regular_start : new DateTimeImmutable( $e['date'] ? $e['date'] : 'today', wp_timezone() );
	$m     = southtabor_apply_meeting_change( southtabor_meeting_base( array( 'start' => $base, 'end' => $base ), $s ), $e, $s );
	$parts = array_filter( array( $e['label'] ) );
	if ( ! $regular_start || $m['moved_from'] ) {
		$parts[] = $m['start']->format( 'l, M j' );
	}
	$parts[] = southtabor_time_range( $m['start'], $m['end'] );
	if ( 'other' === $e['location'] ) {
		$parts[] = $e['place'] ? $e['place'] : $e['address'];
	} elseif ( 'online' === $e['location'] ) {
		$parts[] = __( 'Online only', 'southtabor' );
	} elseif ( $regular_start ) {
		$parts[] = $s['place'];
	}
	if ( $e['online_url'] && 'online' !== $e['location'] ) {
		$parts[] = __( 'and online', 'southtabor' );
	}
	if ( ! empty( $e['lights'] ) ) {
		$parts[] = __( 'holiday lights', 'southtabor' );
	}
	return implode( ' · ', $parts );
}

/**
 * One line describing what the card shows now, for the top of the admin page.
 */
function southtabor_meeting_summary() {
	$next = southtabor_next_meeting();
	if ( ! $next ) {
		return __( 'No upcoming meeting: every month is skipped.', 'southtabor' );
	}
	$where = implode( ', ', array_filter( array( $next['place'], $next['address'] ) ) );
	if ( ! $where ) {
		$where = __( 'online', 'southtabor' );
	} elseif ( $next['online_url'] ) {
		$where .= __( ', and online', 'southtabor' );
	}
	$text = sprintf( '%s, %s, %s', $next['start']->format( 'l, F j, Y' ), southtabor_time_range( $next['start'], $next['end'] ), $where );
	if ( $next['label'] ) {
		$text = $next['label'] . ': ' . $text;
	}
	if ( $next['moved_from'] ) {
		$text .= ' ' . sprintf( /* translators: %s: date */ __( '(moved from %s)', 'southtabor' ), $next['moved_from']->format( 'l, F j' ) );
	}
	if ( $next['lights'] ) {
		$text = southtabor_sentence( $text ) . ' ' . __( 'With holiday lights', 'southtabor' );
	}
	foreach ( $next['cancelled'] as $x ) {
		$text = southtabor_sentence( $text ) . ' ' . sprintf( /* translators: %s: date */ __( 'It also says the %s meeting is cancelled', 'southtabor' ), $x['start']->format( 'l, F j' ) );
	}
	return southtabor_sentence( $text );
}

/**
 * The fields for one change or event, as form-table rows.
 *
 * @param string $name     Field name prefix, e.g. southtabor_meetings[changes][2027-01-21].
 * @param string $id       Unique id prefix.
 * @param array  $e        The saved entry (defaults when there is none).
 * @param bool   $is_event Special events have no status and need a date.
 */
function southtabor_meeting_fields( $name, $id, array $e, $is_event, $has_change = false ) {
	$n = function ( $key ) use ( $name ) {
		return esc_attr( $name . '[' . $key . ']' );
	};
	?>
	<table class="form-table" role="presentation">
		<?php if ( ! $is_event ) : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'This meeting', 'southtabor' ); ?></th>
				<td><fieldset>
					<label><input type="radio" name="<?php echo $n( 'status' ); ?>" value="scheduled" <?php checked( ! $has_change ); ?>> <?php esc_html_e( 'As scheduled', 'southtabor' ); ?></label> &nbsp;
					<label><input type="radio" name="<?php echo $n( 'status' ); ?>" value="changed" <?php checked( $has_change && 'changed' === $e['status'] ); ?>> <?php esc_html_e( 'Changed (fill in below)', 'southtabor' ); ?></label> &nbsp;
					<label><input type="radio" name="<?php echo $n( 'status' ); ?>" value="cancelled" <?php checked( $has_change && 'cancelled' === $e['status'] ); ?>> <?php esc_html_e( 'Cancelled', 'southtabor' ); ?></label>
				</fieldset></td>
			</tr>
		<?php else : ?>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $id ); ?>-date"><?php esc_html_e( 'Date', 'southtabor' ); ?></label></th>
				<td><input type="date" id="<?php echo esc_attr( $id ); ?>-date" name="<?php echo $n( 'date' ); ?>" value="<?php echo esc_attr( $e['date'] ); ?>">
				<?php if ( $e['date'] ) : ?>
					<label style="margin-left:1em"><input type="checkbox" name="<?php echo $n( 'remove' ); ?>" value="1"> <?php esc_html_e( 'Remove this event', 'southtabor' ); ?></label>
				<?php endif; ?></td>
			</tr>
		<?php endif; ?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>-label"><?php esc_html_e( 'Label', 'southtabor' ); ?></label></th>
			<td><input type="text" id="<?php echo esc_attr( $id ); ?>-label" class="regular-text" placeholder="<?php esc_attr_e( 'Next board meeting', 'southtabor' ); ?>" name="<?php echo $n( 'label' ); ?>" value="<?php echo esc_attr( $e['label'] ); ?>">
			<p class="description"><?php esc_html_e( 'Optional. Replaces "Next board meeting" on the card, e.g. "Holiday happy hour".', 'southtabor' ); ?></p></td>
		</tr>
		<?php if ( ! $is_event ) : ?>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $id ); ?>-date"><?php esc_html_e( 'New date', 'southtabor' ); ?></label></th>
				<td><input type="date" id="<?php echo esc_attr( $id ); ?>-date" name="<?php echo $n( 'date' ); ?>" value="<?php echo esc_attr( $e['date'] ); ?>">
				<span class="description"><?php esc_html_e( 'Blank keeps the date.', 'southtabor' ); ?></span></td>
			</tr>
		<?php endif; ?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Time', 'southtabor' ); ?></th>
			<td>
				<label><?php esc_html_e( 'From', 'southtabor' ); ?> <input type="time" name="<?php echo $n( 'start' ); ?>" value="<?php echo esc_attr( $e['start'] ); ?>"></label>
				<label><?php esc_html_e( 'to', 'southtabor' ); ?> <input type="time" name="<?php echo $n( 'end' ); ?>" value="<?php echo esc_attr( $e['end'] ); ?>"></label>
				<span class="description"><?php esc_html_e( 'Blank keeps the regular time.', 'southtabor' ); ?></span>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Where', 'southtabor' ); ?></th>
			<td><fieldset>
				<label><input type="radio" name="<?php echo $n( 'location' ); ?>" value="regular" <?php checked( $e['location'], 'regular' ); ?>> <?php esc_html_e( 'The regular place', 'southtabor' ); ?></label><br>
				<label><input type="radio" name="<?php echo $n( 'location' ); ?>" value="other" <?php checked( $e['location'], 'other' ); ?>> <?php esc_html_e( 'Somewhere else:', 'southtabor' ); ?></label>
				<input type="text" class="regular-text" list="stm-places" aria-label="<?php esc_attr_e( 'Place', 'southtabor' ); ?>" placeholder="<?php esc_attr_e( 'Place', 'southtabor' ); ?>" name="<?php echo $n( 'place' ); ?>" value="<?php echo esc_attr( $e['place'] ); ?>">
				<input type="text" class="regular-text" list="stm-addresses" aria-label="<?php esc_attr_e( 'Address', 'southtabor' ); ?>" placeholder="<?php esc_attr_e( 'Address', 'southtabor' ); ?>" name="<?php echo $n( 'address' ); ?>" value="<?php echo esc_attr( $e['address'] ); ?>"><br>
				<label><input type="radio" name="<?php echo $n( 'location' ); ?>" value="online" <?php checked( $e['location'], 'online' ); ?>> <?php esc_html_e( 'Online only', 'southtabor' ); ?></label>
			</fieldset></td>
		</tr>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>-online"><?php esc_html_e( 'Online link', 'southtabor' ); ?></label></th>
			<td><input type="url" id="<?php echo esc_attr( $id ); ?>-online" class="regular-text" placeholder="https://" name="<?php echo $n( 'online_url' ); ?>" value="<?php echo esc_attr( $e['online_url'] ); ?>">
			<p class="description"><?php esc_html_e( 'Zoom or another meeting link, also for an in-person meeting people can join online.', 'southtabor' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>-note"><?php esc_html_e( 'Note', 'southtabor' ); ?></label></th>
			<td><input type="text" id="<?php echo esc_attr( $id ); ?>-note" class="large-text" name="<?php echo $n( 'note' ); ?>" value="<?php echo esc_attr( $e['note'] ); ?>">
			<p class="description"><?php esc_html_e( 'Optional, shown on the card.', 'southtabor' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Decoration', 'southtabor' ); ?></th>
			<td><label><input type="checkbox" name="<?php echo $n( 'lights' ); ?>" value="1" <?php checked( ! empty( $e['lights'] ) ); ?>> <?php esc_html_e( 'Holiday lights on the meeting card', 'southtabor' ); ?></label>
			<p class="description"><?php esc_html_e( 'A string of lights across the top of the card while this is the next meeting.', 'southtabor' ); ?></p></td>
		</tr>
	</table>
	<?php
}

function southtabor_meetings_page() {
	if ( ! current_user_can( southtabor_meetings_capability() ) ) {
		return;
	}
	global $wp_locale;
	$s     = southtabor_meeting_settings();
	$now   = new DateTimeImmutable( 'now', wp_timezone() );
	$today = southtabor_today()->format( 'Y-m-d' );
	$opt   = SOUTHTABOR_MEETINGS_OPTION;
	$blank = southtabor_meeting_entry_defaults();

	// The next regular meetings, plus any earlier one moved to a date still to come.
	$rows = array();
	foreach ( southtabor_meeting_window( $s ) as $m ) {
		$key    = $m['start']->format( 'Y-m-d' );
		$change = isset( $s['changes'][ $key ] ) ? $s['changes'][ $key ] : null;
		$active = $m['end'] > $now || ( $change && $change['date'] && $change['date'] >= $today );
		if ( $active ) {
			$rows[ $key ] = array( 'start' => $m['start'], 'change' => $change );
		}
		if ( $m['end'] > $now && count( $rows ) >= SOUTHTABOR_MEETINGS_LISTED ) {
			break;
		}
	}

	// Places used before, offered as suggestions.
	$places    = array( $s['place'] );
	$addresses = array( $s['address'] );
	foreach ( array_merge( array_values( $s['changes'] ), $s['events'] ) as $e ) {
		$places[]    = $e['place'];
		$addresses[] = $e['address'];
	}
	$places    = array_unique( array_filter( $places ) );
	$addresses = array_unique( array_filter( $addresses ) );

	$events   = $s['events'];
	$events[] = $blank; // Room for one more.
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Board Meetings', 'southtabor' ); ?></h1>
		<style>
			.stm-item { background: #fff; border: 1px solid #c3c4c7; margin: 0 0 8px; max-width: 960px; }
			.stm-item > summary { padding: 12px 16px; cursor: pointer; font-size: 14px; }
			.stm-item > summary .stm-status { color: #50575e; margin-left: .5em; }
			.stm-item > summary .stm-status.is-changed { color: #8a5a00; font-weight: 600; }
			.stm-item > summary .stm-status.is-cancelled { color: #b32d2e; font-weight: 600; }
			.stm-item .form-table { margin: 0 16px 8px; width: calc(100% - 32px); }
			.stm-item .form-table th { width: 130px; padding: 12px 10px 12px 0; }
			.stm-item .form-table td { padding: 10px 0; }
		</style>
		<?php settings_errors(); ?>
		<div class="notice notice-info inline">
			<p><strong><?php esc_html_e( 'The meeting card shows:', 'southtabor' ); ?></strong> <?php echo esc_html( southtabor_meeting_summary() ); ?></p>
		</div>

		<form method="post" action="options.php">
			<?php settings_fields( 'southtabor_meetings' ); ?>
			<datalist id="stm-places"><?php foreach ( $places as $p ) : ?><option value="<?php echo esc_attr( $p ); ?>"><?php endforeach; ?></datalist>
			<datalist id="stm-addresses"><?php foreach ( $addresses as $a ) : ?><option value="<?php echo esc_attr( $a ); ?>"><?php endforeach; ?></datalist>

			<h2><?php esc_html_e( 'Upcoming meetings', 'southtabor' ); ?></h2>
			<p><?php esc_html_e( 'Open a meeting to change its date, time or place, put it online, or cancel it. Each change ends by itself once that meeting has passed.', 'southtabor' ); ?></p>
			<?php foreach ( $rows as $key => $row ) : ?>
				<?php
				$change = $row['change'];
				$class  = $change ? ( 'cancelled' === $change['status'] ? 'is-cancelled' : 'is-changed' ) : '';
				?>
				<details class="stm-item" <?php echo $change ? 'open' : ''; ?>>
					<summary><strong><?php echo esc_html( $row['start']->format( 'l, F j, Y' ) ); ?></strong>
						<span class="stm-status <?php echo esc_attr( $class ); ?>"><?php echo esc_html( southtabor_meeting_entry_summary( $change, $s, $row['start'] ) ); ?></span></summary>
					<?php southtabor_meeting_fields( "{$opt}[changes][{$key}]", 'stm-' . $key, $change ? $change : $blank, false, (bool) $change ); ?>
				</details>
			<?php endforeach; ?>

			<h2><?php esc_html_e( 'Special events', 'southtabor' ); ?></h2>
			<p><?php esc_html_e( 'An event on a date with no regular meeting, such as a December happy hour. The card shows it when it is the next thing coming up. Save to get room for another.', 'southtabor' ); ?></p>
			<?php foreach ( $events as $i => $e ) : ?>
				<details class="stm-item" <?php echo $e['date'] ? 'open' : ''; ?>>
					<summary><?php if ( $e['date'] ) : ?>
						<strong><?php echo esc_html( ( new DateTimeImmutable( $e['date'], wp_timezone() ) )->format( 'l, F j, Y' ) ); ?></strong>
						<span class="stm-status is-changed"><?php echo esc_html( southtabor_meeting_entry_summary( $e, $s ) ); ?></span>
					<?php else : ?>
						<strong><?php esc_html_e( 'Add a special event', 'southtabor' ); ?></strong>
					<?php endif; ?></summary>
					<?php southtabor_meeting_fields( "{$opt}[events][{$i}]", 'stm-event-' . $i, $e, true ); ?>
				</details>
			<?php endforeach; ?>

			<h2><?php esc_html_e( 'Regular schedule', 'southtabor' ); ?></h2>
			<p><?php esc_html_e( 'The usual day, time and place. Meetings marked "As scheduled" above use these.', 'southtabor' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'When', 'southtabor' ); ?></th>
					<td>
						<select name="<?php echo esc_attr( "{$opt}[nth]" ); ?>" aria-label="<?php esc_attr_e( 'Week of the month', 'southtabor' ); ?>">
							<?php foreach ( southtabor_meeting_ordinals() as $n => $label ) : ?>
								<option value="<?php echo (int) $n; ?>" <?php selected( (int) $s['nth'], $n ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<select name="<?php echo esc_attr( "{$opt}[weekday]" ); ?>" aria-label="<?php esc_attr_e( 'Day of the week', 'southtabor' ); ?>">
							<?php for ( $w = 1; $w <= 7; $w++ ) : ?>
								<option value="<?php echo (int) $w; ?>" <?php selected( (int) $s['weekday'], $w ); ?>><?php echo esc_html( $wp_locale->get_weekday( $w % 7 ) ); ?></option>
							<?php endfor; ?>
						</select>
						<?php esc_html_e( 'of the month', 'southtabor' ); ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Time', 'southtabor' ); ?></th>
					<td>
						<label><?php esc_html_e( 'From', 'southtabor' ); ?> <input type="time" required name="<?php echo esc_attr( "{$opt}[start]" ); ?>" value="<?php echo esc_attr( $s['start'] ); ?>"></label>
						<label><?php esc_html_e( 'to', 'southtabor' ); ?> <input type="time" required name="<?php echo esc_attr( "{$opt}[end]" ); ?>" value="<?php echo esc_attr( $s['end'] ); ?>"></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'No meeting in', 'southtabor' ); ?></th>
					<td><fieldset>
						<?php for ( $mo = 1; $mo <= 12; $mo++ ) : ?>
							<label style="display:inline-block;min-width:8em"><input type="checkbox" name="<?php echo esc_attr( "{$opt}[skip][]" ); ?>" value="<?php echo (int) $mo; ?>" <?php checked( in_array( $mo, $s['skip'], true ) ); ?>> <?php echo esc_html( $wp_locale->get_month( $mo ) ); ?></label>
						<?php endfor; ?>
					</fieldset></td>
				</tr>
				<tr>
					<th scope="row"><label for="stm-place"><?php esc_html_e( 'Place', 'southtabor' ); ?></label></th>
					<td><input type="text" id="stm-place" class="regular-text" name="<?php echo esc_attr( "{$opt}[place]" ); ?>" value="<?php echo esc_attr( $s['place'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="stm-address"><?php esc_html_e( 'Address', 'southtabor' ); ?></label></th>
					<td><input type="text" id="stm-address" class="regular-text" name="<?php echo esc_attr( "{$opt}[address]" ); ?>" value="<?php echo esc_attr( $s['address'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="stm-directions"><?php esc_html_e( 'Directions', 'southtabor' ); ?></label></th>
					<td><input type="text" id="stm-directions" class="large-text" name="<?php echo esc_attr( "{$opt}[directions]" ); ?>" value="<?php echo esc_attr( $s['directions'] ); ?>">
					<p class="description"><?php esc_html_e( 'Shown after the address, for the regular place only.', 'southtabor' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="stm-welcome"><?php esc_html_e( 'Welcome line', 'southtabor' ); ?></label></th>
					<td><input type="text" id="stm-welcome" class="large-text" name="<?php echo esc_attr( "{$opt}[welcome]" ); ?>" value="<?php echo esc_attr( $s['welcome'] ); ?>">
					<p class="description"><?php esc_html_e( 'Shown after the schedule ("Third Thursday of every month except December.").', 'southtabor' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="stm-title"><?php esc_html_e( 'Calendar event name', 'southtabor' ); ?></label></th>
					<td><input type="text" id="stm-title" class="regular-text" name="<?php echo esc_attr( "{$opt}[title]" ); ?>" value="<?php echo esc_attr( $s['title'] ); ?>">
					<p class="description"><?php esc_html_e( 'Used by the "Add to calendar" button.', 'southtabor' ); ?></p></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<script>
		// Typing a place or address selects "Somewhere else". Editing a meeting's
		// details selects "Changed" for it, unless it is cancelled.
		document.querySelectorAll( '.stm-item' ).forEach( function ( item ) {
			item.addEventListener( 'input', function ( ev ) {
				var name = ev.target.name || '';
				if ( /\[(place|address)\]$/.test( name ) && ev.target.value ) {
					item.querySelector( 'input[type=radio][value=other]' ).checked = true;
				}
				var changed = item.querySelector( 'input[type=radio][value=changed]' );
				var cancelled = item.querySelector( 'input[type=radio][value=cancelled]' );
				if ( changed && ! /\[status\]$/.test( name ) && ! cancelled.checked ) {
					changed.checked = true;
				}
			} );
		} );
		</script>
	</div>
	<?php
}
