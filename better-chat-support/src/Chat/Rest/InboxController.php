<?php

/**
 * Agent endpoints for the wp-admin inbox. Cookie + REST nonce auth and the
 * manage_bcs_chats capability.
 *
 * @package better-chat-support
 * @since   3.0.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat\Rest;

use ThemeAtelier\BetterChatSupport\Chat\Capabilities;
use ThemeAtelier\BetterChatSupport\Chat\Format;
use ThemeAtelier\BetterChatSupport\Chat\Store;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if (! defined('ABSPATH')) {
    exit;
}

class InboxController
{
    const NS = 'better-chat-support/v2';

    public function register_routes(): void
    {
        $id   = '(?P<id>\d+)';
        $auth = [$this, 'can_manage'];

        register_rest_route(self::NS, '/inbox/conversations', [
            'methods'             => 'GET',
            'callback'            => [$this, 'list'],
            'permission_callback' => $auth,
            'args'                => [
                'status'   => ['type' => 'string', 'default' => 'open', 'enum' => array_merge(Store::STATUSES, ['all'])],
                'assignee' => ['type' => 'string', 'default' => ''],
                'search'   => ['type' => 'string', 'default' => ''],
                'before'   => ['type' => 'string', 'default' => ''],
                'limit'    => ['type' => 'integer', 'default' => 30, 'minimum' => 1, 'maximum' => 100],
            ],
        ]);
        register_rest_route(self::NS, '/inbox/conversations/' . $id, [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'show'],
                'permission_callback' => $auth,
            ],
            [
                'methods'             => 'PATCH',
                'callback'            => [$this, 'update'],
                'permission_callback' => $auth,
                'args'                => [
                    'status'      => ['type' => 'string', 'enum' => Store::STATUSES],
                    'assignee_id' => ['type' => 'integer', 'minimum' => 0],
                ],
            ],
        ]);
        register_rest_route(self::NS, '/inbox/conversations/' . $id . '/messages', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'messages'],
                'permission_callback' => $auth,
                'args'                => ['after' => ['type' => 'integer', 'default' => 0, 'minimum' => 0]],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'reply'],
                'permission_callback' => $auth,
                'args'                => [
                    'message'     => ['type' => 'string', 'required' => true],
                    'is_internal' => ['type' => 'boolean', 'default' => false],
                ],
            ],
        ]);
        register_rest_route(self::NS, '/inbox/conversations/' . $id . '/read', [
            'methods'             => 'POST',
            'callback'            => [$this, 'read'],
            'permission_callback' => $auth,
        ]);
        register_rest_route(self::NS, '/inbox/agents', [
            'methods'             => 'GET',
            'callback'            => [$this, 'agents'],
            'permission_callback' => $auth,
        ]);
        register_rest_route(self::NS, '/inbox/poll', [
            'methods'             => 'GET',
            'callback'            => [$this, 'poll'],
            'permission_callback' => $auth,
            'args'                => ['since' => ['type' => 'string', 'default' => '']],
        ]);
    }

    public function can_manage(): bool
    {
        return Capabilities::current_user_can_manage();
    }

    private function conversation_or_404(WP_REST_Request $request)
    {
        $conversation = Store::get_conversation((int) $request['id']);
        return $conversation ?: new WP_Error('bcs_not_found', __('Conversation not found.', 'better-chat-support'), ['status' => 404]);
    }

    private function with_contact(array $c): array
    {
        $contact            = Store::get_contact((int) $c['contact_id']);
        $c['contact_name']  = $contact['name'] ?? '';
        $c['contact_email'] = $contact['email'] ?? '';
        return $c;
    }

    public function list(WP_REST_Request $request): WP_REST_Response
    {
        $result = Store::list_conversations([
            'status'   => $request['status'],
            'assignee' => $request['assignee'],
            'search'   => $request['search'],
            'before'   => $request['before'],
            'limit'    => $request['limit'],
        ]);
        return new WP_REST_Response([
            'items' => array_map([Format::class, 'conversation_for_agent'], $result['items']),
            'next'  => $result['next'],
        ]);
    }

    public function show(WP_REST_Request $request)
    {
        $conversation = $this->conversation_or_404($request);
        if (is_wp_error($conversation)) {
            return $conversation;
        }
        $contact = Store::get_contact((int) $conversation['contact_id']);
        return new WP_REST_Response([
            'conversation' => Format::conversation_for_agent($this->with_contact($conversation)),
            'contact'      => $contact ? [
                'id'         => (int) $contact['id'],
                'name'       => $contact['name'],
                'email'      => $contact['email'],
                'first_seen' => Format::time($contact['first_seen']),
                'last_seen'  => Format::time($contact['last_seen']),
            ] : null,
            'messages'     => array_map([Format::class, 'message_for_agent'], Store::latest_messages((int) $conversation['id'], true, 50)),
            /**
             * Extra details for the contact panel (Pro adds the customer's WooCommerce orders).
             *
             * @since 3.0.0
             * @param array      $extra        Keyed sections, e.g. ['orders' => [...]].
             * @param array      $conversation Conversation row.
             * @param array|null $contact      Contact row.
             */
            'extra'        => (array) apply_filters('better_chat_support_inbox_conversation_extra', [], $conversation, $contact),
            'history'      => array_map(function ($c) {
                return [
                    'id'              => (int) $c['id'],
                    'status'          => $c['status'],
                    'preview'         => $c['preview'],
                    'last_message_at' => Format::time($c['last_message_at']),
                ];
            }, Store::contact_conversations((int) $conversation['contact_id'], (int) $conversation['id'])),
        ]);
    }

    public function update(WP_REST_Request $request)
    {
        $conversation = $this->conversation_or_404($request);
        if (is_wp_error($conversation)) {
            return $conversation;
        }
        $changes = array_intersect_key($request->get_params(), array_flip(['status', 'assignee_id']));
        if (isset($changes['assignee_id']) && (int) $changes['assignee_id'] > 0 && ! user_can((int) $changes['assignee_id'], Capabilities::MANAGE_CHATS)) {
            return new WP_Error('bcs_bad_assignee', __('That user cannot answer chats.', 'better-chat-support'), ['status' => 400]);
        }
        $updated = Store::update_conversation((int) $conversation['id'], $changes);
        return new WP_REST_Response(['conversation' => Format::conversation_for_agent($this->with_contact($updated))]);
    }

    public function messages(WP_REST_Request $request)
    {
        $conversation = $this->conversation_or_404($request);
        if (is_wp_error($conversation)) {
            return $conversation;
        }
        $rows = Store::messages_after((int) $conversation['id'], (int) $request['after'], true);
        return new WP_REST_Response(['messages' => array_map([Format::class, 'message_for_agent'], $rows)]);
    }

    public function reply(WP_REST_Request $request)
    {
        $conversation = $this->conversation_or_404($request);
        if (is_wp_error($conversation)) {
            return $conversation;
        }
        $internal = (bool) $request['is_internal'];
        $message  = Store::add_message((int) $conversation['id'], 'agent', (string) $request['message'], get_current_user_id(), $internal);
        if (! $message) {
            return new WP_Error('bcs_empty', __('Please type a message.', 'better-chat-support'), ['status' => 400]);
        }
        if (! $internal) {
            // Replying means the agent has read the thread, and takes it if nobody has.
            Store::mark_read((int) $conversation['id'], 'agent');
            if (empty($conversation['assignee_id'])) {
                Store::update_conversation((int) $conversation['id'], ['assignee_id' => get_current_user_id()]);
            }
        }
        return new WP_REST_Response(['message' => Format::message_for_agent($message)], 201);
    }

    public function read(WP_REST_Request $request)
    {
        $conversation = $this->conversation_or_404($request);
        if (is_wp_error($conversation)) {
            return $conversation;
        }
        Store::mark_read((int) $conversation['id'], 'agent');
        return new WP_REST_Response(['ok' => true]);
    }

    /** Users who can answer chats, for the assign menu. */
    public function agents(): WP_REST_Response
    {
        $users = get_users(['capability' => Capabilities::MANAGE_CHATS, 'fields' => ['ID', 'display_name'], 'number' => 200]);
        return new WP_REST_Response(array_map(function ($u) {
            return [
                'id'     => (int) $u->ID,
                'name'   => Format::agent_name((int) $u->ID) ?: $u->display_name,
                'avatar' => get_avatar_url((int) $u->ID, ['size' => 48]),
                'me'     => (int) $u->ID === get_current_user_id(),
            ];
        }, $users));
    }

    /**
     * One call for the inbox loop: conversations changed since the cursor and
     * the unread total. Pass back `cursor` as `since` next time.
     */
    public function poll(WP_REST_Request $request): WP_REST_Response
    {
        $now   = Store::now();
        $since = (string) $request['since'];
        if (! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $since)) {
            $since = $now;
        }
        $rows = Store::changed_since($since);
        return new WP_REST_Response([
            'cursor'        => $now,
            'conversations' => array_map([Format::class, 'conversation_for_agent'], $rows),
            'unread_total'  => Store::unread_total(),
        ]);
    }
}
