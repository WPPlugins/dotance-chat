<?php
/**
 * Plugin Name:       Dotance Chat
 * Plugin URI:        https://dotance.com/plugins/dotance-chat/
 * Description:       An AI chatbot that answers visitors only from your own pages, links the sources it used, captures leads, and shows what your site cannot answer.
 * Version:           3.4.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Usman
 * Author URI:        https://dotance.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dotance-chat
 * Domain Path:       /languages
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DOTANCE_CHAT_VERSION', '3.4.0' );
define( 'DOTANCE_CHAT_FILE', __FILE__ );
define( 'DOTANCE_CHAT_PATH', plugin_dir_path( __FILE__ ) );
define( 'DOTANCE_CHAT_URL', plugin_dir_url( __FILE__ ) );

require_once DOTANCE_CHAT_PATH . 'includes/class-dotance-chat-activator.php';
require_once DOTANCE_CHAT_PATH . 'includes/class-dotance-chat-plugin.php';

register_activation_hook( __FILE__, array( 'Dotance_Chat_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Dotance_Chat_Activator', 'deactivate' ) );

Dotance_Chat_Plugin::instance();
