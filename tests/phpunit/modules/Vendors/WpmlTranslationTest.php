<?php

class WpmlTranslationTest extends WP_UnitTestCase
{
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

    public function testTrustedTranslatorValuesAreUsed()
    {
        $elements = [$this->field('h1.rawHtml', '<p>Hola</p><script>window.original=1</script>')];
        $result = $this->call('insertTranslatedElementsToVcvPageContent', [$this->pageContent(), $elements, true]);

        $this->assertSame('<p>Hola</p><script>window.original=1</script>', $result['elements']['h1']['rawHtml']);
    }
}
