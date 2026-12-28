<?php

class UpdateScreenAccessTestBePage extends \VisualComposer\Modules\Hub\Pages\UpdateBePage
{
    public $pageAdded = false;

    public function call($method, array $parameters = [])
    {
        return parent::call($method, $parameters);
    }

    protected function addPage()
    {
        $this->pageAdded = true;
    }
}

class UpdateScreenAccessTest extends WP_UnitTestCase
{
    protected $hubActions = [];

    protected $agreeHubTerms;

    // As printed: esc_html__() turns ">" into "&gt;".
    protected $noticeText = 'Visual Composer needs to finish an update before you can continue. '
        . 'Ask an administrator to open Visual Composer &gt; Update in the WordPress dashboard.';

    public function setUp(): void
    {
        parent::setUp();
        $optionsHelper = vchelper('Options');
        $this->agreeHubTerms = $optionsHelper->get('agreeHubTerms');
        $optionsHelper->set('agreeHubTerms', time());
        $optionsHelper->set('bundleUpdateRequired', 1);
        // A saved update list, so no request to the Hub is made.
        $optionsHelper->setTransient('bundleUpdateJson', ['actions' => []]);
        $this->hubActions = [
            'template/vcvTestUpdate' => [
                'key' => 'template/vcvTestUpdate1.0.0',
                'name' => 'Test template',
                'action' => 'template/vcvTestUpdate',
            ],
        ];
        add_filter('vcv:helpers:hub:getRequiredActions', [$this, 'addHubActions']);
        // Script queue is global and not reset between tests.
        wp_dequeue_script('vcv:wpUpdate:script');
    }

    public function tearDown(): void
    {
        remove_filter('vcv:helpers:hub:getRequiredActions', [$this, 'addHubActions']);
        wp_dequeue_script('vcv:wpUpdate:script');
        wp_dequeue_script('vcv:assets:runtime:script');
        wp_dequeue_style('vcv:wpVcSettings:style');
        $optionsHelper = vchelper('Options');
        $optionsHelper->set('bundleUpdateRequired', false);
        $optionsHelper->deleteTransient('bundleUpdateJson');
        $optionsHelper->delete('hubAction:updatePosts');
        if ($this->agreeHubTerms) {
            $optionsHelper->set('agreeHubTerms', $this->agreeHubTerms);
        } else {
            $optionsHelper->delete('agreeHubTerms');
        }
        vchelper('Request')->setData([]);
        wp_set_current_user(0);
        parent::tearDown();
    }

    public function addHubActions($updateList)
    {
        $updateList['actions'] = $this->hubActions;

        return $updateList;
    }

    protected function createBePage()
    {
        // No constructor: keeps the module's hooks from being registered again.
        $class = new ReflectionClass(UpdateScreenAccessTestBePage::class);

        return $class->newInstanceWithoutConstructor();
    }

    protected function setUser($role, $caps = [])
    {
        wp_set_current_user($this->factory->user->create(['role' => $role]));
        foreach ($caps as $cap) {
            wp_get_current_user()->add_cap($cap);
        }
    }

    protected function setHubAccessUser()
    {
        $this->setUser('administrator', ['install_plugins']);
        if (vcvenv('VCV_ADDON_ROLE_MANAGER_ENABLED')) {
            wp_get_current_user()->add_cap('vcv_access_rules__hub_elements_templates_blocks');
        }
    }

    /**
     * Render the frontend editor update view, returns the vcvdie() output.
     */
    protected function renderFeUpdate()
    {
        // No constructor: a second instance would register the module's plugin filters again.
        $class = new ReflectionClass(\VisualComposer\Modules\Hub\Pages\UpdateFePage::class);
        $controller = $class->newInstanceWithoutConstructor();
        $method = $class->getMethod('setUpdatingViewFe');
        $method->setAccessible(true);
        ob_start();
        try {
            $method->invoke($controller, 'editor-output', vchelper('Options'), vchelper('HubUpdate'));
        } catch (Exception $e) {
            return $e->getMessage();
        } finally {
            ob_end_clean();
        }

        return 'editor-output';
    }

