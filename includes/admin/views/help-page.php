<?php
/**
 * Setup guide: what to do, in order, and what each screen is for.
 *
 * @package Dotance_Chat
 *
 * @var bool $has_key  Whether finding pages and writing answers both have a key.
 * @var int  $chunks   Passages indexed so far.
 * @var bool $live     Whether the widget is shown to visitors.
 * @var bool $has_pro  Whether Dotance Chat Pro is running.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dotance_chat_settings_url = admin_url( 'admin.php?page=' . Dotance_Chat_Settings_Page::SLUG );
$dotance_chat_index_url    = admin_url( 'admin.php?page=' . Dotance_Chat_Admin::INDEX_SLUG );

/**
 * One step of the walkthrough.
 *
 * @param int    $number Step number.
 * @param string $title  Step title.
 * @param bool   $done   Whether it is already done.
 * @return void
 */
function dotance_chat_step_head( int $number, string $title, bool $done ): void {
	printf(
		'<h3 class="dotance-chat-step"><span class="dotance-chat-step-n">%s</span> %s %s</h3>',
		esc_html( number_format_i18n( $number ) ),
		esc_html( $title ),
		$done
			? '<span class="dotance-chat-pill dotance-chat-pill--ok">' . esc_html__( 'Done', 'dotance-chat' ) . '</span>'
			: ''
	);
}
?>
<div class="wrap dotance-chat-wrap">
	<h1><?php esc_html_e( 'Dotance Chat — Setup guide', 'dotance-chat' ); ?></h1>

	<p class="dotance-chat-lede">
		<?php esc_html_e( 'Four steps, about ten minutes, most of which is waiting for your content to be read. You need one thing before you start: a free API key.', 'dotance-chat' ); ?>
	</p>

	<div class="dotance-chat-card">
		<?php dotance_chat_step_head( 1, __( 'Get a free API key', 'dotance-chat' ), $has_key ); ?>
		<p>
			<?php esc_html_e( 'Dotance Chat uses an AI service to write answers, and you pay that service directly — there is no account with us and no fee to us. Google AI Studio gives you a Gemini key free, and its free allowance covers a small site.', 'dotance-chat' ); ?>
		</p>
		<p>
			<a class="button" href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">
				<?php esc_html_e( 'Get a Gemini key', 'dotance-chat' ); ?>
			</a>
			<span class="description"><?php esc_html_e( 'OpenAI and Anthropic keys work too. Anthropic can write answers but cannot read your content, so it needs one of the others alongside it.', 'dotance-chat' ); ?></span>
		</p>
	</div>

	<div class="dotance-chat-card">
		<?php dotance_chat_step_head( 2, __( 'Paste the key into Settings', 'dotance-chat' ), $has_key ); ?>
		<p>
			<?php esc_html_e( 'Open the Settings screen and find the Connection section. Paste the key and save. Dotance Chat checks it with the provider straight away and tells you if it was refused, so you find a typo now rather than a week later.', 'dotance-chat' ); ?>
		</p>
		<p><a class="button <?php echo $has_key ? '' : 'button-primary'; ?>" href="<?php echo esc_url( $dotance_chat_settings_url ); ?>"><?php esc_html_e( 'Open Settings', 'dotance-chat' ); ?></a></p>
	</div>

	<div class="dotance-chat-card">
		<?php dotance_chat_step_head( 3, __( 'Let Dotance Chat read your content', 'dotance-chat' ), $chunks > 0 ); ?>
		<p>
			<?php esc_html_e( 'Open the Index screen and press "Index new and changed content". Your posts and pages are split into passages and read once. Keep the tab open while it runs; if you close it the progress is saved and the button carries on where it stopped.', 'dotance-chat' ); ?>
		</p>
		<p>
			<?php esc_html_e( 'From then on it keeps itself up to date: edit a page and only that page is read again.', 'dotance-chat' ); ?>
		</p>
		<p><a class="button <?php echo $has_key && 0 === $chunks ? 'button-primary' : ''; ?>" href="<?php echo esc_url( $dotance_chat_index_url ); ?>"><?php esc_html_e( 'Open Index', 'dotance-chat' ); ?></a></p>
	</div>

	<div class="dotance-chat-card">
		<?php dotance_chat_step_head( 4, __( 'Try it, then switch it on', 'dotance-chat' ), $live ); ?>
		<p>
			<?php esc_html_e( 'The Index screen has a "Try a question" box. Ask it something a visitor would ask. You will see the answer a visitor would get, and the passages behind it. Nothing is public yet, and your tests are not recorded.', 'dotance-chat' ); ?>
		</p>
		<p>
			<?php esc_html_e( 'Happy with it? Go back to Settings, find the Widget section, and tick "Show the chat widget to visitors". That is the switch that puts the chat on your site.', 'dotance-chat' ); ?>
		</p>
	</div>

	<h2><?php esc_html_e( 'What each screen is for', 'dotance-chat' ); ?></h2>

	<table class="widefat striped">
		<tbody>
			<tr>
				<td><strong><?php esc_html_e( 'Status', 'dotance-chat' ); ?></strong></td>
				<td><?php esc_html_e( 'The numbers, and whether anything still needs setting up.', 'dotance-chat' ); ?></td>
			</tr>
			<tr>
				<td><strong><?php esc_html_e( 'Index', 'dotance-chat' ); ?></strong></td>
				<td><?php esc_html_e( 'Read your content, and test a question before visitors see the chat.', 'dotance-chat' ); ?></td>
			</tr>
			<tr>
				<td><strong><?php esc_html_e( 'Questions', 'dotance-chat' ); ?></strong></td>
				<td><?php esc_html_e( 'What visitors asked that your content could not answer. Each one is a page worth writing.', 'dotance-chat' ); ?></td>
			</tr>
			<tr>
				<td><strong><?php esc_html_e( 'Conversations', 'dotance-chat' ); ?></strong></td>
				<td><?php esc_html_e( 'Every question and answer, searchable. You can follow one visitor\'s whole conversation.', 'dotance-chat' ); ?></td>
			</tr>
			<tr>
				<td><strong><?php esc_html_e( 'Pinned answers', 'dotance-chat' ); ?></strong></td>
				<td><?php esc_html_e( 'Wording that must never change — prices, refund terms, opening hours. Given back word for word, before any AI is asked.', 'dotance-chat' ); ?></td>
			</tr>
			<tr>
				<td><strong><?php esc_html_e( 'Leads', 'dotance-chat' ); ?></strong></td>
				<td><?php esc_html_e( 'People who left their details in the chat. They are emailed to you as they arrive.', 'dotance-chat' ); ?></td>
			</tr>
			<tr>
				<td><strong><?php esc_html_e( 'Settings', 'dotance-chat' ); ?></strong></td>
				<td><?php esc_html_e( 'Key and models, what to index, how answers behave, the widget, leads, and how long records are kept.', 'dotance-chat' ); ?></td>
			</tr>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'If something is not right', 'dotance-chat' ); ?></h2>

	<div class="dotance-chat-card">
		<h3><?php esc_html_e( 'The chat says it cannot answer', 'dotance-chat' ); ?></h3>
		<p>
			<?php esc_html_e( 'That is the plugin behaving correctly: nothing on your site matched the question closely enough, so it says so rather than inventing something. Check the Questions screen — it lists exactly these, and each one is either a page to write or a page that is too thin. For an answer you do not want to write a page for, pin it.', 'dotance-chat' ); ?>
		</p>

		<h3><?php esc_html_e( 'The chat is not on my site', 'dotance-chat' ); ?></h3>
		<p>
			<?php esc_html_e( 'Three things switch it off: the widget setting itself, an empty index, and a missing key. The Status screen names whichever one it is. If you use a caching plugin, clear the cache after switching it on.', 'dotance-chat' ); ?>
		</p>

		<h3><?php esc_html_e( 'The chat and my cookie banner overlap', 'dotance-chat' ); ?></h3>
		<p>
			<?php esc_html_e( 'Settings has a "Keep clear of" option that lifts the chat button above a bar. To hide the chat completely until the visitor has answered the banner, have the banner call these two lines, the first when it opens and the second when it closes. The visitor\'s cookie choice is never touched.', 'dotance-chat' ); ?>
		</p>
		<pre class="dotance-chat-code"><code>window.dispatchEvent( new Event( 'dotance-chat:pause' ) );
