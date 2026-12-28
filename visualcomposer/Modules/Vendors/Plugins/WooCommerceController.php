<?php

namespace VisualComposer\Modules\Vendors\Plugins;

if (!defined('ABSPATH')) {
    header('Status: 403 Forbidden');
    header('HTTP/1.1 403 Forbidden');
    exit;
}

use VisualComposer\Framework\Container;
use VisualComposer\Framework\Illuminate\Support\Module;
use VisualComposer\Helpers\Traits\EventsFilters;
use VisualComposer\Helpers\Traits\WpFiltersActions;

/**
 * Backward compatibility with "Woocommerce" wordPress plugin.
 *
 * @see https://wordpress.org/plugins/woocommerce/
 */
class WooCommerceController extends Container implements Module
{
    use EventsFilters;
    use WpFiltersActions;

    /**
     * Template parts (by theme//slug) and synced patterns (by wp_block:id) already loaded in this request.
     *
     * @var array
     */
    protected $templateParts = [];

    public function __construct()
    {
        $this->wpAddAction('plugins_loaded', 'initialize', 16);
    }

    protected function initialize()
    {
        if (!class_exists('WooCommerce')) {
            return;
        }

        $this->addFilter('vcv:themeEditor:settingsController:addPages', 'addPages');
        $this->addFilter('vcv:themeEditor:layoutController:getTemplatePartId', 'getTemplatePartId');
        $this->addFilter('vcv:editors:editPostLinks:adminRowLinks', 'isShop');
        $this->addFilter('vcv:themeEditor:layoutController:getOtherPageTemplatePartData:isArchive', 'isCategory');
        $this->addFilter('vcv:ajax:elements:ajaxShortcode:adminNonce', 'removeGeoLocation', -1);
        /** @see \VisualComposer\Modules\Vendors\Plugins\WooCommerceController::addCheckoutFooterTemplatePart */
        $this->wpAddFilter('get_block_templates', 'addCheckoutFooterTemplatePart', 100, 3);
        $this->wpAddAction('enqueue_block_editor_assets', 'outputWooCommerce');
        $this->wpAddAction('edit_form_top', 'outputWooCommerce');
    }

    /**
     * @param $pages
     *
     * @return mixed
     */
    protected function addPages($pages)
    {
        $pages[] = [
            'title' => __('Woocommerce Shop', 'visualcomposer'),
            'name' => 'woocommerce-shop',
        ];
        $pages[] = [
            'title' => __('Woocommerce Cart', 'visualcomposer'),
            'name' => 'woocommerce-cart',
        ];
        $pages[] = [
            'title' => __('Woocommerce Checkout', 'visualcomposer'),
            'name' => 'woocommerce-checkout',
        ];
        $pages[] = [
            'title' => __('Woocommerce My Account', 'visualcomposer'),
            'name' => 'woocommerce-account',
        ];
        $pages[] = [
            'title' => __('Woocommerce Product Category', 'visualcomposer'),
            'name' => 'woocommerce-category',
        ];
        $pages[] = [
            'title' => __('Woocommerce Terms', 'visualcomposer'),
            'name' => 'woocommerce-terms',
        ];

        return $pages;
    }

    public function getTemplatePartId($response, $payload)
    {
        $templatePart = $payload['templatePart'];
        if (!$response['pageFound'] && $response['replaceTemplate']) {
            if ($this->getShopTemplatePart($templatePart)) {
                return $this->getShopTemplatePart($templatePart);
            } elseif ($this->getAccountTemplatePart($templatePart)) {
                return $this->getAccountTemplatePart($templatePart);
            } elseif ($this->getCheckoutTemplatePart($templatePart)) {
                return $this->getCheckoutTemplatePart($templatePart);
            } elseif ($this->getCartTemplatePart($templatePart)) {
                return $this->getCartTemplatePart($templatePart);
            } elseif ($this->getCategoryTemplatePart($templatePart)) {
                return $this->getCategoryTemplatePart($templatePart);
            } elseif ($this->getTermsTemplatePart($templatePart)) {
                return $this->getTermsTemplatePart($templatePart);
            }
        }

        return $response;
    }

