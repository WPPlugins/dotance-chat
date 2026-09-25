<?php
/**
 * Leads screen.
 *
 * @package Dotance_Chat
 *
 * @var array{rows:array<int,array<string,mixed>>,total:int} $leads Leads page.
 * @var int                                                  $page  Current page.
 * @var int                                                  $pages Total pages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap dotance-chat-wrap">
	<h1><?php esc_html_e( 'Dotance Chat — Leads', 'dotance-chat' ); ?></h1>

	<?php if ( 0 === $leads['total'] ) : ?>
		<div class="dotance-chat-empty">
			<h2><?php esc_html_e( 'No leads yet', 'dotance-chat' ); ?></h2>
			<p><?php esc_html_e( 'When someone asks about pricing, booking or speaking to a person, the chat offers them a short form. Whatever they fill in lands here, and in your inbox.', 'dotance-chat' ); ?></p>
			<?php if ( ! Dotance_Chat_Settings::get( 'leads_enabled' ) ) : ?>
				<p>
					<span class="dotance-chat-pill dotance-chat-pill--warn"><?php esc_html_e( 'Lead capture is switched off', 'dotance-chat' ); ?></span>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Settings_Page::SLUG ) ); ?>"><?php esc_html_e( 'Turn it on', 'dotance-chat' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<div class="dotance-chat-tiles">
			<div class="dotance-chat-tile dotance-chat-tile--good">
				<b><?php echo esc_html( number_format_i18n( $leads['total'] ) ); ?></b>
				<span><?php esc_html_e( 'leads captured', 'dotance-chat' ); ?></span>
			</div>
		</div>

		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'When', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Who', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Message', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Page', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'dotance-chat' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $leads['rows'] as $dotance_chat_lead ) : ?>
				<?php
				$dotance_chat_id      = (int) $dotance_chat_lead['id'];
				$dotance_chat_handled = 'handled' === $dotance_chat_lead['status'];
				$dotance_chat_toggle  = wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'dotance_chat_lead_status',
							'lead'   => $dotance_chat_id,
							'status' => $dotance_chat_handled ? 'new' : 'handled',
							'paged'  => $page,
						),
						admin_url( 'admin-post.php' )
					),
					'dotance_chat_lead_' . $dotance_chat_id
				);
				?>
				<tr>
					<td>
						<?php
						echo esc_html(
							mysql2date(
								get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
								get_date_from_gmt( (string) $dotance_chat_lead['created_at'] )
							)
						);
						?>
					</td>
					<td>
						<strong><?php echo esc_html( (string) $dotance_chat_lead['name'] ); ?></strong><br>
						<a href="<?php echo esc_url( 'mailto:' . $dotance_chat_lead['email'] ); ?>"><?php echo esc_html( (string) $dotance_chat_lead['email'] ); ?></a>
						<?php if ( '' !== (string) $dotance_chat_lead['phone'] ) : ?>
							<br><?php echo esc_html( (string) $dotance_chat_lead['phone'] ); ?>
						<?php endif; ?>
					</td>
					<td><?php echo '' !== (string) $dotance_chat_lead['message'] ? esc_html( (string) $dotance_chat_lead['message'] ) : '—'; ?></td>
					<td>
						<?php if ( '' !== (string) $dotance_chat_lead['page_url'] ) : ?>
							<a href="<?php echo esc_url( (string) $dotance_chat_lead['page_url'] ); ?>" target="_blank" rel="noopener">
								<?php echo esc_html( wp_parse_url( (string) $dotance_chat_lead['page_url'], PHP_URL_PATH ) ?: '/' ); ?>
							</a>
						<?php else : ?>
							—
						<?php endif; ?>
					</td>
					<td>
						<?php if ( $dotance_chat_handled ) : ?>
							<span class="dotance-chat-pill dotance-chat-pill--idle"><?php esc_html_e( 'Handled', 'dotance-chat' ); ?></span>
						<?php else : ?>
							<span class="dotance-chat-pill dotance-chat-pill--ok"><?php esc_html_e( 'New', 'dotance-chat' ); ?></span>
						<?php endif; ?>
						<br>
						<a href="<?php echo esc_url( $dotance_chat_toggle ); ?>">
							<?php echo $dotance_chat_handled ? esc_html__( 'Reopen', 'dotance-chat' ) : esc_html__( 'Mark handled', 'dotance-chat' ); ?>
						</a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $pages > 1 ) : ?>
			<div class="tablenav">
				<div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%' ),
								'format'    => '',
								'current'   => $page,
								'total'     => $pages,
								'prev_text' => '&laquo;',
								'next_text' => '&raquo;',
							)
						)
					);
					?>
				</div>
			</div>
		<?php endif; ?>
	<?php endif; ?>
</div>
