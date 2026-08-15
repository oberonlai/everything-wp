<?php
/**
 * Critical CSS delivery: inline above-the-fold CSS, load the rest non-blocking,
 * and drop the emoji script from the critical path.
 *
 * Drop these into the theme's enqueue file (classic: inc/enqueue.php; block theme:
 * functions.php). Replace {{PREFIX}} / {{SLUG}} / {{CONST}} to match the theme, and
 * list the handles that should become non-blocking in $prefix_non_blocking_handles().
 *
 * The whole mechanism is GRACEFUL: if assets/css/critical.min.css does not exist yet
 * (e.g. a brand-new theme with no live URL to extract from), nothing is inlined and
 * styles load normally — the site still works. Generate the file with:
 *   node scripts/generate-critical-css.mjs --url=https://staging.example.com
 *
 * @package {{THEME_NAME}}
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Inline the generated critical CSS into <head>, as early as possible.
 *
 * @return void
 */
function {{PREFIX}}_inline_critical_css() {
	$path = get_theme_file_path( 'assets/css/critical.min.css' );
	if ( ! is_readable( $path ) ) {
		return; // No critical CSS yet — fall back to normal blocking styles.
	}
	// Only inline on cacheable front-end views; skip admin and logged-in edit contexts.
	if ( is_admin() ) {
		return;
	}
	$css = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme asset.
	if ( false === $css || '' === trim( $css ) ) {
		return;
	}
	echo "\n<style id=\"{{SLUG}}-critical-css\">" . $css . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted build artifact.
}
add_action( 'wp_head', '{{PREFIX}}_inline_critical_css', 1 );

/**
 * Handles that must load non-blocking once critical CSS is inlined.
 *
 * @return string[] Registered style handles to defer.
 */
function {{PREFIX}}_non_blocking_handles() {
	return array(
		'{{SLUG}}-style',
		'{{SLUG}}-main',
		'{{SLUG}}-fonts',
		'woocommerce-general', // Remove if WooCommerce is not used.
	);
}

/**
 * Rewrite the listed stylesheets to load non-blocking via the media=print swap.
 *
 * Only applies when critical CSS is present — otherwise the full stylesheet must
 * stay render-blocking so the first paint is styled.
 *
 * @param string $tag    The full <link> tag.
 * @param string $handle The registered style handle.
 * @return string The (possibly rewritten) tag.
 */
function {{PREFIX}}_make_styles_non_blocking( $tag, $handle ) {
	if ( is_admin() || ! is_readable( get_theme_file_path( 'assets/css/critical.min.css' ) ) ) {
		return $tag;
	}
	if ( ! in_array( $handle, {{PREFIX}}_non_blocking_handles(), true ) ) {
		return $tag;
	}
	// media=print → browser downloads without blocking render; onload swaps it back to all.
	$tag = str_replace( " media='all'", " media='print' onload=\"this.media='all'\"", $tag );
	// Provide a no-JS fallback so styles still apply when JavaScript is disabled.
	$tag .= '<noscript>' . str_replace( array( " media='print'", ' onload="this.media=\'all\'"' ), array( " media='all'", '' ), $tag ) . '</noscript>';
	return $tag;
}
add_filter( 'style_loader_tag', '{{PREFIX}}_make_styles_non_blocking', 10, 2 );

/**
 * Remove the WordPress emoji detection script — it sits on the critical path and is
 * unnecessary on modern browsers.
 *
 * @return void
 */
function {{PREFIX}}_disable_emoji() {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
	add_filter( 'tiny_mce_plugins', function ( $plugins ) {
		return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : $plugins;
	} );
}
add_action( 'init', '{{PREFIX}}_disable_emoji' );
