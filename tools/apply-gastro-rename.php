<?php
/**
 * Live data for the 2026-12-01 rename: "Vance Medical Foods (Ltd)" becomes
 * "Vance Medical (Ltd)", and tool, page and menu wording moves from IBD to Gastro.
 *
 * The theme code carries the same change. This script changes only the values
 * that are saved in the database, which the code cannot reach.
 *
 * Run it on the server, from the WordPress root, RIGHT AFTER the theme deploy,
 * in the same sitting, then purge the LiteSpeed and Hostinger caches. Until it
 * runs, the new /gastro-discounts/ links 404 (the page still has its old slug);
 * the old /ibd-discounts/ address keeps working, because vance_retired_redirect()
 * does not redirect while the old page is published and the new one is missing.
 *
 *   wp eval-file apply-gastro-rename.php ~/gastro-rename-backup.json          # dry run
 *   wp eval-file apply-gastro-rename.php ~/gastro-rename-backup.json apply    # write
 *
 * Put the backup OUTSIDE public_html (the home directory, as above), or it is
 * served over HTTPS. Arguments are positional because `wp eval-file` swallows
 * `--flags`. There is no restore mode: the backup JSON holds every old value.
 *
 * - Each change replaces one exact old text with a new text. When the old text
 *   is not in the value, that change is skipped and reported, never forced.
 * - In apply mode the script writes every original value to <backup.json>
 *   first. It refuses to run if that file already exists.
 * - After writing, it reads each value back from the database and exits 1 when
 *   any value does not hold the new text.
 *
 * Left alone on purpose: user 11's own "organisation" profile field (the
 * member typed it), Customizer changesets and revisions (inert history), the
 * AIOSEO options (the plugin is switched off), condition names and lists, the
 * `ibd-recipes` tool key, and the page template binding page-ibd-discounts.php.
 *
 * @package vance-health-hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$vgr_args   = isset( $args ) && is_array( $args ) ? array_values( $args ) : array();
$vgr_backup = isset( $vgr_args[0] ) ? (string) $vgr_args[0] : '';
$vgr_apply  = isset( $vgr_args[1] ) && 'apply' === $vgr_args[1];

if ( '' === $vgr_backup ) {
	echo 'Usage: wp eval-file apply-gastro-rename.php <backup.json> [apply]' . PHP_EOL;
	exit( 2 );
}
if ( $vgr_apply && file_exists( $vgr_backup ) ) {
	echo "ABORT: backup file {$vgr_backup} already exists. Use a new path." . PHP_EOL;
	exit( 2 );
}

$vgr_company = array(
	array( 'Vance Medical Foods Ltd', 'Vance Medical Ltd' ),
	array( 'Vance Medical Foods', 'Vance Medical' ),
);

/*
 * The change list. Each row names one stored value and the replacements in it.
 *   kind 'mod'    : a theme mod                        (target = mod name)
 *   kind 'option' : a key path inside an array option  (target = option, path = keys)
 *   kind 'post'   : a post field                       (target = post id, field)
 *   kind 'term'   : a term description                 (target = term id, taxonomy)
 */
