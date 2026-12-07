<?php

class BuilderMetaProtectionTest extends WP_UnitTestCase
{
    public function tearDown(): void
    {
        vchelper('Request')->setData([]);
        wp_set_current_user(0);
        unset($GLOBALS['post']);
        parent::tearDown();
    }

    public function testBuilderMetaIsProtected()
    {
        foreach (
            [
                'vcv-pageContent',
                'vcv-settingsLocalJs',
                'vcv-settingsLocalJsHead',
                'vcv-settingsLocalJsFooter',
                'vcv-globalElementsCssData',
                'vcvSettingsSourceCustomCss',
                'vcvSourceCss',
                'vcvEditorTemplateElements',
            ] as $metaKey
        ) {
            $this->assertTrue(is_protected_meta($metaKey, 'post'), $metaKey);
        }
        $this->assertFalse(is_protected_meta('my_custom_field', 'post'));
        $this->assertFalse(is_protected_meta('vcvalue', 'post'));
    }

    public function testContributorCannotWriteBuilderMetaThroughMetaApi()
    {
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        wp_set_current_user($contributorId);
        $postId = $this->factory->post->create(['post_author' => $contributorId, 'post_status' => 'pending']);

        $this->assertFalse(current_user_can('add_post_meta', $postId, 'vcv-pageContent'));
        $this->assertFalse(current_user_can('add_post_meta', $postId, 'vcv-settingsLocalJs'));
        $this->assertFalse(current_user_can('edit_post_meta', $postId, 'vcv-settingsLocalJsFooter'));
        $this->assertTrue(current_user_can('add_post_meta', $postId, 'my_custom_field'));
    }

    public function testLegacyLocalJsOfUntrustedAuthorIsNotMigrated()
    {
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        $postId = $this->factory->post->create(['post_author' => $contributorId, 'post_status' => 'pending']);
        update_post_meta($postId, 'vcv-settingsLocalJs', 'window.untrusted=1;');

        // Migration runs while an administrator views the post.
        wp_set_current_user(1);
        $this->migrate($postId);

        $this->assertEmpty(get_post_meta($postId, 'vcv-settingsLocalJs', true));
        $this->assertEmpty(get_post_meta($postId, 'vcv-settingsLocalJsFooter', true));
    }

    public function testLegacyLocalJsOfTrustedAuthorIsMigrated()
    {
        $postId = $this->factory->post->create(['post_author' => 1, 'post_status' => 'publish']);
        update_post_meta($postId, 'vcv-settingsLocalJs', 'window.trusted=1;');

        // Migration runs while a visitor views the post.
        // Another test may define VCV_AJAX_REQUEST_CALL, then the trust check needs a trusted viewer.
        wp_set_current_user(defined('VCV_AJAX_REQUEST_CALL') ? 1 : 0);
        $this->migrate($postId);

        $this->assertEmpty(get_post_meta($postId, 'vcv-settingsLocalJs', true));
        $this->assertEquals(
            '<script type="text/javascript">window.trusted=1;</script>',
            get_post_meta($postId, 'vcv-settingsLocalJsFooter', true)
        );
    }

    public function testEditorDataOfUntrustedAuthorIsSanitized()
    {
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        $postId = $this->factory->post->create(['post_author' => $contributorId, 'post_status' => 'pending']);
        update_post_meta($postId, VCV_PREFIX . 'pageContent', $this->pageContent());

        wp_set_current_user(1);
        $elements = $this->getEditorElements($postId);

        $this->assertSame('', $elements['js1']['rawJs']);
        $this->assertStringNotContainsString('<script', $elements['html1']['rawHtml']);
        $this->assertStringContainsString('<p class="x">html</p>', $elements['html1']['rawHtml']);
        $this->assertSame('<p>text</p>', $elements['text1']['output']);
    }

    public function testEditorDataOfTrustedAuthorIsUnchanged()
    {
        wp_set_current_user(1);
        $postId = $this->factory->post->create(['post_author' => 1, 'post_status' => 'publish']);
        update_post_meta($postId, VCV_PREFIX . 'pageContent', $this->pageContent());

        $result = $this->getEditorData($postId);

        $this->assertSame($this->pageContent(), $result['data']);
    }

    protected function migrate($postId)
    {
        $GLOBALS['post'] = get_post($postId);
        $method = new ReflectionMethod(\VisualComposer\Modules\Assets\JsEnqueueController::class, 'migrateSourceJs');
        $method->setAccessible(true);
        $method->invoke(vcapp(\VisualComposer\Modules\Assets\JsEnqueueController::class));
    }

    protected function pageContent()
    {
        return rawurlencode(
            wp_json_encode(
                [
                    'elements' => [
                        'js1' => ['id' => 'js1', 'tag' => 'rawJs', 'rawJs' => 'window.x=1;'],
                        'html1' => [
                            'id' => 'html1',
                            'tag' => 'rawHtml',
                            'rawHtml' => '<p class="x">html</p><script>window.y=1</script>',
                        ],
                        'text1' => ['id' => 'text1', 'tag' => 'textBlock', 'output' => '<p>text</p>'],
                    ],
                ]
            )
        );
    }

    protected function getEditorData($postId)
    {
        vchelper('Request')->setData(['vcv-source-id' => $postId]);
        vchelper('PostType')->setupPost($postId);

        return vchelper('Filters')->fire('vcv:ajax:getData:adminNonce', '', ['sourceId' => $postId]);
    }

    protected function getEditorElements($postId)
    {
        $result = $this->getEditorData($postId);
        $decoded = json_decode(rawurldecode($result['data']), true);

        return $decoded['elements'];
    }
}
