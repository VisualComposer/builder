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

    protected function createPost($authorId, $content, $status = 'publish')
    {
        return $this->factory->post->create(
            [
                'post_author' => $authorId,
                'post_status' => $status,
                'post_content' => $content,
            ]
        );
    }

    public function testPostContentOfUntrustedAuthorIsSanitizedForTheEditor()
    {
        $adminId = $this->createAdmin();
        foreach (['contributor', 'author'] as $role) {
            $authorId = $this->factory->user->create(['role' => $role]);
            wp_set_current_user($adminId);
            $postId = $this->createPost($authorId, $this->content, 'pending');

            $result = $this->getEditorPostContent($postId);

            $this->assertTrue($result['status'], $role);
            $this->assertStringNotContainsString('data-vcvs-html', $result['post_content'], $role);
            $this->assertStringContainsString('Helper text', $result['post_content'], $role);
            $this->assertStringContainsString('data-note="kept"', $result['post_content'], $role);
            $this->assertStringContainsString('<!-- wp:paragraph -->', $result['post_content'], $role);
        }
    }

    public function testPostContentIsSanitizedForAnEditorToo()
    {
        $editorId = $this->factory->user->create(['role' => 'editor']);
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        wp_set_current_user($editorId);
        $postId = $this->createPost($contributorId, $this->content, 'pending');

        $result = $this->getEditorPostContent($postId);

        $this->assertTrue($result['status']);
        $this->assertStringNotContainsString('data-vcvs-html', $result['post_content']);
    }

    public function testPostContentOfTrustedAuthorIsKept()
    {
        $adminId = $this->createAdmin();
        wp_set_current_user($adminId);
        $postId = $this->createPost($adminId, $this->content);

        $result = $this->getEditorPostContent($postId);

        $this->assertSame(get_post_field('post_content', $postId), $result['post_content']);
        $this->assertStringContainsString('data-vcvs-html', $result['post_content']);
    }

    public function testUntrustedLastEditorMakesContentUntrusted()
    {
        $adminId = $this->createAdmin();
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        wp_set_current_user($adminId);
        $postId = $this->createPost($adminId, $this->content, 'draft');
        update_post_meta($postId, '_edit_last', $contributorId);

        $result = $this->getEditorPostContent($postId);

        $this->assertStringNotContainsString('data-vcvs-html', $result['post_content']);
    }

    public function testDeletedAuthorAndEmptyContent()
    {
        global $wpdb;
        $adminId = $this->createAdmin();
        wp_set_current_user($adminId);
        $postId = $this->createPost($adminId, $this->content, 'draft');
        // An author that no longer exists is not trusted.
        $wpdb->update($wpdb->posts, ['post_author' => 987654321], ['ID' => $postId]);
        clean_post_cache($postId);

        $result = $this->getEditorPostContent($postId);

        $this->assertStringNotContainsString('data-vcvs-html', $result['post_content']);

        $emptyPostId = $this->createPost($adminId, '', 'draft');
        $wpdb->update($wpdb->posts, ['post_author' => 987654321], ['ID' => $emptyPostId]);
        clean_post_cache($emptyPostId);

        $result = $this->getEditorPostContent($emptyPostId);

        $this->assertSame('', $result['post_content']);
    }

    public function testRevisionContentIsCheckedByRevisionAndParentAuthor()
    {
        $adminId = $this->createAdmin();
        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        wp_set_current_user($adminId);
        $postId = $this->createPost($adminId, $this->content, 'draft');
        $revisionArgs = [
            'post_type' => 'revision',
            'post_parent' => $postId,
            'post_status' => 'inherit',
            'post_content' => $this->content,
        ];
        $untrustedRevisionId = $this->factory->post->create($revisionArgs + ['post_author' => $contributorId]);
        $trustedRevisionId = $this->factory->post->create($revisionArgs + ['post_author' => $adminId]);

        $helper = vchelper('AccessUserCapabilities');
        $this->assertFalse($helper->isContentAuthorTrusted($untrustedRevisionId));
        $this->assertTrue($helper->isContentAuthorTrusted($trustedRevisionId));

        // The editor can load a revision as its source.
        $result = $this->getEditorPostContent($untrustedRevisionId);
        $this->assertTrue($result['status']);
        $this->assertStringNotContainsString('data-vcvs-html', $result['post_content']);

        $result = $this->getEditorPostContent($trustedRevisionId);
        $this->assertStringContainsString('data-vcvs-html', $result['post_content']);
    }

    public function testSanitizeUntrustedPostContent()
    {
        $helper = vchelper('AccessUserCapabilities');

        $this->assertSame('', $helper->sanitizeUntrustedPostContent(''));
        $this->assertSame('', $helper->sanitizeUntrustedPostContent(null));
        $sanitized = $helper->sanitizeUntrustedPostContent(
            '<div DATA-VCVS-HTML="x" data-vcvs-other="y" class="a">Text</div><a href="javascript:void(0)">Link</a>'
            . '<div/data-vcvs-html="x">Slash</div>'
        );
        $this->assertSame(0, preg_match('/data-vcvs-/i', $sanitized));
        $this->assertStringNotContainsString('javascript:', $sanitized);
        $this->assertStringContainsString('class="a"', $sanitized);
        $this->assertStringContainsString('Text', $sanitized);
        $this->assertStringContainsString('Slash', $sanitized);
    }

    public function testSanitizeUntrustedPostContentKeepsTextShortcodesAndBlockMarkers()
    {
        $helper = vchelper('AccessUserCapabilities');
        $content = '<!-- wp:heading {"level":2} --><h2>Say "hi", it\'s `here`</h2><!-- /wp:heading -->'
            . '<!-- wp:latest-posts {"postsToShow":3} /-->'
            . "\n" . '[gallery ids="1,2"]' . "\n"
            . '<p>[caption id="attachment_1" align="alignleft"]Caption "text"[/caption]</p>'
            . '<p>a</p><!--more Read on--><p>b</p><!--nextpage-->'
            . '<p><a href="https://example.com/" title="x">Link</a> <img src="https://example.com/a.jpg" alt="Alt text"></p>';

        $sanitized = $helper->sanitizeUntrustedPostContent($content);

        $this->assertStringContainsString('<!-- wp:heading {"level":2} -->', $sanitized);
        $this->assertStringContainsString('<!-- /wp:heading -->', $sanitized);
        $this->assertStringContainsString('<!-- wp:latest-posts {"postsToShow":3} /-->', $sanitized);
        $this->assertStringContainsString('Say &quot;hi&quot;, it&#039;s &#096;here&#096;', $sanitized);
        // Shortcodes keep their quotes, so they work after the editor saves the content.
        $this->assertStringContainsString("\n" . '[gallery ids="1,2"]' . "\n", $sanitized);
        // Only the opening tag keeps its quotes, enclosed content is text.
        $this->assertStringContainsString(
            '[caption id="attachment_1" align="alignleft"]Caption &quot;text&quot;[/caption]',
            $sanitized
        );
        $this->assertStringContainsString('<!--more Read on-->', $sanitized);
        $this->assertStringContainsString('<!--nextpage-->', $sanitized);
        $this->assertStringContainsString('<a href="https://example.com/" title="x">Link</a>', $sanitized);
        $this->assertStringContainsString('alt="Alt text"', $sanitized);
    }

    public function testSanitizeUntrustedPostContentRemovesOtherComments()
    {
        $helper = vchelper('AccessUserCapabilities');
        $content = '<p>a</p><!-- note <div class="vcvhelper" data-vcvs-html="&lt;b&gt;x&lt;/b&gt;"> -->'
            . '<!--[vcvSourceHtml]<div class="vcvhelper" data-vcvs-html="&lt;b&gt;x&lt;/b&gt;"></div>[/vcvSourceHtml]-->'
            . '<!--[vcvSourceHtml]text[/vcvSourceHtml]-->'
            . '<!-- wp:paragraph {"a":"<div data-vcvs-html=x>"} --><p>b</p><!-- /wp:paragraph -->'
            . '<!-- wp:vcv-gutenberg-blocks/dynamic-field-block {"value":"post_title","currentValue":"<b>t</b>"} -->'
            . '<p>c</p><!-- /wp:vcv-gutenberg-blocks/dynamic-field-block -->'
            // Removing a comment must not join its neighbours into a new comment.
            . '<!<!-- x -->--[vcvSourceHtml]<div class="vcvhelper" data-vcvs-html="p"></div>[/vcvSourceHtml]-->'
            . '<!-<!-- x -->-[vcvSourceHtml]<div class="vcvhelper" data-vcvs-html="p"></div>[/vcvSourceHtml]-->'
            . '<<!-- x -->!--[vcvSourceHtml]<div class="vcvhelper" data-vcvs-html="p"></div>[/vcvSourceHtml]-->';

        $sanitized = $helper->sanitizeUntrustedPostContent($content);

        $this->assertSame(0, preg_match('/data-vcvs-/i', $sanitized));
        $this->assertStringNotContainsString('<!--[vcvSourceHtml]', $sanitized);
        $this->assertStringNotContainsString('<!-- note', $sanitized);
        $this->assertStringContainsString('<!-- /wp:paragraph -->', $sanitized);
        $this->assertStringContainsString('<!-- /wp:vcv-gutenberg-blocks/dynamic-field-block -->', $sanitized);
        $this->assertStringContainsString('<p>c</p>', $sanitized);
    }

    public function testSanitizeUntrustedPostContentDoesNotRestoreQuotesOfPluginShortcodes()
    {
        $helper = vchelper('AccessUserCapabilities');
        $content = '[vcvUploadUrl key="x"] [caption id="a"][vcvUploadUrl class="x" ][/caption]'
            . '[gallery ids="1" x=\'[vcvUploadUrl key="k"]\']';

        $sanitized = $helper->sanitizeUntrustedPostContent($content);

        $this->assertSame(0, preg_match('/\[vcv[^\]]*"/i', $sanitized));
        $this->assertStringContainsString('[vcvUploadUrl key=&quot;x&quot;]', $sanitized);
        $this->assertStringContainsString('[caption id="a"][vcvUploadUrl class=&quot;x&quot;', $sanitized);
        $this->assertStringContainsString('[vcvUploadUrl key=&quot;k&quot;]', $sanitized);
    }

    public function testSanitizeUntrustedPostContentRemovesCodeShortcodes()
    {
        $helper = vchelper('AccessUserCapabilities');

        $this->assertSame('<p>a  b</p>', $helper->sanitizeUntrustedPostContent('<p>a [vcv_widgets x="1"] b</p>'));
        $this->assertSame(
            '<p>a x b</p>',
            $helper->sanitizeUntrustedPostContent('<p>a [vcv_encoded_shortcode]x[/vcv_encoded_shortcode] b</p>')
        );
        $this->assertSame('<p></p>', $helper->sanitizeUntrustedPostContent('<p>[vcvSingleImage src="x"]</p>'));
        // Forms that become one when the editor parses the content: the content is not imported.
        $forms = [
            '<p>&#91;vcv_widgets x=1]</p>',
            '<p>&#x5b;vcv_widgets]</p>',
            '<p>&lbrack;vcv_widgets]</p>',
            '<p>&#91vcv_widgets]</p>',
            '<p>&amp;#91;vcv_widgets]</p>',
            '<p>[</b>vcv_widgets x="1"]</p>',
            '<p>[<span class="vcvhelper"></span>vcv_widgets]</p>',
            '<p>[<!-- x -->vcv_widgets]</p>',
        ];
        foreach ($forms as $form) {
            $this->assertSame('', $helper->sanitizeUntrustedPostContent($form), $form);
        }
        // Other shortcodes are kept with their quotes.
        $content = '<p>Say "hi" [gallery ids="1,2"]</p><!-- wp:paragraph --><p>t</p><!-- /wp:paragraph -->';
        $this->assertSame(
            '<p>Say &quot;hi&quot; [gallery ids="1,2"]</p><!-- wp:paragraph --><p>t</p><!-- /wp:paragraph -->',
            $helper->sanitizeUntrustedPostContent($content)
        );
    }

    public function testSanitizeUntrustedPostContentRemovesTheHelperClass()
    {
        $helper = vchelper('AccessUserCapabilities');

        // The editor removes helpers with their content, which would join the text around them.
        $this->assertSame('', $helper->sanitizeUntrustedPostContent('<p>[<span class="vcvhelper">x</span>vcv_widgets key="k"]</p>'));
        $this->assertSame(
            '<p>[vcv_<b>]</b>widgets]</p>',
            $helper->sanitizeUntrustedPostContent('<p>[vcv_<b class="vcvhelper">]</b>widgets]</p>')
        );
        $this->assertSame(
            '<p>[vc<b class="x">]</b>v_widgets]</p>',
            $helper->sanitizeUntrustedPostContent('<p>[vc<b class="VcvHelper x">]</b>v_widgets]</p>')
        );
        $this->assertSame(
            '<p><b>t</b></p>',
            $helper->sanitizeUntrustedPostContent('<p><b class="vcv&#104;elper">t</b></p>')
        );
        $classes = ['<b CLASS="vcvhelper">t</b>', "<b class='vcvhelper'>t</b>", '<b class=vcvhelper>t</b>', '<b class="x" class="vcvhelper">t</b>'];
        foreach ($classes as $content) {
            $this->assertSame(0, preg_match('/vcvhelper/i', $helper->sanitizeUntrustedPostContent($content)), $content);
        }
        // Other classes are kept as they are.
        $this->assertSame(
            '<p class="a vcvhelper-x">t</p>',
            $helper->sanitizeUntrustedPostContent('<p class="a vcvhelper-x">t</p>')
        );
    }

    public function testSanitizeUntrustedPostContentRemovesTablesThatAreNotWellFormed()
    {
        $helper = vchelper('AccessUserCapabilities');

        // The browser moves text and tags out of such tables, so the table tags are removed.
        $this->assertSame('', $helper->sanitizeUntrustedPostContent('<p>[</p><table><tr><td>c</td></tr>vcv_widgets]</table>'));
        $this->assertSame(
            '',
            $helper->sanitizeUntrustedPostContent('[<table><tr><td>c</td></tr>vc<b>v_w</b>idgets]</table>')
        );
        $this->assertSame(
            '<b>x</b>c',
            $helper->sanitizeUntrustedPostContent('<table><tr><b>x</b><td>c</td></tr></table>')
        );
        $notWellFormed = [
            '[vc<table><tr><td>x</tbody>v_widgets]</table>',
            '[vc<table><td>x</tr>v_widgets]</table>',
            '[vc<table><tr><td>x<table></td></table></tr>v_widgets]</table>',
            '[vc<table><tr><td>xv_widgets]',
        ];
        foreach ($notWellFormed as $content) {
            $this->assertSame('[vcxv_widgets]', $helper->sanitizeUntrustedPostContent($content));
        }
        // Well-formed tables stay, also with a row directly in the table.
        $tables = [
            "<table><caption>Cap</caption>\n<tbody><tr><td>a<table><tr><td>b</td></tr></table>c</td>"
            . "<th>d</th></tr></tbody></table><p>after</p>",
            '<figure class="wp-block-table"><table><thead><tr><th>h</th></tr></thead><tbody><tr><td>a</td></tr>'
            . '</tbody><tfoot><tr><td>f</td></tr></tfoot></table><figcaption>c</figcaption></figure>',
            "<table>\n<colgroup><col></colgroup>\n<tr>\n<td><p>a</p></td>\n</tr>\n</table>",
        ];
        foreach ($tables as $table) {
            $this->assertSame($table, $helper->sanitizeUntrustedPostContent($table));
        }
    }
}
