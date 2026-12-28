<?php

class TemplatesUpdaterAttachmentTest extends WP_UnitTestCase
{
    protected $action = 'vcv:ajax:hub:update:attachment:meta:adminNonce';

    protected $attachments = [];

    protected $files = [];

    protected $roleManagerEnabled;

    public function setUp(): void
    {
        parent::setUp();
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $this->roleManagerEnabled = VcvEnv::get('VCV_ADDON_ROLE_MANAGER_ENABLED');
    }

    public function tearDown(): void
    {
        vchelper('Request')->setData([]);
        foreach ($this->attachments as $attachmentId) {
            wp_delete_attachment($attachmentId, true);
        }
        $this->attachments = [];
        // Some tests change _wp_attached_file, so remove the copied files too.
        foreach ($this->files as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }
        $this->files = [];
        VcvEnv::set('VCV_ADDON_ROLE_MANAGER_ENABLED', $this->roleManagerEnabled);
        remove_role('vcv_test_hub_importer');
        wp_set_current_user(0);
        parent::tearDown();
    }

    protected function createImageAttachment($authorId)
    {
        $uploadDir = wp_upload_dir();
        $file = $uploadDir['path'] . '/vcv-test-attachment-' . wp_generate_password(8, false) . '.jpg';
        copy($this->pluginImage(), $file);
        $this->files[] = $file;

        $attachmentId = $this->factory->attachment->create_object(
            $file,
            0,
            [
                'post_mime_type' => 'image/jpeg',
                'post_author' => $authorId,
            ]
        );
        $this->attachments[] = $attachmentId;

        return $attachmentId;
    }

    /**
     * 960x640 image in the plugin folder (outside uploads).
     */
    protected function pluginImage()
    {
        return VCV_PLUGIN_DIR_PATH . 'elements/singleImage/singleImage/public/single-image.jpg';
    }

    /**
     * 520x240 image in the plugin folder (outside uploads).
     */
    protected function otherPluginImage()
    {
        return VCV_PLUGIN_DIR_PATH . 'elements/singleImage/singleImage/public/preview-single-image.jpg';
    }

    protected function updateAttachment($attachmentId, $path = null)
    {
        $data = ['vcv-attachment-id' => $attachmentId];
        if ($path !== null) {
            $data['vcv-attachment-path'] = $path;
        }
        vchelper('Request')->setData($data);

        return vchelper('Filters')->fire($this->action, '');
    }

    protected function grantHubAccess()
    {
        $user = wp_get_current_user();
        $user->add_cap('install_plugins');
        if (vcvenv('VCV_ADDON_ROLE_MANAGER_ENABLED')) {
            $user->add_cap('vcv_access_rules__hub_elements_templates_blocks');
        }
    }

    protected function createAdminAttachment()
    {
        $adminId = $this->factory->user->create(['role' => 'administrator']);

        return $this->createImageAttachment($adminId);
    }

    protected function assertMetadataNotChanged($attachmentId)
    {
        $this->assertEmpty(wp_get_attachment_metadata($attachmentId));
    }

    public function testContributorCannotUpdateAttachmentMeta()
    {
        $attachmentId = $this->createAdminAttachment();
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        wp_set_current_user($contributorId);

        // A valid image path: without the access check its metadata would be written to the attachment.
        $result = $this->updateAttachment($attachmentId, $this->otherPluginImage());

        $this->assertFalse($result['status']);
        $this->assertMetadataNotChanged($attachmentId);
    }

    public function testEditorCannotUpdateAttachmentMeta()
    {
        $attachmentId = $this->createAdminAttachment();
        $editorId = $this->factory->user->create(['role' => 'editor']);
        wp_set_current_user($editorId);

        $result = $this->updateAttachment($attachmentId);

        $this->assertFalse($result['status']);
        $this->assertMetadataNotChanged($attachmentId);
    }