    /**
     * The plugin dashboard layout (settings/layouts/dashboard-main-layout.php) hides
     * #wpcontent .notice, .updated, .update-nag and .error with display:none.
     */
    protected function assertNoticeNotHiddenByDashboard($output)
    {
        preg_match_all('/class="([^"]*)"/', $output, $matches);
        foreach ($matches[1] as $classes) {
            $classList = preg_split('/\s+/', trim($classes));
            foreach (['notice', 'updated', 'update-nag', 'error'] as $hiddenClass) {
                $this->assertFalse(in_array($hiddenClass, $classList, true), 'hidden class ' . $hiddenClass);
            }
        }
        $this->assertStringContainsString('class="vcv-update-notice"', $output);
    }

    public function testCanRunRequiredActions()
    {
        $updateHelper = vchelper('HubUpdate');
        $postsOnly = ['actions' => [], 'posts' => [['id' => 1]]];
        $withHubActions = ['actions' => $this->hubActions, 'posts' => []];

        $this->setUser('editor');
        $this->assertTrue($updateHelper->canRunRequiredActions($postsOnly));
        $this->assertFalse($updateHelper->canRunRequiredActions($withHubActions));
        $this->assertFalse($updateHelper->canRunHubActions());

        // manage_options without install_plugins (DISALLOW_FILE_MODS, multisite site admin).
        $this->setUser('editor', ['manage_options']);
        $this->assertTrue($updateHelper->canRunRequiredActions($withHubActions));
        $this->assertTrue($updateHelper->canRunHubActions());

        $this->setHubAccessUser();
        $this->assertTrue($updateHelper->canRunRequiredActions($postsOnly));
        $this->assertTrue($updateHelper->canRunRequiredActions($withHubActions));
    }

    public function testEditorGetsNoticeInsteadOfEditorWhileHubActionsArePending()
    {
        $this->setUser('editor');
        $this->assertTrue(vchelper('HubUpdate')->isBundleUpdateRequired());

        $output = $this->renderFeUpdate();

        // Never the editor and never the update process: the notice page.
        $this->assertNotSame('editor-output', $output);
        $this->assertStringContainsString($this->noticeText, $output);
        $this->assertStringNotContainsString('data-section="vcv-update"', $output);
        $this->assertStringContainsString('Go to Dashboard</a>', $output);
        $this->assertEquals(1, vchelper('Options')->get('bundleUpdateRequired'));
    }

    public function testEditorGetsNoticeOnUpdatePageWhileHubActionsArePending()
    {
        $this->setUser('editor');
        $controller = $this->createBePage();

        $controller->call('addUpdatePage');
        $this->assertTrue($controller->pageAdded);

        $controller->call('beforeRender');
        $this->assertFalse(wp_script_is('vcv:wpUpdate:script', 'enqueued'));

        $output = $controller->call('afterRender', ['']);
        $this->assertStringContainsString($this->noticeText, $output);
        $this->assertNoticeNotHiddenByDashboard($output);
        $this->assertEquals(1, vchelper('Options')->get('bundleUpdateRequired'));
    }

    public function testManageOptionsUserGetsUpdateProcess()
    {
        $this->setUser('editor', ['manage_options']);
        $controller = $this->createBePage();

        $controller->call('addUpdatePage');
        $this->assertTrue($controller->pageAdded);

        $controller->call('beforeRender');
        $this->assertTrue(wp_script_is('vcv:wpUpdate:script', 'enqueued'));

        $output = $controller->call('afterRender', ['']);
        $this->assertStringNotContainsString($this->noticeText, $output);
    }

    public function testHubAccessUserGetsUpdateProcess()
    {
        $this->setHubAccessUser();
        $controller = $this->createBePage();

        $controller->call('addUpdatePage');
        $this->assertTrue($controller->pageAdded);

        $controller->call('beforeRender');
        $this->assertTrue(wp_script_is('vcv:wpUpdate:script', 'enqueued'));
        $this->assertStringNotContainsString($this->noticeText, $controller->call('afterRender', ['']));
    }

    public function testEditorGetsPostsOnlyUpdateProcess()
    {
        $this->hubActions = [];
        $postId = $this->factory->post->create();
        vchelper('Options')->set('hubAction:updatePosts', [$postId]);
        $this->setUser('editor');
        $controller = $this->createBePage();

        $controller->call('addUpdatePage');
        $this->assertTrue($controller->pageAdded);

        $controller->call('beforeRender');
        $this->assertTrue(wp_script_is('vcv:wpUpdate:script', 'enqueued'));
        $this->assertStringNotContainsString($this->noticeText, $controller->call('afterRender', ['']));
    }
}
