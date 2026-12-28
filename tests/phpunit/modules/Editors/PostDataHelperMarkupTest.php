<?php

class PostDataHelperMarkupTest extends WP_UnitTestCase
{
    protected $markup = '<span class="vcvhelper" data-vcvs-html="&lt;b&gt;x&lt;/b&gt;" DATA-VCVS-other="y">Excerpt</span>'
        . '<!--[vcvSourceHtml]<b>t</b>[/vcvSourceHtml]-->';

    protected static $addValues = false;

    public function tearDown(): void
    {
        self::$addValues = false;
        vchelper('Request')->setData([]);
        wp_set_current_user(0);
        parent::tearDown();
    }

    protected function assertNoHelperMarkup($value)
    {
        $this->assertSame(0, preg_match('/data-vcvs-|vcvSourceHtml/i', $value), $value);
    }

    public function testPostDataForTheEditorHasNoHelperMarkup()
    {
        $adminId = $this->factory->user->create(['role' => 'administrator']);
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        wp_set_current_user($adminId);
        $postId = $this->factory->post->create(
            [
                'post_author' => $contributorId,
                'post_status' => 'pending',
                'post_excerpt' => $this->markup,
            ]
        );
        // Values added by other listeners (custom fields, add-ons), also nested ones.
        self::$addValues = true;
        vchelper('Filters')->listen(
            'vcv:editor:data:postData',
            function ($postData) {
                if (self::$addValues) {
                    $postData['customMetaField:x'] = '<i data-vdata-vcvs-cvs-html="z">m</i>';
                    $postData['nested'] = ['a' => ['b' => '<u data-vcvs-html="z">n</u>'], 'c' => 3];
                }

                return $postData;
            },
            1000
        );

        $response = vchelper('Filters')->fire('vcv:ajax:getDynamicPost:adminNonce', [], ['sourceId' => $postId]);

        $postData = $response['postData'];
        $this->assertNoHelperMarkup($postData['post_excerpt']);
        $this->assertStringContainsString('class="vcvhelper"', $postData['post_excerpt']);
        $this->assertStringContainsString('Excerpt', $postData['post_excerpt']);
        $this->assertNoHelperMarkup($postData['customMetaField:x']);
        $this->assertStringContainsString('>m</i>', $postData['customMetaField:x']);
        $this->assertNoHelperMarkup($postData['nested']['a']['b']);
        $this->assertSame(3, $postData['nested']['c']);
        $this->assertSame((string)$postId, $postData['post_id']);
    }

    public function testPostDataWithoutHelperMarkupIsKept()
    {
        $adminId = $this->factory->user->create(['role' => 'administrator']);
        wp_set_current_user($adminId);
        $excerpt = '<p class="a" data-note="x">Say "hi" & it\'s data-vcv-ok</p>';
        $postId = $this->factory->post->create(['post_author' => $adminId, 'post_excerpt' => $excerpt]);

        $response = vchelper('Filters')->fire('vcv:ajax:getDynamicPost:adminNonce', [], ['sourceId' => $postId]);

        $this->assertSame(get_post_field('post_excerpt', $postId), $response['postData']['post_excerpt']);
    }
}
