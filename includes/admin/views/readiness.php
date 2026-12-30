<?php
/**
 * The two jobs an API key does, and whether each one is ready.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<table class="widefat striped dotance-chat-readiness">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Job', 'dotance-chat' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Uses', 'dotance-chat' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Status', 'dotance-chat' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( Dotance_Chat_Provider_Factory::readiness() as $dotance_chat_job ) : ?>
			<tr>
				<th scope="row"><?php echo esc_html( $dotance_chat_job['label'] ); ?></th>
				<td><?php echo esc_html( $dotance_chat_job['provider'] ); ?> <code><?php echo esc_html( $dotance_chat_job['model'] ); ?></code></td>
				<td>
					<span class="dotance-chat-pill <?php echo $dotance_chat_job['ready'] ? 'dotance-chat-pill--ok' : 'dotance-chat-pill--bad'; ?>"><?php echo esc_html( $dotance_chat_job['message'] ); ?></span>
				</td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
