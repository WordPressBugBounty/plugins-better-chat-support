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
use ThemeAtelier\BetterChatSupport\Chat\Attachments;
use ThemeAtelier\BetterChatSupport\Chat\Blocklist;
use ThemeAtelier\BetterChatSupport\Chat\Chat;
use ThemeAtelier\BetterChatSupport\Chat\Departments;
use ThemeAtelier\BetterChatSupport\Chat\Format;
use ThemeAtelier\BetterChatSupport\Chat\Settings;
use ThemeAtelier\BetterChatSupport\Chat\Store;
use ThemeAtelier\BetterChatSupport\Chat\Transcript;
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
                'elapsed'  => ['type' => 'integer', 'minimum' => 0],
                'department_id' => ['type' => 'integer', 'default' => 0, 'minimum' => 0], // 3.1 // Milliseconds the pre-chat form was open (3.1).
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
        register_rest_route(self::NS, '/chat/conversations/' . $uuid . '/rating', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rate'],
            'permission_callback' => [$this, 'can_send'],
            'args'                => [
                'rating'  => ['type' => 'string', 'required' => true, 'enum' => ['good', 'bad']],
                'comment' => ['type' => 'string', 'default' => ''],
            ],
        ]);
        register_rest_route(self::NS, '/chat/conversations/' . $uuid . '/transcript', [
            'methods'             => 'POST',
            'callback'            => [$this, 'transcript'],
            'permission_callback' => [$this, 'can_send'],
            'args'                => ['email' => ['type' => 'string', 'default' => '']],
        ]);
        register_rest_route(self::NS, '/chat/conversations/' . $uuid . '/files', [
            'methods'             => 'POST',
            'callback'            => [$this, 'upload'],
            'permission_callback' => [$this, 'can_upload'],
            'args'                => ['message' => ['type' => 'string', 'default' => '']],
        ]);
        register_rest_route(self::NS, '/chat/conversations/' . $uuid . '/files/(?P<message>\d+)/(?P<index>\d+)', [
            'methods'             => 'GET',
            'callback'            => [$this, 'file'],
            'permission_callback' => [$this, 'can_download'],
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

    /**
     * File downloads: the same token check with their own, larger limit, so a
     * chat with many images doesn't use up the polling limit. @since 3.1.0
     */
    public function can_download(WP_REST_Request $request)
    {
        /** Filter how many chat files one client can load per minute. @since 3.1.0 */
        return $this->check_access($request, 'chat_file', (int) apply_filters('better_chat_support_download_limit', 300));
    }

    public function can_access(WP_REST_Request $request)
    {
        // An open chat polls every 3 s (20/min); this leaves room for several
        // tabs while stopping token guessing.
        return $this->check_access($request, 'chat_poll', (int) apply_filters('better_chat_support_poll_limit', 120));
    }

    private function check_access(WP_REST_Request $request, string $scope, int $limit)
    {
        if (! Chat::enabled()) {
            return new WP_Error('bcs_chat_disabled', __('Live chat is turned off.', 'better-chat-support'), ['status' => 404]);
        }
        if (! RateLimiter::allow_scoped($scope, $limit, MINUTE_IN_SECONDS)) {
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

    /** Sending files: the setting, the message checks, and its own limits. @since 3.1.0 */
    public function can_upload(WP_REST_Request $request)
    {
        if (! Attachments::visitors_enabled()) {
            return new WP_Error('bcs_uploads_off', __('Sending files is turned off.', 'better-chat-support'), ['status' => 403]);
        }
        $ok = $this->can_send($request);
        if (true !== $ok) {
            return $ok;
        }
        /** Filter how many files one visitor can send in 10 minutes. @since 3.1.0 */
        $limit = (int) apply_filters('better_chat_support_upload_limit', 10);
        /** Filter how many files all visitors together can send in an hour. @since 3.1.0 */
        $site_limit = (int) apply_filters('better_chat_support_upload_site_limit', 200);
        if (! RateLimiter::allow_scoped('chat_upload', $limit, 10 * MINUTE_IN_SECONDS)
            || ! RateLimiter::allow_global('chat_upload', $site_limit, HOUR_IN_SECONDS)) {
            return new WP_Error('bcs_rate_limited', __('Too many files. Please wait a few minutes.', 'better-chat-support'), ['status' => 429]);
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
        // A form sent faster than a person can fill it. Asked to retry, not
        // dropped, so a fast human gets through on the second try.
        $min_ms = (int) apply_filters('better_chat_support_min_fill_time', 2000);
        if ($min_ms > 0 && null !== $request['elapsed'] && (int) $request['elapsed'] < $min_ms) {
            return new WP_Error('bcs_too_fast', __('Please wait a moment and try again.', 'better-chat-support'), ['status' => 400]);
        }
        $body = Store::clean_body($request['message']);
        if ('' === $body) {
            return new WP_Error('bcs_empty', __('Please type a message.', 'better-chat-support'), ['status' => 400]);
        }
        $email  = trim((string) $request['email']);
        $client = Blocklist::client_ip();
        // Blocked from the Inbox: same quiet answer as the honeypot.
        if (Blocklist::is_blocked($email, $client)) {
            return new WP_REST_Response(['ok' => true], 201);
        }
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
            'meta'  => [
                'user_agent' => mb_substr(sanitize_text_field((string) $request->get_header('user_agent')), 0, 255),
                'client'     => Blocklist::client_hash($client), // Salted hash of the IP, used only to block this visitor (3.1).
            ],
        ]);
        $started = Store::start_conversation($contact_id, $body, [
            'source_url'    => $page_url,
            'department_id' => Departments::resolve($request['department_id']),
        ]);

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
            'messages'     => [Format::message_for_visitor($started['message'], $started['conversation']['uuid'])],
        ], 201));
    }

    public function messages(WP_REST_Request $request): WP_REST_Response
    {
        $conversation = $request['_conversation'];
        $rows         = Store::messages_after((int) $conversation['id'], (int) $request['after'], false);
        Store::touch_contact((int) $conversation['contact_id']);
        return $this->no_store(new WP_REST_Response([
            'conversation' => Format::conversation_for_visitor($conversation),
            'messages'     => array_map(function ($m) use ($conversation) {
                return Format::message_for_visitor($m, $conversation['uuid']);
            }, $rows),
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
        return $this->no_store(new WP_REST_Response(['messages' => [Format::message_for_visitor($message, $conversation['uuid'])]], 201));
    }

    /** A visitor sends a file, with an optional caption. @since 3.1.0 */
    public function upload(WP_REST_Request $request)
    {
        $conversation = $request['_conversation'];
        if ('spam' === $conversation['status']) {
            return $this->no_store(new WP_REST_Response(['messages' => []], 201));
        }
        $files = $request->get_file_params();
        if (empty($files['file']) || ! is_array($files['file']) || is_array($files['file']['name'] ?? null)) {
            return new WP_Error('bcs_no_file', __('Choose a file to send.', 'better-chat-support'), ['status' => 400]);
        }
        $att = Attachments::store($files['file']);
        if (is_wp_error($att)) {
            return $att;
        }
        $message = Store::add_message((int) $conversation['id'], 'contact', (string) $request['message'], null, false, [$att]);
        if (! $message) {
            Attachments::discard($att);
            return new WP_Error('bcs_upload_failed', __('The file could not be saved.', 'better-chat-support'), ['status' => 500]);
        }
        Store::touch_contact((int) $conversation['contact_id']);
        return $this->no_store(new WP_REST_Response(['messages' => [Format::message_for_visitor($message, $conversation['uuid'])]], 201));
    }

    /** Download a file from this conversation (never from an internal note). @since 3.1.0 */
    public function file(WP_REST_Request $request)
    {
        $conversation = $request['_conversation'];
        $message      = Store::get_message((int) $request['message']);
        if (! $message || (int) $message['conversation_id'] !== (int) $conversation['id'] || ! empty($message['is_internal'])) {
            return new WP_Error('bcs_not_found', __('File not found.', 'better-chat-support'), ['status' => 404]);
        }
        return Attachments::file_response($message, (int) $request['index']);
    }

    /** "How was this chat?": once per conversation, after it was resolved. @since 3.1.0 */
    public function rate(WP_REST_Request $request)
    {
        $conversation = $request['_conversation'];
        $settings     = Settings::get();
        if (empty($settings['ask_rating']) || 'resolved' !== $conversation['status']) {
            return new WP_Error('bcs_cannot_rate', __('This chat can not be rated now.', 'better-chat-support'), ['status' => 409]);
        }
        $good    = 'good' === $request['rating'];
        $updated = Store::rate_conversation((int) $conversation['id'], $good, (string) $request['comment']);
        if (! $updated) {
            return new WP_Error('bcs_already_rated', __('Thanks, this chat has already been rated.', 'better-chat-support'), ['status' => 409]);
        }
        /**
         * Fires when a visitor rates a resolved chat.
         *
         * @param array  $conversation Conversation row (with the new rating).
         * @param string $rating       'good' or 'bad'.
         * @param string $comment      The visitor's comment, may be empty.
         * @since 3.1.0
         */
        do_action('better_chat_support_conversation_rated', $updated, $good ? 'good' : 'bad', (string) $request['comment']);
        return $this->no_store(new WP_REST_Response(['conversation' => Format::conversation_for_visitor($updated)]));
    }

    /**
     * "Email me this chat". Goes only to the contact's own address; a visitor who left none may add one once.
     *
     * @since 3.1.0
     */
    public function transcript(WP_REST_Request $request)
    {
        $conversation = $request['_conversation'];
        if ('spam' === $conversation['status']) {
            return $this->no_store(new WP_REST_Response(['ok' => true]));
        }
        // Only after a person on the team has replied: otherwise a script could start a
        // chat with its own text and have the site mail it to any address it types in.
        if (! Store::has_agent_reply((int) $conversation['id'])) {
            return new WP_Error('bcs_no_reply', __('You can get a copy once we have replied.', 'better-chat-support'), ['status' => 409]);
        }
        $contact = Store::get_contact((int) $conversation['contact_id']) ?: [];
        $email   = '';
        if (empty($contact['email'])) {
            $email = trim((string) $request['email']);
            if ('' === $email) {
                return new WP_Error('bcs_no_email', __('Where should we send it?', 'better-chat-support'), ['status' => 409]);
            }
            if (! is_email($email)) {
                return new WP_Error('bcs_bad_email', __('Please enter a valid email address.', 'better-chat-support'), ['status' => 400]);
            }
        }
        // Limits first, so a refused request changes nothing.
        if (! Transcript::visitor_may_send($conversation)) {
            return new WP_Error('bcs_rate_limited', __('A copy was sent a moment ago. Please try again in a few minutes.', 'better-chat-support'), ['status' => 429]);
        }
        if ('' !== $email && ! Store::set_contact_email((int) $contact['id'], $email)) {
            return new WP_Error('bcs_bad_email', __('Please enter a valid email address.', 'better-chat-support'), ['status' => 400]);
        }
        $sent = Transcript::send($conversation, 'visitor');
        return is_wp_error($sent) ? $sent : $this->no_store(new WP_REST_Response(['ok' => true]));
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
