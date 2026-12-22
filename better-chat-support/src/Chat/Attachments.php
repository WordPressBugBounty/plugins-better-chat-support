<?php

/**
 * Files sent in chat: images and PDFs.
 *
 * Files are checked by their contents (not the name the browser sends),
 * saved under uploads/bcs-chat/ with random names, and only ever served
 * through the REST API after the same access check as the messages they
 * belong to. The folder also gets deny rules for Apache and IIS; on other
 * servers the random 32-character names keep files from being guessed.
 *
 * A message with a file always has text, so notifications, transcripts,
 * exports and the AI assistant need no changes: the caption, or
 * "📎 name" when there is none (clients hide that automatic text).
 *
 * @package better-chat-support
 * @since   3.1.0
 */

namespace ThemeAtelier\BetterChatSupport\Chat;

use WP_Error;

if (! defined('ABSPATH')) {
    exit;
}

class Attachments
{
    const DIR      = 'bcs-chat';
    const MAX_NAME = 100;

    public static function init(): void
    {
        add_filter('rest_pre_serve_request', [self::class, 'serve_file'], 10, 4);
    }

    /** May visitors send files? (Agents always can.) */
    public static function visitors_enabled(): bool
    {
        return ! empty(Settings::get()['uploads']);
    }

    /** Largest file in bytes: 5 MB by default, never more than the server allows. */
    public static function max_bytes(): int
    {
        /** Filter the largest chat file in bytes. @since 3.1.0 */
        $max = (int) apply_filters('better_chat_support_upload_max_bytes', 5 * MB_IN_BYTES);
        return max(1, min($max, (int) wp_max_upload_size()));
    }

    /** Allowed types: extension => MIME type. */
    public static function types(): array
    {
        $types = [
            'jpg|jpeg|jpe' => 'image/jpeg',
            'png'          => 'image/png',
            'gif'          => 'image/gif',
            'webp'         => 'image/webp',
            'pdf'          => 'application/pdf',
        ];
        /**
         * Filter the file types visitors and agents can send. Never add SVG or HTML:
         * files are served from your own domain.
         *
         * @param array $types Extension pattern => MIME type.
         * @since 3.1.0
         */
        $types = (array) apply_filters('better_chat_support_upload_types', $types);
        // Types a browser would run as a page or script are never allowed.
        return array_filter($types, function ($mime) {
            return ! preg_match('#(svg|html|xml|javascript|ecmascript|x-php|x-httpd)#i', (string) $mime);
        });
    }

    /** "image/jpeg,image/png,…" for the file picker. */
    public static function accept(): string
    {
        return implode(',', array_unique(array_values(self::types())));
    }

    public static function base_dir(): string
    {
        $uploads = wp_upload_dir(null, false);
        return trailingslashit($uploads['basedir']) . self::DIR;
    }