    public function testAuthorCannotUpdateOwnAttachmentMeta()
    {
        $authorId = $this->factory->user->create(['role' => 'author']);
        $attachmentId = $this->createImageAttachment($authorId);
        wp_set_current_user($authorId);

        $result = $this->updateAttachment($attachmentId);

        $this->assertFalse($result['status']);
        $this->assertMetadataNotChanged($attachmentId);
    }

    public function testAdminUpdatesAttachmentMeta()
    {
        $adminId = $this->factory->user->create(['role' => 'administrator']);
        wp_set_current_user($adminId);
        $this->grantHubAccess();
        $attachmentId = $this->createImageAttachment($adminId);

        $result = $this->updateAttachment($attachmentId);

        $this->assertTrue($result['status']);
        $metadata = wp_get_attachment_metadata($attachmentId);
        $this->assertSame(960, (int)$metadata['width']);
        $this->assertSame(640, (int)$metadata['height']);
        $this->assertSame(get_post_meta($attachmentId, '_wp_attached_file', true), $metadata['file']);
    }

    public function testRequestPathIsIgnored()
    {
        $adminId = $this->factory->user->create(['role' => 'administrator']);
        wp_set_current_user($adminId);
        $this->grantHubAccess();
        $attachmentId = $this->createImageAttachment($adminId);

        $result = $this->updateAttachment($attachmentId, $this->otherPluginImage());

        $this->assertTrue($result['status']);
        $metadata = wp_get_attachment_metadata($attachmentId);
        $this->assertSame(960, (int)$metadata['width']);
        $this->assertSame(640, (int)$metadata['height']);
        $this->assertSame(get_post_meta($attachmentId, '_wp_attached_file', true), $metadata['file']);
    }

    public function testHubImporterUpdatesOwnAttachmentMeta()
    {
        // Hub access and edit_posts only: no edit_others_posts, no edit_published_posts.
        add_role(
            'vcv_test_hub_importer',
            'VCV Test Hub Importer',
            ['read' => true, 'edit_posts' => true, 'upload_files' => true, 'install_plugins' => true]
        );
        $userId = $this->factory->user->create(['role' => 'vcv_test_hub_importer']);
        wp_set_current_user($userId);
        $this->grantHubAccess();
        $attachmentId = $this->createImageAttachment($userId);
        $this->assertSame('inherit', get_post($attachmentId)->post_status);

        $result = $this->updateAttachment($attachmentId);

        $this->assertTrue($result['status']);
        $metadata = wp_get_attachment_metadata($attachmentId);
        $this->assertSame(960, (int)$metadata['width']);
    }

    public function testManageOptionsUserUpdatesAttachmentMeta()
    {
        // Runs the Update screen without install_plugins (DISALLOW_FILE_MODS, multisite site admin).
        $attachmentId = $this->createAdminAttachment();
        $editorId = $this->factory->user->create(['role' => 'editor']);
        wp_set_current_user($editorId);
        wp_get_current_user()->add_cap('manage_options');

        $this->assertTrue($this->updateAttachment($attachmentId)['status']);
        $this->assertSame(960, (int)wp_get_attachment_metadata($attachmentId)['width']);
    }

    public function testHubAccessWithoutEditPostIsRejected()
    {
        // Hub access, but no edit_others_posts: can't change the admin's attachment.
        add_role(
            'vcv_test_hub_importer',
            'VCV Test Hub Importer',
            ['read' => true, 'edit_posts' => true, 'upload_files' => true, 'install_plugins' => true]
        );
        $attachmentId = $this->createAdminAttachment();
        $userId = $this->factory->user->create(['role' => 'vcv_test_hub_importer']);
        wp_set_current_user($userId);
        $this->grantHubAccess();

        $this->assertFalse($this->updateAttachment($attachmentId)['status']);
        $this->assertMetadataNotChanged($attachmentId);
    }

