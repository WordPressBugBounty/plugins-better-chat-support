<?php

/**
 * Visitor endpoints: start a conversation, send and fetch messages.
 *
 * No login or nonce (pages are often cached). Starting a conversation is
 * rate-limited per client and protected by a honeypot field; every other
 * route needs the conversation's token in the X-BCS-Token header.
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat\Rest;

use ThemeAtelier\BetterChatSupport\Admin\Analytics\RateLimiter;
use ThemeAtelier\BetterChatSupport\Chat\Chat;
use ThemeAtelier\BetterChatSupport\Chat\Format;
use ThemeAtelier\BetterChatSupport\Chat\Store;
use ThemeAtelier\BetterChatSupport\Chat\VisitorAuth;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if (! defined('ABSPATH')) {
    exit;
}

class PublicController
{
    const NS = 'better-chat-support/v2';

    public function register_routes(): void
    {
        $uuid = '(?P<uuid>[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})';

        register_rest_route(self::NS, '/chat/conversations', [
            'methods'             => 'POST',
            'callback'            => [$this, 'start'],
            'permission_callback' => [$this, 'can_start'],
            'args'                => [
                'message'  => ['type' => 'string', 'required' => true],
                'name'     => ['type' => 'string', 'default' => ''],
                'email'    => ['type' => 'string', 'default' => ''],
                'page_url' => ['type' => 'string', 'default' => ''],
                'website'  => ['type' => 'string', 'default' => ''], // Honeypot: must stay empty.
            ],
        ]);
        register_rest_route(self::NS, '/chat/conversations/' . $uuid . '/messages', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'messages'],
                'permission_callback' => [$this, 'can_access'],
                'args'                => ['after' => ['type' => 'integer', 'default' => 0, 'minimum' => 0]],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'send'],
                'permission_callback' => [$this, 'can_send'],
                'args'                => ['message' => ['type' => 'string', 'required' => true]],
            ],
        ]);
        register_rest_route(self::NS, '/chat/conversations/' . $uuid . '/read', [
            'methods'             => 'POST',
            'callback'            => [$this, 'read'],
            'permission_callback' => [$this, 'can_access'],
        ]);
    }

    /* ---------- Permissions ---------- */

    public function can_start(WP_REST_Request $request)
    {
        if (! Chat::enabled()) {
            return new WP_Error('bcs_chat_disabled', __('Live chat is turned off.', 'better-chat-support'), ['status' => 404]);
        }
        $limit = (int) apply_filters('better_chat_support_new_conversation_limit', 5);
        $site_limit = (int) apply_filters('better_chat_support_new_conversation_site_limit', 300);
        if (! RateLimiter::allow_scoped('chat_start', $limit, 10 * MINUTE_IN_SECONDS)
            || ! RateLimiter::allow_global('chat_start', $site_limit, 10 * MINUTE_IN_SECONDS)) {
            return new WP_Error('bcs_rate_limited', __('Too many new chats. Please wait a few minutes.', 'better-chat-support'), ['status' => 429]);
        }
        return true;
    }

    public function can_access(WP_REST_Request $request)
    {
        if (! Chat::enabled()) {
            return new WP_Error('bcs_chat_disabled', __('Live chat is turned off.', 'better-chat-support'), ['status' => 404]);
        }
        // An open chat polls every 3 s (20/min); this leaves room for several
        // tabs while stopping token guessing.
        $limit = (int) apply_filters('better_chat_support_poll_limit', 120);
        if (! RateLimiter::allow_scoped('chat_poll', $limit, MINUTE_IN_SECONDS)) {
            return new WP_Error('bcs_rate_limited', __('Too many requests. Please wait a moment.', 'better-chat-support'), ['status' => 429]);
        }
        $conversation = Store::get_conversation_by_uuid((string) $request['uuid']);
        // Same answer for "no such conversation" and "wrong token".
        if (! $conversation || ! VisitorAuth::verify($conversation, VisitorAuth::token_from($request))) {
            return new WP_Error('bcs_forbidden', __('This conversation is not available.', 'better-chat-support'), ['status' => 403]);
        }
        $request->set_param('_conversation', $conversation);
        return true;
    }

    public function can_send(WP_REST_Request $request)
    {
        $ok = $this->can_access($request);
        if (true !== $ok) {
            return $ok;
        }
        $limit = (int) apply_filters('better_chat_support_message_limit', 30);
        if (! RateLimiter::allow_scoped('chat_msg', $limit, MINUTE_IN_SECONDS)) {
            return new WP_Error('bcs_rate_limited', __('You are sending messages too quickly.', 'better-chat-support'), ['status' => 429]);
        }
        return true;
    }

    /* ---------- Handlers ---------- */

    public function start(WP_REST_Request $request)
    {
        // Bots fill every field; people never see this one. Pretend it worked.
        if ('' !== trim((string) $request['website'])) {
            return new WP_REST_Response(['ok' => true], 201);
        }
        $body = Store::clean_body($request['message']);
        if ('' === $body) {
            return new WP_Error('bcs_empty', __('Please type a message.', 'better-chat-support'), ['status' => 400]);
        }
        $email = trim((string) $request['email']);
        if ('' !== $email && ! is_email($email)) {
            return new WP_Error('bcs_bad_email', __('Please enter a valid email address.', 'better-chat-support'), ['status' => 400]);
        }

        $page_url = esc_url_raw((string) $request['page_url']);
        if ($page_url && wp_parse_url($page_url, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) {
            $page_url = ''; // Only keep pages on this site.
        }

        $contact_id = Store::create_contact([
            'name'  => (string) $request['name'],
            'email' => $email,
            'meta'  => ['user_agent' => mb_substr(sanitize_text_field((string) $request->get_header('user_agent')), 0, 255)],
        ]);
        $started = Store::start_conversation($contact_id, $body, ['source_url' => $page_url]);

        /**
         * Fires when a visitor starts a conversation.
         *
         * @param array $conversation Conversation row.
         * @param array $message      First message row.
         */
        do_action('better_chat_support_conversation_started', $started['conversation'], $started['message']);

        return $this->no_store(new WP_REST_Response([
            'conversation' => Format::conversation_for_visitor($started['conversation']),
            'token'        => $started['token'],
            'messages'     => [Format::message_for_visitor($started['message'])],
        ], 201));
    }

    public function messages(WP_REST_Request $request): WP_REST_Response
    {
        $conversation = $request['_conversation'];
        $rows         = Store::messages_after((int) $conversation['id'], (int) $request['after'], false);
        Store::touch_contact((int) $conversation['contact_id']);
        return $this->no_store(new WP_REST_Response([
            'conversation' => Format::conversation_for_visitor($conversation),
            'messages'     => array_map([Format::class, 'message_for_visitor'], $rows),
        ]));
    }

    public function send(WP_REST_Request $request)
    {
        $conversation = $request['_conversation'];
        if ('spam' === $conversation['status']) {
            // Don't tell a flagged sender anything changed.
            return $this->no_store(new WP_REST_Response(['messages' => []], 201));
        }
        $message = Store::add_message((int) $conversation['id'], 'contact', (string) $request['message']);
        if (! $message) {
            return new WP_Error('bcs_empty', __('Please type a message.', 'better-chat-support'), ['status' => 400]);
        }
        Store::touch_contact((int) $conversation['contact_id']);
        return $this->no_store(new WP_REST_Response(['messages' => [Format::message_for_visitor($message)]], 201));
    }

    public function read(WP_REST_Request $request): WP_REST_Response
    {
        Store::mark_read((int) $request['_conversation']['id'], 'contact');
        return $this->no_store(new WP_REST_Response(['ok' => true]));
    }

    private function no_store(WP_REST_Response $response): WP_REST_Response
    {
        $response->header('Cache-Control', 'no-store, private');
        return $response;
    }
}
