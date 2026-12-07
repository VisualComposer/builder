<?php

namespace VisualComposer\Modules\Vendors\Plugins;

if (!defined('ABSPATH')) {
    header('Status: 403 Forbidden');
    header('HTTP/1.1 403 Forbidden');
    exit;
}

use VisualComposer\Framework\Container;
use VisualComposer\Framework\Illuminate\Support\Module;
use VisualComposer\Helpers\Request;
use VisualComposer\Helpers\Traits\EventsFilters;
use VisualComposer\Helpers\Traits\WpFiltersActions;

/**
 * Backward compatibility with "WPML" plugin.
 *
 * @see https://wpml.org/
 */
class WpmlController extends Container implements Module
{
    use EventsFilters;
    use WpFiltersActions;

    protected $localizationsHelper;

    public function __construct()
    {
        $this->wpAddAction('plugins_loaded', 'initialize', 16);
    }

    protected function initialize(Request $requestHelper)
    {
        if (!defined('ICL_SITEPRESS_VERSION')) {
            return;
        }

        $this->localizationsHelper = vchelper('Localizations');

        /** @see WpmlController::addLangToLink */
        $this->addFilter('vcv:frontend:pageEditable:url', 'addLangToLink');
        $this->addFilter('vcv:frontend:url', 'addLangToLink');
        $this->addFilter('vcv:about:postNewUrl', 'addLangToLink');

        /** @see WpmlController::setDataTrid */
        $this->addFilter('vcv:ajax:setData:adminNonce', 'setDataTrid', -1);
        /** @see WpmlController::addLanguageDetails */
        $this->addFilter('vcv:linkSelector:url', 'addLanguageDetails');
        /** @see WpmlController::insertTrid */
        $this->wpAddAction(
            'save_post',
            'insertTrid'
        );
        /** @see WpmlController::outputWpml */
        $this->wpAddAction('admin_print_scripts', 'outputWpml');
        if (class_exists('\SitePress')) {
            /** @see WpmlController::disableGutenberg */
            $this->wpAddAction(
                'current_screen',
                'disableGutenberg',
                11
            );
        }
        if ($requestHelper->exists(VCV_AJAX_REQUEST)) {
            global $sitepress;
            remove_action(
                'wp_loaded',
                [
                    $sitepress,
                    'maybe_set_this_lang',
                ]
            );
        }
        /** @see WpmlController::prepareTranslationJobData */
        $this->wpAddFilter(
            'wpml_tm_translation_job_data',
            'prepareTranslationJobData',
            11,
            2
        );
        /** @see WpmlController::completeTranslationJobSaving */
        $this->wpAddAction(
            'wpml_pro_translation_completed',
            'completeTranslationJobSaving',
            11,
            3
        );
        /** @see WpmlController::launchOurUpdateAfterPostTranslation */
        $this->wpAddAction(
            'wpml_translation_job_saved',
            'launchOurUpdateAfterPostTranslation',
            10,
            1
        );
        /** @see WpmlController::createNotice */
        $this->wpAddAction('admin_notices', 'createNotice');
        /** @see WpmlController::changeLanguageWhileUpdate */
        $this->addFilter('vcv:dataAjax:setData:sourceId', 'changeLanguageWhileUpdate', -1);
        /** @see WpmlController::addHandleIframeBodyClick */
        $this->addFilter(
            'vcv:resources:view:settings:pages:handleIframeBodyClick',
            'addHandleIframeBodyClick'
        );
        /** @see WpmlController::applyObjectId */
        $this->addFilter('vcv:frontend:renderContent', 'applyObjectId');
        /** @see WpmlController::blockBodyTranslations */
        $this->wpAddFilter(
            'wpml_pb_should_body_be_translated',
            'blockBodyTranslations',
            100,
            2
        );
        $this->wpAddFilter(
            'wpml_st_get_post_string_packages',
            [ $this, 'blockPackageTranslation' ],
            100,
            2
        );
        /** @see WpmlController::addRawHtmlTranslatableAttribute */
        $this->addFilter(
            'vcv:helpers:localizations:i18n:element:attributes:rawHtml',
            'addRawHtmlTranslatableAttribute'
        );
        /** @see WpmlController::overrideLayoutWithTranslation */
        $this->addFilter(
            'vcv:addons:themeBuilder:getLayoutId',
            'overrideLayoutWithTranslation'
        );
    }