    /**
     * @param $templatePart
     *
     * @return bool|mixed
     */
    protected function getCartTemplatePart($templatePart)
    {
        $optionsHelper = vchelper('Options');
        if ((is_cart()) && $optionsHelper->get('headerFooterSettingsPageType-woocommerce-cart')) {
            $templatePartId = $optionsHelper->get(
                'headerFooterSettingsPageType' . ucfirst($templatePart) . '-woocommerce-cart'
            );
            if ($templatePart) {
                return ['pageFound' => true, 'replaceTemplate' => true, 'sourceId' => $templatePartId];
            }

            return ['pageFound' => true, 'replaceTemplate' => true, 'sourceId' => false];
        }
    }

    /**
     * @param $templatePart
     *
     * @return bool|mixed
     */
    protected function getTermsTemplatePart($templatePart)
    {
        $sourceId = get_the_ID();
        $optionsHelper = vchelper('Options');
        if (
            $sourceId && wc_get_page_id('terms') === $sourceId
            && $optionsHelper->get(
                'headerFooterSettingsPageType-woocommerce-terms'
            )
        ) {
            $templatePartId = $optionsHelper->get(
                'headerFooterSettingsPageType' . ucfirst($templatePart) . '-woocommerce-terms'
            );
            if ($templatePart) {
                return ['pageFound' => true, 'replaceTemplate' => true, 'sourceId' => $templatePartId];
            }

            return ['pageFound' => true, 'replaceTemplate' => true, 'sourceId' => false];
        }
    }

    /**
     * @param $templatePart
     *
     * @return bool|mixed
     */
    protected function getCategoryTemplatePart($templatePart)
    {
        $optionsHelper = vchelper('Options');
        if (is_product_category() && $optionsHelper->get('headerFooterSettingsPageType-woocommerce-category')) {
            $templatePartId = $optionsHelper->get(
                'headerFooterSettingsPageType' . ucfirst($templatePart) . '-woocommerce-category'
            );
            if ($templatePart) {
                return ['pageFound' => true, 'replaceTemplate' => true, 'sourceId' => $templatePartId];
            }

            return ['pageFound' => true, 'replaceTemplate' => true, 'sourceId' => false];
        }
    }

    /**
     * @param $templatePart
     *
     * @return bool|mixed
     */
    protected function getCheckoutTemplatePart($templatePart)
    {
        $optionsHelper = vchelper('Options');
        if ((is_checkout()) && $optionsHelper->get('headerFooterSettingsPageType-woocommerce-checkout')) {
            $templatePartId = $optionsHelper->get(
                'headerFooterSettingsPageType' . ucfirst($templatePart) . '-woocommerce-checkout'
            );
            if ($templatePart) {
                return ['pageFound' => true, 'replaceTemplate' => true, 'sourceId' => $templatePartId];
            }

            return ['pageFound' => true, 'replaceTemplate' => true, 'sourceId' => false];
        }
    }

    /**
     * @param $templatePart
     *
     * @return bool|mixed
     */
    protected function getAccountTemplatePart($templatePart)
    {
        $optionsHelper = vchelper('Options');
        if ((is_account_page()) && $optionsHelper->get('headerFooterSettingsPageType-woocommerce-account')) {
            $templatePartId = $optionsHelper->get(
                'headerFooterSettingsPageType' . ucfirst($templatePart) . '-woocommerce-account'
            );
            if ($templatePart) {
                return ['pageFound' => true, 'replaceTemplate' => true, 'sourceId' => $templatePartId];
            }

            return ['pageFound' => true, 'replaceTemplate' => true, 'sourceId' => false];
        }
    }

    /**
     * @param $templatePart
     *
     * @return bool|mixed
     */
    protected function getShopTemplatePart($templatePart)
    {
        $optionsHelper = vchelper('Options');
        if (is_shop() && $optionsHelper->get('headerFooterSettingsPageType-woocommerce-shop')) {
            $templatePartId = $optionsHelper->get(
                'headerFooterSettingsPageType' . ucfirst($templatePart) . '-woocommerce-shop'
            );
            if ($templatePart) {
                return ['pageFound' => true, 'replaceTemplate' => true, 'sourceId' => $templatePartId];
            }

            return ['pageFound' => true, 'replaceTemplate' => true, 'sourceId' => false];
        }
    }

    /**
     * @param $response
     * @param $payload
     *
     * @return bool|mixed
     */
    protected function isShop($response, $payload)
    {
        if ($this->isWooCommerceLayout($payload['sourceId'])) {
            return false;
        }

        return $response;
    }

