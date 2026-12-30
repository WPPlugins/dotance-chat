<?php
/**
 * REST routes.
 *
 * @package Dotance_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin-side routes that drive the indexing loop.
 */
class Dotance_Chat_Rest {

	/**
	 * Route namespace.
	 */
	public const NAMESPACE = 'dotance-chat/v1';

	/**
	 * Hook route registration.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register every route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$admin = array( $this, 'can_manage' );

		register_rest_route(
			self::NAMESPACE,
			'/index/state',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'route_state' ),
				'permission_callback' => $admin,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/index/start',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'route_start' ),
				'permission_callback' => $admin,
				'args'                => array(
					'rebuild' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/index/step',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'route_step' ),
				'permission_callback' => $admin,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/index/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'route_cancel' ),
				'permission_callback' => $admin,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/chat/session',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'route_session' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/chat',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'route_chat' ),
				'permission_callback' => array( $this, 'can_chat' ),
				'args'                => array(
					'question'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'session_id' => array(
						'type'    => 'string',
						'default' => '',
					),
					'page_url'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'nonce'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'website'    => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/chat/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'route_preview' ),
				'permission_callback' => $admin,
				'args'                => array(
					'question' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/lead',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'route_lead' ),
				'permission_callback' => array( $this, 'can_chat' ),
				'args'                => array(
					'name'       => array(
						'type'     => 'string',
						'required' => true,
					),
					'email'      => array(
						'type'     => 'string',
						'required' => true,
					),
					'phone'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'message'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'session_id' => array(
						'type'    => 'string',
						'default' => '',
					),
					'page_url'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'nonce'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'website'    => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/provider/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'route_test' ),
				'permission_callback' => $admin,
			)
		);
	}

	/**
	 * Only administrators may touch these routes.
	 *
	 * @return bool
	 */
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Whether a visitor may use the chat endpoints.
	 *
	 * These two routes are for guests by design -- a visitor is not logged in --
	 * so what stands in for a capability is the nonce handed out by
	 * /chat/session, checked here rather than inside the handler. Everything the
	 * request then does is rate limited per IP and validated.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_chat( WP_REST_Request $request ) {
		if ( wp_verify_nonce( (string) $request->get_param( 'nonce' ), 'dotance_chat_chat' ) ) {
			return true;
		}

		return new WP_Error(
			'dotance_chat_stale_nonce',
			__( 'This chat session expired. Reload the page and try again.', 'dotance-chat' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * GET /index/state
	 *
	 * @return WP_REST_Response
	 */
	public function route_state(): WP_REST_Response {
		return rest_ensure_response( Dotance_Chat_Indexer::status() );
	}

	/**
	 * POST /index/start
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_start( WP_REST_Request $request ) {
		$state = Dotance_Chat_Indexer::start( (bool) $request->get_param( 'rebuild' ) );

		if ( is_wp_error( $state ) ) {
			return $state;
		}

		return rest_ensure_response( Dotance_Chat_Indexer::status() );
	}

	/**
	 * POST /index/step
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_step() {
		$state = Dotance_Chat_Indexer::step();

		if ( is_wp_error( $state ) ) {
			return $state;
		}

		return rest_ensure_response( $state );
	}

	/**
	 * POST /index/cancel
	 *
	 * @return WP_REST_Response
	 */
	public function route_cancel(): WP_REST_Response {
		return rest_ensure_response( Dotance_Chat_Indexer::cancel() );
	}

	/**
	 * GET /chat/session — a fresh session id and nonce for the widget.
	 *
	 * The widget asks for this on open rather than reading a value printed into
	 * the page, so a cached page can never hand a visitor a stale nonce.
	 *
	 * @return WP_REST_Response
	 */
	public function route_session(): WP_REST_Response {
		nocache_headers();

		$session_id = Dotance_Chat_Chat::new_session();

		// Noting when the session started is what makes the lead form's
		// minimum-time check server-side rather than a spoofable form field.
		Dotance_Chat_Leads::remember_session( $session_id );

		return rest_ensure_response(
			array(
				'session_id' => $session_id,
				'nonce'      => wp_create_nonce( 'dotance_chat_chat' ),
			)
		);
	}

	/**
	 * POST /lead — capture a lead from the widget.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_lead( WP_REST_Request $request ) {
		$lead = Dotance_Chat_Leads::capture(
			array(
				'name'       => $request->get_param( 'name' ),
				'email'      => $request->get_param( 'email' ),
				'phone'      => $request->get_param( 'phone' ),
				'message'    => $request->get_param( 'message' ),
				'session_id' => $request->get_param( 'session_id' ),
				'page_url'   => $request->get_param( 'page_url' ),
				'website'    => $request->get_param( 'website' ),
			)
		);

		if ( is_wp_error( $lead ) ) {
			return $lead;
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'message' => __( 'Thank you — we will be in touch shortly.', 'dotance-chat' ),
			)
		);
	}

	/**
	 * POST /chat — answer a visitor's question.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_chat( WP_REST_Request $request ) {
		// Honeypot: a real visitor never fills a field they cannot see.
		if ( '' !== trim( (string) $request->get_param( 'website' ) ) ) {
			return new WP_Error( 'dotance_chat_rejected', __( 'That request could not be processed.', 'dotance-chat' ), array( 'status' => 400 ) );
		}

		$limit = (int) Dotance_Chat_Settings::get( 'rate_limit_per_hour' );

		if ( ! Dotance_Chat_Rate_Limiter::allow( 'chat:' . Dotance_Chat_Rate_Limiter::client_ip(), $limit ) ) {
			return new WP_Error(
				'dotance_chat_rate_limited',
				__( 'That is a lot of questions in one hour. Please try again later.', 'dotance-chat' ),
				array( 'status' => 429 )
			);
		}

		$answer = Dotance_Chat_Chat::ask(
			(string) $request->get_param( 'question' ),
			(string) $request->get_param( 'session_id' ),
			esc_url_raw( (string) $request->get_param( 'page_url' ) )
		);

		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		return rest_ensure_response( $answer );
	}

	/**
	 * POST /chat/preview — the owner's test question, with the evidence shown.
	 *
	 * Goes through the same pipeline as a visitor's question and spends the same
	 * tokens, but is never logged, so it cannot show up as a visitor.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_preview( WP_REST_Request $request ) {
		$answer = Dotance_Chat_Chat::ask( (string) $request->get_param( 'question' ), '', '', true );

		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		foreach ( $answer['preview']['passages'] as $index => $passage ) {
			$answer['preview']['passages'][ $index ]['edit_url'] = $passage['post_id'] > 0
				? (string) get_edit_post_link( $passage['post_id'], 'raw' )
				: '';
		}

		return rest_ensure_response( $answer );
	}

	/**
	 * POST /provider/test — check the configured keys without spending tokens.
	 *
	 * @return WP_REST_Response
	 */
	public function route_test(): WP_REST_Response {
		$out = array();

		foreach ( array( 'embedder', 'chat' ) as $role ) {
			$provider = 'chat' === $role ? Dotance_Chat_Provider_Factory::chat() : Dotance_Chat_Provider_Factory::embedder();

			if ( is_wp_error( $provider ) ) {
				$out[ $role ] = array(
					'ok'      => false,
					'message' => $provider->get_error_message(),
				);
				continue;
			}

			$result = $provider->test_key();

			$out[ $role ] = array(
				'ok'       => true === $result,
				'provider' => $provider->label(),
				'model'    => $provider->model(),
				'message'  => is_wp_error( $result ) ? $result->get_error_message() : __( 'Key accepted.', 'dotance-chat' ),
			);
		}

		return rest_ensure_response( $out );
	}
}
