<?php

/**
 * A REST response that sends a chat file instead of JSON.
 *
 * The path is kept in a property, never in the response data, so nothing
 * that turns the response into JSON (?_envelope, other plugins' filters)
 * can show the server's file path.
 *
 * @package better-chat-support
 * @since   3.1.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

use WP_REST_Response;

if (! defined('ABSPATH')) {
    exit;
}

class FileResponse extends WP_REST_Response
{
    /** @var string Absolute path of the checked file. */
    public $bcs_path = '';

    public function __construct(string $path)
    {
        parent::__construct(null, 200);
        $this->bcs_path = $path;
    }
}