    /**
     * Check if the generic archive header/footer settings apply to the current page.
     * WooCommerce pages with their own header/footer settings are not treated as archives.
     *
     * @param bool $isArchive
     *
     * @return bool
     */
    protected function isCategory($isArchive)
    {
        $hasOwnSettings = is_product_category()
            || (is_shop() && vchelper('Options')->get('headerFooterSettingsPageType-woocommerce-shop'));

        return $isArchive && !$hasOwnSettings;
    }

    /**
     * The WooCommerce "Page: Checkout" block template has no footer template part,
     * so a Visual Composer footer selected for the checkout has no place to replace.
     * Add a footer template part to the template used on the front end of the checkout.
     *
     * @param \WP_Block_Template[] $templates
     * @param array $query
     * @param string $templateType
     *
     * @return \WP_Block_Template[]
     */
    protected function addCheckoutFooterTemplatePart($templates, $query, $templateType)
    {
        if (
            $templateType !== 'wp_template'
            || !is_array($templates)
            || is_admin()
            || wp_doing_ajax()
            || $this->isRestRequest()
            // The editor asks the front end for the template of a page, keep it as saved.
            || vchelper('Request')->exists('_wp-find-template')
            // Before the main query, the current page isn't known yet.
            || !did_action('wp')
            || !$this->isBlockThemeCheckout()
            || !$this->getCheckoutFooterId()
        ) {
            return $templates;
        }

        return $this->addFooterTemplatePart($templates, 'page-checkout');
    }

    /**
     * @return bool
     */
    protected function isRestRequest()
    {
        return defined('REST_REQUEST') && REST_REQUEST;
    }

    /**
     * Check if the current page is the WooCommerce checkout shown with a block theme.
     *
     * @return bool
     */
    protected function isBlockThemeCheckout()
    {
        return function_exists('wp_is_block_theme')
            && wp_is_block_theme()
            && function_exists('is_checkout')
            && is_checkout();
    }

    /**
     * Get the Visual Composer footer id used on the checkout page.
     * Returns 0 when no Theme Builder footer will be shown in place of the theme footer.
     *
     * @return int
     */
    protected function getCheckoutFooterId()
    {
        if (!post_type_exists('vcv_footers')) {
            return 0;
        }

        $previewHelper = vchelper('Preview');
        $sourceId = (int)get_the_ID();
        if (
            $sourceId
            && get_post_meta(
                $previewHelper->updateSourceIdWithPreviewId($sourceId),
                '_' . VCV_PREFIX . 'page-template',
                true
            ) === 'theme:standard'
        ) {
            return 0;
        }

        $footerId = '';
        if ($sourceId) {
            $footerId = get_post_meta(
                $previewHelper->updateSourceIdWithAutosaveId($sourceId),
                '_' . VCV_PREFIX . 'FooterTemplateId',
                true
            );
        }

        if (empty($footerId) || $footerId === 'default') {
            $footerId = vchelper('Assets')->getTemplatePartId('footer');
        }

        $footerId = (int)$footerId;
        // Only a published footer is shown.
        if (!$footerId || get_post_status($footerId) !== 'publish') {
            return 0;
        }

        return $footerId;
    }

    /**
     * Add a footer template part to the block template with the given slug when it doesn't have one.
     * The part has no slug, so it renders nothing unless the Theme Builder footer replaces it.
     *
     * @param \WP_Block_Template[] $templates
     * @param string $slug
     *
     * @return \WP_Block_Template[]
     */
    protected function addFooterTemplatePart($templates, $slug)
    {
        foreach ($templates as $key => $template) {
            if (
                !is_object($template)
                || !isset($template->slug, $template->content)
                || $template->slug !== $slug
                || !is_string($template->content)
                || $this->hasFooterTemplatePart(parse_blocks($template->content))
            ) {
                continue;
            }
            $template = clone $template;
            $template->content .= "\n" . '<!-- wp:template-part {"tagName":"footer"} /-->';
            $templates[ $key ] = $template;
        }

        return $templates;
    }