    /**
     * Replace our content data with translation content.
     *
     * @param array $package
     *
     * @return array
     */
    protected function prepareTranslationJobData($package)
    {
        // Not a vc post.
        if (!isset($package['contents']['field-vcv-pageContent-0'])) {
            return $package;
        }

        $pageContent = $package['contents']['field-vcv-pageContent-0'];

        // Content Encoded in Base64 as it is safe to use in URL and JSON
        $pageContent = json_decode(rawurldecode(base64_decode($pageContent['data'])), true);

        $translations = [];

        foreach ($pageContent['elements'] as $elementId => $valueElement) {
            $translations = array_merge(
                $translations,
                $this->getElementTranslation($valueElement, [$elementId])
            );
        }

        $package = $this->setNewContentForTranslationPackage($translations, $package);

        return $this->removeVcvPageContent($package);
    }

    /**
     * Remove vcv-pageContent from translation package.
     *
     * @param array $package
     *
     * @return array
     */
    protected function removeVcvPageContent($package)
    {
        if (isset($package['contents']['field-vcv-pageContent-0'])) {
            unset($package['contents']['field-vcv-pageContent-0']);
        }

        return $package;
    }

    /**
     * Create new sub-list of pageContent inner fields as separate fields for xcliff file
     *
     * @param array $translations
     * @param array $package
     *
     * @return array
     */
    protected function setNewContentForTranslationPackage($translations, $package)
    {
        if (empty($translations)) {
            return $package;
        }

        foreach ($translations as $translation) {
            // we have 'path' and 'value'
            $key = implode('.', $translation['path']);
            $package['contents'][ 'field-vcv-pageContentField--' . $key . '-0' ] = [
                'translate' => 1,
                // Content Encoded in Base64 as it is safe to use in URL and JSON
                // @codingStandardsIgnoreLine
                'data' => base64_encode($translation['value']),
                'format' => 'base64',
            ];
            $package['contents'][ 'field-vcv-pageContentField--' . $key . '-0-name' ] = [
                'translate' => 0,
                'data' => 'vcv-pageContentField--' . $key,
            ];
            $package['contents'][ 'field-vcv-pageContentField--' . $key . '-0-type' ] = [
                'translate' => 0,
                'data' => 'custom_field',
            ];
        }

        return $package;
    }

    /**
     * Translate our vcv-pageContent editor meta.
     *
     * @param int $translatedPostId
     * @param array $fields
     * @param object $job
     *
     * @return int
     */
    protected function completeTranslationJobSaving($translatedPostId, $fields, $job)
    {
        $dataHelper = vchelper('Data');
        $pageContentIndex = $dataHelper->arraySearch(
            $job->elements,
            'field_type',
            'field-vcv-pageContent-0-name',
            true
        );

        // We do not have vcv-pageContent field, stop translation
        if ($pageContentIndex === false) {
            return $translatedPostId;
        }

        $userCapabilitiesHelper = vchelper('AccessUserCapabilities');
        // @codingStandardsIgnoreLine
        $originalId = $job->original_doc_id;
        $originalPageContent = get_post_meta($originalId, VCV_PREFIX . 'pageContent', true);
        $isTrustedOriginal = $userCapabilitiesHelper->isPageContentTrusted($originalId, $originalPageContent);
        $pageContent = json_decode(rawurldecode($originalPageContent), true);
        if (!is_array($pageContent) || !isset($pageContent['elements']) || !is_array($pageContent['elements'])) {
            return $translatedPostId;
        }

        $pageContent = $this->insertTranslatedElementsToVcvPageContent(
            $pageContent,
            $job->elements,
            $this->isTrustedTranslator($job)
        );
        if (!$isTrustedOriginal) {
            $pageContent = $userCapabilitiesHelper->sanitizeUntrustedElements($pageContent);
        }

        $pageContent = rawurlencode(wp_json_encode($pageContent));
        update_post_meta($translatedPostId, VCV_PREFIX . 'pageContent', $pageContent);

        // Translated values were checked, so the translation is as trusted as the original.
        if ($isTrustedOriginal) {
            $userCapabilitiesHelper->markPageContentTrusted($translatedPostId);
        } else {
            $userCapabilitiesHelper->unmarkPageContentTrusted($translatedPostId);
        }

        return $translatedPostId;
    }

