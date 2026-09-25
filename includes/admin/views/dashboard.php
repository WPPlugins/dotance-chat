<?php
/**
 * Status view: is Dotance Chat working, and what has it done.
 *
 * @package Dotance_Chat
 *
 * @var array<string,array{table:string,exists:bool,rows:int|null}> $tables Table status.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dotance_chat_stats  = Dotance_Chat_Vector_Store::stats();
$dotance_chat_usage  = Dotance_Chat_Usage::current();
$dotance_chat_ready  = Dotance_Chat_Settings::has_key( (string) Dotance_Chat_Settings::get( 'embed_provider' ) );
$dotance_chat_live   = (bool) Dotance_Chat_Settings::get( 'widget_enabled' );
$dotance_chat_leads  = (int) ( $tables['leads']['rows'] ?? 0 );
$dotance_chat_missing = array_filter(
	$tables,
	static function ( $table ) {
		return empty( $table['exists'] );
	}
);
?>
<div class="wrap dotance-chat-wrap">
	<h1><?php esc_html_e( 'Dotance Chat', 'dotance-chat' ); ?></h1>

	<p class="dotance-chat-lede">
		<?php esc_html_e( 'Dotance Chat answers your visitors from the pages you have already written, and tells you what they asked that you could not answer.', 'dotance-chat' ); ?>
	</p>

	<p class="description">
		<?php esc_html_e( 'New here? The setup guide walks through the whole thing in four steps.', 'dotance-chat' ); ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Admin::HELP_SLUG ) ); ?>"><?php esc_html_e( 'Open the setup guide', 'dotance-chat' ); ?></a>
	</p>

	<div class="dotance-chat-tiles">
		<div class="dotance-chat-tile">
			<b><?php echo esc_html( number_format_i18n( $dotance_chat_stats['chunks'] ) ); ?></b>
			<span><?php esc_html_e( 'passages indexed', 'dotance-chat' ); ?></span>
		</div>
		<div class="dotance-chat-tile">
			<b><?php echo esc_html( number_format_i18n( $dotance_chat_stats['posts'] ) ); ?></b>
			<span><?php esc_html_e( 'pages covered', 'dotance-chat' ); ?></span>
		</div>
		<div class="dotance-chat-tile">
			<b><?php echo esc_html( number_format_i18n( (int) ( $tables['conversations']['rows'] ?? 0 ) ) ); ?></b>
			<span><?php esc_html_e( 'questions asked', 'dotance-chat' ); ?></span>
		</div>
		<div class="dotance-chat-tile <?php echo $dotance_chat_leads > 0 ? 'dotance-chat-tile--good' : ''; ?>">
			<b><?php echo esc_html( number_format_i18n( $dotance_chat_leads ) ); ?></b>
			<span><?php esc_html_e( 'leads captured', 'dotance-chat' ); ?></span>
		</div>
		<div class="dotance-chat-tile">
			<b><?php echo esc_html( number_format_i18n( Dotance_Chat_Usage::total( $dotance_chat_usage ) ) ); ?></b>
			<span><?php esc_html_e( 'tokens this month', 'dotance-chat' ); ?></span>
		</div>
	</div>

	<?php if ( ! $dotance_chat_ready || 0 === $dotance_chat_stats['chunks'] || ! $dotance_chat_live ) : ?>
		<div class="dotance-chat-card">
			<h2><?php esc_html_e( 'Next step', 'dotance-chat' ); ?></h2>
			<?php if ( ! $dotance_chat_ready ) : ?>
				<p>
					<?php esc_html_e( 'Dotance Chat needs an API key before it can read your content.', 'dotance-chat' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Settings_Page::SLUG ) ); ?>"><?php esc_html_e( 'Add one in Settings', 'dotance-chat' ); ?></a>
				</p>
			<?php elseif ( 0 === $dotance_chat_stats['chunks'] ) : ?>
				<p>
					<?php esc_html_e( 'Your content has not been read yet, so there is nothing to answer from.', 'dotance-chat' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Admin::INDEX_SLUG ) ); ?>"><?php esc_html_e( 'Build the index', 'dotance-chat' ); ?></a>
				</p>
			<?php else : ?>
				<p>
					<?php esc_html_e( 'Everything is ready, but visitors cannot see the chat yet.', 'dotance-chat' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Dotance_Chat_Settings_Page::SLUG ) ); ?>"><?php esc_html_e( 'Turn it on in Settings', 'dotance-chat' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<div class="dotance-chat-card">
		<h2><?php esc_html_e( 'Health', 'dotance-chat' ); ?></h2>

		<table class="widefat striped">
			<tbody>
				<tr>
					<td style="width:220px"><strong><?php esc_html_e( 'Chat on your site', 'dotance-chat' ); ?></strong></td>
					<td>
						<?php if ( $dotance_chat_live ) : ?>
							<span class="dotance-chat-pill dotance-chat-pill--ok"><?php esc_html_e( 'Visible to visitors', 'dotance-chat' ); ?></span>
						<?php else : ?>
							<span class="dotance-chat-pill dotance-chat-pill--idle"><?php esc_html_e( 'Hidden', 'dotance-chat' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td><strong><?php esc_html_e( 'API key', 'dotance-chat' ); ?></strong></td>
					<td>
						<?php if ( $dotance_chat_ready ) : ?>
							<span class="dotance-chat-pill dotance-chat-pill--ok"><?php esc_html_e( 'Saved', 'dotance-chat' ); ?></span>
						<?php else : ?>
							<span class="dotance-chat-pill dotance-chat-pill--bad"><?php esc_html_e( 'Missing', 'dotance-chat' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td><strong><?php esc_html_e( 'Key storage', 'dotance-chat' ); ?></strong></td>
					<td>
						<?php if ( Dotance_Chat_Settings::encryption_available() ) : ?>
							<span class="dotance-chat-pill dotance-chat-pill--ok"><?php esc_html_e( 'Encrypted', 'dotance-chat' ); ?></span>
						<?php else : ?>
							<span class="dotance-chat-pill dotance-chat-pill--warn"><?php esc_html_e( 'Stored as plain text — this server has no OpenSSL', 'dotance-chat' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td><strong><?php esc_html_e( 'Database', 'dotance-chat' ); ?></strong></td>
					<td>
						<?php if ( array() === $dotance_chat_missing ) : ?>
							<span class="dotance-chat-pill dotance-chat-pill--ok">
								<?php
								printf(
									/* translators: %d: number of tables. */
									esc_html__( 'All %d tables installed', 'dotance-chat' ),
									count( $tables )
								);
								?>
							</span>
						<?php else : ?>
							<span class="dotance-chat-pill dotance-chat-pill--bad">
								<?php
								printf(
									/* translators: %s: table names. */
									esc_html__( 'Missing: %s', 'dotance-chat' ),
									esc_html( implode( ', ', array_keys( $dotance_chat_missing ) ) )
								);
								?>
							</span>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td><strong><?php esc_html_e( 'Version', 'dotance-chat' ); ?></strong></td>
					<td class="dotance-chat-meta">
						<?php
						printf(
							/* translators: 1: plugin version, 2: database version, 3: PHP version, 4: WordPress version. */
							esc_html__( 'Dotance Chat %1$s · database %2$s · PHP %3$s · WordPress %4$s', 'dotance-chat' ),
							esc_html( DOTANCE_CHAT_VERSION ),
							esc_html( (string) get_option( Dotance_Chat_Activator::DB_VERSION_OPTION, '—' ) ),
							esc_html( PHP_VERSION ),
							esc_html( get_bloginfo( 'version' ) )
						);
						?>
					</td>
				</tr>
			</tbody>
		</table>
	</div>
</div>