    /**
     * Check if the blocks have a footer the Theme Builder footer replaces: any block with
     * the footer HTML element or area, or a template part whose slug is a footer-area part.
     * Blocks inside the template parts and synced patterns the blocks use are checked too.
     *
     * @param array $blocks
     * @param array $visited Template parts and synced patterns being checked, by theme//slug or wp_block:id.
     * @param int $depth
     *
     * @return bool
     */
    protected function hasFooterTemplatePart($blocks, $visited = [], $depth = 0)
    {
        if (!is_array($blocks) || $depth > 10) {
            return false;
        }
        foreach ($blocks as $block) {
            if (!is_array($block)) {
                continue;
            }
            $attrs = isset($block['attrs']) && is_array($block['attrs']) ? $block['attrs'] : [];
            $blockName = isset($block['blockName']) ? $block['blockName'] : '';
            $templatePart = false;
            $usedKey = '';
            $usedContent = '';
            if ($blockName === 'core/template-part' && !empty($attrs['slug']) && is_string($attrs['slug'])) {
                $theme = !empty($attrs['theme']) && is_string($attrs['theme']) ? $attrs['theme'] : get_stylesheet();
                $usedKey = $theme . '//' . $attrs['slug'];
                $templatePart = $this->getTemplatePart($attrs['slug'], $theme);
                $usedContent = $templatePart ? $templatePart['content'] : '';
            } elseif ($blockName === 'core/block' && !empty($attrs['ref']) && is_numeric($attrs['ref'])) {
                $usedKey = 'wp_block:' . (int)$attrs['ref'];
                $usedContent = $this->getSyncedPatternContent((int)$attrs['ref']);
            }
            if (!empty($attrs['tagName'])) {
                $area = $attrs['tagName'];
            } elseif (!empty($attrs['area'])) {
                $area = $attrs['area'];
            } else {
                $area = $templatePart ? $templatePart['area'] : '';
            }
            if ($area === 'footer') {
                return true;
            }
            if (
                $usedContent !== ''
                && !isset($visited[ $usedKey ])
                && $this->hasFooterTemplatePart(
                    parse_blocks($usedContent),
                    $visited + [$usedKey => true],
                    $depth + 1
                )
            ) {
                return true;
            }
            if (
                !empty($block['innerBlocks'])
                && $this->hasFooterTemplatePart($block['innerBlocks'], $visited, $depth + 1)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the content of a synced pattern, as WordPress renders it: only a published one without a password.
     *
     * @param int $id
     *
     * @return string Empty when the pattern isn't shown.
     */
    protected function getSyncedPatternContent($id)
    {
        $key = 'wp_block:' . $id;
        if (!array_key_exists($key, $this->templateParts)) {
            $this->templateParts[ $key ] = '';
            $post = $id > 0 ? get_post($id) : null;
            if (
                $post
                // @codingStandardsIgnoreLine
                && $post->post_type === 'wp_block'
                // @codingStandardsIgnoreLine
                && $post->post_status === 'publish'
                // @codingStandardsIgnoreLine
                && empty($post->post_password)
                // @codingStandardsIgnoreLine
                && is_string($post->post_content)
            ) {
                // @codingStandardsIgnoreLine
                $this->templateParts[ $key ] = $post->post_content;
            }
        }

        return $this->templateParts[ $key ];
    }

    /**
     * Get the area and content of a template part, for example 'footer' for a part with another slug.
     *
     * @param string $slug
     * @param string $theme
     *
     * @return array|false ['area' => string, 'content' => string] or false when the part isn't found.
     */
    protected function getTemplatePart($slug, $theme)
    {
        $key = $theme . '//' . $slug;
        if (!array_key_exists($key, $this->templateParts)) {
            $this->templateParts[ $key ] = false;
            $templatePart = null;
            if (function_exists('get_block_template')) {
                $templatePart = get_block_template($key, 'wp_template_part');
            }
            if ($templatePart) {
                $hasContent = !empty($templatePart->content) && is_string($templatePart->content);
                $this->templateParts[ $key ] = [
                    'area' => !empty($templatePart->area) ? (string)$templatePart->area : '',
                    'content' => $hasContent ? $templatePart->content : '',
                ];
            }
        }

        return $this->templateParts[ $key ];
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getPrice($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return wc_price($product->get_price());
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getRegularPrice($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return wc_price($product->get_regular_price());
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getSalePrice($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return wc_price($product->get_sale_price());
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getShortDescription($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return $product->get_short_description();
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getWeight($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return wc_format_weight($product->get_weight());
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getDimensions($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        $length = $product->get_length();
        $width = $product->get_width();
        $height = $product->get_height();
        $response = '';
        if ($length) {
            $response .= esc_html__('Length:') . ' ' . $length . ' ' . get_option('woocommerce_dimension_unit')
                . '<br/>';
        }
        if ($width) {
            $response .= esc_html__('Width:') . ' ' . $width . ' ' . get_option('woocommerce_dimension_unit') . '<br/>';
        }
        if ($height) {
            $response .= esc_html__('Height:') . ' ' . $height . ' ' . get_option('woocommerce_dimension_unit');
        }

        return $response;
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getAvailability($sourceId = '')
    {
        $product = wc_get_product($sourceId);
        $availability = $product->get_availability();

        return $availability['availability'];
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getTotalSales($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return (string)$product->get_total_sales();
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getAverageRating($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return $product->get_average_rating();
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getRatingCount($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return $product->get_rating_count();
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getDateOnSaleTo($sourceId = '')
    {
        $product = wc_get_product($sourceId);
        if ($product->get_date_on_sale_to()) {
            return gmdate(wc_date_format() . ' ' . wc_time_format(), $product->get_date_on_sale_to()->getTimestamp());
        }

        return false;
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getDateOnSaleFrom($sourceId = '')
    {
        $product = wc_get_product($sourceId);
        if ($product->get_date_on_sale_from()) {
            return gmdate(wc_date_format() . ' ' . wc_time_format(), $product->get_date_on_sale_from()->getTimestamp());
        }

        return false;
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getDownloads($sourceId = '')
    {
        $product = wc_get_product($sourceId);
        $fileData = $product->get_downloads();
        if ($fileData) {
            $fileLinks = [];
            foreach ($fileData as $file) {
                $fileLinks[] = '<a href="' . esc_url($file['file']) . '" target="_blank" rel="noopener noreferrer">' . esc_html($file['name'])
                    . '</a>';
            }

            return implode(',', $fileLinks);
        }

        return false;
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getDownloadExpiry($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return (string)$product->get_download_expiry();
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getDownloadLimit($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return (string)$product->get_download_limit();
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getStockQuantity($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return (string)$product->get_stock_quantity();
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getSku($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return $product->get_sku();
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getProductUrl($sourceId = '')
    {
        $url = get_permalink($sourceId);

        return $url;
    }

    /**
     * @return string
     */
    public function getShopUrl()
    {
        $url = get_permalink(wc_get_page_id('shop'));

        return $url;
    }

    /**
     * @return string
     */
    public function getCheckoutUrl()
    {
        $url = wc_get_checkout_url();

        return $url;
    }

    /**
     * @return string
     */
    public function getCartUrl()
    {
        $url = wc_get_cart_url();

        return $url;
    }

    /**
     * @param $sourceId
     *
     * @return string
     */
    public function getAddToCartUrl($sourceId)
    {
        $url = wc_get_cart_url();

        if (!$sourceId) {
            $sourceId = get_the_ID();
        }
        $url = add_query_arg('add-to-cart', $sourceId, $url);

        return $url;
    }

    /**
     * @return string
     */
    public function getAccountUrl()
    {
        $accountPageId = get_option('woocommerce_myaccount_page_id');
        $url = get_permalink($accountPageId);

        return $url;
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getPurchaseNote($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return $product->get_purchase_note();
    }

    /**
     * @param string $sourceId
     *
     * @return string
     */
    public function getCategories($sourceId = '')
    {
        $product = wc_get_product($sourceId);

        return get_the_term_list($product->get_id(), 'product_cat', null, ', ');
    }

    /**
     * Deregister WooCommerce GeoLocation Script
     *
     * @param $response
     *
     * @return mixed
     */
    protected function removeGeoLocation($response)
    {
        $this->wpAddAction(
            'wp_footer',
            function () {
                wp_deregister_script('wc-geolocation');
            },
            1
        );

        return $response;
    }

    protected function isWooCommerceLayout($sourceId = false)
    {
        if (!$sourceId) {
            $sourceId = get_the_ID();
        }

        $value = false;
        $wooCommerceLayouts = [
            'shop',
            'checkout'
        ];
        foreach ($wooCommerceLayouts as $layout) {
            if ($sourceId === wc_get_page_id($layout)) {
                $value = true;
            }
        }

        return $value;
    }

    protected function outputWooCommerce()
    {
        evcview(
            'partials/constant-script',
            [
                'key' => 'VCV_IS_WOOCOMMERCE_LAYOUT',
                'value' => $this->isWooCommerceLayout(),
                'type' => 'constant',
            ]
        );
    }
}