window.dispatchEvent( new Event( 'dotance-chat:resume' ) );</code></pre>
		<p>
			<?php esc_html_e( 'If the banner opens before the chat has loaded, set window.dotanceChatPaused = true first.', 'dotance-chat' ); ?>
		</p>

		<h3><?php esc_html_e( 'An answer is wrong or out of date', 'dotance-chat' ); ?></h3>
		<p>
			<?php esc_html_e( 'The answer came from your own pages, so the page is usually what is out of date. Edit it and Dotance Chat re-reads it on its own. If the wording matters, pin the answer instead.', 'dotance-chat' ); ?>
		</p>

		<h3><?php esc_html_e( 'What will this cost?', 'dotance-chat' ); ?></h3>
		<p>
			<?php esc_html_e( 'Whatever your AI provider charges your own account — the plugin is free. Reading your content is a one-off per page; after that you only pay for questions. Settings has a monthly token budget: set it and the chat stops rather than running up a bill, and pinned answers cost nothing at all to serve.', 'dotance-chat' ); ?>
		</p>
	</div>

	<?php if ( ! $has_pro ) : ?>
		<p class="description">
			<?php esc_html_e( 'Dotance Chat Pro adds drafted answers for the questions your site cannot answer, a full design customiser, lead webhooks, CSV export and custom AI endpoints.', 'dotance-chat' ); ?>
			<a href="https://dotance.com/plugins/dotance-chat/" target="_blank" rel="noopener"><?php esc_html_e( 'About Dotance Chat Pro', 'dotance-chat' ); ?></a>
		</p>
	<?php endif; ?>
</div>
