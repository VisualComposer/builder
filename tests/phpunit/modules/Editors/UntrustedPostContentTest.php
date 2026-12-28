<?php

class UntrustedPostContentTest extends WP_UnitTestCase
{
    protected $content = '<!-- wp:paragraph --><p>Intro</p><!-- /wp:paragraph -->'
        . '<div class="vcvhelper" data-vcvs-html="&lt;b&gt;helper&lt;/b&gt;" data-note="kept">Helper text</div>';

    public function tearDown(): void
    {
        vchelper('Request')->setData([]);
        wp_set_current_user(0);
        parent::tearDown();
    }

    protected function getEditorPostContent($postId)
    {
        vchelper('Request')->setData(['vcv-source-id' => $postId]);
        vchelper('PostType')->setupPost($postId);

        return vchelper('Filters')->fire('vcv:ajax:getData:adminNonce', '', ['sourceId' => $postId]);
    }

    protected function createAdmin()
    {
        $adminId = $this->factory->user->create(['role' => 'administrator']);
        if (is_multisite()) {
            grant_super_admin($adminId);
        }

        return $adminId;
    }

    public function testPostContentOfUntrustedAuthorIsSanitizedForTheEditor()
    {
        $adminId = $this->createAdmin();
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        wp_set_current_user($adminId);
        $postId = $this->factory->post->create(
            [
                'post_author' => $contributorId,
                'post_status' => 'pending',
                'post_content' => $this->content,
            ]
        );

        $result = $this->getEditorPostContent($postId);

        $this->assertNotFalse($result['status']);
        $this->assertStringNotContainsString('data-vcvs-html', $result['post_content']);
        $this->assertStringContainsString('Helper text', $result['post_content']);
        $this->assertStringContainsString('data-note="kept"', $result['post_content']);
        $this->assertStringContainsString('<!-- wp:paragraph -->', $result['post_content']);
    }

    public function testPostContentOfTrustedAuthorIsKept()
    {
        $adminId = $this->createAdmin();
        wp_set_current_user($adminId);
        $postId = $this->factory->post->create(
            [
                'post_author' => $adminId,
                'post_status' => 'publish',
                'post_content' => $this->content,
            ]
        );

        $result = $this->getEditorPostContent($postId);

        $this->assertSame(get_post_field('post_content', $postId), $result['post_content']);
        $this->assertStringContainsString('data-vcvs-html', $result['post_content']);
    }

    public function testUntrustedLastEditorMakesContentUntrusted()
    {
        $adminId = $this->createAdmin();
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        wp_set_current_user($adminId);
        $postId = $this->factory->post->create(
            [
                'post_author' => $adminId,
                'post_status' => 'draft',
                'post_content' => $this->content,
            ]
        );
        update_post_meta($postId, '_edit_last', $contributorId);

        $result = $this->getEditorPostContent($postId);

        $this->assertStringNotContainsString('data-vcvs-html', $result['post_content']);
    }

    public function testSanitizeUntrustedPostContent()
    {
        $helper = vchelper('AccessUserCapabilities');

        $this->assertSame('', $helper->sanitizeUntrustedPostContent(''));
        $this->assertSame('', $helper->sanitizeUntrustedPostContent(null));
        $sanitized = $helper->sanitizeUntrustedPostContent(
            '<div DATA-VCVS-HTML="x" data-vcvs-other="y" class="a">Text</div><a href="javascript:void(0)">Link</a>'
        );
        $this->assertStringNotContainsStringIgnoringCase('data-vcvs-', $sanitized);
        $this->assertStringNotContainsString('javascript:', $sanitized);
        $this->assertStringContainsString('class="a"', $sanitized);
        $this->assertStringContainsString('Text', $sanitized);
    }
}
