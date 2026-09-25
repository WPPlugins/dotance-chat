<?php
/**
 * Pinned answers screen.
 *
 * @package Dotance_Chat
 *
 * @var array<int,array<string,mixed>> $pins    Existing pins.
 * @var array<string,mixed>|null       $editing Pin being edited.
 * @var string                         $prefill Question passed in from the report.
 * @var string                         $notice  Message from the last action.
 * @var bool                           $ready   Whether an embedding key is stored.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap dotance-chat-wrap">
	<h1><?php esc_html_e( 'Dotance Chat — Pinned answers', 'dotance-chat' ); ?></h1>

	<?php if ( '' !== $notice ) : ?>
		<div class="notice notice-info is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
	<?php endif; ?>

	<p class="dotance-chat-lede">
		<?php esc_html_e( 'Some answers should never be re-worded: prices, refund terms, opening hours. Pin one here and Dotance Chat gives it back exactly as written, before the AI is asked — instantly, and without spending anything.', 'dotance-chat' ); ?>
	</p>

	<div class="dotance-chat-card">
		<h2><?php echo $editing ? esc_html__( 'Edit pinned answer', 'dotance-chat' ) : esc_html__( 'Add a pinned answer', 'dotance-chat' ); ?></h2>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="dotance_chat_pin">
			<input type="hidden" name="dotance_chat_pin_id" value="<?php echo esc_attr( (string) ( $editing['id'] ?? 0 ) ); ?>">
			<?php wp_nonce_field( 'dotance_chat_pin' ); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="dotance-chat-pin-question"><?php esc_html_e( 'When someone asks', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="text" id="dotance-chat-pin-question" name="dotance_chat_question" class="large-text" required
							value="<?php echo esc_attr( (string) ( $editing['question'] ?? $prefill ) ); ?>"
							placeholder="<?php esc_attr_e( 'How much does it cost?', 'dotance-chat' ); ?>">
						<p class="description">
							<?php
							echo $ready
								? esc_html__( 'Wording does not have to match exactly — questions that mean the same thing will use this answer too.', 'dotance-chat' )
								: esc_html__( 'Without an API key this matches the exact wording only. Add a key in Settings and re-save to match similar questions too.', 'dotance-chat' );
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-pin-answer"><?php esc_html_e( 'Always answer', 'dotance-chat' ); ?></label></th>
					<td>
						<textarea id="dotance-chat-pin-answer" name="dotance_chat_answer" class="large-text" rows="4" required><?php echo esc_textarea( (string) ( $editing['answer'] ?? '' ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Written exactly as the visitor will see it.', 'dotance-chat' ); ?></p>
					</td>
				</tr>
			</table>

			<p class="submit">
				<button type="submit" class="button button-primary"><?php echo $editing ? esc_html__( 'Save changes', 'dotance-chat' ) : esc_html__( 'Pin this answer', 'dotance-chat' ); ?></button>
				<?php if ( $editing ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Admin::PINS_SLUG ) ); ?>"><?php esc_html_e( 'Cancel', 'dotance-chat' ); ?></a>
				<?php endif; ?>
			</p>
		</form>
	</div>

	<?php if ( array() !== $pins ) : ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Question', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Answer', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Used', 'dotance-chat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Matching', 'dotance-chat' ); ?></th>
					<th scope="col"></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $pins as $dotance_chat_pin ) : ?>
				<tr>
					<td><strong><?php echo esc_html( (string) $dotance_chat_pin['question'] ); ?></strong></td>
					<td><?php echo esc_html( wp_trim_words( (string) $dotance_chat_pin['answer'], 20 ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $dotance_chat_pin['hits'] ) ); ?>&times;</td>
					<td>
						<?php if ( empty( $dotance_chat_pin['embedded'] ) ) : ?>
							<span class="dotance-chat-pill dotance-chat-pill--warn"><?php esc_html_e( 'Exact wording only', 'dotance-chat' ); ?></span>
						<?php else : ?>
							<span class="dotance-chat-pill dotance-chat-pill--ok"><?php esc_html_e( 'Exact and similar', 'dotance-chat' ); ?></span>
						<?php endif; ?>
					</td>
					<td>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Admin::PINS_SLUG . '&pin=' . (int) $dotance_chat_pin['id'] ) ); ?>">
							<?php esc_html_e( 'Edit', 'dotance-chat' ); ?>
						</a>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
							<input type="hidden" name="action" value="dotance_chat_pin">
							<input type="hidden" name="dotance_chat_task" value="delete">
							<input type="hidden" name="dotance_chat_pin_id" value="<?php echo esc_attr( (string) $dotance_chat_pin['id'] ); ?>">
							<?php wp_nonce_field( 'dotance_chat_pin' ); ?>
							<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete', 'dotance-chat' ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