    /**
     * Check if the translation job was done by a user with the unfiltered_html capability.
     *
     * @param object $job
     *
     * @return bool
     */
    protected function isTrustedTranslator($job)
    {
        // @codingStandardsIgnoreLine
        $translatorId = isset($job->translator_id) ? (int)$job->translator_id : 0;
        if (!$translatorId || !user_can($translatorId, 'unfiltered_html')) {
            return false;
        }
        // The job may be completed by someone else than the assigned translator.
        $currentUserId = get_current_user_id();

        return !$currentUserId || $currentUserId === $translatorId || current_user_can('unfiltered_html');
    }

    /**
     * Send the Raw HTML element code to translation.
     *
     * @param array $attributes
     *
     * @return array
     */
    protected function addRawHtmlTranslatableAttribute($attributes)
    {
        if (!is_array($attributes)) {
            $attributes = [];
        }
        if (!in_array('rawHtml', $attributes, true)) {
            $attributes[] = 'rawHtml';
        }

        return $attributes;
    }

    /**
     * Get the value to save from a translator without the unfiltered_html capability.
     * The sanitized value is used when sanitizing only changed how the value is written,
     * null is returned when it would remove something, then the original value is kept.
     *
     * @param mixed $value
     *
     * @return string|null
     */
    protected function getSafeTranslation($value)
    {
        $userCapabilitiesHelper = vchelper('AccessUserCapabilities');
        // Plugin shortcodes that output code (also written with character references) can't come from a translation.
        if (!is_string($value) || $userCapabilitiesHelper->hasCodeShortcode($value)) {
            return null;
        }
        $sanitized = $userCapabilitiesHelper->sanitizeUntrustedElements($value);
        if ($sanitized === $value) {
            return $value;
        }
        // Compare with the value written the same way, so only removed content counts.
        $expected = strpos($value, '<') !== false ? $userCapabilitiesHelper->rewriteHtml($value) : $value;
        $decode = function ($html) {
            // Dynamic field marker JSON escapes HTML-relevant characters as \uXXXX.
            $html = preg_replace_callback(
                '/\\\\u([0-9a-fA-F]{4})/',
                function ($matches) {
                    return html_entity_decode('&#x' . $matches[1] . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                },
                $html
            );
            // A quote in marker JSON is written as \" by the editor and as \u0022 when sanitized.
            $html = str_replace('\\"', '"', $html);
            $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // Inline styles are written again with other spacing and without the last semicolon.
            $html = preg_replace('/\s*([:;])\s*/', '$1', $html);

            return preg_replace('/;(?=["\'])/', '', $html);
        };

        return $decode($sanitized) === $decode($expected) ? $sanitized : null;
    }

    /**
     * Image alt, title and caption values are placed into HTML attributes by the editor.
     * An image object has alt/caption (or full) next to the title, a link object only has a title.
     *
     * @param array $pageContent
     * @param string $path
     *
     * @return bool
     */
    protected function isImageText($pageContent, $path)
    {
        $parts = explode('.', $path);
        $key = array_pop($parts);
        if (!in_array($key, ['alt', 'title', 'caption'], true)) {
            return false;
        }
        if ($key !== 'title') {
            return true;
        }
        $parent = $pageContent;
        array_shift($parts); // elements
        $parent = isset($parent['elements']) ? $parent['elements'] : [];
        foreach ($parts as $part) {
            if (!is_array($parent) || !isset($parent[ $part ])) {
                return false;
            }
            $parent = $parent[ $part ];
        }

        return is_array($parent)
            && (array_key_exists('alt', $parent) || array_key_exists('caption', $parent) || isset($parent['full']));
    }

    /**
     * Get a translated value as plain text with character references decoded,
     * or null if it has markup or double quotes (the editor writes it in double-quoted attributes).
     *
     * @param mixed $value
     *
     * @return string|null
     */
    protected function getPlainText($value)
    {
        if (!is_string($value)) {
            return null;
        }
        $decoded = $value;
        for ($i = 0; $i < 3; $i++) {
            $decoded = preg_replace_callback(
                '/&#(x[0-9a-f]+|[0-9]+);?/i',
                function ($matches) {
                    $isHex = strtolower($matches[1][0]) === 'x';
                    $code = $isHex ? hexdec(substr($matches[1], 1)) : (int)$matches[1];
                    if ($code <= 0 || $code >= 0x110000) {
                        return '';
                    }

                    return html_entity_decode('&#' . $code . ';', ENT_QUOTES, 'UTF-8');
                },
                $decoded
            );
            $decoded = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        if (preg_match('/[<>"`]/', $decoded) || vchelper('AccessUserCapabilities')->hasCodeShortcode($decoded)) {
            return null;
        }

        return $decoded;
    }

    /**
     * Get the paths of the attributes that are sent to translation.
     *
     * @param array $pageContent
     *
     * @return array
     */
    protected function getTranslatablePaths($pageContent)
    {
        $paths = [];
        foreach ($pageContent['elements'] as $elementId => $valueElement) {
            if (!is_array($valueElement)) {
                continue;
            }
            foreach ($this->getElementTranslation($valueElement, [$elementId]) as $translation) {
                $paths[ 'elements.' . implode('.', $translation['path']) ] = true;
            }
        }

        return $paths;
    }

    /**
     * Insert translated elements to vcv-pageContent.
     *
     * Values from a translator without the unfiltered_html capability are used only if they are safe,
     * otherwise the original value is kept.
     *
     * @param string $pageContent
     * @param array $elements
     * @param bool $isTrustedTranslator
     *
     * @return string
     */
    protected function insertTranslatedElementsToVcvPageContent($pageContent, $elements, $isTrustedTranslator = false)
    {
        $dataHelper = vchelper('Data');
        // Only attributes that were sent to translation can be changed.
        $translatablePaths = $this->getTranslatablePaths($pageContent);

        foreach ($elements as $field) {
            // @codingStandardsIgnoreLine
            $isFieldPostContent = isset($field->field_type)
                && // @codingStandardsIgnoreLine
                strpos($field->field_type, 'field-vcv-pageContentField--') !== false;

            // @codingStandardsIgnoreLine
            if (!$field->field_finished || !$isFieldPostContent) {
                continue;
            }
            // @codingStandardsIgnoreLine
            if (substr($field->field_type, -2) === '-0') {
                // actual field with value
                $path = 'elements.';
                $path .= substr(
                // @codingStandardsIgnoreLine
                    str_replace('field-vcv-pageContentField--', '', $field->field_type),
                    0,
                    -2
                );
                if (!isset($translatablePaths[ $path ])) {
                    continue;
                }
                // @codingStandardsIgnoreLine
                $value = base64_decode($field->field_data_translated);
                if (!$isTrustedTranslator) {
                    $isImageText = $this->isImageText($pageContent, $path);
                    $value = $isImageText ? $this->getPlainText($value) : $this->getSafeTranslation($value);
                }
                if (!is_string($value)) {
                    continue;
                }

                $dataHelper->set($pageContent, $path, $value);
            }
        }

        return $pageContent;
    }

    /**
     * Output about update post after translation.
     */
    protected function createNotice()
    {
        global $pagenow;
        $requestHelper = vchelper('Request');
        $page = $requestHelper->input('page');
        if (
            $pagenow === 'admin.php'
            && strpos($page, 'wpml-translation-management') !== false
        ) {
            // Add notice that after translation you have to open automatic post updates page: %url%
            $class = 'notice notice-info';
            printf(
                '<div class="%1$s"><p>%2$s</p></div>',
                esc_attr($class),
                sprintf(
                // translators: %1$s: <strong>, %2$s: </strong>, %3$s: <a href url to automatic post updates page, %4$s: </a>
                    esc_html__(
                        '%1$sVisual Composer:%2$s To complete WPML Translation Manager process for the Visual Composer supported pages you will need to run automatic posts update. %3$sUpdate Posts%4$s',
                        'visualcomposer'
                    ),
                    '<strong>',
                    '</strong>',
                    '<a href="' . esc_url(admin_url('admin.php?page=vcv-update')) . '">',
                    '</a>'
                )
            );
        }
    }

    /**
     * Translate vcv editor element.
     *
     * @param $element
     * @param $initialPath
     *
     * @return array
     */
    protected function getElementTranslation($element, $initialPath)
    {
        $translations = [];
        foreach ($element as $attributeKey => $attributeValue) {
            $localizationsHelper = $this->localizationsHelper ? $this->localizationsHelper : vchelper('Localizations');
            $translatableAttributes = $localizationsHelper->getTranslatableAttributes($element);

            $path = $initialPath;
            $path[] = $attributeKey;
            if (is_array($attributeValue)) {
                $translations = array_merge($translations, $this->getElementTranslation($attributeValue, $path));
            } elseif (is_string($attributeValue) && in_array($attributeKey, $translatableAttributes, true)) {
                $translations[] = [
                    'path' => $path,
                    'value' => $attributeValue,
                ];
            }
        }

        return $translations;
    }

    /**
     * Disable the gutenberg
     *
     * @param Request $requestHelper
     */
    protected function disableGutenberg(Request $requestHelper)
    {
        global $pagenow;
        if (
            !empty($pagenow)
            && $pagenow === 'post-new.php'
            && $requestHelper->exists('trid')
            && $requestHelper->exists(
                'source_lang'
            )
            && !$requestHelper->exists('vcv-set-editor')
        ) {
            $trid = intval($requestHelper->input('trid'));
            $sourceElementId = \SitePress::get_original_element_id_by_trid($trid);
            if ($sourceElementId) {
                $isVc = get_post_meta($sourceElementId, VCV_PREFIX . 'pageContent', true);
                if (!empty($isVc)) {
                    if (function_exists('use_block_editor_for_post')) {
                        $this->wpAddFilter('use_block_editor_for_post', '__return_false');
                    } elseif (function_exists('the_gutenberg_project')) {
                        $this->wpAddFilter('gutenberg_can_edit_post_type', '__return_false');
                    }
                    $screen = get_current_screen();
                    if (
                        !$requestHelper->exists('classic-editor')
                        && !(
                            method_exists($screen, 'is_block_editor')
                            && $screen->is_block_editor()
                        )
                    ) {
                        // Not Block editor, apply only in classic-mode
                        add_filter('user_can_richedit', '__return_false', 50);
                        // $this->addFilter('vcv:helpers:gutenberg:isAvailable', '__return_false');
                        $this->addFilter(
                            'vcv:editors:frontendLayoutSwitcher:currentEditor',
                            function () {
                                return 'be';
                            }
                        );
                    }
                }
            }
        }
    }

    /**
     * Add lang to editor url.
     *
     * @param string $url
     * @param array $payload
     *
     * @return mixed|string|null
     */
    protected function addLangToLink($url, $payload)
    {
        global $sitepress;
        if (is_object($sitepress) && strpos($url, 'lang') === false) {
            $postTypeSupported = true;
            if (isset($payload['query']['vcv-source-id'])) {
                $post = get_post($payload['query']['vcv-source-id']);
                //@codingStandardsIgnoreLine
                $postTypeSupported = $sitepress->is_translated_post_type($post->post_type);
            }

            if ($sitepress->get_current_language() !== 'all' && $postTypeSupported) {
                if (isset($payload['query']['vcv-action']) && $payload['query']['vcv-action'] === 'frontend') {
                    return add_query_arg(['lang' => $sitepress->get_current_language()], $url);
                } else {
                    return apply_filters('wpml_permalink', $url, $sitepress->get_current_language());
                }
            }
        }

        return $url;
    }

    /**
     * Update wpml trid meta.
     *
     * @param int $id
     * @param Request $requestHelper
     */
    protected function insertTrid($id, Request $requestHelper)
    {
        $trid = $requestHelper->input('trid');
        if ($trid) {
            update_post_meta($id, '_' . VCV_PREFIX . 'wpmlTrid', $trid);
        }
    }

    /**
     * Set wpml trid.
     *
     * @param $response
     *
     * @return mixed
     */
    protected function setDataTrid($response)
    {
        /** @see WpmlController::checkTrid */
        $this->wpAddFilter('wpml_save_post_trid_value', 'checkTrid');

        return $response;
    }

    /**
     * Check wpml trid.
     *
     * @param $trid
     * @param $payload
     * @param Request $requestHelper
     *
     * @return mixed
     */
    protected function checkTrid($trid, $payload, Request $requestHelper)
    {
        if (empty($trid)) {
            $sourceId = $requestHelper->input('vcv-source-id');
            $trid = get_post_meta($sourceId, '_' . VCV_PREFIX . 'wpmlTrid', true);
        }

        return $trid;
    }

    /**
     * Add language data to url.
     *
     * @param $urlInitial
     * @param $payload
     *
     * @return false|mixed|string|\WP_Error|null
     */
    protected function addLanguageDetails($urlInitial, $payload)
    {
        $post = $payload['post'];
        $postLang = apply_filters('wpml_post_language_details', null, $post->ID);
        if ($postLang && isset($postLang['language_code']) && $postLang['language_code']) {
            $url = apply_filters(
                'wpml_permalink',
                get_permalink($post->ID),
                $postLang['language_code']
            );
        } else {
            $url = get_permalink($post->ID);
        }

        return $url;
    }

    /**
     * Add our wpml specific script.
     */
    protected function outputWpml()
    {
        $available = defined('ICL_SITEPRESS_VERSION');
        evcview(
            'partials/constant-script',
            [
                'key' => 'VCV_WPML',
                'value' => $available,
                'type' => 'constant',
            ]
        );
    }

    /**
     * While post update we need set post lang appropriate to currently updating post.
     *
     * @param int $postId
     *
     * @return int
     */
    protected function changeLanguageWhileUpdate($postId)
    {
        if (!is_numeric($postId)) {
            return $postId;
        }

        global $wpdb;

        $postType = 'post_' . get_post_type($postId);

        $result = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT language_code FROM " . $wpdb->prefix . "icl_translations WHERE element_id = %d AND element_type = %s",
                $postId,
                $postType
            )
        );

        if (!empty($result[0]->language_code)) {
            $_POST['post_ID'] = $postId;
            $_POST['icl_post_language'] = $result[0]->language_code;
        }

        return $postId;
    }

