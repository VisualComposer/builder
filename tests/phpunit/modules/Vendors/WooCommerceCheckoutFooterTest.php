<?php

class WooCommerceCheckoutFooterTest extends WP_UnitTestCase
{
    protected $registeredFooterPostType = false;

    /**
     * Callbacks this test added to WordPress hooks: [hook, callback, priority].
     *
     * @var array
     */
    protected $addedFilters = [];

    /**
     * did_action('wp') before the test: false when it wasn't set.
     *
     * @var int|false
     */
    protected $wpActionCount = false;

    protected function resetTemplatePartCache()
    {
        $property = new ReflectionProperty(
            \VisualComposer\Modules\Vendors\Plugins\WooCommerceController::class,
            'templateParts'
        );
        $property->setAccessible(true);
        $property->setValue(vcapp(\VisualComposer\Modules\Vendors\Plugins\WooCommerceController::class), []);
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->wpActionCount = isset($GLOBALS['wp_actions']['wp']) ? $GLOBALS['wp_actions']['wp'] : false;
        $this->resetTemplatePartCache();
        if (!post_type_exists('vcv_footers')) {
            register_post_type('vcv_footers', ['public' => false]);
            $this->registeredFooterPostType = true;
        }
    }

    public function tearDown(): void
    {
        $optionsHelper = vchelper('Options');
        $optionsHelper->delete('headerFooterSettings');
        $optionsHelper->delete('headerFooterSettingsAllFooter');
        if ($this->registeredFooterPostType) {
            unregister_post_type('vcv_footers');
            $this->registeredFooterPostType = false;
        }
        unset($GLOBALS['post']);
        vchelper('Request')->setData([]);
        $this->resetTemplatePartCache();
        foreach ($this->addedFilters as $filter) {
            remove_filter($filter[0], $filter[1], $filter[2]);
        }
        $this->addedFilters = [];
        if ($this->wpActionCount === false) {
            unset($GLOBALS['wp_actions']['wp']);
        } else {
            $GLOBALS['wp_actions']['wp'] = $this->wpActionCount;
        }
        unset($GLOBALS['current_screen']);
        parent::tearDown();
    }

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
        return substr_count($content, '<!-- wp:template-part {"tagName":"footer"} /-->');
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
            '<!-- wp:template-part {"slug":"site-footer","tagName":"footer"} /-->',
            '<!-- wp:template-part {"slug":"bottom","area":"footer"} /-->',
            '<!-- wp:group --><div class="wp-block-group"><!-- wp:template-part {"slug":"x","tagName":"footer"} /-->'
            . '</div><!-- /wp:group -->',
            // Any block with the footer HTML element is replaced by the Theme Builder footer.
            '<!-- wp:group {"tagName":"footer"} --><footer class="wp-block-group"></footer><!-- /wp:group -->',
            '<!-- wp:group --><div class="wp-block-group"><!-- wp:group {"tagName":"footer"} -->'
            . '<footer class="wp-block-group"></footer><!-- /wp:group --></div><!-- /wp:group -->',
        ];
        foreach ($contents as $content) {
            $result = $this->call('addFooterTemplatePart', [[$this->template($content)], 'page-checkout']);
            $this->assertSame($content, $result[0]->content);
        }
    }

    /**
     * @param array $templateParts Parts by theme//slug: ['area' => string, 'content' => string].
     * @param array $syncedPatterns Content of shown synced patterns by id.
     *
     * @return \Closure Checks the given content with the template parts and patterns above.
     */
    protected function hasFooterWithTemplateParts(array $templateParts, array $syncedPatterns = [])
    {
        $controller = $this->getMockBuilder(\VisualComposer\Modules\Vendors\Plugins\WooCommerceController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getTemplatePart', 'getSyncedPatternContent'])
            ->getMock();
        $calls = new ArrayObject();
        $controller->method('getSyncedPatternContent')->willReturnCallback(
            function ($id) use ($syncedPatterns, $calls) {
                $calls[] = $id;

                return isset($syncedPatterns[ $id ]) ? $syncedPatterns[ $id ] : '';
            }
        );
        $controller->method('getTemplatePart')->willReturnCallback(
            function ($slug, $theme) use ($templateParts, $calls) {
                $key = $theme . '//' . $slug;
                $calls[] = $key;

                return isset($templateParts[ $key ]) ? $templateParts[ $key ] : false;
            }
        );
        $reflection = new ReflectionMethod($controller, 'hasFooterTemplatePart');
        $reflection->setAccessible(true);

        return function ($content) use ($reflection, $controller, $calls) {
            $calls->exchangeArray([]);
            $result = $reflection->invoke($controller, parse_blocks($content));
            $this->assertLessThan(50, count($calls));

            return $result;
        };
    }

    public function testFooterIsDetectedLikeTheThemeBuilderDoes()
    {
        $theme = get_stylesheet();
        $has = $this->hasFooterWithTemplateParts(
            [
                $theme . '//site-bottom' => ['area' => 'footer', 'content' => '<p>x</p>'],
                $theme . '//footer' => ['area' => 'footer', 'content' => ''],
                'woocommerce/woocommerce//checkout-header' => ['area' => 'header', 'content' => '<p>x</p>'],
            ]
        );

        // A template part whose slug is a footer-area part.
        $this->assertTrue($has('<!-- wp:template-part {"slug":"site-bottom"} /-->'));
        $this->assertTrue(
            $has(
                '<!-- wp:group --><div class="wp-block-group"><!-- wp:template-part {"slug":"footer"} /-->'
                . '</div><!-- /wp:group -->'
            )
        );
        $this->assertFalse(
            $has('<!-- wp:template-part {"slug":"checkout-header","theme":"woocommerce/woocommerce"} /-->')
        );
        $this->assertFalse($has('<!-- wp:template-part {"slug":"missing"} /-->'));
        // The HTML element decides first, then the area, then the part's own area.
        $this->assertFalse($has('<!-- wp:template-part {"slug":"site-bottom","tagName":"div"} /-->'));
        $this->assertFalse($has('<!-- wp:template-part {"slug":"site-bottom","area":"header"} /-->'));
        // Only template parts are looked up by slug.
        $this->assertFalse($has('<!-- wp:pattern {"slug":"site-bottom"} /-->'));
    }

    public function testFooterInsideAnotherTemplatePartIsFound()
    {
        $theme = get_stylesheet();
        $footerGroup = '<!-- wp:group {"tagName":"footer"} --><footer class="wp-block-group"></footer><!-- /wp:group -->';
        $has = $this->hasFooterWithTemplateParts(
            [
                $theme . '//general' => ['area' => 'uncategorized', 'content' => $footerGroup],
                $theme . '//outer' => [
                    'area' => 'uncategorized',
                    'content' => '<!-- wp:template-part {"slug":"general"} /-->',
                ],
                $theme . '//plain' => ['area' => 'uncategorized', 'content' => '<p>No footer</p>'],
                $theme . '//loop' => ['area' => 'uncategorized', 'content' => '<!-- wp:template-part {"slug":"loop"} /-->'],
                $theme . '//ping' => ['area' => 'uncategorized', 'content' => '<!-- wp:template-part {"slug":"pong"} /-->'],
                $theme . '//pong' => ['area' => 'uncategorized', 'content' => '<!-- wp:template-part {"slug":"ping"} /-->'],
                'woocommerce/woocommerce//checkout-header' => ['area' => 'header', 'content' => $footerGroup],
            ]
        );

        $this->assertTrue($has('<!-- wp:template-part {"slug":"general"} /-->'));
        $this->assertTrue($has('<!-- wp:template-part {"slug":"outer"} /-->'));
        // Blocks inside a part are rendered whatever HTML element the part uses.
        $this->assertTrue(
            $has('<!-- wp:template-part {"slug":"checkout-header","theme":"woocommerce/woocommerce","tagName":"header"} /-->')
        );
        $this->assertFalse($has('<!-- wp:template-part {"slug":"plain"} /-->'));
        // Parts that use themselves end without a footer.
        $this->assertFalse($has('<!-- wp:template-part {"slug":"loop"} /-->'));
        $this->assertFalse($has('<!-- wp:template-part {"slug":"ping"} /-->'));

        $content = '<!-- wp:template-part {"slug":"general"} /-->';
        $result = $this->call('addFooterTemplatePart', [[$this->template($content)], 'page-checkout']);
        $this->assertSame(1, $this->countFooterParts($result[0]->content));
    }

    public function testFooterInsideSyncedPatternIsFound()
    {
        $theme = get_stylesheet();
        $footerGroup = '<!-- wp:group {"tagName":"footer"} --><footer class="wp-block-group"></footer><!-- /wp:group -->';
        $has = $this->hasFooterWithTemplateParts(
            [
                $theme . '//uses-pattern' => ['area' => 'uncategorized', 'content' => '<!-- wp:block {"ref":11} /-->'],
                $theme . '//uses-loop' => ['area' => 'uncategorized', 'content' => '<!-- wp:block {"ref":14} /-->'],
            ],
            [
                11 => $footerGroup,
                12 => '<p>No footer</p>',
                13 => '<!-- wp:block {"ref":13} /-->',
                14 => '<!-- wp:template-part {"slug":"uses-loop"} /-->',
                15 => '<!-- wp:group --><div class="wp-block-group"><!-- wp:block {"ref":11} /--></div><!-- /wp:group -->',
            ]
        );

        $this->assertTrue($has('<!-- wp:block {"ref":11} /-->'));
        $this->assertTrue($has('<!-- wp:block {"ref":"11"} /-->'));
        $this->assertTrue($has('<!-- wp:block {"ref":15} /-->'));
        $this->assertTrue($has('<!-- wp:template-part {"slug":"uses-pattern"} /-->'));
        $this->assertFalse($has('<!-- wp:block {"ref":12} /-->'));
        // Missing or hidden patterns and other ref values are ignored.
        $this->assertFalse($has('<!-- wp:block {"ref":99} /-->'));
        $this->assertFalse($has('<!-- wp:block {"ref":"x"} /-->'));
        $this->assertFalse($has('<!-- wp:block /-->'));
        // A ref on another block isn't a synced pattern.
        $this->assertFalse($has('<!-- wp:paragraph {"ref":11} /-->'));
        // Patterns and parts that use themselves or each other end without a footer.
        $this->assertFalse($has('<!-- wp:block {"ref":13} /-->'));
        $this->assertFalse($has('<!-- wp:block {"ref":14} /-->'));
        $this->assertFalse($has('<!-- wp:template-part {"slug":"uses-loop"} /-->'));
    }

    public function testOnlyShownSyncedPatternsAreRead()
    {
        $content = '<!-- wp:group {"tagName":"footer"} --><footer class="wp-block-group"></footer><!-- /wp:group -->';
        $published = $this->factory->post->create(
            ['post_type' => 'wp_block', 'post_status' => 'publish', 'post_content' => $content]
        );
        $draft = $this->factory->post->create(
            ['post_type' => 'wp_block', 'post_status' => 'draft', 'post_content' => $content]
        );
        $protected = $this->factory->post->create(
            ['post_type' => 'wp_block', 'post_status' => 'publish', 'post_content' => $content, 'post_password' => 'x']
        );
        $post = $this->factory->post->create(['post_type' => 'post', 'post_content' => $content]);
        $missing = $this->factory->post->create(['post_type' => 'wp_block', 'post_content' => $content]);
        wp_delete_post($missing, true);

        $this->assertSame(
            get_post($published)->post_content,
            $this->call('getSyncedPatternContent', [$published])
        );
        $this->assertStringContainsString('wp:group', get_post($published)->post_content);
        foreach ([$draft, $protected, $post, $missing, 0] as $id) {
            $this->assertSame('', $this->call('getSyncedPatternContent', [$id]), (string)$id);
        }

        $template = $this->template('<!-- wp:block {"ref":' . $published . '} /-->');
        $result = $this->call('addFooterTemplatePart', [[$template], 'page-checkout']);
        $this->assertSame(0, $this->countFooterParts($result[0]->content));
        $template = $this->template('<!-- wp:block {"ref":' . $draft . '} /-->');
        $result = $this->call('addFooterTemplatePart', [[$template], 'page-checkout']);
        $this->assertSame(1, $this->countFooterParts($result[0]->content));
    }

    public function testThemeFooterPartWithAnotherSlugIsFound()
    {
        if (!function_exists('get_block_template') || !taxonomy_exists('wp_template_part_area')) {
            $this->markTestSkipped('Block template parts need WordPress 5.9 or newer.');
        }
        $partId = $this->factory->post->create(
            ['post_type' => 'wp_template_part', 'post_name' => 'site-bottom', 'post_status' => 'publish']
        );
        wp_set_object_terms($partId, get_stylesheet(), 'wp_theme');
        wp_set_object_terms($partId, 'footer', 'wp_template_part_area');

        $content = '<!-- wp:template-part {"slug":"site-bottom"} /-->';
        $result = $this->call('addFooterTemplatePart', [[$this->template($content)], 'page-checkout']);
        $this->assertSame($content, $result[0]->content);

        // A part that isn't a footer doesn't count.
        $content = '<!-- wp:template-part {"slug":"checkout-header","theme":"woocommerce/woocommerce"} /-->';
        $result = $this->call('addFooterTemplatePart', [[$this->template($content)], 'page-checkout']);
        $this->assertSame(1, $this->countFooterParts($result[0]->content));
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

    public function testNestedInvalidBlocksDontRaiseNotices()
    {
        $this->assertFalse($this->call('hasFooterTemplatePart', [[null, 'x', ['innerBlocks' => 'x']]]));
    }

    public function testFilterKeepsOtherTemplateTypes()
    {
        $templates = [$this->template('<!-- wp:post-content /-->')];
        $result = $this->call('addCheckoutFooterTemplatePart', [$templates, [], 'wp_template_part']);
        $this->assertSame($templates, $result);
        $this->assertSame('x', $this->call('addCheckoutFooterTemplatePart', ['x', [], 'wp_template']));
    }

    protected function addTestFilter($hook, $callback, $priority = 10, $args = 1)
    {
        add_filter($hook, $callback, $priority, $args);
        $this->addedFilters[] = [$hook, $callback, $priority];
    }

    /**
     * Hook the checkout footer filter of a controller where the WooCommerce checkout
     * of a block theme, the REST check and the footer are given, and the rest is real.
     *
     * @param bool $isRestRequest
     */
    protected function hookCheckoutFilter($isRestRequest = false)
    {
        $controller = $this->getMockBuilder(\VisualComposer\Modules\Vendors\Plugins\WooCommerceController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isRestRequest', 'isBlockThemeCheckout', 'getCheckoutFooterId'])
            ->getMock();
        $controller->method('isRestRequest')->willReturn($isRestRequest);
        $controller->method('isBlockThemeCheckout')->willReturn(true);
        $controller->method('getCheckoutFooterId')->willReturn(10);
        $reflection = new ReflectionMethod($controller, 'addCheckoutFooterTemplatePart');
        $reflection->setAccessible(true);
        $this->addTestFilter(
            'get_block_templates',
            function ($templates, $query, $templateType) use ($reflection, $controller) {
                return $reflection->invoke($controller, $templates, $query, $templateType);
            },
            100,
            3
        );
        // A front-end request after the main query, other than AJAX (another test may define DOING_AJAX).
        $this->addTestFilter('wp_doing_ajax', '__return_false');
        $GLOBALS['wp_actions']['wp'] = 1;
        unset($GLOBALS['current_screen']);
        vchelper('Request')->setData([]);
    }

    protected function filterCheckoutTemplate()
    {
        $content = '<!-- wp:template-part {"slug":"checkout-header","tagName":"header"} /-->';

        return apply_filters('get_block_templates', [$this->template($content)], [], 'wp_template');
    }

    public function testFilterAddsFooterPartOnBlockCheckout()
    {
        $this->hookCheckoutFilter();

        $result = $this->filterCheckoutTemplate();
        $this->assertSame(1, $this->countFooterParts($result[0]->content));

        // Running the filter again on its own result doesn't add a second part.
        $again = apply_filters('get_block_templates', $result, [], 'wp_template');
        $this->assertSame(1, $this->countFooterParts($again[0]->content));
    }

    public function testFilterKeepsTemplatesInAdmin()
    {
        require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
        require_once ABSPATH . 'wp-admin/includes/screen.php';
        $this->hookCheckoutFilter();
        set_current_screen('dashboard');
        $this->assertTrue(is_admin());

        $this->assertSame(0, $this->countFooterParts($this->filterCheckoutTemplate()[0]->content));
    }

    public function testFilterKeepsTemplatesInAjax()
    {
        $this->hookCheckoutFilter();
        $this->addTestFilter('wp_doing_ajax', '__return_true', 20);

        $this->assertSame(0, $this->countFooterParts($this->filterCheckoutTemplate()[0]->content));
    }

    public function testFilterKeepsTemplatesInRest()
    {
        $this->hookCheckoutFilter(true);

        $this->assertSame(0, $this->countFooterParts($this->filterCheckoutTemplate()[0]->content));
    }

    public function testFilterKeepsTemplatesForTheEditorTemplateLookup()
    {
        $this->hookCheckoutFilter();
        vchelper('Request')->setData(['_wp-find-template' => 'true']);

        $this->assertSame(0, $this->countFooterParts($this->filterCheckoutTemplate()[0]->content));
    }

    public function testFilterKeepsTemplatesBeforeTheMainQuery()
    {
        $this->hookCheckoutFilter();
        unset($GLOBALS['wp_actions']['wp']);
        $this->assertSame(0, did_action('wp'));

        $this->assertSame(0, $this->countFooterParts($this->filterCheckoutTemplate()[0]->content));
    }

    protected function footer($status = 'publish')
    {
        return $this->factory->post->create(['post_type' => 'vcv_footers', 'post_status' => $status]);
    }

    protected function checkoutPage($meta = [])
    {
        $pageId = $this->factory->post->create(['post_type' => 'page']);
        foreach ($meta as $key => $value) {
            update_post_meta($pageId, '_' . VCV_PREFIX . $key, $value);
        }
        $GLOBALS['post'] = get_post($pageId);

        return $pageId;
    }

    protected function setAllSiteFooter($footerId)
    {
        vchelper('Options')->set('headerFooterSettings', 'allSite')->set('headerFooterSettingsAllFooter', $footerId);
    }

    public function testFooterFromAllSiteSetting()
    {
        $footerId = $this->footer();
        $this->setAllSiteFooter($footerId);
        $this->checkoutPage();

        $this->assertSame($footerId, $this->call('getCheckoutFooterId', []));
    }

    public function testFooterOfThePage()
    {
        $this->setAllSiteFooter($this->footer());
        $pageFooterId = $this->footer();
        $this->checkoutPage(['FooterTemplateId' => (string)$pageFooterId]);

        $this->assertSame($pageFooterId, $this->call('getCheckoutFooterId', []));
    }

    public function testDefaultFooterOfThePageUsesTheSiteFooter()
    {
        $footerId = $this->footer();
        $this->setAllSiteFooter($footerId);
        $this->checkoutPage(['HeaderTemplateId' => 'default', 'FooterTemplateId' => 'default']);

        $this->assertSame($footerId, $this->call('getCheckoutFooterId', []));
    }

    public function testNoFooterWhenItIsNotPublished()
    {
        $this->checkoutPage();
        foreach (['draft', 'trash', 'private'] as $status) {
            $this->setAllSiteFooter($this->footer($status));
            $this->assertSame(0, $this->call('getCheckoutFooterId', []), $status);
        }

        $footerId = $this->footer();
        wp_delete_post($footerId, true);
        $this->setAllSiteFooter($footerId);
        $this->assertSame(0, $this->call('getCheckoutFooterId', []));
    }

    public function testNoFooterWhenThePageDoesntUseIt()
    {
        $this->setAllSiteFooter($this->footer());

        $this->checkoutPage(['page-template' => 'theme:standard']);
        $this->assertSame(0, $this->call('getCheckoutFooterId', []));

        $this->checkoutPage(['FooterTemplateId' => 'none']);
        $this->assertSame(0, $this->call('getCheckoutFooterId', []));
    }

    public function testNoFooterWhenNoneIsSelected()
    {
        $this->checkoutPage();
        $this->assertSame(0, $this->call('getCheckoutFooterId', []));

        $this->setAllSiteFooter('');
        $this->assertSame(0, $this->call('getCheckoutFooterId', []));
    }

    public function testNoFooterWithoutThemeBuilder()
    {
        if (!$this->registeredFooterPostType) {
            $this->markTestSkipped('The footer post type is registered by an add-on.');
        }
        $this->setAllSiteFooter($this->footer());
        $this->checkoutPage();
        unregister_post_type('vcv_footers');
        $this->registeredFooterPostType = false;

        $this->assertSame(0, $this->call('getCheckoutFooterId', []));
    }

    public function testNoPostDoesntRaiseNotices()
    {
        $this->setAllSiteFooter($this->footer());
        unset($GLOBALS['post']);

        $this->assertIsInt($this->call('getCheckoutFooterId', []));
    }
}
