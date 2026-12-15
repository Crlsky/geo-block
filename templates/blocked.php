<?php
/**
 * Standalone error page shown for blocked requests without a redirect.
 *
 * @package GeoBlock
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $geob_language ); ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $geob_site_name ); ?></title>
	<style>
		body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: #f5f5f5; color: #222; }
		main { max-width: 36rem; margin: 12vh auto 0; padding: 2rem; background: #fff; border-radius: 8px; box-shadow: 0 2px 12px rgba(0, 0, 0, .08); }
		h1 { margin: 0 0 1rem; font-size: 1.4rem; }
		p { line-height: 1.6; margin: 0 0 1.5rem; }
		a { color: #1a5fb4; }
	</style>
</head>
<body>
	<main>
		<h1><?php echo esc_html( $geob_site_name ); ?></h1>
		<p><?php echo esc_html( $geob_message ); ?></p>
		<p><a href="<?php echo esc_url( $geob_home_url ); ?>"><?php echo esc_html__( 'Back to home', 'geo-block' ); ?></a></p>
	</main>
</body>
</html>