    public function testRoleManagerRequiresTemplatesHubPart()
    {
        VcvEnv::set('VCV_ADDON_ROLE_MANAGER_ENABLED', true);
        $attachmentId = $this->createAdminAttachment();
        $editorId = $this->factory->user->create(['role' => 'editor']);
        wp_set_current_user($editorId);
        $user = wp_get_current_user();
        $user->add_cap('vcv_access_rules__hub_addons');

        $this->assertFalse($this->updateAttachment($attachmentId)['status']);
        $this->assertMetadataNotChanged($attachmentId);

        $user->add_cap('vcv_access_rules__hub_elements_templates_blocks');

        $this->assertTrue($this->updateAttachment($attachmentId)['status']);
        $this->assertSame(960, (int)wp_get_attachment_metadata($attachmentId)['width']);
    }

    public function testAttachmentOutsideUploadsIsRejected()
    {
        $adminId = $this->factory->user->create(['role' => 'administrator']);
        wp_set_current_user($adminId);
        $this->grantHubAccess();
        $attachmentId = $this->createImageAttachment($adminId);

        // An existing image outside uploads.
        update_post_meta($attachmentId, '_wp_attached_file', $this->pluginImage());
        $this->assertFalse($this->updateAttachment($attachmentId)['status']);
        $this->assertMetadataNotChanged($attachmentId);

        // A traversal out of uploads to the same image.
        $relative = '../' . str_repeat('../', 10) . ltrim($this->pluginImage(), '/');
        update_post_meta($attachmentId, '_wp_attached_file', $relative);
        $this->assertFalse($this->updateAttachment($attachmentId)['status']);
        $this->assertMetadataNotChanged($attachmentId);

        // Any scheme, not a local file.
        update_post_meta($attachmentId, '_wp_attached_file', 'zip://' . $this->pluginImage() . '#vcv-test-image.jpg');
        $this->assertFalse($this->updateAttachment($attachmentId)['status']);
        $this->assertMetadataNotChanged($attachmentId);
    }

    public function testMissingAttachmentFileIsRejected()
    {
        $adminId = $this->factory->user->create(['role' => 'administrator']);
        wp_set_current_user($adminId);
        $this->grantHubAccess();
        $attachmentId = $this->createImageAttachment($adminId);

        update_post_meta($attachmentId, '_wp_attached_file', 'vcv-test-missing-' . wp_generate_password(8, false) . '.jpg');

        $this->assertFalse($this->updateAttachment($attachmentId)['status']);
        $this->assertMetadataNotChanged($attachmentId);
    }

    public function testOtherPostTypesAreRejected()
    {
        $adminId = $this->factory->user->create(['role' => 'administrator']);
        wp_set_current_user($adminId);
        $this->grantHubAccess();
        $postId = $this->factory->post->create(['post_author' => $adminId]);

        $this->assertFalse($this->updateAttachment($postId)['status']);
        $this->assertFalse($this->updateAttachment(0)['status']);
        $this->assertFalse($this->updateAttachment(['1'])['status']);
    }

    public function testWindowsPathsAreCompared()
    {
        $controller = vcapp(\VisualComposer\Modules\Hub\Templates\TemplatesUpdater::class);
        $method = new ReflectionMethod($controller, 'isPathInsideDir');
        $method->setAccessible(true);

        $this->assertTrue(
            $method->invoke($controller, 'C:\\www\\wp-content\\uploads\\2026\\12\\a.jpg', 'C:\\www\\wp-content\\uploads')
        );
        $this->assertTrue(
            $method->invoke($controller, 'c:\\www\\wp-content\\uploads\\a.jpg', 'C:\\www\\wp-content\\uploads\\')
        );
        $this->assertFalse(
            $method->invoke($controller, 'C:\\www\\wp-content\\uploads-other\\a.jpg', 'C:\\www\\wp-content\\uploads')
        );
        $this->assertFalse(
            $method->invoke($controller, 'C:\\www\\vcv-test-file.txt', 'C:\\www\\wp-content\\uploads')
        );
        $this->assertTrue($method->invoke($controller, '/var/www/uploads/2026/a.jpg', '/var/www/uploads'));
        $this->assertFalse($method->invoke($controller, '/var/www/uploads2/a.jpg', '/var/www/uploads'));
    }
}
