<?php

class WpWidgetsShortcodeTest extends \WP_UnitTestCase
{
    public function testRender()
    {
        $this->createPage();
        $this->assertEquals(1, did_action('init'));
        $this->assertTrue(shortcode_exists('vcv_widgets'));
        $output1 = do_shortcode(
            '[vcv_widgets args=' . rawurlencode(
                json_encode(['before_widget' => '', 'before_title' => '', 'after_title' => '', 'after_widget' => ''])
            ) . ']'
        );
        $output2 = do_shortcode(
            '[vcv_widgets args=' . rawurlencode(
                json_encode(['before_widget' => '', 'before_title' => '', 'after_title' => '', 'after_widget' => ''])
            ) . ' key=""]'
        );
        $output3 = do_shortcode(
            '[vcv_widgets args=' . rawurlencode(
                json_encode(['before_widget' => '', 'before_title' => '', 'after_title' => '', 'after_widget' => ''])
            ) . ' key="WP_Widget_Pages"]'
        );
        // Even if no key it will show some widget
        $this->assertTrue(!empty($output1), $output1);
        $this->assertTrue(!empty($output2), $output2);
        $this->assertTrue(!empty($output3), $output3);
    }

    public function testUntrustedAuthorRenderIsSanitized()
    {
        $contributor = self::factory()->user->create(['role' => 'contributor']);
        $postId = self::factory()->post->create(
            [
                'post_author' => $contributor,
                'post_content' => 'hello',
            ]
        );
        $instance = rawurlencode(json_encode(['title' => '', 'text' => '<script>var a = 1;</script>hello']));
        $args = rawurlencode(json_encode(['before_widget' => '<script>var b = 1;</script>']));

        $GLOBALS['post'] = get_post($postId);
        $output = do_shortcode('[vcv_widgets key="WP_Widget_Text" instance="' . $instance . '" args="' . $args . '"]');
        $customHtml = do_shortcode(
            '[vcv_widgets key="WP_Widget_Custom_HTML" instance="' . $instance . '"]'
        );
        unset($GLOBALS['post']);

        $this->assertStringContainsString('hello', $output);
        $this->assertStringNotContainsString('<script>', $output);
        $this->assertEquals('', $customHtml);
    }

    public function testShortcodeStrippedOnSaveForUntrustedUser()
    {
        $contributor = self::factory()->user->create(['role' => 'contributor']);
        wp_set_current_user($contributor);
        kses_init();
        $postId = wp_insert_post(
            [
                'post_title' => 'test',
                'post_status' => 'pending',
                'post_content' => '[vcv_widgets key="WP_Widget_Pages"]',
            ]
        );
        kses_remove_filters();
        wp_set_current_user(0);

        $this->assertStringNotContainsString('vcv_widgets', get_post_field('post_content', $postId));
    }

    protected function createPage()
    {
        wp_set_current_user(1);

        $postTypeHelper = vchelper('PostType');

        $postId = $postTypeHelper->create(
            [
                'post_type' => 'page',
                'post_status' => 'publish',
                'post_content' => "hello",
            ]
        );

        $this->assertIsInt($postId);

        return $postId;
    }
}
