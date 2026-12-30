<?php
/**
 * Questions report.
 *
 * @package Dotance_Chat
 *
 * @var int                                    $days    Period in days, 0 for all time.
 * @var float                                  $floor   Score floor.
 * @var array<string,mixed>                    $stats   Headline numbers.
 * @var array<int,array<string,mixed>>         $groups  All grouped questions.
 * @var array<int,array<string,mixed>>         $visible This page of them.
 * @var int                                    $page    Current page.
 * @var int                                    $pages   Total pages.
 * @var bool                                   $logging Whether logging is on.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dotance_chat_periods = array(
	7  => __( 'Last 7 days', 'dotance-chat' ),
	30 => __( 'Last 30 days', 'dotance-chat' ),
	90 => __( 'Last 90 days', 'dotance-chat' ),
	0  => __( 'All time', 'dotance-chat' ),
);
?>
<div class="wrap dotance-chat-wrap">
	<h1><?php esc_html_e( 'Dotance Chat — Questions', 'dotance-chat' ); ?></h1>

	<p class="dotance-chat-lede">
		<?php esc_html_e( 'What visitors asked that your content could not answer. Each of these is a page you could write, or a page that exists but does not say enough.', 'dotance-chat' ); ?>
	</p>

	<?php if ( ! has_action( 'dotance_chat_report_row_actions' ) ) : ?>
		<p class="description">
			<?php esc_html_e( 'Dotance Chat Pro drafts the answer to any question on this list from your own content, ready to pin or save as a draft post.', 'dotance-chat' ); ?>
			<a href="https://dotance.com/plugins/dotance-chat/" target="_blank" rel="noopener"><?php esc_html_e( 'About Dotance Chat Pro', 'dotance-chat' ); ?></a>
		</p>
	<?php endif; ?>

	<?php if ( ! $logging ) : ?>
		<div class="notice notice-warning">
			<p>
				<?php esc_html_e( 'The conversation log is switched off, so this report will stay empty.', 'dotance-chat' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Settings_Page::SLUG ) ); ?>">
					<?php esc_html_e( 'Turn it on in Settings', 'dotance-chat' ); ?>
				</a>
			</p>
		</div>
	<?php endif; ?>

	<p class="dotance-chat-actions">
		<?php foreach ( $dotance_chat_periods as $dotance_chat_value => $dotance_chat_label ) : ?>
			<a class="button <?php echo $days === $dotance_chat_value ? 'button-primary' : ''; ?>"
				href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Admin::REPORT_SLUG . '&days=' . $dotance_chat_value ) ); ?>">
				<?php echo esc_html( $dotance_chat_label ); ?>
			</a>
		<?php endforeach; ?>

		<?php
		/**
		 * Fires beside the period buttons on the Questions report.
		 *
		 * @param int                              $days   Period in days, 0 for all time.
		 * @param array<int,array<string,mixed>>   $groups Every grouped question in the period.
		 */
		do_action( 'dotance_chat_report_actions', $days, $groups );
		?>
	</p>

	<div class="dotance-chat-tiles">
		<div class="dotance-chat-tile">
			<b><?php echo esc_html( number_format_i18n( $stats['total'] ) ); ?></b>
			<span><?php esc_html_e( 'questions asked', 'dotance-chat' ); ?></span>
		</div>
		<div class="dotance-chat-tile <?php echo count( $visible ) > 0 ? 'dotance-chat-tile--warn' : ''; ?>">
			<b><?php echo esc_html( number_format_i18n( count( $groups ) ) ); ?></b>
			<span><?php esc_html_e( 'still unanswered', 'dotance-chat' ); ?></span>
		</div>
		<div class="dotance-chat-tile">
			<b><?php echo esc_html( number_format_i18n( $stats['avg_score'], 2 ) ); ?></b>
			<span><?php esc_html_e( 'average match', 'dotance-chat' ); ?></span>
		</div>
		<div class="dotance-chat-tile <?php echo $stats['leads'] > 0 ? 'dotance-chat-tile--good' : ''; ?>">
			<b><?php echo esc_html( number_format_i18n( $stats['leads'] ) ); ?></b>
			<span><?php esc_html_e( 'leads captured', 'dotance-chat' ); ?></span>
		</div>
	</div>

	<?php if ( array() === $visible ) : ?>
		<div class="dotance-chat-empty">
			<?php if ( 0 === $stats['total'] ) : ?>
				<h2><?php esc_html_e( 'Nobody has asked anything yet', 'dotance-chat' ); ?></h2>
				<p><?php esc_html_e( 'Once visitors start using the chat, every question your content could not answer shows up here — grouped, counted, and ready to fix.', 'dotance-chat' ); ?></p>
			<?php else : ?>
				<h2><?php esc_html_e( 'Nothing left unanswered', 'dotance-chat' ); ?></h2>
				<p><?php esc_html_e( 'Every question asked in this period was covered by your content. Anything you fix drops off this list automatically.', 'dotance-chat' ); ?></p>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Question', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Asked', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Best match', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Why', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last asked', 'dotance-chat' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $visible as $dotance_chat_group ) : ?>
				<tr>
					<td>
						<strong><?php echo esc_html( (string) $dotance_chat_group['question'] ); ?></strong><br>
						<span class="dotance-chat-actions-row">
							<?php
							/**
							 * Fires at the start of a question's actions on the Questions report.
							 *
							 * Output is printed as-is, so escape it.
							 *
							 * @param string              $question The grouped question.
							 * @param array<string,mixed> $group    The whole group.
							 */
							do_action( 'dotance_chat_report_row_actions', (string) $dotance_chat_group['question'], $dotance_chat_group );
							?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Admin::PINS_SLUG . '&question=' . rawurlencode( (string) $dotance_chat_group['question'] ) ) ); ?>">
								<?php esc_html_e( 'Pin an answer', 'dotance-chat' ); ?>
							</a>
							<a href="<?php echo esc_url( admin_url( 'edit.php?s=' . rawurlencode( (string) $dotance_chat_group['question'] ) ) ); ?>">
								<?php esc_html_e( 'Search content', 'dotance-chat' ); ?>
							</a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Admin::INDEX_SLUG . '&ask=' . rawurlencode( (string) $dotance_chat_group['question'] ) . '#dotance-chat-try' ) ); ?>">
								<?php esc_html_e( 'Test again', 'dotance-chat' ); ?>
							</a>
						</span>
					</td>
					<td><?php echo esc_html( number_format_i18n( (int) $dotance_chat_group['count'] ) ); ?>&times;</td>
					<td><code><?php echo esc_html( number_format_i18n( (float) $dotance_chat_group['best_score'], 3 ) ); ?></code></td>
					<td>
						<?php
						echo 'no_match' === $dotance_chat_group['reason']
							? esc_html__( 'No matching page', 'dotance-chat' )
							: esc_html__( 'Page found, answer missing', 'dotance-chat' );
						?>
					</td>
					<td>
						<?php
						echo esc_html(
							mysql2date(
								get_option( 'date_format' ),
								get_date_from_gmt( (string) $dotance_chat_group['last_asked'] )
							)
						);
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<p class="description">
			<?php
			printf(
				/* translators: %s: score floor. */
				esc_html__( 'A question counts as unanswered when nothing scored above %s, or when the assistant said it could not answer. "Page found, answer missing" means the page exists but does not say this. A question leaves the list once it is answered the next time a visitor asks it.', 'dotance-chat' ),
				esc_html( number_format_i18n( $floor, 2 ) )
			);
			?>
		</p>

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

		<?php if ( count( $groups ) >= Dotance_Chat_Conversations::MAX_WINDOW ) : ?>
			<p class="description">
				<?php
				printf(
					/* translators: %s: row cap. */
					esc_html__( 'Only the most recent %s logged questions are grouped, so older ones are not shown.', 'dotance-chat' ),
					esc_html( number_format_i18n( Dotance_Chat_Conversations::MAX_WINDOW ) )
				);
				?>
			</p>
		<?php endif; ?>
	<?php endif; ?>
</div>
