<?php

namespace VisualComposer\Helpers;

if (!defined('ABSPATH')) {
    header('Status: 403 Forbidden');
    header('HTTP/1.1 403 Forbidden');
    exit;
}

use VisualComposer\Framework\Illuminate\Support\Helper;

/**
 * Helper class for "Page Layout" setting
 *
 * From the frontend we receive a field as an array:
 * ```
 * vcv-page-template[type]
 * vcv-page-template[value]
 * vcv-page-template[stretchedContent]
 * ```
 *
 * Which further stored in a `_postmeta` table with keys:
 * ```
 * _vcv-page-template
 * _vcv-page-template-type
 * _vcv-page-template-stretch
 * ```
 */
class PageLayout implements Helper
{
    /**
     * Get a filtered current page layout
     *
     * @param array $pageTemplate Pre-defined values for page template.
     *
     * @return array
     */
    public function getCurrentPageLayout(array $pageTemplate = [])
    {
        $defaults = wp_parse_args($pageTemplate, [
            'type' => 'vc-custom-layout',
            'value' => 'default',
            'stretchedContent' => 0,
        ]);

        return vcfilter('vcv:editor:settings:pageTemplatesLayouts:current', $defaults);
    }

    /**
     * Get the path of a theme page template, if the theme registers it for the post type
     * or for pages (the editor offers page templates for every post type)
     *
     * @param mixed $template Template file relative to the theme, e.g. "templates/full-width.php".
     * @param string|null $postType Post type of the rendered post, defaults to the current layout source post.
     *
     * @return string Full path to the template file or an empty string.
     */
    public function getThemeTemplatePath($template, $postType = null)
    {
        if (!is_string($template) || $template === '' || validate_file($template) !== 0) {
            return '';
        }

        if (!is_string($postType) || $postType === '') {
            $postType = $this->getSourcePostType();
        }

        $theme = wp_get_theme();
        $isRegistered = array_key_exists($template, (array)$theme->get_page_templates(null, $postType));
        if (!$isRegistered && $postType !== 'page') {
            $isRegistered = array_key_exists($template, (array)$theme->get_page_templates(null, 'page'));
        }
        if (!$isRegistered) {
            return '';
        }

        return (string)locate_template($template);
    }

    /**
     * Get the post type of the post whose page layout is rendered
     *
     * @return string
     */
    protected function getSourcePostType()
    {
        $post = vchelper('PostType')->get(vcfilter('vcv:editor:settings:pageTemplatesLayouts:current:custom'));

        // @codingStandardsIgnoreLine
        return $post ? $post->post_type : 'page';
    }

    /**
     * Check if current page layout equals to "Default"
     *
     * @return bool
     */
    public function isDefaultPageLayout()
    {
        $pageLayout = $this->getCurrentPageLayout();

        return isset($pageLayout['type'], $pageLayout['value'])
            && $pageLayout['type'] === 'vc-custom-layout'
            && $pageLayout['value'] === 'default';
    }
}