$vgr_changes = array(
	// Company name.
	array( 'kind' => 'mod', 'target' => 'vance_contact_address', 'pairs' => $vgr_company ),
	array( 'kind' => 'mod', 'target' => 'vance_footer_copyright', 'pairs' => $vgr_company ),
	array( 'kind' => 'option', 'target' => 'cmplz_options', 'path' => array( 'organisation_name' ), 'pairs' => $vgr_company ),
	array( 'kind' => 'option', 'target' => 'aiv_settings', 'path' => array( 'publication_name' ), 'pairs' => $vgr_company ),
	array( 'kind' => 'option', 'target' => 'fluentcrm-global-settings', 'path' => array( 'business_settings', 'business_name' ), 'pairs' => $vgr_company ),
	array( 'kind' => 'post', 'target' => 1515, 'field' => 'post_content', 'pairs' => $vgr_company ),
	array( 'kind' => 'post', 'target' => 1516, 'field' => 'post_content', 'pairs' => $vgr_company ),
	array( 'kind' => 'post', 'target' => 1516, 'field' => 'post_title', 'pairs' => $vgr_company ),
	array( 'kind' => 'term', 'target' => 93, 'taxonomy' => 'vance_kb_type', 'pairs' => $vgr_company ),

	// IBD to Gastro: tool, page, menu and hero wording.
	array( 'kind' => 'mod', 'target' => 'vance_practitioner_tile_desc', 'pairs' => array( array( 'Learn about your IBD and', 'Learn about your gut condition and' ) ) ),
	array( 'kind' => 'mod', 'target' => 'vance_join_title', 'pairs' => array( array( 'Join the IBD Research Center', 'Join the Gastro Research Center' ) ) ),
	array( 'kind' => 'mod', 'target' => 'vance_tool_malnutrition_name', 'pairs' => array( array( 'IBD Malnutrition', 'Gastro Malnutrition' ) ) ),
	array( 'kind' => 'mod', 'target' => 'vance_discounts_hero_title', 'pairs' => array( array( 'life with IBD', 'life with a gut condition' ) ) ),
	array( 'kind' => 'mod', 'target' => 'vance_askai_tile_link', 'pairs' => array( array( '/ibd-discounts/', '/gastro-discounts/' ) ) ),
	array( 'kind' => 'post', 'target' => 3883, 'field' => 'post_title', 'pairs' => array( array( 'IBD Discounts & Freebies', 'Gastro Discounts & Freebies' ) ) ),
	array( 'kind' => 'post', 'target' => 3883, 'field' => 'post_name', 'pairs' => array( array( 'ibd-discounts', 'gastro-discounts' ) ) ),
	array( 'kind' => 'post', 'target' => 4188, 'field' => 'post_title', 'pairs' => array( array( 'IBD Discounts & Access', 'Gastro Discounts & Access' ) ) ),
);

/**
 * Apply the pairs to one string. Returns array( new value, number of pairs that matched ).
 *
 * @param string $value Current value.
 * @param array  $pairs List of array( old, new ).
 * @return array
 */
function vgr_replace( $value, $pairs ) {
	$hits = 0;
	foreach ( $pairs as $pair ) {
		if ( false !== strpos( $value, $pair[0] ) ) {
			$value = str_replace( $pair[0], $pair[1], $value );
			$hits++;
		}
	}
	return array( $value, $hits );
}

/**
 * Read one stored value. Returns null when it does not exist or is not a string.
 *
 * @param array $c Change row.
 * @return string|null
 */
function vgr_read( $c ) {
	switch ( $c['kind'] ) {
		case 'mod':
			$v = get_theme_mod( $c['target'], null );
			return is_string( $v ) ? $v : null;
		case 'option':
			$v = get_option( $c['target'], null );
			foreach ( $c['path'] as $key ) {
				if ( is_array( $v ) && array_key_exists( $key, $v ) ) {
					$v = $v[ $key ];
				} elseif ( is_object( $v ) && isset( $v->$key ) ) {
					$v = $v->$key;
				} else {
					return null;
				}
			}
			return is_string( $v ) ? $v : null;
		case 'post':
			$p = get_post( (int) $c['target'] );
			return $p ? (string) $p->{$c['field']} : null;
		case 'term':
			$t = get_term( (int) $c['target'], $c['taxonomy'] );
			return ( $t && ! is_wp_error( $t ) ) ? (string) $t->description : null;
	}
	return null;
}

/**
 * Write one value. Returns true on success.
 *
 * @param array  $c     Change row.
 * @param string $value New value.
 * @return bool
 */
function vgr_write( $c, $value ) {
	switch ( $c['kind'] ) {
		case 'mod':
			set_theme_mod( $c['target'], $value );
			return true;
		case 'option':
			$opt = get_option( $c['target'] );
			$ref = &$opt;
			foreach ( $c['path'] as $key ) {
				if ( is_array( $ref ) ) {
					$ref = &$ref[ $key ];
				} else {
					$ref = &$ref->$key;
				}
			}
			$ref = $value;
			unset( $ref );
			update_option( $c['target'], $opt );
			return true;
		case 'post':
			$r = wp_update_post(
				wp_slash( array( 'ID' => (int) $c['target'], $c['field'] => $value ) ),
				true
			);
			return ! is_wp_error( $r ) && $r;
		case 'term':
			$r = wp_update_term( (int) $c['target'], $c['taxonomy'], array( 'description' => $value ) );
			return ! is_wp_error( $r );
	}
	return false;
}

