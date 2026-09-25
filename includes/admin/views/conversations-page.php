<?php
/**
 * The conversation log.
 *
 * @package Dotance_Chat
 *
 * @var array{rows:array<int,array<string,mixed>>,total:int,args:array<string,mixed>} $found     Query result.
 * @var array<string,mixed>                                                          $args      Cleaned query arguments.
 * @var int                                                                          $pages     Total pages.
 * @var bool                                                                         $logging   Whether logging is on.
 * @var int                                                                          $retention Retention in days, 0 for forever.
 * @var string                                                                       $notice    Message from the last action.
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

$dotance_chat_intents = array(
	''           => __( 'Every intent', 'dotance-chat' ),
	'info'       => __( 'Answered', 'dotance-chat' ),
	'lead'       => __( 'Buying intent', 'dotance-chat' ),
	'handoff'    => __( 'Asked for a person', 'dotance-chat' ),
	'unanswered' => __( 'Unanswered', 'dotance-chat' ),
);

$dotance_chat_base = admin_url( 'admin.php?page=' . Dotance_Chat_Admin::CONVERSATIONS_SLUG );
?>
<div class="wrap dotance-chat-wrap">
	<h1><?php esc_html_e( 'Dotance Chat — Conversations', 'dotance-chat' ); ?></h1>

	<?php if ( '' !== $notice ) : ?>
		<div class="notice notice-info is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
	<?php endif; ?>

	<p class="dotance-chat-lede">
		<?php esc_html_e( 'Every question a visitor has asked, and the answer they were given. This is what your visitors actually want to know — the Questions screen only shows the ones that failed.', 'dotance-chat' ); ?>
	</p>

	<?php if ( ! $logging ) : ?>
		<div class="notice notice-warning">
			<p>
				<?php esc_html_e( 'The conversation log is switched off, so nothing new is being recorded.', 'dotance-chat' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Settings_Page::SLUG ) ); ?>">
					<?php esc_html_e( 'Turn it on in Settings', 'dotance-chat' ); ?>
				</a>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $args['session'] ) : ?>
		<div class="notice notice-info">
			<p>
				<?php esc_html_e( 'Showing one visitor\'s conversation, oldest question at the bottom.', 'dotance-chat' ); ?>
				<a href="<?php echo esc_url( $dotance_chat_base ); ?>"><?php esc_html_e( 'Show everything again', 'dotance-chat' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<p class="dotance-chat-actions">
		<?php foreach ( $dotance_chat_periods as $dotance_chat_value => $dotance_chat_label ) : ?>
			<a class="button <?php echo (int) $args['days'] === $dotance_chat_value ? 'button-primary' : ''; ?>"
				href="<?php echo esc_url( add_query_arg( 'days', $dotance_chat_value, $dotance_chat_base ) ); ?>">
				<?php echo esc_html( $dotance_chat_label ); ?>
			</a>
		<?php endforeach; ?>
	</p>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="dotance-chat-actions">
		<input type="hidden" name="page" value="<?php echo esc_attr( Dotance_Chat_Admin::CONVERSATIONS_SLUG ); ?>">
		<input type="hidden" name="days" value="<?php echo esc_attr( (string) $args['days'] ); ?>">

		<label class="screen-reader-text" for="dotance-chat-intent"><?php esc_html_e( 'Intent', 'dotance-chat' ); ?></label>
		<select id="dotance-chat-intent" name="intent">
			<?php foreach ( $dotance_chat_intents as $dotance_chat_value => $dotance_chat_label ) : ?>
				<option value="<?php echo esc_attr( $dotance_chat_value ); ?>" <?php selected( $args['intent'], $dotance_chat_value ); ?>>
					<?php echo esc_html( $dotance_chat_label ); ?>
				</option>
			<?php endforeach; ?>
		</select>

		<label class="screen-reader-text" for="dotance-chat-search"><?php esc_html_e( 'Search questions and answers', 'dotance-chat' ); ?></label>
		<input type="search" id="dotance-chat-search" name="s" value="<?php echo esc_attr( (string) $args['search'] ); ?>"
			placeholder="<?php esc_attr_e( 'Search questions and answers', 'dotance-chat' ); ?>">

		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'dotance-chat' ); ?></button>

		<?php if ( '' !== $args['search'] || '' !== $args['intent'] ) : ?>
			<a class="button-link" href="<?php echo esc_url( add_query_arg( 'days', $args['days'], $dotance_chat_base ) ); ?>">
				<?php esc_html_e( 'Clear filters', 'dotance-chat' ); ?>
			</a>
		<?php endif; ?>
	</form>

	<?php if ( array() === $found['rows'] ) : ?>
		<div class="dotance-chat-empty">
			<?php if ( '' !== $args['search'] || '' !== $args['intent'] || '' !== $args['session'] ) : ?>
				<h2><?php esc_html_e( 'Nothing matches that', 'dotance-chat' ); ?></h2>
				<p><?php esc_html_e( 'Try a wider period, or clear the filters.', 'dotance-chat' ); ?></p>
			<?php else : ?>
				<h2><?php esc_html_e( 'No questions yet', 'dotance-chat' ); ?></h2>
				<p><?php esc_html_e( 'Once visitors start using the chat, every question and answer appears here.', 'dotance-chat' ); ?></p>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<p class="description">
			<?php
			printf(
				/* translators: %s: number of recorded exchanges. */
				esc_html( _n( '%s recorded question.', '%s recorded questions.', (int) $found['total'], 'dotance-chat' ) ),
				esc_html( number_format_i18n( (int) $found['total'] ) )
			);
			?>
		</p>

		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'When', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Question', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Answer', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Page', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Match', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Intent', 'dotance-chat' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $found['rows'] as $dotance_chat_row ) : ?>
				<?php
				$dotance_chat_intent = (string) $dotance_chat_row['intent'];
				$dotance_chat_pill   = 'dotance-chat-pill--idle';

				if ( 'lead' === $dotance_chat_intent || 'handoff' === $dotance_chat_intent ) {
					$dotance_chat_pill = 'dotance-chat-pill--ok';
				} elseif ( 'unanswered' === $dotance_chat_intent ) {
					$dotance_chat_pill = 'dotance-chat-pill--warn';
				}
				?>
				<tr>
					<td>
						<?php
						echo esc_html(
							mysql2date(
								get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
								get_date_from_gmt( (string) $dotance_chat_row['created_at'] )
							)
						);
						?>
					</td>
					<td>
						<strong><?php echo esc_html( (string) $dotance_chat_row['question'] ); ?></strong><br>
						<span class="dotance-chat-actions-row">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Admin::PINS_SLUG . '&question=' . rawurlencode( (string) $dotance_chat_row['question'] ) ) ); ?>">
								<?php esc_html_e( 'Pin an answer', 'dotance-chat' ); ?>
							</a>
							<?php if ( '' === $args['session'] && '' !== (string) $dotance_chat_row['session_id'] ) : ?>
								<a href="<?php echo esc_url( add_query_arg( array( 'session' => (string) $dotance_chat_row['session_id'], 'days' => 0 ), $dotance_chat_base ) ); ?>">
									<?php esc_html_e( 'See the whole conversation', 'dotance-chat' ); ?>
								</a>
							<?php endif; ?>
						</span>
					</td>
					<td><?php echo esc_html( wp_trim_words( (string) $dotance_chat_row['answer'], 28 ) ); ?></td>
					<td>
						<?php if ( '' !== (string) $dotance_chat_row['page_url'] ) : ?>
							<a href="<?php echo esc_url( (string) $dotance_chat_row['page_url'] ); ?>" target="_blank" rel="noopener">
								<?php echo esc_html( (string) wp_parse_url( (string) $dotance_chat_row['page_url'], PHP_URL_PATH ) ); ?>
							</a>
						<?php else : ?>
							&mdash;
						<?php endif; ?>
					</td>
					<td><code><?php echo esc_html( number_format_i18n( (float) $dotance_chat_row['top_score'], 3 ) ); ?></code></td>
					<td><span class="dotance-chat-pill <?php echo esc_attr( $dotance_chat_pill ); ?>"><?php echo esc_html( $dotance_chat_intents[ $dotance_chat_intent ] ?? $dotance_chat_intent ); ?></span></td>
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
								'current'   => (int) $args['page'],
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

	<div class="dotance-chat-card">
		<h2><?php esc_html_e( 'Keeping this tidy', 'dotance-chat' ); ?></h2>
		<p class="description">
			<?php if ( $retention > 0 ) : ?>
				<?php
				printf(
					/* translators: %s: number of days. */
					esc_html( _n( 'Recorded questions are deleted after %s day.', 'Recorded questions are deleted after %s days.', $retention, 'dotance-chat' ) ),
					esc_html( number_format_i18n( $retention ) )
				);
				?>
			<?php else : ?>
				<?php esc_html_e( 'Recorded questions are kept for ever. If your visitors are in the EU, consider setting a limit.', 'dotance-chat' ); ?>
			<?php endif; ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Settings_Page::SLUG ) ); ?>"><?php esc_html_e( 'Change it in Settings', 'dotance-chat' ); ?></a>
		</p>

		<p class="description">
			<?php esc_html_e( 'To export or delete one person\'s records, use WordPress\'s own privacy tools. Dotance Chat answers both, matching on the email address that person left in the chat.', 'dotance-chat' ); ?>
			<a href="<?php echo esc_url( admin_url( 'export-personal-data.php' ) ); ?>"><?php esc_html_e( 'Export personal data', 'dotance-chat' ); ?></a>
			<a href="<?php echo esc_url( admin_url( 'erase-personal-data.php' ) ); ?>"><?php esc_html_e( 'Erase personal data', 'dotance-chat' ); ?></a>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
			onsubmit="return confirm( '<?php echo esc_js( __( 'Delete every recorded question and answer? Leads and pinned answers are kept. This cannot be undone.', 'dotance-chat' ) ); ?>' );">
			<input type="hidden" name="action" value="dotance_chat_clear_log">
			<?php wp_nonce_field( 'dotance_chat_clear_log' ); ?>
			<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete every recorded question', 'dotance-chat' ); ?></button>
		</form>
	</div>
</div>
