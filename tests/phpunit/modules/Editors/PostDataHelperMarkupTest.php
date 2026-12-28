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

    protected function strip($value)
    {
        $method = new ReflectionMethod(
            \VisualComposer\Modules\Editors\DataAjax\PostDataController::class,
            'removeEditorHelperMarkup'
        );
        $method->setAccessible(true);

        return $method->invoke(vcapp(\VisualComposer\Modules\Editors\DataAjax\PostDataController::class), $value);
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
                    $postData['customMetaField:x'] = '<i title="t" data-vcvs-onclick="z">m</i>';
                    $postData['nested'] = ['a' => ['b' => '<u data-vcvs-html="z">n</u>'], 'c' => 3];
                }

                return $postData;
            },
            1000
        );

        $response = vchelper('Filters')->fire('vcv:ajax:getDynamicPost:adminNonce', [], ['sourceId' => $postId]);

        $postData = $response['postData'];
        $this->assertSame('<span class="vcvhelper"    >Excerpt</span><!---->', $postData['post_excerpt']);
        $this->assertSame('<i title="t"  >m</i>', $postData['customMetaField:x']);
        $this->assertSame('<u  >n</u>', $postData['nested']['a']['b']);
        $this->assertSame(3, $postData['nested']['c']);
        $this->assertSame((string)$postId, $postData['post_id']);
    }

    public function testWholeHelperAttributesAreRemoved()
    {
        $cases = [
            '<img src=x data-vcvs-onerror="1">' => '<img src=x  >',
            // Attributes on both sides stay apart.
            '<a on data-vcvs-y=1 error=1>t</a>' => '<a on   error=1>t</a>',
            '<a title="a>b" data-vcvs-html="x">t</a>' => '<a title="a>b"  >t</a>',
            "<b data-vcvs-a='1' DATA-VCVS-B=2 data-vcvs-c>x</b>" => '<b      >x</b>',
            '<b title="1"data-vcvs-a="2">x</b>' => '<b title="1" >x</b>',
            '<img/data-vcvs-onerror=1/src=x>' => '<img/ >',
            '<img src=x data-vcvs-onerror=1' => '<img src=x  ',
            '</b data-vcvs-x=1>' => '</b  >',
            '<!-- <a title=" --><img data-vcvs-onerror=1>' => '<!-- <a title=" --><img  >',
            '<!--> <img data-vcvs-a=1>' => '<!--> <img  >',
            // A comment with a marker is replaced, so the text around it can't join.
            '<<!--[vcvSourceHtml]x[/vcvSourceHtml]-->img src=x>' => '<<!---->img src=x>',
            // The content of raw text elements is text up to their end tag.
            '<textarea><!--</textarea><img data-vcvs-onerror=1>-->' => '<textarea><!--</textarea><img  >-->',
            '<TITLE><!--</title ><img data-vcvs-a=1>' => '<TITLE><!--</title ><img  >',
            '<script>"<a title=\'"</script><img data-vcvs-a=1>\'' => '<script>"<a title=\'"</script><img  >\'',
            // Helper names in parts that are copied as they are can't be read as live attributes.
            '<plaintext></plaintext><b data-vcvs-x=1>' => '<plaintext></plaintext><b data-vcvx-x=1>',
            '<style><b data-vcvs-x=1></style>' => '<style><b data-vcvx-x=1></style>',
            '<svg><style><img data-vcvs-onerror=1></style></svg>' => '<svg><style><img data-vcvx-onerror=1></style></svg>',
            '<math><title><img DATA-VCVS-a=1 title="[vcvSourceHtml]"></title></math>'
            => '<math><title><img data-vcvx-a=1 title="[vcvxourceHtml]"></title></math>',
            '<noscript><img data-vcvs-onerror=1></noscript>' => '<noscript><img data-vcvx-onerror=1></noscript>',
            '<!-- <img data-vcvs-a=1> -->' => '<!-- <img data-vcvx-a=1> -->',
            '<! <img data-vcvs-a=1>' => '<! <img data-vcvx-a=1>',
            '<? data-vcvs-y ?>' => '<? data-vcvx-y ?>',
            // The script ends at its first end tag here, so the rest is read as markup.
            '<script><!--<script></script><img data-vcvs-a=1></script>' => '<script><!--<script></script><img  ></script>',
            // A vertical tab is part of the tag name, so this is not a style element.
            "<style\v><img data-vcvs-a=1>" => "<style\v><img  >",
        ];
        foreach ($cases as $value => $expected) {
            $this->assertSame($expected, $this->strip($value), $value);
        }
    }

    public function testManyCommentsAreReadInOnePass()
    {
        $value = '<b data-vcvs-x="1">t</b>' . str_repeat('<!--a-->', 20000);
        $start = microtime(true);

        $result = $this->strip($value);

        $this->assertSame('<b  >t</b>' . str_repeat('<!--a-->', 20000), $result);
        $this->assertLessThan(2, microtime(true) - $start);
    }

    public function testTextAndOtherAttributesAreKept()
    {
        $values = [
            '<img title="data-vcvs-x=" alt=" onerror=1 ">',
            'text data-vcvs-x and vcvSourceHtml stay',
            '<a href="https://e.com/?q=data-vcvs-x">l</a>',
            '{"a":"data-vcvs-x"}',
            '<i data-vdata-vcvs-cvs-html="z">m</i>',
        ];
        foreach ($values as $value) {
            $this->assertSame($value, $this->strip($value));
        }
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
