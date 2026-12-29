<?php

namespace VisualComposer\Helpers\Access;

if (!defined('ABSPATH')) {
    header('Status: 403 Forbidden');
    header('HTTP/1.1 403 Forbidden');
    exit;
}

use VisualComposer\Framework\Illuminate\Support\Helper;

class UserCapabilities implements Helper
{
    /**
     * A quote with an "=" after it: plain text that could close an attribute and start another one.
     */
    protected const ATTRIBUTE_BREAKOUT = '/["\'`][^=]*=/';

    /**
     * Plugin shortcodes (vcv_*, vcvSingleImage) that output code or markup from their attributes and content.
     */
    protected const CODE_SHORTCODES = '/\[\s*\/?\s*(vcv_[a-z0-9_]+|vcvSingleImage)(?![\w-])/i';

    protected const TABLE_TAGS = ['table', 'caption', 'colgroup', 'col', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th'];

    protected static $prefixedCapabilities = [];

    public function canEdit($sourceId)
    {
        $post = get_post($sourceId);
        if (!$post) {
            return false;
        }

        // @codingStandardsIgnoreLine
        if ($post->post_status === 'trash') {
            return false;
        }
        // @codingStandardsIgnoreLine
        $postType = $post->post_type;
        $postTypeObject = get_post_type_object($postType);
        if (!$postTypeObject) {
            return false;
        }
        $forPostsId = (int)get_option('page_for_posts');
        $hasAccess = true;
        if ($forPostsId && $post->ID === $forPostsId) {
            $hasAccess = false;
        }
        $hasAccess = $hasAccess && current_user_can('edit_post', $sourceId);
        // and has unfiltered_html capability
        $currentUserAccessHelper = vchelper('AccessCurrentUser');
        $hasAccess = $hasAccess && $currentUserAccessHelper->hasUserCap('unfiltered_html');
        // @codingStandardsIgnoreLine
        $hasAccess = $hasAccess && $this->isEditorEnabled($post->post_type);

        return $hasAccess;
    }

    public function isEditorEnabled($postType)
    {
        $currentUserAccessHelper = vchelper('AccessCurrentUser');
        if ($postType === 'vcv_tutorials') {
            return current_user_can('edit_vcv_tutorialss');
        }

        $hasAccess = $currentUserAccessHelper->part('post_types')->getCapRule('edit_' . $postType);

        // Override hasAccess for VCWB post types
        if (in_array($postType, ['vcv_headers', 'vcv_footers', 'vcv_sidebars', 'vcv_layouts'])) {
            $hasAccess = $currentUserAccessHelper->part('dashboard')->can('addon_theme_builder', false)->get();
        } elseif (in_array($postType, ['vcv_templates'])) {
            $hasAccess = $currentUserAccessHelper->part('dashboard')->can('addon_global_templates', false)->get();
        } elseif (in_array($postType, ['vcv_popups'])) {
            $hasAccess = $currentUserAccessHelper->part('dashboard')->can('addon_popup_builder', false)->get();
        }

        // has unfiltered_html capability
        $hasAccess = $hasAccess && $currentUserAccessHelper->hasUserCap('unfiltered_html');

        return $hasAccess;
    }

    /**
     * Check if last user who edit post has unfiltered_html capability.
     *
     * @return bool
     */
    public function isLastPostEditorCanUnfilteredHtml($post_id)
    {
        $is_unfiltered_html = false;
        $last_id = get_post_meta($post_id, '_edit_last', true);
        if ($last_id) {
            $last_user = get_userdata($last_id);

            if ($last_user && $last_user->has_cap('unfiltered_html')) {
                $is_unfiltered_html = true;
            }
        }

        return $is_unfiltered_html;
    }

    /**
     * Check if the content that is being rendered was saved by users with unfiltered_html capability.
     * The post author and the last editor (if any) must have it. For revisions, the revision
     * author must have it too. Content rendered from a Visual Composer AJAX request comes from
     * the request itself, so the current user must have it as well.
     *
     * @param int|null $postId Defaults to the block/post that is being rendered.
     *
     * @return bool
     */
    public function isCurrentContentTrusted($postId = null)
    {
        if (defined('VCV_AJAX_REQUEST_CALL') && !current_user_can('unfiltered_html')) {
            return false;
        }
        if ($postId === null) {
            $postId = vchelper('Frontend')->getCurrentBlockId();
        }

        return $this->isContentAuthorTrusted($postId);
    }

    /**
     * Check if the post (or the parent post of a revision) author and last editor
     * have the unfiltered_html capability.
     *
     * @param int $postId
     *
     * @return bool
     */
    public function isContentAuthorTrusted($postId)
    {
        $post = $postId ? get_post($postId) : null;
        if (!$post) {
            return false;
        }
        // @codingStandardsIgnoreLine
        if ($post->post_type === 'revision') {
            // @codingStandardsIgnoreLine
            if (!$this->userIdCanUnfilteredHtml($post->post_author)) {
                return false;
            }
            // @codingStandardsIgnoreLine
            $parent = $post->post_parent ? get_post($post->post_parent) : null;
            if (!$parent) {
                return false;
            }
            $post = $parent;
        }

        // @codingStandardsIgnoreLine
        if (!$this->userIdCanUnfilteredHtml($post->post_author)) {
            return false;
        }

        $lastEditorId = (int)get_post_meta($post->ID, '_edit_last', true);
        if ($lastEditorId && !$this->userIdCanUnfilteredHtml($lastEditorId)) {
            return false;
        }

        return true;
    }

    /**
     * Mark the stored page content (editor data) of a post or revision as saved by a trusted user.
     *
     * @param int $postId
     */
    public function markPageContentTrusted($postId)
    {
        $data = get_metadata('post', $postId, VCV_PREFIX . 'pageContent', true);
        if (is_string($data) && $data !== '') {
            update_metadata('post', $postId, '_' . VCV_PREFIX . 'pageContentHash', wp_hash($data));
        } else {
            delete_metadata('post', $postId, '_' . VCV_PREFIX . 'pageContentHash');
        }
    }

    /**
     * Remove the trusted mark of the stored page content.
     *
     * @param int $postId
     */
    public function unmarkPageContentTrusted($postId)
    {
        delete_metadata('post', $postId, '_' . VCV_PREFIX . 'pageContentHash');
    }

    /**
     * Check if the stored page content (editor data) has a valid trusted mark.
     *
     * @param int $postId
     * @param string $data
     *
     * @return bool
     */
    public function hasTrustedPageContentMark($postId, $data)
    {
        $hash = get_metadata('post', $postId, '_' . VCV_PREFIX . 'pageContentHash', true);

        return $hash && is_string($hash) && is_string($data) && hash_equals($hash, wp_hash($data));
    }

    /**
     * Check if the stored page content (editor data) of a post or revision can be trusted:
     * it was saved by a user with unfiltered_html through the editor,
     * or the content author and last editor have unfiltered_html.
     *
     * @param int $postId
     * @param string|null $data Page content, read from the post when not given
     *
     * @return bool
     */
    public function isPageContentTrusted($postId, $data = null)
    {
        if ($data === null) {
            $data = get_metadata('post', $postId, VCV_PREFIX . 'pageContent', true);
        }
        if ($this->hasTrustedPageContentMark($postId, $data)) {
            return true;
        }

        return $this->isCurrentContentTrusted($postId);
    }

    /**
     * Sanitize encoded page content (editor data) that was not saved by a trusted user.
     *
     * @param string $data rawurlencoded JSON
     *
     * @return string
     */
    public function sanitizeUntrustedPageContent($data)
    {
        if (!is_string($data)) {
            return '';
        }
        $decoded = json_decode(rawurldecode($data), true);
        if (!is_array($decoded)) {
            return '';
        }
        $decoded = $this->sanitizeUntrustedElements($decoded);

        return rawurlencode(wp_json_encode($decoded));
    }

    /**
     * Sanitize post content that was not written by a trusted user before the editor imports it:
     * HTML goes through wp_kses_post, then reserved editor attributes (data-vcvs-*) and unsafe URL schemes
     * are removed. Only block markers and the
     * more, nextpage and noteaser comments are kept. Quotes in text are encoded, except inside shortcodes,
     * so they still work after the editor saves the content. Plugin shortcodes that output code are removed;
     * if one remains in another form (for example written with character references), the result is empty.
     * Editor helper classes are removed, and so are the table tags of tables that are not well formed.
     *
     * @param string $content
     *
     * @return string
     */
    public function sanitizeUntrustedPostContent($content)
    {
        if (!is_string($content) || $content === '') {
            return '';
        }
        $content = preg_replace_callback(
            '/<!--.*?(-->|$)/s',
            function ($matches) {
                return $this->sanitizePostContentComment($matches[0]);
            },
            wp_kses_post($this->removeCodeShortcodes($content))
        );
        $parts = preg_split('/(<[^>]*>)/', (string)$content, -1, PREG_SPLIT_DELIM_CAPTURE);
        // The browser moves content out of tables that are not well formed, so their tags are removed.
        $isTableKept = $this->isTableMarkupWellFormed($parts);
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                $parts[ $index ] = $this->writePostContentText($part);
            } elseif (preg_match('/^<\/?([a-zA-Z][^\s\/>]*)/', $part, $tag)) {
                $isRemoved = !$isTableKept && in_array(strtolower($tag[1]), self::TABLE_TAGS, true);
                $parts[ $index ] = $isRemoved ? '' : $this->removeHelperClass($this->escapeTagAttributes($part, true));
            } else {
                // Comments are checked again on the final parts. Other markup (<!...>, <?...>) is a comment
                // to the browser and is removed.
                $parts[ $index ] = strpos($part, '<!--') === 0 ? $this->sanitizePostContentComment($part) : '';
            }
        }
        $content = implode('', $parts);
        // Checked on the result, also with tags and comments left out: the editor can remove a tag between
        // two parts of the text. The text must not contain the name of such a shortcode at all.
        $text = (string)preg_replace('/<[^>]*>/', '', $content);
        $hasCodeShortcodeName = preg_match('/vcv_[a-z0-9_]|vcvSingleImage/i', $this->decodeCharacterReferences($text));
        if ($hasCodeShortcodeName || $this->hasCodeShortcode($content) || $this->hasCodeShortcode($text)) {
            return '';
        }