    /**
     * Add script that help us redirect to wpml translate service inside our iframe settings.
     *
     * @param string $output
     *
     * @return string
     */
    protected function addHandleIframeBodyClick($output)
    {
        $output .= "
            const link = e.target.closest('.js-wpml-translate-link')
            if (link) {
              e.preventDefault();
              window.open(link.href)
            }
        ";

        return $output;
    }

    /**
     * Launch vcv post update after wpml post translation.
     *
     * @param int $newPostId
     */
    protected function launchOurUpdateAfterPostTranslation($newPostId)
    {
        $optionsHelper = vchelper('Options');
        $updatePosts = $optionsHelper->get('hubAction:updatePosts', []);
        if (!is_array($updatePosts)) {
            $updatePosts = [];
        }
        $updatePosts[] = $newPostId;
        // Mark post as pending for update
        $optionsHelper->set('hubAction:updatePosts', array_unique($updatePosts));
        $optionsHelper->set('bundleUpdateRequired', 1);
    }

    /**
     * Apply object id filter to render content.
     *
     * @param int $sourceId
     *
     * @return mixed|null
     */
    protected function applyObjectId($sourceId)
    {
        return apply_filters(
            'wpml_object_id',
            $sourceId,
            get_post_type($sourceId),
            true
        );
    }

