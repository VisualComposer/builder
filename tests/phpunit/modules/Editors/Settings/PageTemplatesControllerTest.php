<?php

class PageTemplatesControllerTest extends WP_UnitTestCase
{
    /**
     * An existing file, so the fallback template handler keeps it.
     *
     * @var string
     */
    protected $originalTemplate = __FILE__;

    public function tearDown(): void
    {
        vchelper('Request')->setData([]);
        wp_set_current_user(0);
        remove_all_filters('theme_page_templates');
        remove_all_filters('theme_post_templates');
        unset($GLOBALS['post']);
        parent::tearDown();
    }

    protected function registerTemplate($template, $postType = 'page')
    {
        add_filter(
            'theme_' . $postType . '_templates',
            function ($templates) use ($template) {
                $templates[ $template ] = 'Test template';

                return $templates;
            }
        );
    }

    protected function openPost($postId, $request = [], $pageEditable = false)
    {
        if ($pageEditable) {
            $request['vcv-editable'] = '1';
            $request['vcv-source-id'] = (string)$postId;
            $request['vcv-nonce'] = vchelper('Nonce')->pageEditable($postId);
        }
        $this->go_to(get_permalink($postId));
        vchelper('Request')->setData($request);
    }

    protected function createAdmin()
    {
        $userId = $this->factory->user->create(['role' => 'administrator']);
        wp_set_current_user($userId);

        return $userId;
    }

    protected function renderTemplate()
    {
        return apply_filters('template_include', $this->originalTemplate);
    }

    public function testLayoutRequestIsIgnoredOutsideTheEditor()
    {
        $this->registerTemplate('embed.php');
        $pageId = $this->factory->post->create(['post_type' => 'page']);
        $request = ['vcv-template-type' => 'vc-custom-layout', 'vcv-template' => 'theme:embed.php'];

        $this->openPost($pageId, $request);
        $this->assertSame($this->originalTemplate, $this->renderTemplate(), 'logged out');

        $this->createAdmin();
        $this->openPost($pageId, $request);
        $this->assertSame($this->originalTemplate, $this->renderTemplate(), 'logged in without editor nonce');

        $contributorId = $this->factory->user->create(['role' => 'contributor']);
        wp_set_current_user($contributorId);
        $this->openPost($pageId, $request + ['vcv-editable' => '1', 'vcv-source-id' => (string)$pageId]);
        $this->assertSame($this->originalTemplate, $this->renderTemplate(), 'contributor');
    }

    public function testEditorLayoutRequestUsesRegisteredThemeTemplate()
    {
        $this->registerTemplate('embed.php');
        $this->createAdmin();
        $pageId = $this->factory->post->create(['post_type' => 'page']);
        $expected = locate_template('embed.php');
        $this->assertNotEmpty($expected);

        $this->openPost($pageId, ['vcv-template-type' => 'vc-custom-layout', 'vcv-template' => 'theme:embed.php'], true);
        $this->assertSame($expected, $this->renderTemplate());

        $this->openPost($pageId, ['vcv-template-type' => 'theme', 'vcv-template' => 'embed.php'], true);
        $this->assertSame($expected, $this->renderTemplate());
    }

    public function testEditorLayoutRequestIgnoresNotRegisteredThemeFiles()
    {
        $this->createAdmin();
        $pageId = $this->factory->post->create(['post_type' => 'page']);

        foreach (['theme:embed.php', 'theme:theme:embed.php', 'embtheme:ed.php', 'theme:emb/theme:ed.php'] as $value) {
            $this->openPost($pageId, ['vcv-template-type' => 'vc-custom-layout', 'vcv-template' => $value], true);
            $this->assertSame($this->originalTemplate, $this->renderTemplate(), $value);
        }

        $this->registerTemplate('embed.php');
        foreach (['embtheme:ed.php', 'theme:theme:embed.php'] as $value) {
            $this->openPost($pageId, ['vcv-template-type' => 'vc-custom-layout', 'vcv-template' => $value], true);
            $this->assertSame($this->originalTemplate, $this->renderTemplate(), 'registered: ' . $value);
        }
    }

