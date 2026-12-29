<?php

namespace VisualComposer\Modules\Editors\Settings;

if (!defined('ABSPATH')) {
    header('Status: 403 Forbidden');
    header('HTTP/1.1 403 Forbidden');
    exit;
}

use VisualComposer\Framework\Container;
use VisualComposer\Framework\Illuminate\Support\Module;
use VisualComposer\Helpers\Frontend;
use VisualComposer\Helpers\PageLayout;
use VisualComposer\Helpers\Request;
use VisualComposer\Helpers\Traits\EventsFilters;
use VisualComposer\Helpers\Traits\WpFiltersActions;

class PageEditableTemplatesController extends Container implements Module
{
    use WpFiltersActions;
    use EventsFilters;

    public function __construct()
    {
        // set initial defaults
        $this->wpAddFilter(
            'template_include',
            'viewPeThemeDefaultTemplate',
            1
        );

        $this->wpAddFilter(
            'template_include',
            'viewPePageTemplate',
            15
        );

        $this->addFilter('vcv:editor:settings:peTemplate', 'viewThemeTemplate');
        $this->addFilter('vcv:editor:settings:peTemplate', 'viewVcTemplate');
        $this->addFilter('vcv:editor:settings:viewPageTemplate', 'viewThemeTemplate');
        $this->addFilter('vcv:editor:settings:viewPageTemplate', 'viewVcTemplate');
    }

    protected function viewPeThemeDefaultTemplate($originalTemplate, Frontend $frontendHelper, Request $requestHelper)
    {
        // set initial value to default
        // later other 3rd party plugins like woocommerce could override defaults to some specific
        $templateType = $requestHelper->input('vcv-template-type');
        $template = $requestHelper->input('vcv-template');
        $isThemeDefault = ($templateType === 'theme' && $template === 'default') || ($templateType === 'vc-custom-layout' && $template === 'theme:default');
        if ($frontendHelper->isPageEditable() && $isThemeDefault) {
            return $this->getPageTemplate();
        }

        return $originalTemplate;
    }

    protected function viewPePageTemplate($originalTemplate, Frontend $frontendHelper, Request $requestHelper)
    {
        $templateType = $requestHelper->input('vcv-template-type');
        $template = $requestHelper->input('vcv-template');
        if (is_string($templateType) && is_string($template) && $frontendHelper->isPageEditable()) {
            $stretched = $requestHelper->input('vcv-template-stretched');

            return vcfilter(
                'vcv:editor:settings:peTemplate',
                $originalTemplate,
                [
                    'type' => $templateType,
                    'value' => $template,
                    'stretchedContent' => is_scalar($stretched) && (int)$stretched === 1,
                ]
            );
        }

        return $originalTemplate;
    }

    protected function viewThemeTemplate($originalTemplate, $payload, PageLayout $pageLayoutHelper)
    {
        if (!$this->isValidPayload($payload)) {
            return $originalTemplate;
        }

        $template = '';
        if ($payload['type'] === 'theme') {
            $template = $payload['value'];
        } elseif ($payload['type'] === 'vc-custom-layout' && strpos($payload['value'], 'theme:') === 0) {
            $template = substr($payload['value'], strlen('theme:'));
        }

        $path = $pageLayoutHelper->getThemeTemplatePath($template);

        return $path ? $path : $originalTemplate;
    }

    /**
     * @param mixed $payload
     *
     * @return bool
     */
    protected function isValidPayload($payload)
    {
        return is_array($payload)
            && isset($payload['type'], $payload['value'])
            && is_string($payload['type'])
            && is_string($payload['value']);
    }

    protected function viewVcTemplate($originalTemplate, $payload)
    {
        if ($this->isValidPayload($payload) && $payload['type'] === 'vc') {
            if ($payload['value'] === 'blank') {
                $stretched = isset($payload['stretchedContent']) ? $payload['stretchedContent'] : 0;
                $template = 'blank' . ($stretched ? '-stretched' : '') . '-template.php';

                return vcapp()->path('visualcomposer/resources/views/editor/templates/' . $template);
            }
        }

        return $originalTemplate;
    }

    /**
     * This function is simplified for PageEditable function without current saved
     *
     * @see \get_page_template()
     *
     * @return string Full path to page template file.
     */
    protected function getPageTemplate()
    {
        $id = get_queried_object_id();

        if (get_post_type($id) !== 'page') {
            return '';
        }

        $pagename = get_query_var('pagename');

        if (!$pagename && $id) {
            // If a static page is set as the front page, $pagename will not be set. Retrieve it from the queried object
            $post = get_queried_object();
            if ($post) {
                // @codingStandardsIgnoreLine
                $pagename = $post->post_name;
            }
        }

        if ($pagename) {
            $pagenameDecoded = urldecode($pagename);
            if ($pagenameDecoded !== $pagename) {
                $templates[] = "page-{$pagenameDecoded}.php";
            }
            $templates[] = "page-{$pagename}.php";
        }
        if ($id) {
            $templates[] = "page-{$id}.php";
        }
        $templates[] = 'page.php';

        return get_query_template('page', $templates);
    }
}
