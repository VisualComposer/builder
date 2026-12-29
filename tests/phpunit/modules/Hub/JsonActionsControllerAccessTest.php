<?php

class JsonActionsControllerAccessTest extends WP_UnitTestCase
{
    protected $actionName = 'vcvTestHubAccessAction';

    protected $actionKey = 'vcvTestHubAccessAction2.0.0';

    protected $processed = 0;

    protected $listener;

    protected $roleManagerEnabled;

    public function setUp(): void
    {
        parent::setUp();
        $optionsHelper = vchelper('Options');
        $optionsHelper->deleteTransient('vcv:hub:action:request');
        $optionsHelper->delete('hubAction:' . $this->actionName);
        $optionsHelper->set(
            'hubA:d:' . md5($this->actionKey),
            [
                'name' => $this->actionName,
                'action' => $this->actionName,
                'data' => [],
                'checksum' => '',
                'version' => '2.0.0',
            ]
        );
        $this->processed = 0;
        $this->listener = function ($response) {
            $this->processed++;

            return ['status' => true];
        };
        vchelper('Filters')->listen('vcv:hub:process:action:' . $this->actionName, $this->listener);
        $this->roleManagerEnabled = VcvEnv::get('VCV_ADDON_ROLE_MANAGER_ENABLED');
    }

    public function tearDown(): void
    {
        vchelper('Filters')->forget('vcv:hub:process:action:' . $this->actionName);
        $optionsHelper = vchelper('Options');
        $optionsHelper->delete('hubA:d:' . md5($this->actionKey));
        $optionsHelper->delete('hubAction:' . $this->actionName);
        $optionsHelper->deleteTransient('vcv:hub:action:request');
        vchelper('Request')->setData([]);
        VcvEnv::set('VCV_ADDON_ROLE_MANAGER_ENABLED', $this->roleManagerEnabled);
        wp_set_current_user(0);
        parent::tearDown();
    }

    protected function processAction()
    {
        vchelper('Request')->setData(['vcv-hub-action' => ['key' => $this->actionKey]]);

        return vcfilter('vcv:ajax:hub:action:adminNonce', '', [], true);
    }

    public function testContributorCannotRunHubAction()
    {
        wp_set_current_user($this->factory->user->create(['role' => 'contributor']));

        $response = $this->processAction();

        $this->assertSame(0, $this->processed);
        $this->assertTrue(vcIsBadResponse($response));
        $this->assertSame('0', vchelper('Options')->get('hubAction:' . $this->actionName, '0'));
    }

    public function testEditorCannotRunHubAction()
    {
        wp_set_current_user($this->factory->user->create(['role' => 'editor']));

        $response = $this->processAction();

        $this->assertSame(0, $this->processed);
        $this->assertTrue(vcIsBadResponse($response));
    }

    public function testUserWithHubAccessRunsHubAction()
    {
        wp_set_current_user($this->factory->user->create(['role' => 'administrator']));
        wp_get_current_user()->add_cap('install_plugins');
        if (vcvenv('VCV_ADDON_ROLE_MANAGER_ENABLED')) {
            wp_get_current_user()->add_cap('vcv_access_rules__hub_elements_templates_blocks');
        }

        $response = $this->processAction();

        $this->assertSame(1, $this->processed);
        $this->assertFalse(vcIsBadResponse($response));
        $this->assertSame('2.0.0', vchelper('Options')->get('hubAction:' . $this->actionName));
    }

    public function testRoleManagerRoleWithoutHubPartCannotRunHubAction()
    {
        VcvEnv::set('VCV_ADDON_ROLE_MANAGER_ENABLED', true);
        wp_set_current_user($this->factory->user->create(['role' => 'editor']));

        $this->processAction();
        $this->assertSame(0, $this->processed);

        // Any Hub part is enough: internal callers check their own part before.
        wp_get_current_user()->add_cap('vcv_access_rules__hub_addons');
        $response = $this->processAction();

        $this->assertSame(1, $this->processed);
        $this->assertFalse(vcIsBadResponse($response));
    }

    public function testManageOptionsUserRunsHubAction()
    {
        // manage_options without install_plugins (DISALLOW_FILE_MODS, multisite site admin).
        wp_set_current_user($this->factory->user->create(['role' => 'editor']));
        wp_get_current_user()->add_cap('manage_options');

        $response = $this->processAction();

        $this->assertSame(1, $this->processed);
        $this->assertFalse(vcIsBadResponse($response));
    }
}
