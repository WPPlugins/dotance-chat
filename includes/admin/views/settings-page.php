<?php
/**
 * Settings screen.
 *
 * @package Dotance_Chat
 *
 * @var array<string,mixed>                                            $settings   Current settings.
 * @var array<string,array{label:string,class:string,embeddings:bool}> $catalog    Providers.
 * @var array<string,mixed>                                            $lock       Embedding lock.
 * @var array<string,WP_Post_Type>                                     $post_types Public post types.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="wrap dotance-chat-wrap">
	<h1><?php esc_html_e( 'Dotance Chat — Settings', 'dotance-chat' ); ?></h1>

	<?php settings_errors(); ?>

	<?php if ( Dotance_Chat_Settings_Page::lock_broken( $lock, $settings ) ) : ?>
		<div class="notice notice-warning">
			<p>
				<?php
				printf(
					/* translators: 1: provider, 2: model, 3: dimensions. */
					esc_html__( 'The existing index was built with %1$s / %2$s at %3$s dimensions. Vectors from a different model cannot be compared, so indexing will ask you to rebuild before it runs again.', 'dotance-chat' ),
					esc_html( (string) ( $lock['provider'] ?? '' ) ),
					esc_html( (string) ( $lock['model'] ?? '' ) ),
					esc_html( number_format_i18n( (int) ( $lock['dimensions'] ?? 0 ) ) )
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php settings_fields( Dotance_Chat_Settings_Page::GROUP ); ?>

		<h2><?php esc_html_e( 'Connection', 'dotance-chat' ); ?></h2>
		<div class="dotance-chat-card">
			<p><?php esc_html_e( 'Dotance Chat has two jobs for an AI provider: finding the right pages, and writing the answer. One Google Gemini or OpenAI key does both. Anthropic can only write answers, so it needs one of the other two as well.', 'dotance-chat' ); ?></p>
			<?php require DOTANCE_CHAT_PATH . 'includes/admin/views/readiness.php'; ?>
			<table class="form-table" role="presentation">
				<?php foreach ( $catalog as $dotance_chat_id => $dotance_chat_info ) : ?>
					<?php $dotance_chat_masked = Dotance_Chat_Settings::mask_key( Dotance_Chat_Settings::get_key( $dotance_chat_id ) ); ?>
					<tr>
						<th scope="row">
							<label for="dotance-chat-key-<?php echo esc_attr( $dotance_chat_id ); ?>">
								<?php
								printf(
									/* translators: %s: provider name. */
									esc_html__( '%s API key', 'dotance-chat' ),
									esc_html( $dotance_chat_info['label'] )
								);
								?>
							</label>
						</th>
						<td>
							<?php /* new-password, not off: Chrome ignores "off" on password fields and will happily autofill the site login here. */ ?>
							<input type="password" class="regular-text" autocomplete="new-password" data-lpignore="true" data-1p-ignore
								id="dotance-chat-key-<?php echo esc_attr( $dotance_chat_id ); ?>"
								name="dotance_chat_keys[<?php echo esc_attr( $dotance_chat_id ); ?>]"
								placeholder="<?php echo esc_attr( '' !== $dotance_chat_masked ? $dotance_chat_masked : __( 'Not set', 'dotance-chat' ) ); ?>">
							<?php if ( '' !== $dotance_chat_masked ) : ?>
								<label class="dotance-chat-inline-check">
									<input type="checkbox" name="dotance_chat_keys_remove[<?php echo esc_attr( $dotance_chat_id ); ?>]" value="1">
									<?php esc_html_e( 'Remove', 'dotance-chat' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'A key is stored. Leave empty to keep it.', 'dotance-chat' ); ?></p>
							<?php else : ?>
								<p class="description"><?php esc_html_e( 'Stored encrypted, using your site salts.', 'dotance-chat' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>

				<tr>
					<th scope="row"><label for="dotance-chat-chat-provider"><?php esc_html_e( 'Write answers', 'dotance-chat' ); ?></label></th>
					<td>
						<select id="dotance-chat-chat-provider" name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'chat_provider' ) ); ?>">
							<?php foreach ( $catalog as $dotance_chat_id => $dotance_chat_info ) : ?>
								<option value="<?php echo esc_attr( $dotance_chat_id ); ?>" <?php selected( $settings['chat_provider'], $dotance_chat_id ); ?>>
									<?php echo esc_html( $dotance_chat_info['label'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<input type="text" class="regular-text code" name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'chat_model' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['chat_model'] ); ?>">
						<p class="description"><?php esc_html_e( 'Provider and model used to write answers.', 'dotance-chat' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="dotance-chat-embed-provider"><?php esc_html_e( 'Find pages', 'dotance-chat' ); ?></label></th>
					<td>
						<select id="dotance-chat-embed-provider" name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'embed_provider' ) ); ?>">
							<?php foreach ( $catalog as $dotance_chat_id => $dotance_chat_info ) : ?>
								<?php if ( ! $dotance_chat_info['embeddings'] ) : ?>
									<?php continue; ?>
								<?php endif; ?>
								<option value="<?php echo esc_attr( $dotance_chat_id ); ?>" <?php selected( $settings['embed_provider'], $dotance_chat_id ); ?>>
									<?php echo esc_html( $dotance_chat_info['label'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<input type="text" class="regular-text code" name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'embed_model' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['embed_model'] ); ?>">
						<p class="description"><?php esc_html_e( 'Provider and model used to build the index. Anthropic cannot do this.', 'dotance-chat' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="dotance-chat-dimensions"><?php esc_html_e( 'Vector size', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="number" id="dotance-chat-dimensions" class="small-text" min="0" max="3072" step="1"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'embed_dimensions' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['embed_dimensions'] ); ?>">
						<p class="description"><?php esc_html_e( '768 keeps the index small enough for shared hosting. Larger vectors are slightly more accurate and use proportionally more memory. Changing this needs a full re-index.', 'dotance-chat' ); ?></p>
					</td>
				</tr>

				<?php
				/**
				 * Fires inside a Settings section's table, so add-ons can add rows to it.
				 *
				 * Output is printed as-is, so escape it. Each row must be a complete <tr>.
				 *
				 * @param string              $section  'connection', 'widget' or 'leads'.
				 * @param array<string,mixed> $settings Current settings.
				 */
				do_action( 'dotance_chat_settings_rows', 'connection', $settings );
				?>

				<tr>
					<th scope="row"><?php esc_html_e( 'Check', 'dotance-chat' ); ?></th>
					<td>
						<button type="button" class="button" id="dotance-chat-test"><?php esc_html_e( 'Test keys', 'dotance-chat' ); ?></button>
						<span id="dotance-chat-test-result" class="dotance-chat-inline-result" role="status"></span>
						<p class="description"><?php esc_html_e( 'Save first — this tests the stored keys, and it costs nothing.', 'dotance-chat' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<h2><?php esc_html_e( 'Content', 'dotance-chat' ); ?></h2>
		<div class="dotance-chat-card">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'What to index', 'dotance-chat' ); ?></th>
					<td>
						<input type="hidden" name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'post_types' ) ); ?>[]" value="">
						<?php foreach ( $post_types as $dotance_chat_type ) : ?>
							<label class="dotance-chat-block-check">
								<input type="checkbox" value="<?php echo esc_attr( $dotance_chat_type->name ); ?>"
									name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'post_types' ) ); ?>[]"
									<?php checked( in_array( $dotance_chat_type->name, (array) $settings['post_types'], true ) ); ?>>
								<?php echo esc_html( $dotance_chat_type->labels->name ); ?>
							</label>
						<?php endforeach; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-chunk-words"><?php esc_html_e( 'Passage size', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="number" id="dotance-chat-chunk-words" class="small-text" min="100" max="1000" step="10"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'chunk_words' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['chunk_words'] ); ?>">
						<?php esc_html_e( 'words, overlapping by', 'dotance-chat' ); ?>
						<input type="number" class="small-text" min="0" max="200" step="5"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'chunk_overlap' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['chunk_overlap'] ); ?>">
						<p class="description"><?php esc_html_e( 'Content is split into passages of about this length. Changing it means re-indexing to take effect.', 'dotance-chat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-batch-posts"><?php esc_html_e( 'Batch size', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="number" id="dotance-chat-batch-posts" class="small-text" min="1" max="50" step="1"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'batch_posts' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['batch_posts'] ); ?>">
						<?php esc_html_e( 'posts per step, embedding', 'dotance-chat' ); ?>
						<input type="number" class="small-text" min="1" max="100" step="5"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'batch_chunks' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['batch_chunks'] ); ?>">
						<?php esc_html_e( 'passages per request', 'dotance-chat' ); ?>
						<p class="description">
							<?php esc_html_e( 'Lower the first if your host times out during indexing. The second is a maximum, not a target: if your API plan refuses a request that size, Dotance Chat sends smaller ones until they go through and then works back up.', 'dotance-chat' ); ?>
						</p>
					</td>
				</tr>
			</table>
		</div>

		<h2><?php esc_html_e( 'Answers', 'dotance-chat' ); ?></h2>
		<div class="dotance-chat-card">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="dotance-chat-system-prompt"><?php esc_html_e( 'House rules', 'dotance-chat' ); ?></label></th>
					<td>
						<textarea id="dotance-chat-system-prompt" class="large-text code" rows="4"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'system_prompt' ) ); ?>"><?php echo esc_textarea( (string) $settings['system_prompt'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Added to the instructions Dotance Chat already gives the model. Tone, what to mention, what to avoid.', 'dotance-chat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-fallback"><?php esc_html_e( 'When nothing matches', 'dotance-chat' ); ?></label></th>
					<td>
						<textarea id="dotance-chat-fallback" class="large-text" rows="2"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'fallback_message' ) ); ?>"
							placeholder="<?php echo esc_attr( Dotance_Chat_Chat::fallback_message() ); ?>"><?php echo esc_textarea( (string) $settings['fallback_message'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Shown instead of an answer when nothing in your content is close enough. No AI request is made in that case.', 'dotance-chat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-min-score"><?php esc_html_e( 'Match threshold', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="number" id="dotance-chat-min-score" class="small-text" min="0" max="1" step="0.01"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'min_score' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['min_score'] ); ?>">
						<p class="description"><?php esc_html_e( 'Below this similarity a passage is ignored. Raise it if answers wander, lower it if Dotance Chat says "I could not find that" too often.', 'dotance-chat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-top-k"><?php esc_html_e( 'Passages used', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="number" id="dotance-chat-top-k" class="small-text" min="1" max="20" step="1"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'top_k' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['top_k'] ); ?>">
						<?php esc_html_e( 'at most, and no more than', 'dotance-chat' ); ?>
						<input type="number" class="small-text" min="1" max="10" step="1"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'max_per_post' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['max_per_post'] ); ?>">
						<?php esc_html_e( 'from any one page', 'dotance-chat' ); ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-max-tokens"><?php esc_html_e( 'Answer length', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="number" id="dotance-chat-max-tokens" class="small-text" min="50" max="2000" step="50"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'max_tokens' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['max_tokens'] ); ?>">
						<?php esc_html_e( 'tokens, temperature', 'dotance-chat' ); ?>
						<input type="number" class="small-text" min="0" max="2" step="0.1"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'temperature' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['temperature'] ); ?>">
						<p class="description"><?php esc_html_e( 'Keep the temperature low. Answers should come from your content, not from imagination.', 'dotance-chat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Conversation log', 'dotance-chat' ); ?></th>
					<td>
						<input type="hidden" name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'log_conversations' ) ); ?>" value="0">
						<label>
							<input type="checkbox" value="1"
								name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'log_conversations' ) ); ?>"
								<?php checked( (bool) $settings['log_conversations'] ); ?>>
							<?php esc_html_e( 'Record questions and answers', 'dotance-chat' ); ?>
						</label>
						<p class="description">
							<?php esc_html_e( 'Needed for the report of questions your site could not answer.', 'dotance-chat' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Admin::CONVERSATIONS_SLUG ) ); ?>"><?php esc_html_e( 'See what has been recorded', 'dotance-chat' ); ?></a>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-retention"><?php esc_html_e( 'Keep records for', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="number" id="dotance-chat-retention" class="small-text" min="0" max="3650" step="1"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'log_retention_days' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['log_retention_days'] ); ?>">
						<?php esc_html_e( 'days', 'dotance-chat' ); ?>
						<p class="description">
							<?php esc_html_e( 'Recorded questions older than this are deleted once a day. 0 keeps them for ever. Leads are never touched by this.', 'dotance-chat' ); ?>
						</p>
					</td>
				</tr>
			</table>
		</div>

		<h2><?php esc_html_e( 'Spending', 'dotance-chat' ); ?></h2>
		<div class="dotance-chat-card">
			<?php
			$dotance_chat_usage  = Dotance_Chat_Usage::current();
			$dotance_chat_total  = Dotance_Chat_Usage::total( $dotance_chat_usage );
			$dotance_chat_budget = Dotance_Chat_Usage::budget();
			?>
			<p class="dotance-chat-facts">
				<span><strong><?php esc_html_e( 'This month', 'dotance-chat' ); ?>:</strong> <?php echo esc_html( number_format_i18n( $dotance_chat_total ) ); ?> <?php esc_html_e( 'tokens', 'dotance-chat' ); ?></span>
				<span><strong><?php esc_html_e( 'Questions answered', 'dotance-chat' ); ?>:</strong> <?php echo esc_html( number_format_i18n( (int) $dotance_chat_usage['requests'] ) ); ?></span>
				<?php if ( $dotance_chat_budget > 0 ) : ?>
					<span><strong><?php esc_html_e( 'Budget used', 'dotance-chat' ); ?>:</strong> <?php echo esc_html( number_format_i18n( Dotance_Chat_Usage::fraction( $dotance_chat_total, $dotance_chat_budget ) * 100, 1 ) ); ?>%</span>
				<?php endif; ?>
			</p>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="dotance-chat-budget"><?php esc_html_e( 'Monthly limit', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="number" id="dotance-chat-budget" class="regular-text" min="0" step="1000"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'monthly_token_budget' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['monthly_token_budget'] ); ?>">
						<?php esc_html_e( 'tokens', 'dotance-chat' ); ?>
						<p class="description">
							<?php esc_html_e( 'A hard ceiling on what Dotance Chat can spend per month. When it is reached the assistant stops answering and indexing pauses until the new month — nothing else on your site is affected. You are emailed at 80%. Leave at 0 for no limit.', 'dotance-chat' ); ?>
						</p>
					</td>
				</tr>
			</table>
		</div>

		<h2><?php esc_html_e( 'Widget', 'dotance-chat' ); ?></h2>
		<div class="dotance-chat-card">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'On the site', 'dotance-chat' ); ?></th>
					<td>
						<input type="hidden" name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'widget_enabled' ) ); ?>" value="0">
						<label>
							<input type="checkbox" value="1"
								name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'widget_enabled' ) ); ?>"
								<?php checked( (bool) $settings['widget_enabled'] ); ?>>
							<?php esc_html_e( 'Show the chat widget to visitors', 'dotance-chat' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-widget-title"><?php esc_html_e( 'Header', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="text" id="dotance-chat-widget-title" class="regular-text"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'widget_title' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['widget_title'] ); ?>"
							placeholder="<?php esc_attr_e( 'Ask us anything', 'dotance-chat' ); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-widget-welcome"><?php esc_html_e( 'First message', 'dotance-chat' ); ?></label></th>
					<td>
						<textarea id="dotance-chat-widget-welcome" class="large-text" rows="2"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'widget_welcome' ) ); ?>"><?php echo esc_textarea( (string) $settings['widget_welcome'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Shown before the visitor types anything. Leave empty for no greeting.', 'dotance-chat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-widget-color"><?php esc_html_e( 'Colour', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="color" id="dotance-chat-widget-color"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'widget_color' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['widget_color'] ); ?>">
						<select name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'widget_position' ) ); ?>">
							<option value="bottom-right" <?php selected( $settings['widget_position'], 'bottom-right' ); ?>><?php esc_html_e( 'Bottom right', 'dotance-chat' ); ?></option>
							<option value="bottom-left" <?php selected( $settings['widget_position'], 'bottom-left' ); ?>><?php esc_html_e( 'Bottom left', 'dotance-chat' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-offset-bottom"><?php esc_html_e( 'Keep clear of', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="number" id="dotance-chat-offset-bottom" class="small-text" min="0" max="400" step="1"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'widget_offset_bottom' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['widget_offset_bottom'] ); ?>">
						<?php esc_html_e( 'pixels at the bottom and', 'dotance-chat' ); ?>
						<label class="screen-reader-text" for="dotance-chat-offset-side"><?php esc_html_e( 'Pixels at the side', 'dotance-chat' ); ?></label>
						<input type="number" id="dotance-chat-offset-side" class="small-text" min="0" max="200" step="1"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'widget_offset_side' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['widget_offset_side'] ); ?>">
						<?php esc_html_e( 'at the side', 'dotance-chat' ); ?>
						<p class="description"><?php esc_html_e( 'Moves the chat button away from a sticky bar or a back-to-top button. For a cookie banner, see the Setup guide.', 'dotance-chat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Credit', 'dotance-chat' ); ?></th>
					<td>
						<input type="hidden" name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'widget_credit' ) ); ?>" value="0">
						<label>
							<input type="checkbox" value="1"
								name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'widget_credit' ) ); ?>"
								<?php checked( (bool) $settings['widget_credit'] ); ?>>
							<?php esc_html_e( 'Show a small "Dotance Chat by Dotance" line at the bottom of the chat', 'dotance-chat' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Off by default. Visitors see nothing about Dotance Chat unless you turn this on.', 'dotance-chat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-widget-theme"><?php esc_html_e( 'Theme', 'dotance-chat' ); ?></label></th>
					<td>
						<select id="dotance-chat-widget-theme" name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'widget_theme' ) ); ?>">
							<option value="light" <?php selected( $settings['widget_theme'], 'light' ); ?>><?php esc_html_e( 'Light', 'dotance-chat' ); ?></option>
							<option value="dark" <?php selected( $settings['widget_theme'], 'dark' ); ?>><?php esc_html_e( 'Dark', 'dotance-chat' ); ?></option>
							<option value="auto" <?php selected( $settings['widget_theme'], 'auto' ); ?>><?php esc_html_e( 'Match the visitor\'s device', 'dotance-chat' ); ?></option>
						</select>
					</td>
				</tr>
				<?php
				/**
				 * Fires inside a Settings section's table, so add-ons can add rows to it.
				 *
				 * Output is printed as-is, so escape it. Each row must be a complete <tr>.
				 *
				 * @param string              $section  'connection', 'widget' or 'leads'.
				 * @param array<string,mixed> $settings Current settings.
				 */
				do_action( 'dotance_chat_settings_rows', 'widget', $settings );
				?>
			</table>
		</div>

		<h2><?php esc_html_e( 'Leads', 'dotance-chat' ); ?></h2>
		<div class="dotance-chat-card">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Capture', 'dotance-chat' ); ?></th>
					<td>
						<input type="hidden" name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'leads_enabled' ) ); ?>" value="0">
						<label>
							<input type="checkbox" value="1"
								name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'leads_enabled' ) ); ?>"
								<?php checked( (bool) $settings['leads_enabled'] ); ?>>
							<?php esc_html_e( 'Offer a contact button when a visitor asks about buying, wants a person, or gets no answer', 'dotance-chat' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-lead-email"><?php esc_html_e( 'Notify', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="email" id="dotance-chat-lead-email" class="regular-text"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'lead_email' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['lead_email'] ); ?>"
							placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>">
						<p class="description"><?php esc_html_e( 'Where new leads are emailed. Defaults to the site admin address.', 'dotance-chat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dotance-chat-privacy-url"><?php esc_html_e( 'Privacy policy', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="url" id="dotance-chat-privacy-url" class="regular-text code"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'privacy_url' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['privacy_url'] ); ?>"
							placeholder="<?php echo esc_attr( (string) get_privacy_policy_url() ); ?>">
						<p class="description"><?php esc_html_e( 'Linked from the contact form. Leave empty to use the privacy page set in WordPress, if there is one.', 'dotance-chat' ); ?></p>
					</td>
				</tr>
				<?php
				/**
				 * Fires inside a Settings section's table, so add-ons can add rows to it.
				 *
				 * Output is printed as-is, so escape it. Each row must be a complete <tr>.
				 *
				 * @param string              $section  'connection', 'widget' or 'leads'.
				 * @param array<string,mixed> $settings Current settings.
				 */
				do_action( 'dotance_chat_settings_rows', 'leads', $settings );
				?>

				<tr>
					<th scope="row"><label for="dotance-chat-rate-limit"><?php esc_html_e( 'Questions per hour', 'dotance-chat' ); ?></label></th>
					<td>
						<input type="number" id="dotance-chat-rate-limit" class="small-text" min="0" max="1000" step="5"
							name="<?php echo esc_attr( Dotance_Chat_Settings_Page::field( 'rate_limit_per_hour' ) ); ?>"
							value="<?php echo esc_attr( (string) $settings['rate_limit_per_hour'] ); ?>">
						<p class="description"><?php esc_html_e( 'Per visitor, to protect your API bill. 0 removes the limit.', 'dotance-chat' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<?php submit_button(); ?>
	</form>
</div>
