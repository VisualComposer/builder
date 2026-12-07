<?php

class SubMenuTest extends WP_UnitTestCase
{
    protected $submenuBackup;

    public function setUp(): void
    {
        parent::setUp();
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        global $submenu;
        $this->submenuBackup = $submenu;
        $submenu = [];
    }

    public function tearDown(): void
    {
        global $submenu;
        $submenu = $this->submenuBackup;
        wp_set_current_user(0);
        remove_role('vcv_test_restricted');
        parent::tearDown();
    }

    protected function addPage($page, $parentSlug = 'vcv-settings')
    {
        $module = new class extends \VisualComposer\Framework\Container {
            use \VisualComposer\Modules\Settings\Traits\SubMenu;

            public function add($page, $parentSlug)
            {
                $this->addSubmenuPage($page, $parentSlug);
            }
        };
        $module->add($page, $parentSlug);
    }

    public function testRestrictedUserWithoutMainPageSubmenu()
    {
        add_role('vcv_test_restricted', 'Restricted', ['read' => true, 'edit_posts' => true]);
        $userId = $this->factory->user->create(['role' => 'vcv_test_restricted']);
        wp_set_current_user($userId);

        // Main page for this user is Getting Started, which is not registered (no unfiltered_html).
        $this->addPage(['slug' => 'vcv-test-addon', 'title' => 'Addon', 'capability' => 'edit_posts']);

        global $submenu;
        $this->assertArrayNotHasKey('vcv-getting-started', $submenu);
        // WordPress may add the parent page as the first item, the added page is the last one.
        $added = end($submenu['vcv-settings']);
        $this->assertSame('vcv-test-addon', $added[2]);
        $this->assertSame('vcv-submenu--vcv-test-addon', $added[4]);
    }

    public function testRestrictedUserDashboardPage()
    {
        add_role('vcv_test_restricted', 'Restricted', ['read' => true, 'edit_posts' => true]);
        $userId = $this->factory->user->create(['role' => 'vcv_test_restricted']);
        wp_set_current_user($userId);

        $this->addPage(
            ['slug' => 'vcv-test-dashboard', 'title' => 'Dashboard', 'capability' => 'edit_posts', 'isDashboardPage' => true],
            false
        );

        global $submenu;
        $added = end($submenu['vcv-getting-started']);
        $this->assertSame('vcv-test-dashboard', $added[2]);
    }

    public function testExtraClassIsAddedToPageInItsParentMenu()
    {
        wp_set_current_user($this->factory->user->create(['role' => 'administrator']));
        global $submenu;
        $submenu['vcv-settings'] = [['Settings', 'edit_pages', 'vcv-settings']];

        $this->addPage(
            [
                'slug' => 'vcv-test-hidden',
                'title' => 'Hidden',
                'capability' => 'edit_posts',
                'isDashboardPage' => true,
                'hideInWpMenu' => true,
            ]
        );

        $this->assertCount(2, $submenu['vcv-settings']);
        $this->assertFalse(isset($submenu['vcv-settings'][0][4]));
        $this->assertStringContainsString('vcv-ui-state--hidden', $submenu['vcv-settings'][1][4]);
    }

    public function testNoAccessDoesNotChangeMenu()
    {
        $userId = $this->factory->user->create(['role' => 'subscriber']);
        wp_set_current_user($userId);
        $this->addPage(['slug' => 'vcv-test-noaccess', 'title' => 'No access', 'capability' => 'edit_posts']);

        global $submenu;
        $this->assertSame([], $submenu);
    }
}
