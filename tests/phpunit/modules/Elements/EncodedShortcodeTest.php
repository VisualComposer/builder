<?php

namespace Tests\PhpUnit\Modules\Elements;

class EncodedShortcodeTest extends \WP_UnitTestCase
{
    public function testRender()
    {
        $content = 'test encoded shortcode';
        $encoded = rawurlencode(base64_encode($content));

        $this->assertEquals($content, do_shortcode('[vcv_encoded_shortcode]' . $encoded . '[/vcv_encoded_shortcode]'));
    }

    public function testRenderSanitizedForUntrustedContent()
    {
        $html = '<p id="encoded">text</p><script>var a = 1;</script>';
        $shortcode = '[vcv_encoded_shortcode]' . rawurlencode(base64_encode($html)) . '[/vcv_encoded_shortcode]';
        $admin = self::factory()->user->create(['role' => 'administrator']);
        $contributor = self::factory()->user->create(['role' => 'contributor']);
        wp_set_current_user($admin);

        // Trusted author and last editor: output unchanged.
        $trustedPost = self::factory()->post->create(['post_author' => $admin]);
        update_post_meta($trustedPost, '_edit_last', $admin);
        $GLOBALS['post'] = get_post($trustedPost);
        $this->assertEquals($html, do_shortcode($shortcode));

        // Untrusted author.
        $untrustedPost = self::factory()->post->create(['post_author' => $contributor]);
        $GLOBALS['post'] = get_post($untrustedPost);
        $output = do_shortcode($shortcode);
        $this->assertStringContainsString('<p id="encoded">text</p>', $output);
        $this->assertStringNotContainsString('<script>', $output);

        // Trusted author, untrusted last editor.
        update_post_meta($trustedPost, '_edit_last', $contributor);
        $GLOBALS['post'] = get_post($trustedPost);
        $this->assertStringNotContainsString('<script>', do_shortcode($shortcode));

        unset($GLOBALS['post']);
        wp_set_current_user(0);
    }

    public function testShortcodeStrippedOnSaveForUntrustedUser()
    {
        $contributor = self::factory()->user->create(['role' => 'contributor']);
        wp_set_current_user($contributor);
        kses_init();
        $content = '[vcv_encoded_shortcode]' . rawurlencode(base64_encode('text')) . '[/vcv_encoded_shortcode]';
        $postId = wp_insert_post(['post_title' => 'test', 'post_status' => 'pending', 'post_content' => $content]);
        $attachmentId = wp_insert_attachment(['post_title' => 'file', 'post_content' => $content, 'post_mime_type' => 'image/jpeg']);
        kses_remove_filters();
        wp_set_current_user(0);

        $this->assertStringNotContainsString('vcv_encoded_shortcode', get_post_field('post_content', $postId));
        $this->assertStringNotContainsString('vcv_encoded_shortcode', get_post_field('post_content', $attachmentId));
    }
}
