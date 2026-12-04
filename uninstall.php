<?php
/**
 * Removes plugin data on uninstall only if the user opted in.
 *
 * @package AiTech_Product_Badges
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$aitpb_settings = get_option( 'aitpb_settings', array() );
if ( ! empty( $aitpb_settings['delete_data'] ) ) {
	$aitpb_ids = get_posts(
		array(
			'post_type'      => 'aitpb_badge',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $aitpb_ids as $aitpb_id ) {
		wp_delete_post( $aitpb_id, true );
	}
	delete_option( 'aitpb_settings' );
	delete_option( 'aitpb_presets_created' );
}