    /** Create the folder with deny rules. */
    private static function ensure_dir(string $dir): bool
    {
        if (! wp_mkdir_p($dir)) {
            return false;
        }
        $base  = self::base_dir();
        $files = [
            '.htaccess'  => "# Better Chat Support: chat files are served only through the REST API.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
            'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
            'index.php'  => "<?php // Silence is golden.\n",
        ];
        foreach ($files as $name => $content) {
            if (! file_exists("$base/$name")) {
                file_put_contents("$base/$name", $content); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Small fixed files in our own folder.
            }
        }
        if (! file_exists("$dir/index.php")) {
            file_put_contents("$dir/index.php", "<?php // Silence is golden.\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        }
        return true;
    }

    /**
     * Check and save one uploaded file ($_FILES entry).
     *
     * @return array|WP_Error Attachment record: file (relative path), name, mime, size, w, h.
     */
    public static function store(array $upload)
    {
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if (UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error) {
            return self::too_big();
        }
        $tmp = (string) ($upload['tmp_name'] ?? '');
        if (UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_file($tmp)) {
            return new WP_Error('bcs_upload_failed', __('The file could not be uploaded. Please try again.', 'better-chat-support'), ['status' => 400]);
        }
        /**
         * Whether $tmp is a real upload from this request. Only tests change this.
         *
         * @since 3.1.0
         */
        if (! apply_filters('better_chat_support_is_uploaded_file', is_uploaded_file($tmp), $tmp)) {
            return new WP_Error('bcs_upload_failed', __('The file could not be uploaded. Please try again.', 'better-chat-support'), ['status' => 400]);
        }
        $size = (int) filesize($tmp);
        if ($size <= 0) {
            return new WP_Error('bcs_upload_failed', __('The file is empty.', 'better-chat-support'), ['status' => 400]);
        }
        if ($size > self::max_bytes()) {
            return self::too_big();
        }

        $name  = (string) ($upload['name'] ?? 'file');
        $types = self::types();
        // Looks at the contents (fileinfo / image header), not just the name.
        $check = wp_check_filetype_and_ext($tmp, $name, $types);
        $ext   = (string) ($check['ext'] ?? '');
        $mime  = (string) ($check['type'] ?? '');
        if ('' === $ext || '' === $mime || ! in_array($mime, $types, true)) {
            return self::bad_type();
        }
        $w = 0;
        $h = 0;
        if (0 === strpos($mime, 'image/')) {
            $info = @getimagesize($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken image is a normal "wrong type" answer.
            if (! $info || $info['mime'] !== $mime) {
                return self::bad_type();
            }
            $w = (int) $info[0];
            $h = (int) $info[1];
        } elseif ('application/pdf' === $mime) {
            $head = (string) file_get_contents($tmp, false, null, 0, 5); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads 5 bytes of a local temp file.
            if ('%PDF-' !== $head) {
                return self::bad_type();
            }
        }

        // The name shown to people: the browser's name with the right extension.
        if (! empty($check['proper_filename'])) {
            $name = (string) $check['proper_filename'];
        }
        $name = sanitize_file_name(wp_basename($name));
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $name = mb_substr('' !== $stem ? $stem : 'file', 0, self::MAX_NAME - 6) . '.' . $ext;

        $sub    = gmdate('Y/m');
        $random = bin2hex(random_bytes(16)) . '.' . $ext;
        $rel    = $sub . '/' . $random;
        $dir    = self::base_dir() . '/' . $sub;
        $failed = new WP_Error('bcs_upload_failed', __('The file could not be saved.', 'better-chat-support'), ['status' => 500]);
        if (! self::ensure_dir($dir)) {
            return $failed;
        }
        // WordPress's own file handling, pointed at our private folder with our random name.
        // The type was checked above, so its own type test is skipped.
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $base   = self::base_dir(); // Worked out before the filter: base_dir() itself reads wp_upload_dir().
        $to_dir = function ($u) use ($dir, $sub, $base) {
            return array_merge($u, ['path' => $dir, 'subdir' => '/' . $sub, 'basedir' => $base, 'url' => '', 'baseurl' => '', 'error' => false]);
        };
        add_filter('upload_dir', $to_dir, 999);
        $file  = ['name' => $random, 'type' => $mime, 'tmp_name' => $tmp, 'error' => 0, 'size' => $size];
        $saved = wp_handle_sideload(
            $file, // Passed by reference.
            [
                'test_form'                => false,
                'test_type'                => false,
                'unique_filename_callback' => function () use ($random) {
                    return $random;
                },
            ]
        );
        remove_filter('upload_dir', $to_dir, 999);
        $dest = $base . '/' . $rel;
        if (! empty($saved['error']) || empty($saved['file'])) {
            return $failed;
        }
        // Another plugin's wp_handle_upload filter must not have moved or renamed it.
        if (wp_normalize_path((string) $saved['file']) !== wp_normalize_path($dest) || ! is_file($dest)) {
            if (is_file((string) $saved['file'])) {
                wp_delete_file((string) $saved['file']);
            }
            return $failed;
        }

        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $clean = self::reencode($dest, $mime);
            if (is_wp_error($clean)) {
                wp_delete_file($dest);
                return $clean;
            }
            $size = $clean['size'];
            $w    = $clean['w'];
            $h    = $clean['h'];
        }

        return ['file' => $rel, 'name' => $name, 'mime' => $mime, 'size' => $size, 'w' => $w, 'h' => $h];
    }

    /**
     * Save a photo again through WordPress's image editor: removes hidden
     * data (camera, GPS location) and anything appended to the image, and
     * scales very large photos down. GIFs are kept as sent (animation).
     *
     * @return array|WP_Error size, w, h
     */
    private static function reencode(string $path, string $mime)
    {
        /** Filter whether photos are re-saved without their metadata. @since 3.1.0 */
        if (! apply_filters('better_chat_support_upload_strip_metadata', true)) {
            $info = getimagesize($path);
            return ['size' => (int) filesize($path), 'w' => (int) $info[0], 'h' => (int) $info[1]];
        }
        // GD never writes EXIF; WordPress's Imagick editor keeps it on purpose.
        $only_gd = function () {
            return ['WP_Image_Editor_GD'];
        };
        add_filter('wp_image_editors', $only_gd, 999);
        $editor = wp_get_image_editor($path, ['mime_type' => $mime]);
        remove_filter('wp_image_editors', $only_gd, 999);
        if (! is_wp_error($editor) && method_exists($editor, 'maybe_exif_rotate')) {
            $editor->maybe_exif_rotate(); // Phone photos stay upright once the orientation tag is gone.
        }
        if (is_wp_error($editor)) {
            // No GD (or GD without this format): strip with Imagick directly. Never keep the
            // original, which may hold the photo's location.
            return self::reencode_imagick($path, $mime);
        }
        $max = (int) apply_filters('better_chat_support_upload_max_dimension', 2560);
        $dim = $editor->get_size();
        if ($max > 0 && ($dim['width'] > $max || $dim['height'] > $max)) {
            $editor->resize($max, $max, false);
        }
        if (method_exists($editor, 'set_quality')) {
            $editor->set_quality(85);
        }
        $saved = $editor->save($path, $mime);
        if (is_wp_error($saved)) {
            return new WP_Error('bcs_upload_failed', __('The image could not be processed.', 'better-chat-support'), ['status' => 400]);
        }
        clearstatcache(true, $path);
        return ['size' => (int) filesize($path), 'w' => (int) $saved['width'], 'h' => (int) $saved['height']];
    }

    /** Re-save with Imagick, removing every profile and comment (EXIF, GPS, XMP). */
    private static function reencode_imagick(string $path, string $mime)
    {
        $fail = new WP_Error('bcs_cannot_process', __('This image type can not be processed on this site. Please send a JPG or PNG.', 'better-chat-support'), ['status' => 415]);
        if (! class_exists('Imagick')) {
            return $fail;
        }
        try {
            $im = new \Imagick($path);
            // Turn it upright before the orientation tag is removed.
            switch ($im->getImageOrientation()) {
                case \Imagick::ORIENTATION_BOTTOMRIGHT:
                    $im->rotateImage('#000', 180);
                    break;
                case \Imagick::ORIENTATION_RIGHTTOP:
                    $im->rotateImage('#000', 90);
                    break;
                case \Imagick::ORIENTATION_LEFTBOTTOM:
                    $im->rotateImage('#000', -90);
                    break;
            }
            $im->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);
            $im->stripImage();
            $max = (int) apply_filters('better_chat_support_upload_max_dimension', 2560);
            if ($max > 0 && ($im->getImageWidth() > $max || $im->getImageHeight() > $max)) {
                $im->thumbnailImage($max, $max, true);
                $im->stripImage();
            }
            if ('image/png' !== $mime) {
                $im->setImageCompressionQuality(85);
            }
            $im->writeImage($path);
            $w = $im->getImageWidth();
            $h = $im->getImageHeight();
            $im->clear();
        } catch (\Exception $e) {
            return $fail;
        }
        clearstatcache(true, $path);
        return ['size' => (int) filesize($path), 'w' => (int) $w, 'h' => (int) $h];
    }

    private static function too_big(): WP_Error
    {
        return new WP_Error('bcs_too_big', sprintf(
            /* translators: %s: size such as "5 MB" */
            __('That file is too big. The limit is %s.', 'better-chat-support'),
            size_format(self::max_bytes())
        ), ['status' => 413]);
    }

    private static function bad_type(): WP_Error
    {
        return new WP_Error('bcs_bad_type', __('Only images (JPG, PNG, GIF, WebP) and PDF files can be sent.', 'better-chat-support'), ['status' => 415]);
    }

    /** Delete a stored file that no message points to (its message could not be saved). */
    public static function discard(array $att): void
    {
        $path = self::path($att);
        if ($path) {
            wp_delete_file($path);
        }
    }

    /** Text for a message that has files but no caption. */
    public static function auto_body(array $files): string
    {
        return '📎 ' . implode(', ', array_column($files, 'name'));
    }

    /** Attachment records of a message row. */
    public static function of(array $message): array
    {
        $list = json_decode((string) ($message['attachments'] ?? ''), true);
        return is_array($list) ? array_values(array_filter($list, 'is_array')) : [];
    }

    /** Absolute path of a stored file, or null if it is missing or outside our folder. */
    public static function path(array $att): ?string
    {
        $rel = (string) ($att['file'] ?? '');
        if (! preg_match('#^\d{4}/\d{2}/[0-9a-f]{32}\.[a-z0-9]{2,5}$#', $rel)) {
            return null;
        }
        $path = self::base_dir() . '/' . $rel;
        return is_file($path) ? $path : null;
    }

    /**
     * Attachments as a client sees them. The URL needs the same auth as the
     * messages (visitor token header or the logged-in agent).
     */
    public static function for_client(array $message, string $base_url): array
    {
        $out = [];
        foreach (self::of($message) as $i => $att) {
            $out[] = [
                'name'  => (string) $att['name'],
                'mime'  => (string) $att['mime'],
                'size'  => (int) $att['size'],
                'w'     => (int) ($att['w'] ?? 0),
                'h'     => (int) ($att['h'] ?? 0),
                'url'   => $base_url . '/' . (int) $message['id'] . '/' . $i,
            ];
        }
        return $out;
    }

    /** A response that rest_pre_serve_request turns into the raw file. */
    public static function file_response(array $message, int $index)
    {
        $list = self::of($message);
        $att  = $list[$index] ?? null;
        $path = $att ? self::path($att) : null;
        if (! $path) {
            return new WP_Error('bcs_not_found', __('File not found.', 'better-chat-support'), ['status' => 404]);
        }
        $mime     = in_array($att['mime'], self::types(), true) ? $att['mime'] : 'application/octet-stream';
        $inline   = 0 === strpos($mime, 'image/');
        $filename = str_replace(['"', '\\', "\r", "\n"], '', (string) $att['name']);
        $response = new FileResponse($path);
        $response->header('Content-Type', $mime);
        $response->header('Content-Length', (string) filesize($path));
        $response->header('Content-Disposition', ($inline ? 'inline' : 'attachment') . '; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode((string) $att['name']));
        $response->header('X-Content-Type-Options', 'nosniff');
        $response->header('Content-Security-Policy', "default-src 'none'; img-src 'self'; sandbox");
        $response->header('Cache-Control', 'private, max-age=3600');
        return $response;
    }

    /** Send the file instead of JSON for file_response() results. */
    public static function serve_file($served, $result, $request, $server)
    {
        if ($served || ! $result instanceof FileResponse || '' === $result->bcs_path) {
            return $served;
        }
        // Headers were sent by the REST server; only the body is left.
        readfile($result->bcs_path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams a checked file from our own folder.
        return true;
    }

    /** Delete the files of every message in a conversation. */
    public static function delete_for_conversation(int $conversation_id): void
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
        $rows = $wpdb->get_col($wpdb->prepare("SELECT attachments FROM %i WHERE conversation_id = %d AND attachments IS NOT NULL AND attachments <> ''", Schema::table('messages'), $conversation_id));
        foreach ($rows as $json) {
            foreach (self::of(['attachments' => $json]) as $att) {
                $path = self::path($att);
                if ($path) {
                    wp_delete_file($path);
                }
            }
        }
    }

    /** Remove the whole folder (uninstall). */
    public static function delete_all(): void
    {
        $base = self::base_dir();
        if (! is_dir($base)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : wp_delete_file($f->getPathname()); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
        }
        rmdir($base); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
    }
}
