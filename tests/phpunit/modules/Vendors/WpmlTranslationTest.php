<?php

class WpmlTranslationTest extends WP_UnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        // Registered by the controller only when WPML is active.
        vchelper('Filters')->listen(
            'vcv:helpers:localizations:i18n:element:attributes:rawHtml',
            function ($attributes) {
                $attributes[] = 'rawHtml';

                return array_unique($attributes);
            }
        );
    }

    protected function call($method, array $args)
    {
        $reflection = new ReflectionMethod(\VisualComposer\Modules\Vendors\Plugins\WpmlController::class, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs(vcapp(\VisualComposer\Modules\Vendors\Plugins\WpmlController::class), $args);
    }

    protected function field($path, $value)
    {
        $field = new stdClass();
        // @codingStandardsIgnoreStart
        $field->field_type = 'field-vcv-pageContentField--' . $path . '-0';
        $field->field_finished = 1;
        $field->field_data_translated = base64_encode($value);
        // @codingStandardsIgnoreEnd

        return $field;
    }

    protected function pageContent()
    {
        return [
            'elements' => [
                'h1' => ['id' => 'h1', 'tag' => 'rawHtml', 'rawHtml' => '<p>Hello</p><script>window.original=1</script>'],
                'h2' => ['id' => 'h2', 'tag' => 'rawHtml', 'rawHtml' => '<p class="a">Hello &amp; welcome</p>'],
                't1' => ['id' => 't1', 'tag' => 'textBlock', 'output' => '<p>Text</p>'],
                'j1' => ['id' => 'j1', 'tag' => 'rawJs', 'rawJs' => 'window.original=1;'],
            ],
        ];
    }

    public function testRawHtmlIsTranslatable()
    {
        $attributes = $this->call('addRawHtmlTranslatableAttribute', [['output', 'title']]);
        $this->assertContains('rawHtml', $attributes);
        $this->assertContains('output', $attributes);
        $this->assertCount(3, $this->call('addRawHtmlTranslatableAttribute', [$attributes]));
    }

    public function testUntrustedTranslatorCannotAddScripts()
    {
        $elements = [
            $this->field('h1.rawHtml', '<p>Hola</p><script>window.original=1</script>'),
            $this->field('h2.rawHtml', '<p class="a">Hola &amp; bienvenidos</p>'),
            $this->field('t1.output', '<p>Texto<img src="x" onerror="window.z=1"></p>'),
        ];
        $result = $this->call('insertTranslatedElementsToVcvPageContent', [$this->pageContent(), $elements, false]);

        // Unsafe translations keep the original value.
        $this->assertSame('<p>Hello</p><script>window.original=1</script>', $result['elements']['h1']['rawHtml']);
        $this->assertSame('<p>Text</p>', $result['elements']['t1']['output']);
        // Safe translation is used.
        $this->assertSame('<p class="a">Hola &amp; bienvenidos</p>', $result['elements']['h2']['rawHtml']);
    }

    public function testOnlyTranslatableAttributesCanBeChanged()
    {
        $elements = [
            $this->field('j1.rawJs', 'window.z=1;'),
            $this->field('j1.tag', 'rawHtml'),
            $this->field('h2.rawHtml.x', 'y'),
            $this->field('n1.output', '<p>new</p>'),
        ];
        foreach ([false, true] as $isTrustedTranslator) {
            $result = $this->call(
                'insertTranslatedElementsToVcvPageContent',
                [$this->pageContent(), $elements, $isTrustedTranslator]
            );
            $this->assertSame($this->pageContent()['elements'], $result['elements']);
        }
    }

    public function testImageAltAndCaptionAreSentToTranslation()
    {
        $pageContent = [
            'elements' => [
                'i1' => [
                    'id' => 'i1',
                    'tag' => 'singleImage',
                    'image' => [
                        'urls' => [
                            ['id' => 5, 'full' => 'https://example.test/a.jpg', 'alt' => 'Office', 'caption' => 'Madrid', 'title' => 'T'],
                        ],
                    ],
                ],
            ],
        ];
        $paths = $this->call('getTranslatablePaths', [$pageContent]);
        $this->assertArrayHasKey('elements.i1.image.urls.0.alt', $paths);
        $this->assertArrayHasKey('elements.i1.image.urls.0.caption', $paths);
        $this->assertArrayHasKey('elements.i1.image.urls.0.title', $paths);
        $this->assertArrayNotHasKey('elements.i1.image.urls.0.full', $paths);
    }

    public function testImageTextMustBePlainText()
    {
        $pageContent = [
            'elements' => [
                'i1' => [
                    'id' => 'i1',
                    'tag' => 'singleImage',
                    'image' => ['urls' => [['id' => 5, 'full' => 'a.jpg', 'alt' => 'Office', 'caption' => 'Madrid']]],
                ],
            ],
        ];
        $elements = [
            $this->field('i1.image.urls.0.alt', '<b title=" onerror=window.z=1 x=">Hola</b>'),
            $this->field('i1.image.urls.0.caption', 'Madrid, Espa&ntilde;a'),
        ];
        $result = $this->call('insertTranslatedElementsToVcvPageContent', [$pageContent, $elements, false]);
        $this->assertSame('Office', $result['elements']['i1']['image']['urls'][0]['alt']);
        $this->assertSame('Madrid, España', $result['elements']['i1']['image']['urls'][0]['caption']);
        $result = $this->call(
            'insertTranslatedElementsToVcvPageContent',
            [$pageContent, [$this->field('i1.image.urls.0.alt', "L'oficina")], false]
        );
        $this->assertSame("L'oficina", $result['elements']['i1']['image']['urls'][0]['alt']);
        foreach (['Oficina &quot;x&quot;', 'Oficina &#34 x', 'Oficina <i>x</i>'] as $alt) {
            $result = $this->call(
                'insertTranslatedElementsToVcvPageContent',
                [$pageContent, [$this->field('i1.image.urls.0.alt', $alt)], false]
            );
            $this->assertSame('Office', $result['elements']['i1']['image']['urls'][0]['alt'], $alt);
        }
    }

    public function testDirectImageObjectTextMustBePlainText()
    {
        $pageContent = [
            'elements' => [
                'i1' => ['id' => 'i1', 'tag' => 'singleImage', 'image' => ['id' => 5, 'full' => 'a.jpg', 'alt' => 'Office', 'title' => 'T']],
                'i2' => ['id' => 'i2', 'tag' => 'singleImage', 'image' => [['id' => 6, 'full' => 'b.jpg', 'alt' => 'Desk']]],
            ],
        ];
        $elements = [
            $this->field('i1.image.alt', 'Dijo "hola"'),
            $this->field('i1.image.title', 'Dijo "hola"'),
            $this->field('i2.image.0.alt', 'Dijo "hola"'),
        ];
        $result = $this->call('insertTranslatedElementsToVcvPageContent', [$pageContent, $elements, false]);
        $this->assertSame('Office', $result['elements']['i1']['image']['alt']);
        $this->assertSame('T', $result['elements']['i1']['image']['title']);
        $this->assertSame('Desk', $result['elements']['i2']['image'][0]['alt']);
    }

    public function testLinkTitleIsNotImageText()
    {
        $pageContent = [
            'elements' => [
                'b1' => ['id' => 'b1', 'tag' => 'basicButton', 'buttonUrl' => ['url' => 'https://example.test', 'title' => 'Go']],
            ],
        ];
        $result = $this->call(
            'insertTranslatedElementsToVcvPageContent',
            [$pageContent, [$this->field('b1.buttonUrl.title', 'Dijo "hola"')], false]
        );
        $this->assertSame('Dijo "hola"', $result['elements']['b1']['buttonUrl']['title']);
    }

    public function testRawJsIsNotSentToTranslation()
    {
        $paths = $this->call('getTranslatablePaths', [$this->pageContent()]);
        $this->assertArrayHasKey('elements.h1.rawHtml', $paths);
        $this->assertArrayHasKey('elements.t1.output', $paths);
        $this->assertArrayNotHasKey('elements.j1.rawJs', $paths);
    }

    public function testTranslatedPostTrust()
    {
        $original = $this->factory->post->create(['post_author' => 1]);
        $translated = $this->factory->post->create(['post_author' => 1]);
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        update_post_meta($original, VCV_PREFIX . 'pageContent', rawurlencode(wp_json_encode($this->pageContent())));
        vchelper('AccessUserCapabilities')->markPageContentTrusted($original);

        $job = new stdClass();
        // @codingStandardsIgnoreStart
        $job->original_doc_id = $original;
        $job->translator_id = $contributorId;
        $nameField = new stdClass();
        $nameField->field_type = 'field-vcv-pageContent-0-name';
        $nameField->field_finished = 1;
        // @codingStandardsIgnoreEnd
        $job->elements = [$nameField, $this->field('h2.rawHtml', '<p class="a">Hola</p>')];

        wp_set_current_user($contributorId);
        $this->call('completeTranslationJobSaving', [$translated, [], $job]);
        $stored = get_post_meta($translated, VCV_PREFIX . 'pageContent', true);
        $decoded = json_decode(rawurldecode($stored), true);

        // Original Raw JS is kept, the safe translation is used and the result is trusted like the original.
        $this->assertSame('window.original=1;', $decoded['elements']['j1']['rawJs']);
        $this->assertSame('<p class="a">Hola</p>', $decoded['elements']['h2']['rawHtml']);
        $this->assertTrue(vchelper('AccessUserCapabilities')->hasTrustedPageContentMark($translated, $stored));
    }

    public function testFormattingOnlyChangesKeepTheTranslation()
    {
        $elements = [
            $this->field('h2.rawHtml', "<p class='a'>Hola</p>"),
            $this->field('t1.output', '<br/>Hola'),
        ];
        $result = $this->call('insertTranslatedElementsToVcvPageContent', [$this->pageContent(), $elements, false]);

        $this->assertSame('<p class="a">Hola</p>', $result['elements']['h2']['rawHtml']);
        $this->assertSame('<br />Hola', $result['elements']['t1']['output']);

        // Inline style formatting changes keep the translation, removed declarations keep the original.
        $elements = [
            $this->field('h2.rawHtml', '<p style="color: red;">Hola</p>'),
            $this->field('t1.output', '<p style="color: red; behavior: url(x)">Hola</p>'),
        ];
        $result = $this->call('insertTranslatedElementsToVcvPageContent', [$this->pageContent(), $elements, false]);
        $this->assertStringContainsString('Hola', $result['elements']['h2']['rawHtml']);
        $this->assertSame($this->pageContent()['elements']['t1']['output'], $result['elements']['t1']['output']);

        // Removed attributes, changed URL schemes and plugin shortcodes keep the original.
        foreach (
            [
                '<div data-vcvs-html="content">Hola</div>',
                '<a href="javascript:window.z=1">Hola</a>',
                '<a href="custom:target">Hola</a>',
                '<a href="custom&#58;target">Hola</a>',
                '[vcv_encoded_shortcode]PHNjcmlwdD53aW5kb3cuej0xPC9zY3JpcHQ+[/vcv_encoded_shortcode]',
                '<p>Hola [vcv_widgets key="x"]</p>',
                '&#91;vcv_encoded_shortcode&#93;PHNjcmlwdD4=&#91;/vcv_encoded_shortcode&#93;',
                '<p>&lsqb;&#x76;cv_widgets key="x"&rsqb;</p>',
                '&amp;#91;vcv_encoded_shortcode]x',
                '&amp;#91vcv_encoded_shortcode]x',
                '&#x5bvcv_widgets]',
                '<p>[vcvSingleImage class="x" src="/missing.jpg" onerror="window.z=1"]</p>',
                '<a href="jav&#x09;ascript:window.z=1">Hola</a>',
                "<a href=\"jav\tascript:window.z=1\">Hola</a>",
            ] as $translation
        ) {
            $elements = [$this->field('h2.rawHtml', $translation), $this->field('t1.output', $translation)];
            $result = $this->call('insertTranslatedElementsToVcvPageContent', [$this->pageContent(), $elements, false]);
            $this->assertSame($this->pageContent()['elements']['h2']['rawHtml'], $result['elements']['h2']['rawHtml'], $translation);
            $this->assertSame($this->pageContent()['elements']['t1']['output'], $result['elements']['t1']['output'], $translation);
        }
    }

    public function testTranslatorTrustBranches()
    {
        $adminId = $this->factory->user->create(['role' => 'administrator']);
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        if (is_multisite()) {
            grant_super_admin($adminId);
        }
        $script = '<p>Hola</p><script>window.translated=1</script>';
        $cases = [
            'privileged translator completes' => [$adminId, $adminId, true],
            'other unprivileged user completes' => [$adminId, $contributorId, false],
            'completed without a user' => [$adminId, 0, true],
            'missing translator' => [null, $adminId, false],
            'unprivileged translator' => [$contributorId, $contributorId, false],
        ];
        foreach ($cases as $name => list($translatorId, $currentUserId, $isTrusted)) {
            $original = $this->factory->post->create(['post_author' => $adminId]);
            $translated = $this->factory->post->create(['post_author' => $adminId]);
            update_post_meta($original, VCV_PREFIX . 'pageContent', rawurlencode(wp_json_encode($this->pageContent())));
            vchelper('AccessUserCapabilities')->markPageContentTrusted($original);

            $job = new stdClass();
            // @codingStandardsIgnoreStart
            $job->original_doc_id = $original;
            if ($translatorId) {
                $job->translator_id = $translatorId;
            }
            $nameField = new stdClass();
            $nameField->field_type = 'field-vcv-pageContent-0-name';
            $nameField->field_finished = 1;
            // @codingStandardsIgnoreEnd
            $job->elements = [$nameField, $this->field('h1.rawHtml', $script)];

            wp_set_current_user($currentUserId);
            $this->call('completeTranslationJobSaving', [$translated, [], $job]);
            $stored = get_post_meta($translated, VCV_PREFIX . 'pageContent', true);
            $decoded = json_decode(rawurldecode($stored), true);

            $expected = $isTrusted ? $script : $this->pageContent()['elements']['h1']['rawHtml'];
            $this->assertSame($expected, $decoded['elements']['h1']['rawHtml'], $name);
            // The original is trusted, so the translation is too.
            $this->assertTrue(vchelper('AccessUserCapabilities')->hasTrustedPageContentMark($translated, $stored), $name);
        }
        wp_set_current_user(0);
    }

    public function testUntrustedSourceIsSanitizedAndTargetUnmarked()
    {
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        $original = $this->factory->post->create(['post_author' => $contributorId]);
        update_post_meta($original, '_edit_last', $contributorId);
        $translated = $this->factory->post->create(['post_author' => 1]);
        update_post_meta($original, VCV_PREFIX . 'pageContent', rawurlencode(wp_json_encode($this->pageContent())));
        // The target was trusted before.
        update_post_meta($translated, VCV_PREFIX . 'pageContent', rawurlencode(wp_json_encode($this->pageContent())));
        vchelper('AccessUserCapabilities')->markPageContentTrusted($translated);

        $job = new stdClass();
        // @codingStandardsIgnoreStart
        $job->original_doc_id = $original;
        $job->translator_id = $contributorId;
        $nameField = new stdClass();
        $nameField->field_type = 'field-vcv-pageContent-0-name';
        $nameField->field_finished = 1;
        // @codingStandardsIgnoreEnd
        $job->elements = [$nameField, $this->field('h2.rawHtml', '<p class="a">Hola</p>')];

        wp_set_current_user($contributorId);
        $this->call('completeTranslationJobSaving', [$translated, [], $job]);
        $stored = get_post_meta($translated, VCV_PREFIX . 'pageContent', true);
        $elements = json_decode(rawurldecode($stored), true)['elements'];

        $this->assertSame('', $elements['j1']['rawJs']);
        $this->assertStringNotContainsString('<script', $elements['h1']['rawHtml']);
        $this->assertSame('<p class="a">Hola</p>', $elements['h2']['rawHtml']);
        $this->assertFalse(vchelper('AccessUserCapabilities')->hasTrustedPageContentMark($translated, $stored));
        wp_set_current_user(0);
    }

    public function testUntrustedSourceShortcodesAreRemoved()
    {
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        $original = $this->factory->post->create(['post_author' => $contributorId]);
        update_post_meta($original, '_edit_last', $contributorId);
        $translated = $this->factory->post->create(['post_author' => 1]);
        update_post_meta($translated, '_edit_last', 1);
        $pageContent = $this->pageContent();
        $pageContent['elements']['t1']['output'] = '<p>[vcv_encoded_shortcode]PHNjcmlwdD4=[/vcv_encoded_shortcode]</p>';
        update_post_meta($original, VCV_PREFIX . 'pageContent', rawurlencode(wp_json_encode($pageContent)));

        $job = new stdClass();
        // @codingStandardsIgnoreStart
        $job->original_doc_id = $original;
        $job->translator_id = $contributorId;
        $nameField = new stdClass();
        $nameField->field_type = 'field-vcv-pageContent-0-name';
        $nameField->field_finished = 1;
        // @codingStandardsIgnoreEnd
        $job->elements = [$nameField];

        $this->call('completeTranslationJobSaving', [$translated, [], $job]);
        $stored = get_post_meta($translated, VCV_PREFIX . 'pageContent', true);

        $this->assertFalse(vchelper('AccessUserCapabilities')->hasCodeShortcode(rawurldecode($stored)));
    }

    public function testDynamicFieldMarkersWithSpecialCharactersAreKept()
    {
        $value = '<!-- wp:vcv-gutenberg-blocks/dynamic-field-block {"value":"Tom\'s & Jerry","url":"a/b"} -->'
            . 'Tom\'s<!-- /wp:vcv-gutenberg-blocks/dynamic-field-block -->';
        $this->assertIsString($this->call('getSafeTranslation', [$value]));
        $value = '<!-- wp:vcv-gutenberg-blocks/dynamic-field-block {"value":"Say \\"hi\\""} -->'
            . 'Hi<!-- /wp:vcv-gutenberg-blocks/dynamic-field-block -->';
        $this->assertIsString($this->call('getSafeTranslation', [$value]));
    }

    public function testTrustedTranslatorValuesAreUsed()
    {
        $elements = [$this->field('h1.rawHtml', '<p>Hola</p><script>window.original=1</script>')];
        $result = $this->call('insertTranslatedElementsToVcvPageContent', [$this->pageContent(), $elements, true]);

        $this->assertSame('<p>Hola</p><script>window.original=1</script>', $result['elements']['h1']['rawHtml']);
    }
}
