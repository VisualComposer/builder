<?php

namespace VisualComposer\Helpers;

if (!defined('ABSPATH')) {
    header('Status: 403 Forbidden');
    header('HTTP/1.1 403 Forbidden');
    exit;
}

use VisualComposer\Framework\Illuminate\Support\Helper;

/**
 * Class Nonce.
 */
class Nonce implements Helper
{
    /**
     * @return mixed
     */
    public function user()
    {
        return wp_create_nonce('vcv:nonce');
    }

    /**
     * @return mixed
     */
    public function admin()
    {
        return vchelper('AccessCurrentUser')->wpAll('edit_posts')->get() ? wp_create_nonce('vcv:nonce:admin') : false;
    }

    /**
     * @param $nonce
     *
     * @return bool
     */
    public function verifyUser($nonce)
    {
        return !empty($nonce) && wp_verify_nonce($nonce, 'vcv:nonce');
    }

    /**
     * @param $nonce
     *
     * @return bool
     */
    public function verifyAdmin($nonce)
    {
        // TODO: Use exact post type cap (if there is any)
        return !empty($nonce) && vchelper('AccessCurrentUser')->wpAll('edit_posts')->get()
            && wp_verify_nonce(
                $nonce,
                'vcv:nonce:admin'
            );
    }

    /**
     * Create nonce for pageEditable url.
     * The nonce is bound to the current user session and to the post being edited.
     *
     * @param int|null $sourceId
     *
     * @return string|false
     */
    public function pageEditable($sourceId = null)
    {
        $sourceId = (int)$sourceId;
        if (!$sourceId || !vchelper('AccessCurrentUser')->wpAll(['edit_post', $sourceId])->get()) {
            return false;
        }

        return wp_create_nonce('vcv:pageEditable:' . $sourceId);
    }

    /**
     * Verify pageEditable nonce for the given post.
     *
     * @param string $nonce
     * @param int|null $sourceId
     *
     * @return bool
     */
    public function verifyPageEditable($nonce, $sourceId = null)
    {
        $sourceId = (int)$sourceId;
        if (empty($nonce) || !is_string($nonce) || !$sourceId) {
            return false;
        }

        return (bool)wp_verify_nonce($nonce, 'vcv:pageEditable:' . $sourceId);
    }
}
