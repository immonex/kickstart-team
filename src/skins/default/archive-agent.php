<?php
/**
 * Default archive template for the agent custom post type
 *
 * @package immonex\KickstartTeam
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $immonex_kickstart;

$inx_skin_heading_level = isset( $immonex_kickstart ) ?
	$immonex_kickstart->heading_base_level + 1 :
	2;

if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
	require __DIR__ . '/header.php';
} else {
	get_header();
}
?>

<div class="inx-team-agent-archive" role="main">
	<header class="inx-page-header inx-container">
		<?php
		the_archive_title(
			'<h' . $inx_skin_heading_level . ' class="inx-page-title">',
			'</h' . $inx_skin_heading_level . '>'
		);
		the_archive_description(
			'<div class="inx-taxonomy-description">',
			'</div>'
		);
		?>
	</header>

	<div class="inx-team-agent-archive__main-content inx-container">
		<?php
		do_action(
			'inx_team_render_agent_list',
			[
				'is_regular_archive_page' => true,
			]
		);
		do_action(
			'inx_team_render_pagination',
			[
				'is_regular_archive_page' => true,
				'cpt'                     => 'agent',
			]
		);
		?>
	</div>
</div>

<?php
if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
	require __DIR__ . '/footer.php';
} else {
	get_footer();
}