/**
 * A one-line label for a change row.
 *
 * @param array $c Change row.
 * @return string
 */
function vgr_label( $c ) {
	switch ( $c['kind'] ) {
		case 'option':
			return 'option ' . $c['target'] . '/' . implode( '/', $c['path'] );
		case 'post':
			return 'post ' . $c['target'] . ' ' . $c['field'];
		case 'term':
			return 'term ' . $c['target'] . ' description';
	}
	return 'theme mod ' . $c['target'];
}

// Plan: compute every new value before writing anything.
$vgr_plan   = array();
$vgr_backup_rows = array();
foreach ( $vgr_changes as $i => $c ) {
	$old = vgr_read( $c );
	if ( null === $old ) {
		echo 'SKIP  ' . vgr_label( $c ) . ': not found' . PHP_EOL;
		continue;
	}
	list( $new, $hits ) = vgr_replace( $old, $c['pairs'] );
	if ( 0 === $hits ) {
		echo 'SKIP  ' . vgr_label( $c ) . ': old text not present (already changed?)' . PHP_EOL;
		continue;
	}
	$vgr_plan[ $i ]        = $new;
	$vgr_backup_rows[]     = array( 'change' => $c, 'old' => $old, 'new' => $new );
	echo 'PLAN  ' . vgr_label( $c ) . PHP_EOL;
	echo '      old: ' . substr( str_replace( array( "\r", "\n" ), ' ', $old ), 0, 140 ) . PHP_EOL;
	echo '      new: ' . substr( str_replace( array( "\r", "\n" ), ' ', $new ), 0, 140 ) . PHP_EOL;
}

if ( ! $vgr_apply ) {
	echo PHP_EOL . 'DRY RUN: ' . count( $vgr_plan ) . ' value(s) would change. Nothing written.' . PHP_EOL;
	return;
}

// Backup first, and prove it is on disk before any write.
$vgr_json = wp_json_encode( array( 'at' => gmdate( 'c' ), 'rows' => $vgr_backup_rows ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
if ( false === $vgr_json || false === file_put_contents( $vgr_backup, $vgr_json ) || filesize( $vgr_backup ) !== strlen( $vgr_json ) ) {
	echo "ABORT: could not write the backup to {$vgr_backup}. Nothing changed." . PHP_EOL;
	exit( 1 );
}
echo PHP_EOL . "Backup written: {$vgr_backup} (" . strlen( $vgr_json ) . ' bytes)' . PHP_EOL;

// WP-CLI runs with no user, so wp_update_post() would pass titles and content
// through kses: "&" would become "&amp;" and markup in the KB articles could be
// stripped. These values are our own text, changed by an exact replace.
kses_remove_filters();

$vgr_failed = 0;
foreach ( $vgr_plan as $i => $new ) {
	$c = $vgr_changes[ $i ];
	if ( ! vgr_write( $c, $new ) ) {
		echo 'FAIL  write ' . vgr_label( $c ) . PHP_EOL;
		$vgr_failed++;
	}
}

// Verify from the database, not from what was sent.
wp_cache_flush();
foreach ( $vgr_plan as $i => $new ) {
	$c   = $vgr_changes[ $i ];
	$now = vgr_read( $c );
	if ( $now === $new ) {
		echo 'OK    ' . vgr_label( $c ) . PHP_EOL;
	} else {
		echo 'FAIL  verify ' . vgr_label( $c ) . ': stored value differs' . PHP_EOL;
		$vgr_failed++;
	}
}

if ( $vgr_failed ) {
	echo PHP_EOL . "FAILED: {$vgr_failed} problem(s). Originals are in {$vgr_backup}." . PHP_EOL;
	exit( 1 );
}
echo PHP_EOL . 'DONE: ' . count( $vgr_plan ) . ' value(s) changed and verified.' . PHP_EOL;
