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
        wp_set_current_user(0);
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
        $this->assertStringNotContainsString('onerror', $elements['text2']['output']);
        $this->assertSame('', $elements['link1']['link']['url']);
        $this->assertStringNotContainsString('resolve(', $elements['button1']['color']);
        $this->assertSame('', $elements['hero1']['button']['rawJs']);
        $this->assertSame('JavaScript tutorial', $elements['hero1']['title']);
        $this->assertSame('', $elements['link2']['link']['url']);
    }

    public function testUntrustedUrlCannotBreakOutOfAttribute()
    {
        $helper = vchelper('AccessUserCapabilities');
        $value = $helper->sanitizeUntrustedElements(
            ['image' => 'https://example.test/x" onmouseover="window.z=1', 'title' => 'x" onclick="window.z=1']
        );
        $this->assertStringNotContainsString('"', $value['image']);
        $this->assertStringNotContainsString('"', $value['title']);
        $this->assertSame('He said "hi"', $helper->sanitizeUntrustedElements('He said "hi"'));
        // A tag that isn't a string can't keep Raw JS code.
        $element = $helper->sanitizeUntrustedElements(['tag' => ['rawJs'], 'rawJs' => 'window.z=1;']);
        $this->assertSame('', $element['rawJs']);
        // Shortcodes that output code are removed from untrusted data, URL placeholders are kept.
        $this->assertSame(
            '<p>a PHNjcmlwdD4= b</p>',
            $helper->sanitizeUntrustedElements('<p>a [vcv_encoded_shortcode]PHNjcmlwdD4=[/vcv_encoded_shortcode] b</p>')
        );
        $this->assertFalse($helper->hasCodeShortcode($helper->sanitizeUntrustedElements('[vcvSingleImage src="x" onerror="y"]')));
        $this->assertFalse($helper->hasCodeShortcode($helper->sanitizeUntrustedElements('&#91vcv_widgets key="x"&#93;')));
        $this->assertTrue($helper->hasCodeShortcode('[vcv_widgets=ignored key=WP_Widget_Text]'));
        $this->assertSame('a b', $helper->sanitizeUntrustedElements('a [vcv_widgets=ignored key=WP_Widget_Text]b'));
        $this->assertSame('[vcvUploadUrl]/a.jpg', $helper->sanitizeUntrustedElements('[vcvUploadUrl]/a.jpg'));
        // Shortcodes created by removing quotes are removed too.
        foreach (
            [
                '[vcv_enco&quot;ded_shortcode]PHNjcmlwdD4=[/vcv_enco&quot;ded_shortcode]',
                '<p>[vcv_enco"ded_shortcode]PHNjcmlwdD4=[/vcv_enco"ded_shortcode]</p>',
            ] as $value
        ) {
            $this->assertFalse($helper->hasCodeShortcode($helper->sanitizeUntrustedElements($value)), $value);
        }
        // Dynamic field markers keep non-ASCII characters and slashes like the editor writes them.
        $marker = '<!-- wp:vcv-gutenberg-blocks/dynamic-field-block {"value":"Título","url":"a/b"} -->T'
            . '<!-- /wp:vcv-gutenberg-blocks/dynamic-field-block -->';
        $this->assertSame($marker, $helper->sanitizeUntrustedElements($marker));
        // Custom data attributes keep their quotes, handlers and script URLs are removed.
        $element = $helper->sanitizeUntrustedElements(
            ['tag' => 'textBlock', 'extraDataAttributes' => 'data-a="1" onclick="window.z=1" href="javascript:x" data-b="2"']
        );
        $this->assertSame('data-a="1" data-b="2"', $element['extraDataAttributes']);
        // Names are checked the way the editor normalizes them.
        $element = $helper->sanitizeUntrustedElements(
            ['tag' => 'textBlock', 'extraDataAttributes' => 'is="x-probe" on.mouseover="window.z=1" O_N-click="x" data-c="3"']
        );
        $this->assertSame('data-c="3"', $element['extraDataAttributes']);
        // Raw JS is found by the sanitized tag.
        $element = $helper->sanitizeUntrustedElements(['tag' => 'raw&#34;Js', 'rawJs' => 'window.z=1;']);
        $this->assertSame('rawJs', $element['tag']);
        $this->assertSame('', $element['rawJs']);
        // Checks run on the final value.
        $this->assertStringNotContainsString('resolve(', $helper->sanitizeUntrustedElements('res&quot;olve(window.z=1)'));
        $this->assertSame('', $helper->sanitizeUntrustedElements('java&#34;script:window.z=1'));
        // Text that only mentions resolve( is kept.
        $this->assertSame(
            '<p>Call resolve&#40;value) to finish.</p>',
            $helper->sanitizeUntrustedElements('<p>Call resolve(value) to finish.</p>')
        );
        // Dynamic field markers are kept with checked attributes, other comments are removed.
        $dynamic = '<!-- wp:vcv-gutenberg-blocks/dynamic-field-block {"type":"string","value":"post_title"} -->'
            . 'Title<!-- /wp:vcv-gutenberg-blocks/dynamic-field-block -->';
        $this->assertSame($dynamic, $helper->sanitizeUntrustedElements($dynamic));
        foreach (
            [
                '<!-- wp:vcv-gutenberg-blocks/dynamic-field-block {"value":"\\" onmouseover=x a=\\""} -->T',
                '<!-- wp:vcv-gutenberg-blocks/dynamic-field-block {"value":"--><img src=x onerror=x>"} -->T',
            ] as $crafted
        ) {
            $sanitized = $helper->sanitizeUntrustedElements($crafted);
            preg_match('/^<!-- wp:vcv-gutenberg-blocks\/dynamic-field-block (.*?) -->T/', $sanitized, $matches);
            $this->assertNotEmpty($matches, $crafted);
            // No "=", "<" or ">" in the marker data, so it can't add attributes or close the comment.
            $this->assertSame(0, preg_match('/[=<>]/', $matches[1]), $crafted);
        }
        $this->assertSame('T', $helper->sanitizeUntrustedElements('<!-- wp:vcv-gutenberg-blocks/dynamic-field-block x -->T'));
        // Keys must be plain names, otherwise the marker with its data is removed.
        $sanitized = $helper->sanitizeUntrustedElements(
            '<!-- wp:vcv-gutenberg-blocks/dynamic-field-block {"\\u003c\\u002fx\\u003e onerror":"x"} -->T'
        );
        $this->assertStringNotContainsString('onerror', $sanitized);
        $this->assertStringNotContainsString('{', $sanitized);
        $sanitized = $helper->sanitizeUntrustedElements('<!-- wp:vcv-gutenberg-blocks/dynamic-field-block {"a b=1":"x"} -->T');
        $this->assertStringNotContainsString('b=1', $sanitized);
        $this->assertStringNotContainsString('{', $sanitized);
        $this->assertSame('<p>x</p>', $helper->sanitizeUntrustedElements('<!-- note --><p>x</p>'));
        // Editor helper data attributes are removed.
        $this->assertStringNotContainsString(
            'data-vcvs-html',
            $helper->sanitizeUntrustedElements('<div class="vcvhelper" data-vcvs-html="&lt;img src=x onerror=window.z=1&gt;"></div>')
        );
        foreach (
            [
                'img.png" data-q="1"<b>x</b>',
                "<b title='a\" data-q=1'>t</b>",
                'x"data-q="1',
                'x"/data-q="1',
                "https://youtu.be/abc'data-q='1",
                'x" a q=1',
                'x"/a/q=1',
                'x" a q=1<b>t</b>',
                '<!-- " q=1 --><b>t</b>',
                'x&#34; a=1',
                "<b title='a\" a q=1'>t</b>",
                '<b title=" a q=1">t</b>',
                '<b class=" a q=1">t</b>',
                'x&quot a q=1',
                '//x&#34;/a/q=1',
            ] as $breakout
        ) {
            $sanitized = $helper->sanitizeUntrustedElements($breakout);
            // No raw quote outside of tag attribute values.
            $this->assertSame(0, preg_match('/["\'][^=]*=/', strip_tags($sanitized)), $breakout);
            $this->assertStringNotContainsString('" data-q', $sanitized, $breakout);
            // No raw quote followed by a new attribute with a value, also inside tags.
            $this->assertSame(0, preg_match('/["\'][^"\'<>]*\s[a-z-]+=/i', $sanitized), $breakout);
        }
        // HTML keeps its markup, quotes in text are written as entities.
        $this->assertSame(
            '<p class="a" id="b">Hello &amp; &quot;friends&quot;</p>',
            $helper->sanitizeUntrustedElements('<p class="a" id="b">Hello &amp; "friends"</p>')
        );
        $this->assertSame('https://example.test/a.jpg', $helper->sanitizeUntrustedElements('https://example.test/a.jpg'));
    }

    public function testRestoringUntrustedRevisionKeepsItSanitized()
    {
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        $postId = $this->factory->post->create(['post_author' => 1]);
        update_post_meta($postId, '_edit_last', 1);
        $revisionId = $this->factory->post->create(
            ['post_type' => 'revision', 'post_parent' => $postId, 'post_status' => 'inherit', 'post_author' => $contributorId]
        );
        update_metadata('post', $revisionId, VCV_PREFIX . 'pageContent', $this->pageContent());

        $method = new ReflectionMethod(\VisualComposer\Modules\Editors\DataAjax\RevisionController::class, 'restoreRevision');
        $method->setAccessible(true);
        $method->invoke(vcapp(\VisualComposer\Modules\Editors\DataAjax\RevisionController::class), $postId, $revisionId);

        $stored = get_post_meta($postId, VCV_PREFIX . 'pageContent', true);
        $elements = json_decode(rawurldecode($stored), true)['elements'];
        $this->assertSame('', $elements['js1']['rawJs']);
    }

    public function testTemplateSaveRequiresUnfilteredHtml()
    {
        $userId = $this->factory->user->create(['role' => 'author']);
        get_role('author')->add_cap('vcv_access_rules__editor_content_user_templates_management');
        wp_set_current_user($userId);
        $controller = vcapp(\VisualComposer\Modules\Editors\Templates\Controller::class);
        $method = new ReflectionMethod($controller, 'call');
        $method->setAccessible(true);
        $result = $method->invoke($controller, 'create', ['type' => 'custom']);
        get_role('author')->remove_cap('vcv_access_rules__editor_content_user_templates_management');

        $this->assertFalse($result);
    }

    public function testUntrustedTemplateElementsAreSanitized()
    {
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        $templateId = $this->factory->post->create(
            ['post_type' => 'vcv_templates', 'post_author' => $contributorId, 'post_status' => 'publish']
        );
        $method = new ReflectionMethod(\VisualComposer\Helpers\EditorTemplates::class, 'getTemplateElements');
        $method->setAccessible(true);

        wp_set_current_user(1);
        $elements = $method->invoke(vchelper('EditorTemplates'), $this->pageContent(), get_post($templateId));
        $this->assertSame('', $elements['js1']['rawJs']);

        // Saved through the editor by a trusted user.
        update_post_meta($templateId, VCV_PREFIX . 'pageContent', $this->pageContent());
        vchelper('AccessUserCapabilities')->markPageContentTrusted($templateId);
        $elements = $method->invoke(vchelper('EditorTemplates'), $this->pageContent(), get_post($templateId));
        $this->assertSame('window.x=1;', $elements['js1']['rawJs']);
    }

    public function testEditorDataSavedByTrustedUserIsUnchanged()
    {
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        $postId = $this->factory->post->create(['post_author' => $contributorId, 'post_status' => 'pending']);
        update_post_meta($postId, VCV_PREFIX . 'pageContent', $this->pageContent());

        // Saved through the editor by an administrator.
        wp_set_current_user(1);
        vchelper('AccessUserCapabilities')->markPageContentTrusted($postId);
        $result = $this->getEditorData($postId);
        $this->assertSame($this->pageContent(), $result['data']);

        // Changed afterwards by something else.
        update_post_meta($postId, VCV_PREFIX . 'pageContent', $this->pageContent('window.z=1;'));
        $elements = $this->getEditorElements($postId);
        $this->assertSame('', $elements['js1']['rawJs']);
    }

    public function testRevisionMetaIsNotSavedForUntrustedUser()
    {
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        $postId = $this->factory->post->create(['post_author' => $contributorId, 'post_status' => 'draft']);
        $revisionId = $this->factory->post->create(
            ['post_type' => 'revision', 'post_parent' => $postId, 'post_status' => 'inherit', 'post_author' => $contributorId]
        );
        $method = new ReflectionMethod(\VisualComposer\Modules\Editors\DataAjax\RevisionController::class, 'updateRevisionMeta');
        $method->setAccessible(true);
        vchelper('Request')->setData(['vcv-data' => $this->pageContent()]);

        wp_set_current_user($contributorId);
        $method->invoke(vcapp(\VisualComposer\Modules\Editors\DataAjax\RevisionController::class), $revisionId);
        $this->assertEmpty(get_metadata('post', $revisionId, VCV_PREFIX . 'pageContent', true));

        wp_set_current_user(1);
        $method->invoke(vcapp(\VisualComposer\Modules\Editors\DataAjax\RevisionController::class), $revisionId);
        $this->assertSame($this->pageContent(), get_metadata('post', $revisionId, VCV_PREFIX . 'pageContent', true));
        $this->assertTrue(vchelper('AccessUserCapabilities')->isPageContentTrusted($revisionId));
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

    protected function pageContent($rawJs = 'window.x=1;')
    {
        return rawurlencode(
            wp_json_encode(
                [
                    'elements' => [
                        'js1' => ['id' => 'js1', 'tag' => 'rawJs', 'rawJs' => $rawJs],
                        'html1' => [
                            'id' => 'html1',
                            'tag' => 'rawHtml',
                            'rawHtml' => '<p class="x">html</p><script>window.y=1</script>',
                        ],
                        'text1' => ['id' => 'text1', 'tag' => 'textBlock', 'output' => '<p>text</p>'],
                        'text2' => [
                            'id' => 'text2',
                            'tag' => 'textBlock',
                            'output' => '<p>img<img src="x" onerror="window.z=1"></p>',
                        ],
                        'button1' => ['id' => 'button1', 'tag' => 'basicButton', 'color' => 'resolve(window.z=1)'],
                        'hero1' => [
                            'id' => 'hero1',
                            'tag' => 'heroSection',
                            'button' => ['tag' => 'rawJs', 'rawJs' => 'window.nested=1;'],
                            'title' => 'JavaScript tutorial',
                        ],
                        'link2' => ['id' => 'link2', 'tag' => 'basicButton', 'link' => ['url' => str_repeat(' ', 80) . 'javascript:window.z=1']],
                        'link1' => [
                            'id' => 'link1',
                            'tag' => 'basicButton',
                            'link' => ['url' => "java\tscript:window.z=1", 'title' => ''],
                        ],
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