        return $content;
    }

    /**
     * Check that the tables of post content are strictly nested and closed, without text or other tags
     * where the browser expects table parts. A row directly in a table is allowed.
     *
     * @param array $parts Text and tags, as split by sanitizeUntrustedPostContent().
     *
     * @return bool
     */
    protected function isTableMarkupWellFormed(array $parts)
    {
        $parents = [
            'table' => ['', 'td', 'th', 'caption'],
            'caption' => ['table'],
            'colgroup' => ['table'],
            'col' => ['table', 'colgroup'],
            'thead' => ['table'],
            'tbody' => ['table'],
            'tfoot' => ['table'],
            'tr' => ['table', 'thead', 'tbody', 'tfoot'],
            'td' => ['tr'],
            'th' => ['tr'],
        ];
        $stack = [];
        foreach ($parts as $index => $part) {
            $current = $stack ? end($stack) : '';
            $isTableContext = in_array($current, ['table', 'colgroup', 'thead', 'tbody', 'tfoot', 'tr'], true);
            if ($index % 2 === 0) {
                if ($isTableContext && trim($part, " \t\n\f\r") !== '') {
                    return false;
                }
                continue;
            }
            if (!preg_match('/^<(\/?)([a-zA-Z][^\s\/>]*)/', $part, $tag)) {
                continue;
            }
            $name = strtolower($tag[2]);
            if (!isset($parents[ $name ])) {
                if ($isTableContext) {
                    return false;
                }
                continue;
            }
            if ($tag[1] === '/') {
                if ($name === 'col' || $current !== $name) {
                    return false;
                }
                array_pop($stack);
            } elseif (!in_array($current, $parents[ $name ], true)) {
                return false;
            } elseif ($name !== 'col') {
                $stack[] = $name;
            }
        }

        return empty($stack);
    }

    /**
     * Remove the editor helper class from a tag written by escapeTagAttributes(): the editor removes
     * helpers with their content when it saves the page.
     *
     * @param string $tag
     *
     * @return string
     */
    protected function removeHelperClass($tag)
    {
        return (string)preg_replace_callback(
            '/ class="([^"]*)"/i',
            function ($matches) {
                $classes = preg_split('/[ \t\n\f\r]+/', $this->decodeCharacterReferences($matches[1]), -1, PREG_SPLIT_NO_EMPTY);
                $kept = array_filter(
                    $classes,
                    function ($class) {
                        return strcasecmp($class, 'vcvhelper') !== 0;
                    }
                );
                if (count($kept) === count($classes)) {
                    return $matches[0];
                }

                return $kept ? ' class="' . str_replace('=', '&#61;', esc_attr(implode(' ', $kept))) . '"' : '';
            },
            $tag
        );
    }

    /**
     * Keep a comment of untrusted post content only when it is a block marker as the block editor writes it
     * (it writes < and > in attributes as \u003c and \u003e) or the more, nextpage or noteaser tag.
     * Other comments are removed.
     *
     * @param string $comment
     *
     * @return string
     */
    protected function sanitizePostContentComment($comment)
    {
        if (preg_match('/^<!--\s+\/?wp:vcv-gutenberg-blocks\/dynamic-field-block\s/', $comment)) {
            return $this->sanitizeDynamicFieldComment($comment);
        }
        $blockMarker = '\s+\/?wp:[a-z][a-z0-9_-]*(?:\/[a-z][a-z0-9_-]*)?\s+(?:\{[^<>]*\}\s+)?\/?';
        $wpTag = 'more(?:\s(?:[^<>\[\]-]|-(?!-))*)?|nextpage|noteaser';
        if (preg_match('/^<!--(?:' . $blockMarker . '|' . $wpTag . ')-->$/', $comment)) {
            return $comment;
        }

        return '';
    }

    /**
     * Write a text part of untrusted post content: quotes as entities show the same. Opening tags of shortcodes
     * of other plugins and WordPress keep their quotes, so they still work when the editor saves the content.
     *
     * @param string $text
     *
     * @return string
     */
    protected function writePostContentText($text)
    {
        global $shortcode_tags;
        $quotes = ['"' => '&quot;', "'" => '&#039;', '`' => '&#096;', '<' => '&lt;'];
        $tagNames = [];
        if (!empty($shortcode_tags) && is_array($shortcode_tags)) {
            // The plugin's own shortcodes are never written with quotes from untrusted content.
            $tagNames = preg_grep('/^vcv/i', array_keys($shortcode_tags), PREG_GREP_INVERT);
        }
        if (empty($tagNames) || strpos($text, '[') === false) {
            return strtr($text, $quotes);
        }
        $names = implode(
            '|',
            array_map(
                function ($name) {
                    return preg_quote($name, '/');
                },
                $tagNames
            )
        );
        // Only the opening tag of a shortcode, without brackets inside it: enclosed content and anything
        // nested (such as one of the plugin's own shortcodes) is text.
        $written = preg_replace_callback(
            '/\[(?:' . $names . ')(?![\w-])[^\[\]<]*\]|["\'`<]/',
            function ($matches) use ($quotes) {
                return isset($quotes[ $matches[0] ]) ? $quotes[ $matches[0] ] : $matches[0];
            },
            $text
        );

        return is_string($written) ? $written : strtr($text, $quotes);
    }

    /**
     * Sanitize editor elements (or any part of editor data) that were not saved by a trusted user:
     * Raw JS code is removed, HTML goes through wp_kses_post, script URLs, style expressions
     * and attribute break-outs are removed.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    public function sanitizeUntrustedElements($value)
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if ($key === 'extraDataAttributes' && is_string($item)) {
                    $value[ $key ] = $this->sanitizeExtraDataAttributes($item);
                    continue;
                }
                $value[ $key ] = $this->sanitizeUntrustedElements($item);
            }
            // Raw JS element, also when nested in another element's attributes. Checked after the tag is sanitized.
            // A tag that isn't a string (e.g. ["rawJs"]) is converted to a string by the editor.
            if (isset($value['tag'], $value['rawJs']) && (!is_string($value['tag']) || $value['tag'] === 'rawJs')) {
                $value['rawJs'] = '';
            }

            return $value;
        }
        if (!is_string($value)) {
            return $value;
        }
        // Checked before and after the other changes, as removing characters can create a shortcode.
        return $this->removeCodeShortcodes($this->sanitizeUntrustedString($this->removeCodeShortcodes($value)));
    }

    /**
     * Custom element attributes (`name="value" name2="value2"`) need their quotes.
     * The editor parses them into React props: event handler props from a string are ignored
     * and quotes/brackets are removed from values. Event handlers, script URLs and HTML are removed here too.
     *
     * @param string $value
     *
     * @return string
     */
    protected function sanitizeExtraDataAttributes($value)
    {
        $value = $this->removeCodeShortcodes(wp_strip_all_tags($value));
        // Parsed and named like the editor does it (elementComponent.js getExtraDataAttributes).
        preg_match_all('/(\S+)="[^"]+"/', $value, $matches);
        $attributes = [];
        foreach ($matches[0] as $index => $attribute) {
            $name = strtolower(preg_replace('/[\[\](){}",.?!&@$`\'+*%#^_:;]+/', '', $matches[1][ $index ]));
            $attributeValue = substr($attribute, strpos($attribute, '=') + 1);
            $isHandler = $name === '' || strpos($name, 'on') === 0 || $name === 'is';
            if ($isHandler || $this->isScriptUrl(trim($attributeValue, '"'))) {
                continue;
            }
            $attributes[] = str_replace('resolve(', 'resolve (', $attribute);
        }

        return implode(' ', $attributes);
    }

    /**
     * Remove plugin shortcodes that output code, the rest of the value is kept.
     * Empty if they can't be removed (e.g. written with character references).
     *
     * @param string $value
     *
     * @return string
     */
    protected function removeCodeShortcodes($value)
    {
        if (!$this->hasCodeShortcode($value)) {
            return $value;
        }
        $value = preg_replace(substr(self::CODE_SHORTCODES, 0, -2) . '[^\]]*\]?/i', '', $value);

        return $this->hasCodeShortcode($value) ? '' : $value;
    }

    /**
     * @param string $value
     *
     * @return string
     */
    protected function sanitizeUntrustedString($value)
    {
        if (strpos($value, '<') !== false) {
            $value = $this->sanitizeUntrustedHtml($value);
            // Shows the same in HTML, but is not evaluated by the editor style compiler.
            $value = str_replace('resolve(', 'resolve&#40;', $value);

            return $this->isScriptUrl($value) ? '' : $value;
        }
        // Quote entities, also without the closing semicolon, are treated as quotes.
        $value = preg_replace('/&(quot|apos|#0*3[49]|#x0*2[27]);?/i', '', $value);
        if (preg_match('/^\s*(https?:)?\/\//i', $value)) {
            // URLs are placed into attributes of editor markup.
            $value = str_replace("'", '%27', esc_url_raw(trim($value)));
        } elseif (preg_match(self::ATTRIBUTE_BREAKOUT, $value)) {
            // Plain values must not close an attribute and start another one.
            $value = str_replace(['"', "'", '`'], '', $value);
        }
        // Checked last, on the final value.
        if ($this->isScriptUrl($value)) {
            return '';
        }

        // The editor style compiler evaluates values that contain "resolve(".
        return str_replace('resolve(', 'resolve (', $value);
    }

    /**
     * Check if a value contains a plugin shortcode that outputs code, also when written with
     * character references (the editor decodes them when it parses the HTML).
     *
     * @param string $value
     *
     * @return bool
     */
    public function hasCodeShortcode($value)
    {
        if (!is_string($value)) {
            return false;
        }

        return (bool)preg_match(self::CODE_SHORTCODES, $this->decodeCharacterReferences($value));
    }

    /**
     * Decode character references like a browser does, also repeated ones.
     *
     * @param string $value
     *
     * @return string
     */
    protected function decodeCharacterReferences($value)
    {
        $decoded = $value;
        for ($i = 0; $i < 3; $i++) {
            // Browsers also decode numeric references without the closing semicolon.
            $decoded = preg_replace_callback(
                '/&#(x[0-9a-f]+|[0-9]+);?/i',
                function ($matches) {
                    $isHex = strtolower($matches[1][0]) === 'x';
                    $code = $isHex ? hexdec(substr($matches[1], 1)) : (int)$matches[1];
                    if ($code <= 0 || $code >= 0x110000) {
                        return '';
                    }

                    return html_entity_decode('&#' . $code . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                },
                $decoded
            );
            $decoded = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $decoded;
    }

    /**
     * Check if a value starts with a script URL scheme.
     *
     * @param string $value
     *
     * @return bool
     */
    protected function isScriptUrl($value)
    {
        // Browsers ignore leading whitespace and control characters, and tabs/new lines inside the scheme.
        $scheme = strtolower(str_replace(["\t", "\n", "\r"], '', ltrim($value, "\x00..\x20")));

        return (bool)preg_match('/^(javascript:|vbscript:|data:[\x00-\x20]*(text\/html|image\/svg))/', $scheme);
    }

    /**
     * Filter untrusted HTML and make sure it can't break out of an attribute it is placed in:
     * attribute values are written again with escaped quotes and quotes in text
     * that look like the start of an attribute are encoded.
     *
     * @param string $value
     *
     * @return string
     */
    protected function sanitizeUntrustedHtml($value)
    {
        $value = wp_kses_post($value);
        // Comments are removed, except dynamic field markers which are written again from their checked data.
        $value = preg_replace_callback(
            '/<!--.*?(-->|$)/s',
            function ($matches) {
                return $this->sanitizeDynamicFieldComment($matches[0]);
            },
            $value
        );

        return $this->writeHtml($value, true);
    }

    /**
     * Write HTML the way untrusted HTML is written after filtering, without removing anything:
     * quotes in text as entities, all attributes double-quoted with escaped values, any URL scheme kept.
     * Used to tell if filtering removed something or only changed how the HTML is written.
     *
     * @param string $value
     *
     * @return string
     */
    public function rewriteHtml($value)
    {
        return $this->writeHtml($value, false);
    }

    /**
     * @param string $value
     * @param bool $filter Remove reserved attributes and unsafe URL schemes.
     *
     * @return string
     */
    protected function writeHtml($value, $filter)
    {
        $parts = preg_split('/(<[^>]*>)/', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                // Text: quotes as entities show the same.
                $parts[ $index ] = str_replace(['"', "'", '`'], ['&quot;', '&#039;', '&#096;'], $part);
            } else {
                // Tag: attribute values with escaped quotes.
                $parts[ $index ] = $this->escapeTagAttributes($part, $filter);
            }
        }

        return implode('', $parts);
    }

    /**
     * Keep a dynamic field block marker (`<!-- wp:vcv-gutenberg-blocks/dynamic-field-block {...} -->`),
     * with its attributes sanitized and encoded so they can't close an attribute or the comment.
     * Any other comment is removed.
     *
     * @param string $comment
     *
     * @return string
     */
    protected function sanitizeDynamicFieldComment($comment)
    {
        $pattern = '/^<!--\s+(\/?)wp:vcv-gutenberg-blocks\/dynamic-field-block\s+(?:(\{.*\})\s+)?(\/?)-->$/s';
        if (!preg_match($pattern, $comment, $matches)) {
            return '';
        }
        $attributes = '';
        if (!empty($matches[2])) {
            $decoded = json_decode($matches[2], true);
            if (!is_array($decoded) || !$this->hasPlainKeys($decoded)) {
                return '';
            }
            // Written like the editor writes it (JSON.stringify), with HTML-relevant characters escaped.
            $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
            $flags = $flags | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
            $json = wp_json_encode($this->sanitizeUntrustedElements($decoded), $flags);
            if (!$json) {
                return '';
            }
            // "=" only appears inside JSON strings, escaped it reads the same.
            $attributes = str_replace('=', '\u003d', $json) . ' ';
        }

        return '<!-- ' . $matches[1] . 'wp:vcv-gutenberg-blocks/dynamic-field-block ' . $attributes . $matches[3] . '-->';
    }

    /**
     * Check that all keys of dynamic field data are plain names.
     *
     * @param array $data
     *
     * @return bool
     */
    protected function hasPlainKeys($data)
    {
        foreach ($data as $key => $item) {
            if (!is_int($key) && !preg_match('/^[A-Za-z0-9_-]+$/', $key)) {
                return false;
            }
            if (is_array($item) && !$this->hasPlainKeys($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Write the attributes of a tag again, each value in double quotes with escaped quotes.
     *
     * @param string $tag
     * @param bool $filter Remove reserved attributes and unsafe URL schemes.
     *
     * @return string
     */
    protected function escapeTagAttributes($tag, $filter = true)
    {
        if (!preg_match('/^<([a-zA-Z][^\s\/>]*)(.*?)(\/?)>$/s', $tag, $matches)) {
            return $tag;
        }
        $attributes = '';
        $protocols = wp_allowed_protocols();
        if (!$filter) {
            // Keep every scheme used in the tag, so a changed URL is noticed when comparing.
            // Browsers ignore tabs and new lines in URL schemes.
            $decodedAttributes = str_replace(
                ["\t", "\n", "\r"],
                '',
                html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')
            );
            preg_match_all('/([a-z][a-z0-9+.-]*)\s*:/i', $decodedAttributes, $schemes);
            $protocols = array_merge($protocols, array_map('strtolower', $schemes[1]));
        }
        foreach (wp_kses_hair($matches[2], $protocols) as $name => $attribute) {
            // Reserved for editor helpers, the editor decodes and parses these values again.
            if ($filter && stripos($name, 'data-vcvs-') === 0) {
                continue;
            }
            if ($attribute['vless'] === 'y') {
                $attributes .= ' ' . $name;
            } else {
                // "=" as an entity, so the value can't add attributes if the HTML is placed in an attribute.
                $attributes .= ' ' . $name . '="' . str_replace('=', '&#61;', esc_attr($attribute['value'])) . '"';
            }
        }

        return '<' . $matches[1] . $attributes . ($matches[3] ? ' /' : '') . '>';
    }

    /**
     * @param int|string $userId
     *
     * @return bool
     */
    protected function userIdCanUnfilteredHtml($userId)
    {
        $user = get_userdata((int)$userId);

        return $user && $user->has_cap('unfiltered_html');
    }

    public function getPrefixedCapabilities()
    {
        if (!empty(self::$prefixedCapabilities)) {
            return self::$prefixedCapabilities;
        }
        $defaultCapabilities = $this->getDefaultCapabilities();
        $prefixedCapabilities = [];
        foreach ($defaultCapabilities as $role => $parts) {
            $prefixedCapabilities[$role] = [];
            foreach ($parts as $part => $capabilities) {
                foreach ($capabilities as $capability) {
                    $prefixedCapabilities[$role][] = 'vcv_access_rules__' . $part . '_' . $capability;
                }
            }
        }

        self::$prefixedCapabilities = $prefixedCapabilities;

        return self::$prefixedCapabilities;
    }

    public function getDefaultCapabilities()
    {
        $defaultCapabilities = [
            'administrator' => [],
            'senior_editor' => [
                'post_types' => [
                    'edit_post',
                    'edit_page'
                ],
            ],
            'editor' => [
                'post_types' => [
                    'edit_post',
                    'edit_page'
                ],
            ],
            'content_manager' => [
                'post_types' => [
                    'edit_post',
                    'edit_page'
                ],
            ],
            'author' => [],
            'contributor' => [],
            'subscriber' => [],
        ];

        $defaultCapabilities = vcfilter('vcv:helper:access:role:defaultCapabilities', $defaultCapabilities);

        return $defaultCapabilities;
    }
}
