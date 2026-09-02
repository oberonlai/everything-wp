<?php
/**
 * Injects a <coverage> section into an existing phpunit.xml / phpunit.xml.dist.
 *
 * WP-CLI's `wp scaffold plugin-tests` (and most hand-written configs) ship no coverage
 * configuration at all, so PHPUnit has no idea which files form the source set. Without
 * an <include> list PHPUnit 9 refuses to build a report ("No filter is configured"), and
 * without processUncoveredFiles a completely untested class silently disappears from the
 * denominator, inflating the percentage.
 *
 * Idempotent: an existing <coverage> (or PHPUnit 10+ <source>) section is left untouched.
 *
 * ⚠️  processUncoveredFiles makes php-code-coverage `include_once` every file in the source
 * set that no test touched. Files already loaded by the bootstrap are unaffected, but a
 * procedural file with top-level side effects — or one that redeclares a function defined
 * elsewhere — will fatal at report time. Point this at a PSR-4 class directory (`src/`),
 * and add an <exclude> entry for anything unsafe rather than turning the flag off: without
 * it, a class no test ever touches vanishes from the denominator entirely.
 *
 * Usage:
 *   php patch-phpunit-coverage.php <phpunit-xml-path> <source-dir>[,<source-dir>...]
 *
 * Exit codes:
 *   0 = patched, or already present (nothing to do)
 *   1 = error (file missing / unparsable / no source dir exists)
 */

if ( $argc < 3 ) {
	fwrite( STDERR, "Usage: php patch-phpunit-coverage.php <phpunit-xml-path> <source-dirs-csv>\n" );
	exit( 1 );
}

$xmlPath    = $argv[1];
$sourceDirs = array_values( array_filter( array_map( 'trim', explode( ',', $argv[2] ) ) ) );

if ( ! is_file( $xmlPath ) ) {
	fwrite( STDERR, "❌ 找不到 $xmlPath\n" );
	exit( 1 );
}

$projectDir = dirname( realpath( $xmlPath ) );

// Keep only directories that actually exist, so PHPUnit does not error on a bogus path.
$existingDirs = array();
foreach ( $sourceDirs as $dir ) {
	if ( is_dir( $projectDir . '/' . $dir ) ) {
		$existingDirs[] = $dir;
	}
}

if ( empty( $existingDirs ) ) {
	fwrite( STDERR, "❌ 指定的來源目錄都不存在: " . implode( ', ', $sourceDirs ) . "\n" );
	fwrite( STDERR, "   請手動在 $xmlPath 加入 <coverage> 區段並指定正確的來源目錄。\n" );
	exit( 1 );
}

$content = file_get_contents( $xmlPath );
if ( false === $content ) {
	fwrite( STDERR, "❌ 無法讀取 $xmlPath\n" );
	exit( 1 );
}

// Idempotency checks run on the raw text so the file is never rewritten when
// there is nothing to do.
if ( preg_match( '/<coverage[\s>]/', $content ) ) {
	echo "ℹ️  phpunit 設定已有 <coverage> 區段，未修改。\n";
	exit( 0 );
}

// PHPUnit 10/11 replaced <coverage><include> with a top-level <source> element.
// This project pins PHPUnit ^9.6, but never clobber a 10+ style config if one shows up.
if ( preg_match( '/<source[\s>]/', $content ) ) {
	echo "ℹ️  偵測到 PHPUnit 10+ 的 <source> 設定，未修改（請手動加 <report>）。\n";
	exit( 0 );
}

if ( ! preg_match( '/^([ \t]*)<testsuites[\s>]/m', $content, $matches ) ) {
	fwrite( STDERR, "❌ $xmlPath 找不到 <testsuites>，請手動加入 <coverage> 區段。\n" );
	exit( 1 );
}

// Match the file's own indentation style instead of reformatting it. A tab-indented
// config keeps tabs; a space-indented one keeps its space width.
$indent = $matches[1];
if ( '' === $indent ) {
	$indent = "\t";
}
$inner = ( "\t" === substr( $indent, 0, 1 ) ) ? $indent . "\t" : $indent . $indent;
$inner2 = ( "\t" === substr( $indent, 0, 1 ) ) ? $inner . "\t" : $inner . $indent;

$lines = array();
$lines[] = $indent . '<!-- Coverage source set. processUncoveredFiles is required: without it a class';
$lines[] = $indent . '     no test touches drops out of the denominator and inflates the percentage.';
$lines[] = $indent . '     It also include_once-es uncovered files, so exclude anything that cannot';
$lines[] = $indent . '     be safely loaded rather than turning the flag off. -->';
$lines[] = $indent . '<coverage processUncoveredFiles="true">';
$lines[] = $inner . '<include>';
foreach ( $existingDirs as $dir ) {
	$lines[] = $inner2 . '<directory suffix=".php">' . htmlspecialchars( $dir, ENT_XML1 ) . '</directory>';
}
$lines[] = $inner . '</include>';
$lines[] = $inner . '<report>';
$lines[] = $inner2 . '<clover outputFile="build/coverage/clover.xml"/>';
$lines[] = $inner2 . '<html outputDirectory="build/coverage/html"/>';
$lines[] = $inner2 . '<text outputFile="php://stdout" showOnlySummary="true"/>';
$lines[] = $inner . '</report>';
$lines[] = $indent . '</coverage>';

$block = implode( "\n", $lines ) . "\n";

// Back up before writing so a bad merge is always recoverable.
$backup = $xmlPath . '.bak.' . time();
if ( ! copy( $xmlPath, $backup ) ) {
	fwrite( STDERR, "❌ 無法建立備份: $backup\n" );
	exit( 1 );
}

// <coverage> must precede <testsuites> per the PHPUnit 9 schema.
$anchor  = $matches[0];
$pos     = strpos( $content, $anchor );
$lineStart = strrpos( substr( $content, 0, $pos ), "\n" );
$insertAt  = ( false === $lineStart ) ? 0 : $lineStart + 1;
$patched   = substr( $content, 0, $insertAt ) . $block . substr( $content, $insertAt );

// Refuse to write anything that is not parseable XML.
$previous = libxml_use_internal_errors( true );
$probe    = simplexml_load_string( $patched );
libxml_use_internal_errors( $previous );
if ( false === $probe ) {
	fwrite( STDERR, "❌ 產生的 XML 無法解析，未修改原檔（備份: " . basename( $backup ) . "）\n" );
	exit( 1 );
}

if ( false === file_put_contents( $xmlPath, $patched ) ) {
	fwrite( STDERR, "❌ 寫入 $xmlPath 失敗，原檔備份於 " . basename( $backup ) . "\n" );
	exit( 1 );
}

echo "✓ 已加入 <coverage> 區段 (來源: " . implode( ', ', $existingDirs ) . ")\n";
echo "  備份: " . basename( $backup ) . "\n";
exit( 0 );
