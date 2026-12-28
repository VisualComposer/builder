<?php

class WooCommerceCheckoutFooterTest extends WP_UnitTestCase
{
    protected function call($method, array $args)
    {
        $reflection = new ReflectionMethod(
            \VisualComposer\Modules\Vendors\Plugins\WooCommerceController::class,
            $method
        );
        $reflection->setAccessible(true);

        return $reflection->invokeArgs(
            vcapp(\VisualComposer\Modules\Vendors\Plugins\WooCommerceController::class),
            $args
        );
    }

    protected function template($content, $slug = 'page-checkout')
    {
        $template = new stdClass();
        $template->slug = $slug;
        $template->content = $content;

        return $template;
    }

    protected function countFooterParts($content)
    {
        return substr_count($content, '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->');
    }

    public function testFooterPartIsAddedToTemplateWithoutFooter()
    {
        // The WooCommerce "Page: Checkout" template has only a checkout header.
        $content = '<!-- wp:template-part {"slug":"checkout-header","theme":"woocommerce/woocommerce","tagName":"header"} /-->'
            . "\n" . '<!-- wp:group {"tagName":"main"} --><main class="wp-block-group">'
            . '<!-- wp:post-content /--></main><!-- /wp:group -->';
        $template = $this->template($content);

        $result = $this->call('addFooterTemplatePart', [[$template], 'page-checkout']);

        $this->assertCount(1, $result);
        $this->assertSame(1, $this->countFooterParts($result[0]->content));
        $this->assertStringStartsWith($content, $result[0]->content);
        // The original template object is not changed.
        $this->assertSame($content, $template->content);
    }

    public function testTemplateWithFooterIsNotChanged()
    {
        $contents = [
            '<!-- wp:template-part {"slug":"header"} /--><!-- wp:template-part {"slug":"footer"} /-->',
            '<!-- wp:template-part {"slug":"site-footer","tagName":"footer"} /-->',
            '<!-- wp:template-part {"slug":"bottom","area":"footer"} /-->',
            '<!-- wp:group --><div class="wp-block-group"><!-- wp:template-part {"slug":"footer","theme":"x"} /-->'
            . '</div><!-- /wp:group -->',
        ];
        foreach ($contents as $content) {
            $result = $this->call('addFooterTemplatePart', [[$this->template($content)], 'page-checkout']);
            $this->assertSame($content, $result[0]->content);
        }
    }

    public function testOtherTemplatesAreNotChanged()
    {
        $content = '<!-- wp:template-part {"slug":"header"} /--><!-- wp:post-content /-->';
        $result = $this->call('addFooterTemplatePart', [[$this->template($content, 'page')], 'page-checkout']);
        $this->assertSame($content, $result[0]->content);
    }

    public function testInvalidTemplatesAreKept()
    {
        $result = $this->call('addFooterTemplatePart', [['x', null], 'page-checkout']);
        $this->assertSame(['x', null], $result);
    }

    public function testFilterKeepsOtherTemplateTypes()
    {
        $templates = [$this->template('<!-- wp:post-content /-->')];
        $result = $this->call('addCheckoutFooterTemplatePart', [$templates, [], 'wp_template_part']);
        $this->assertSame($templates, $result);
        $this->assertSame('x', $this->call('addCheckoutFooterTemplatePart', ['x', [], 'wp_template']));
    }
}