    /**
     * Prevent body translations for vcv posts.
     * We use it in some specific wpml cases to prevent some duplicate translation
     * that take additional credits from users
     *
     * @param bool $isBodyTranslate
     * @param \WP_Post $post
     *
     * @return bool
     */
    protected function blockBodyTranslations($isBodyTranslate, $post)
    {
        $frontendHelper = vchelper('Frontend');
        if (empty($post->ID) || ! $frontendHelper->isVcvPost($post->ID)) {
            return $isBodyTranslate;
        }

        return false;
    }

    /**
     * Prevent individual package translations for vcv posts.
     * We use it in some specific wpml cases to prevent some duplicate translation
     * that take additional credits from users
     *
     * @param array $packageTranslate
     * @param int $post_id
     *
     * @return array
     */
    public function blockPackageTranslation($packageTranslate, $post_id)
    {
        $frontendHelper = vchelper('Frontend');
        if (empty($post_id) || ! $frontendHelper->isVcvPost($post_id)) {
            return $packageTranslate;
        }

        return [];
    }

    /**
     * Override layout id with translation id.
     *
     * @param int $layoutId
     * @return int
     */
    protected function overrideLayoutWithTranslation($layoutId)
    {
        $type = get_post_type($layoutId);
        $currentLang = apply_filters('wpml_current_language', null);

        $layoutTranslatedId = apply_filters('wpml_object_id', $layoutId, $type, false, $currentLang);

        if (!empty($type) && !empty($currentLang) && !empty($layoutTranslatedId)) {
            $layoutId = $layoutTranslatedId;
        }

        return $layoutId;
    }
}
