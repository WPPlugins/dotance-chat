<?php
/**
 * Index screen.
 *
 * @package Dotance_Chat
 *
 * @var array<string,mixed> $status Index status.
 * @var bool                $ready  Whether an embedding API key is stored.
 * @var string              $ask    Question handed over by the Questions report.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap dotance-chat-wrap">
	<h1><?php esc_html_e( 'Dotance Chat — Index', 'dotance-chat' ); ?></h1>

	<?php if ( ! $ready ) : ?>
		<div class="notice notice-warning">
			<p>
				<?php esc_html_e( 'Dotance Chat needs an API key before it can index anything.', 'dotance-chat' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Settings_Page::SLUG ) ); ?>">
					<?php esc_html_e( 'Add one in Settings', 'dotance-chat' ); ?>
				</a>
			</p>
		</div>
	<?php endif; ?>

	<p class="dotance-chat-lede">
		<?php esc_html_e( 'Dotance Chat reads your published pages and turns them into passages it can search. Do this once, then it keeps itself up to date as you edit.', 'dotance-chat' ); ?>
	</p>

	<div class="dotance-chat-tiles">
		<div class="dotance-chat-tile">
			<b id="dotance-chat-stat-chunks"><?php echo esc_html( number_format_i18n( $status['stats']['chunks'] ) ); ?></b>
			<span><?php esc_html_e( 'passages', 'dotance-chat' ); ?></span>
		</div>
		<div class="dotance-chat-tile">
			<b id="dotance-chat-stat-posts"><?php echo esc_html( number_format_i18n( $status['stats']['posts'] ) ); ?></b>
			<span><?php esc_html_e( 'pages covered', 'dotance-chat' ); ?></span>
		</div>
		<div class="dotance-chat-tile">
			<b><?php echo esc_html( $status['stats']['dimensions'] > 0 ? number_format_i18n( $status['stats']['dimensions'] ) : '—' ); ?></b>
			<span><?php esc_html_e( 'dimensions', 'dotance-chat' ); ?></span>
		</div>
		<div class="dotance-chat-tile">
			<b><?php echo esc_html( size_format( $status['stats']['bytes'] ) ?: '0 B' ); ?></b>
			<span><?php esc_html_e( 'index size', 'dotance-chat' ); ?></span>
		</div>
	</div>

	<div class="dotance-chat-card">
		<h2><?php esc_html_e( 'Provider', 'dotance-chat' ); ?></h2>
		<?php require DOTANCE_CHAT_PATH . 'includes/admin/views/readiness.php'; ?>
	</div>

	<div class="dotance-chat-card">
		<h2><?php esc_html_e( 'Build the index', 'dotance-chat' ); ?></h2>

		<?php if ( ! empty( $status['embed_batch'] ) && $status['embed_batch'] < $status['batch_ceiling'] ) : ?>
			<p class="description">
				<?php
				printf(
					/* translators: 1: current batch size, 2: configured maximum. */
					esc_html__( 'Your provider rate-limited a larger request, so Dotance Chat is embedding %1$d passages at a time instead of %2$d. It works back up on its own — you do not need to do anything.', 'dotance-chat' ),
					(int) $status['embed_batch'],
					(int) $status['batch_ceiling']
				);
				?>
			</p>
		<?php endif; ?>

		<?php if ( ! empty( $status['lock'] ) ) : ?>
			<p class="description">
				<?php
				printf(
					/* translators: 1: provider, 2: model, 3: dimensions. */
					esc_html__( 'Locked to %1$s / %2$s at %3$s dimensions. Changing the embedding model requires a full re-index.', 'dotance-chat' ),
					esc_html( (string) ( $status['lock']['provider'] ?? '' ) ),
					esc_html( (string) ( $status['lock']['model'] ?? '' ) ),
					esc_html( number_format_i18n( (int) ( $status['lock']['dimensions'] ?? 0 ) ) )
				);
				?>
			</p>
		<?php endif; ?>

		<?php if ( ! empty( $status['over_soft_limit'] ) ) : ?>
			<div class="notice notice-warning inline">
				<p>
					<?php
					printf(
						/* translators: %s: chunk ceiling. */
						esc_html__( 'This index holds more than %s chunks. Retrieval compares every one of them in PHP, so answers will get slower from here. It still works — just keep an eye on it.', 'dotance-chat' ),
						esc_html( number_format_i18n( Dotance_Chat_Indexer::SOFT_LIMIT ) )
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<div class="dotance-chat-progress" id="dotance-chat-progress" hidden>
			<div class="dotance-chat-progress-bar"><span id="dotance-chat-progress-fill"></span></div>
			<p class="dotance-chat-progress-text" id="dotance-chat-progress-text"></p>
		</div>

		<p class="dotance-chat-actions">
			<button type="button" class="button button-primary" id="dotance-chat-start"><?php esc_html_e( 'Index new and changed content', 'dotance-chat' ); ?></button>
			<button type="button" class="button" id="dotance-chat-rebuild"
				data-confirm="<?php esc_attr_e( 'This deletes every stored chunk and embeds the whole site again. Continue?', 'dotance-chat' ); ?>">
				<?php esc_html_e( 'Rebuild from scratch', 'dotance-chat' ); ?>
			</button>
			<button type="button" class="button button-link-delete" id="dotance-chat-cancel" hidden><?php esc_html_e( 'Stop', 'dotance-chat' ); ?></button>
		</p>

		<?php /* Filled in by admin.js, from the same status the REST routes return. */ ?>
		<div id="dotance-chat-report" data-status="<?php echo esc_attr( (string) wp_json_encode( $status ) ); ?>">
			<p id="dotance-chat-summary" class="dotance-chat-summary" role="status"></p>

			<div id="dotance-chat-nothing" class="notice notice-warning inline" hidden>
				<p>
					<strong><?php esc_html_e( 'There is nothing to answer from yet.', 'dotance-chat' ); ?></strong>
					<span id="dotance-chat-nothing-why"></span>
				</p>
				<p class="dotance-chat-actions">
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Admin::PINS_SLUG ) ); ?>"><?php esc_html_e( 'Pin an answer', 'dotance-chat' ); ?></a>
					<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><?php esc_html_e( 'Review pages', 'dotance-chat' ); ?></a>
				</p>
			</div>

			<details id="dotance-chat-skips" class="dotance-chat-skips" hidden>
				<summary></summary>
				<p class="description">
					<?php
					printf(
						/* translators: %d: words needed. */
						esc_html__( 'A page needs at least %d words of its own text, not counting its title. Menus, forms and image-only pages have too little to answer from, and indexing them makes answers worse. For a short fact such as a price or opening hours, pin the answer instead.', 'dotance-chat' ),
						(int) Dotance_Chat_Extractor::MIN_WORDS
					);
					?>
				</p>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Page', 'dotance-chat' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Why it was skipped', 'dotance-chat' ); ?></th>
							<th scope="col"><?php esc_html_e( 'What you can do', 'dotance-chat' ); ?></th>
						</tr>
					</thead>
					<tbody></tbody>
				</table>
				<p class="description" id="dotance-chat-skips-more"></p>
			</details>
		</div>

		<p class="description">
			<?php esc_html_e( 'Keep this tab open while indexing runs. If you close it, the progress is saved — come back and press the button again to carry on.', 'dotance-chat' ); ?>
		</p>

		<div id="dotance-chat-log" class="dotance-chat-log" <?php echo empty( $status['errors'] ) ? 'hidden' : ''; ?>>
			<?php foreach ( (array) $status['errors'] as $dotance_chat_error ) : ?>
				<p><?php echo esc_html( (string) $dotance_chat_error ); ?></p>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="dotance-chat-card" id="dotance-chat-try">
		<h2><?php esc_html_e( 'Try a question', 'dotance-chat' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Shows the answer a visitor would get, and beside it why they would get it. It uses your AI provider like a real question does, but it is not recorded and never counts as a visitor.', 'dotance-chat' ); ?></p>

		<p class="dotance-chat-actions">
			<label class="screen-reader-text" for="dotance-chat-question"><?php esc_html_e( 'Question', 'dotance-chat' ); ?></label>
			<input type="text" id="dotance-chat-question" class="regular-text" value="<?php echo esc_attr( $ask ); ?>" placeholder="<?php esc_attr_e( 'What are your opening hours?', 'dotance-chat' ); ?>">
			<button type="button" class="button" id="dotance-chat-ask"><?php esc_html_e( 'Ask', 'dotance-chat' ); ?></button>
		</p>

		<div id="dotance-chat-answer" class="dotance-chat-preview" role="status" hidden></div>
	</div>
</div>
