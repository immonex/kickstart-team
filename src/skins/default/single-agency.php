<?php
/**
 * Default page template for agency CPT single views
 *
 * @package immonex\KickstartTeam
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
	require __DIR__ . '/header.php';
} else {
	get_header();
}
?>
<div class="uk-container" role="main">
<?php
while ( have_posts() ) {
	the_post();

	if ( ! post_password_required() ) {
		do_action( 'inx_team_before_render_single_agency' );
		do_action(
			'inx_team_render_single_agency',
			false,
			'',
			[
				'is_regular_single_page' => true,
				'convert_links'          => true,
			]
		);
		do_action( 'inx_team_after_render_single_agency' );
	} else {
		echo get_the_password_form();
	}
}
?>
</div>
<?php
if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
	require __DIR__ . '/footer.php';
} else {
	get_footer();
}
