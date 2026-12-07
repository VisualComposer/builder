<?php

class HelpersNonceTest extends WP_UnitTestCase
{
    public function tearDown(): void
    {
        vchelper('Request')->setData([]);
        wp_set_current_user(0);
        parent::tearDown();
    }

    public function testNonceHelper()
    {
        /**
         * @var $helper VisualComposer\Helpers\Nonce
         */
        $helper = vcapp('VisualComposer\Helpers\Nonce');

        $this->assertTrue(is_object($helper), 'Nonce helper should be an object');
    }

    public function testVerifyPageEditableNonce()
    {
        $nonceHelper = vchelper('Nonce');
        wp_set_current_user(1);
        $postId = $this->factory->post->create(['post_author' => 1]);
        $otherPostId = $this->factory->post->create(['post_author' => 1]);

        $pageEditableNonce = $nonceHelper->pageEditable($postId);

        $this->assertNotEmpty($pageEditableNonce);
        $this->assertTrue($nonceHelper->verifyPageEditable($pageEditableNonce, $postId));
        $this->assertFalse($nonceHelper->verifyPageEditable($pageEditableNonce, $otherPostId), 'bound to post');
        $this->assertFalse($nonceHelper->verifyPageEditable($pageEditableNonce), 'post id required');
        $this->assertFalse($nonceHelper->pageEditable(), 'no nonce without post id');
    }

    public function testPageEditableNonceIsBoundToUser()
    {
        $nonceHelper = vchelper('Nonce');
        $editorId = $this->factory->user->create(['role' => 'editor']);
        $otherEditorId = $this->factory->user->create(['role' => 'editor']);
        $postId = $this->factory->post->create(['post_author' => $editorId]);

        wp_set_current_user($editorId);
        $pageEditableNonce = $nonceHelper->pageEditable($postId);
        $this->assertTrue($nonceHelper->verifyPageEditable($pageEditableNonce, $postId));

        wp_set_current_user($otherEditorId);
        $this->assertFalse($nonceHelper->verifyPageEditable($pageEditableNonce, $postId));
    }

    public function testPageEditableNonceRequiresEditPost()
    {
        $nonceHelper = vchelper('Nonce');
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        $postId = $this->factory->post->create(['post_author' => 1, 'post_status' => 'publish']);

        wp_set_current_user($contributorId);
        $this->assertFalse($nonceHelper->pageEditable($postId));
    }

    public function testIsPageEditableRequiresEditPost()
    {
        $nonceHelper = vchelper('Nonce');
        $frontendHelper = vchelper('Frontend');
        $requestHelper = vchelper('Request');
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        $ownPostId = $this->factory->post->create(['post_author' => $contributorId, 'post_status' => 'draft']);
        $postId = $this->factory->post->create(['post_author' => 1, 'post_status' => 'publish']);

        wp_set_current_user($contributorId);
        $ownNonce = $nonceHelper->pageEditable($ownPostId);
        $this->assertNotEmpty($ownNonce);

        $requestHelper->setData(['vcv-editable' => '1', 'vcv-source-id' => $ownPostId, 'vcv-nonce' => $ownNonce]);
        $this->assertTrue($frontendHelper->isPageEditable());

        $requestHelper->setData(['vcv-editable' => '1', 'vcv-source-id' => $postId, 'vcv-nonce' => $ownNonce]);
        $this->assertFalse($frontendHelper->isPageEditable());

        // Valid nonce, but the user can no longer edit the post.
        wp_update_post(['ID' => $ownPostId, 'post_author' => 1]);
        $requestHelper->setData(['vcv-editable' => '1', 'vcv-source-id' => $ownPostId, 'vcv-nonce' => $ownNonce]);
        $this->assertTrue($nonceHelper->verifyPageEditable($ownNonce, $ownPostId));
        $this->assertFalse($frontendHelper->isPageEditable());
    }

    public function testPageEditableLeavesSecondaryQueriesAlone()
    {
        $nonceHelper = vchelper('Nonce');
        $requestHelper = vchelper('Request');
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        $ownPostId = $this->factory->post->create(['post_author' => $contributorId, 'post_status' => 'draft']);
        $otherDraftId = $this->factory->post->create(
            ['post_author' => 1, 'post_status' => 'draft', 'post_title' => 'other draft']
        );

        wp_set_current_user($contributorId);
        $requestHelper->setData(
            [
                'vcv-editable' => '1',
                'vcv-source-id' => $ownPostId,
                'vcv-nonce' => $nonceHelper->pageEditable($ownPostId),
            ]
        );
        $query = new WP_Query(['post_type' => 'post', 'posts_per_page' => -1, 'fields' => 'ids']);

        $this->assertNotContains($otherDraftId, $query->posts);
    }

    public function testPasswordProtectedPostStaysProtected()
    {
        $nonceHelper = vchelper('Nonce');
        $requestHelper = vchelper('Request');
        $editorId = $this->factory->user->create(['role' => 'editor']);
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        $protectedId = $this->factory->post->create(
            ['post_author' => $editorId, 'post_status' => 'publish', 'post_password' => 'secret']
        );
        $ownPostId = $this->factory->post->create(['post_author' => $contributorId, 'post_status' => 'draft']);

        // Contributor with a valid nonce for an own post.
        wp_set_current_user($contributorId);
        $ownNonce = $nonceHelper->pageEditable($ownPostId);
        $requestHelper->setData(['vcv-editable' => '1', 'vcv-source-id' => $protectedId, 'vcv-nonce' => $ownNonce]);
        $this->assertTrue(post_password_required($protectedId));
        $requestHelper->setData(['vcv-editable' => '1', 'vcv-source-id' => $ownPostId, 'vcv-nonce' => $ownNonce]);
        $this->assertTrue(post_password_required($protectedId));

        // Editor of the post opening it in the editor.
        wp_set_current_user($editorId);
        $nonce = $nonceHelper->pageEditable($protectedId);
        $requestHelper->setData(['vcv-editable' => '1', 'vcv-source-id' => $protectedId, 'vcv-nonce' => $nonce]);
        $this->assertFalse(post_password_required($protectedId));

        // Editor's request does not unlock other protected posts.
        $otherProtectedId = $this->factory->post->create(
            ['post_author' => 1, 'post_status' => 'publish', 'post_password' => 'secret']
        );
        $this->assertTrue(post_password_required($otherProtectedId));
    }
}