    public function testArrayLayoutValuesAreIgnored()
    {
        $this->registerTemplate('embed.php');
        $pageId = $this->factory->post->create(['post_type' => 'page']);
        $requests = [
            ['vcv-template-type' => 'vc-custom-layout', 'vcv-template' => ['theme:embed.php']],
            ['vcv-template-type' => ['vc-custom-layout'], 'vcv-template' => 'theme:embed.php'],
            ['vcv-template-type' => 'vc', 'vcv-template' => 'blank', 'vcv-template-stretched' => ['1']],
            ['vcv-template-type' => ['vc'], 'vcv-template' => [['blank']]],
        ];

        foreach ($requests as $index => $request) {
            $this->openPost($pageId, $request);
            $this->assertSame($this->originalTemplate, $this->renderTemplate(), 'visitor ' . $index);
        }

        $this->createAdmin();
        foreach ($requests as $index => $request) {
            $expected = $this->originalTemplate;
            if ($index === 2) {
                $expected = vcapp()->path('visualcomposer/resources/views/editor/templates/blank-template.php');
            }
            $this->openPost($pageId, $request, true);
            $this->assertSame($expected, $this->renderTemplate(), 'editor ' . $index);
        }
    }

    public function testStoredThemeTemplateIsUsedOnlyWhenRegistered()
    {
        $pageId = $this->factory->post->create(['post_type' => 'page']);
        update_post_meta($pageId, '_wp_page_template', 'embed.php');

        $this->openPost($pageId);
        $this->assertSame($this->originalTemplate, $this->renderTemplate(), 'not registered');

        $this->registerTemplate('embed.php');
        $this->openPost($pageId);
        $this->assertSame(locate_template('embed.php'), $this->renderTemplate(), 'registered');
    }

    public function testStoredCustomLayoutThemeTemplate()
    {
        $this->registerTemplate('embed.php');
        $pageId = $this->factory->post->create(['post_type' => 'page']);
        update_post_meta($pageId, '_vcv-page-template-type', 'vc-custom-layout');
        update_post_meta($pageId, '_vcv-page-template', 'theme:embed.php');

        $this->openPost($pageId);
        $this->assertSame(locate_template('embed.php'), $this->renderTemplate());

        update_post_meta($pageId, '_vcv-page-template', 'embtheme:ed.php');
        $this->openPost($pageId);
        $this->assertSame($this->originalTemplate, $this->renderTemplate(), 'prefix in the middle');

        update_post_meta($pageId, '_vcv-page-template', 'theme:default');
        $this->openPost($pageId);
        $this->assertSame($this->originalTemplate, $this->renderTemplate(), 'theme default');
    }

    public function testThemeTemplateOfPostType()
    {
        $this->registerTemplate('embed.php', 'post');
        $postId = $this->factory->post->create(['post_type' => 'post']);
        $expected = locate_template('embed.php');

        $this->createAdmin();
        $this->openPost($postId, ['vcv-template-type' => 'theme', 'vcv-template' => 'embed.php'], true);
        $this->assertSame($expected, $this->renderTemplate(), 'editor');

        vchelper('Request')->setData([]);
        wp_set_current_user(0);
        update_post_meta($postId, '_wp_page_template', 'embed.php');
        $this->openPost($postId);
        $this->assertSame($expected, $this->renderTemplate(), 'stored');
    }

    public function testPageTemplateOfferedForOtherPostTypes()
    {
        $this->registerTemplate('embed.php');
        $postId = $this->factory->post->create(['post_type' => 'post']);
        $expected = locate_template('embed.php');

        $this->createAdmin();
        $this->openPost($postId, ['vcv-template-type' => 'vc-custom-layout', 'vcv-template' => 'theme:embed.php'], true);
        $this->assertSame($expected, $this->renderTemplate(), 'editor');

        vchelper('Request')->setData([]);
        wp_set_current_user(0);
        update_post_meta($postId, '_vcv-page-template-type', 'vc-custom-layout');
        update_post_meta($postId, '_vcv-page-template', 'theme:embed.php');
        $this->openPost($postId);
        $this->assertSame($expected, $this->renderTemplate(), 'stored');
    }

    public function testVisualComposerBlankLayout()
    {
        $templatesPath = vcapp()->path('visualcomposer/resources/views/editor/templates/');
        $pageId = $this->factory->post->create(['post_type' => 'page']);

        $this->createAdmin();
        $this->openPost(
            $pageId,
            ['vcv-template-type' => 'vc', 'vcv-template' => 'blank', 'vcv-template-stretched' => '1'],
            true
        );
        $this->assertSame($templatesPath . 'blank-stretched-template.php', $this->renderTemplate(), 'editor');

        vchelper('Request')->setData([]);
        wp_set_current_user(0);
        update_post_meta($pageId, '_vcv-page-template-type', 'vc');
        update_post_meta($pageId, '_vcv-page-template', 'blank');
        update_post_meta($pageId, '_vcv-page-template-stretch', '0');
        $this->openPost($pageId);
        $this->assertSame($templatesPath . 'blank-template.php', $this->renderTemplate(), 'stored');
    }
}
