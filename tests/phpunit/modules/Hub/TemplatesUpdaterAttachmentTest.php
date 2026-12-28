<?php

class TemplatesUpdaterAttachmentTest extends WP_UnitTestCase
{
    protected $action = 'vcv:ajax:hub:update:attachment:meta:adminNonce';

    protected $files = [];

    public function setUp(): void
    {
        parent::setUp();
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }

    public function tearDown(): void
    {
        vchelper('Request')->setData([]);
        foreach ($this->files as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }
        $this->files = [];
        wp_set_current_user(0);
        parent::tearDown();
    }

    protected function createImageAttachment($authorId)
    {
        $uploadDir = wp_upload_dir();
        $file = $uploadDir['path'] . '/vcv-test-attachment-' . wp_generate_password(8, false) . '.jpg';
        copy(VCV_PLUGIN_DIR_PATH . 'elements/singleImage/singleImage/public/single-image.jpg', $file);
        $this->files[] = $file;

        return $this->factory->attachment->create_object(
            $file,
            0,
            [
                'post_mime_type' => 'image/jpeg',
                'post_author' => $authorId,
            ]
        );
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

    public function testContributorCannotUpdateAttachmentMeta()
    {
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        $attachmentId = $this->createImageAttachment($contributorId);
        wp_set_current_user($contributorId);

        $result = $this->updateAttachment($attachmentId);

        $this->assertFalse($result['status']);
        $this->assertEmpty(wp_get_attachment_metadata($attachmentId));
    }

    public function testRequestPathIsIgnored()
    {
        $adminId = $this->factory->user->create(['role' => 'administrator']);
        wp_set_current_user($adminId);
        $this->grantHubAccess();
        $attachmentId = $this->createImageAttachment($adminId);
        $otherFile = VCV_PLUGIN_DIR_PATH . 'elements/singleImage/singleImage/public/preview-single-image.jpg';

        $result = $this->updateAttachment($attachmentId, $otherFile);

        $this->assertTrue($result['status']);
        $metadata = wp_get_attachment_metadata($attachmentId);
        $this->assertSame(960, (int)$metadata['width']);
        $this->assertSame(640, (int)$metadata['height']);
        $this->assertSame(get_post_meta($attachmentId, '_wp_attached_file', true), $metadata['file']);
    }

    public function testAttachmentOutsideUploadsIsRejected()
    {
        $adminId = $this->factory->user->create(['role' => 'administrator']);
        wp_set_current_user($adminId);
        $this->grantHubAccess();
        $attachmentId = $this->createImageAttachment($adminId);

        update_post_meta($attachmentId, '_wp_attached_file', 'php://filter/resource=' . ABSPATH . 'wp-config.php');
        $this->assertFalse($this->updateAttachment($attachmentId)['status']);

        update_post_meta($attachmentId, '_wp_attached_file', '../../wp-config.php');
        $this->assertFalse($this->updateAttachment($attachmentId)['status']);
    }

    public function testOtherPostTypesAreRejected()
    {
        $adminId = $this->factory->user->create(['role' => 'administrator']);
        wp_set_current_user($adminId);
        $this->grantHubAccess();
        $postId = $this->factory->post->create(['post_author' => $adminId]);

        $this->assertFalse($this->updateAttachment($postId)['status']);
    }
}
