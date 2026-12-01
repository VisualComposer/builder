<?php

namespace VisualComposer\Modules\Elements\WpWidgets;

if (!defined('ABSPATH')) {
    header('Status: 403 Forbidden');
    header('HTTP/1.1 403 Forbidden');
    exit;
}

use VisualComposer\Framework\Illuminate\Support\Module;
use VisualComposer\Framework\Container;
use VisualComposer\Helpers\Traits\EventsFilters;
use VisualComposer\Helpers\Traits\WpFiltersActions;
use VisualComposer\Helpers\WpWidgets;
use VisualComposer\Modules\Elements\Traits\AddShortcodeTrait;

/**
 * Class WpWidgetsShortcodes
 * @package VisualComposer\Modules\Elements\WpWidgets
 */
class WpWidgetsShortcodes extends Container implements Module
{
    use EventsFilters;
    use AddShortcodeTrait;
    use WpFiltersActions;

    /**
     * WpWidgetsShortcodes constructor.
     */
    public function __construct()
    {
        /** @see \VisualComposer\Modules\Elements\WpWidgets\WpWidgetsShortcodes::registerShortcode */
        $this->addEvent('vcv:inited', 'registerShortcode');

        /** @see \VisualComposer\Modules\Elements\WpWidgets\WpWidgetsShortcodes::checkWidgetsShortcode */
        $this->wpAddFilter('wp_insert_post_data', 'checkWidgetsShortcode', 999, 1);
        $this->wpAddFilter('wp_insert_attachment_data', 'checkWidgetsShortcode', 999, 1);
    }

    /**
     *
     */
    protected function registerShortcode()
    {
        /** @see \VisualComposer\Modules\Elements\WpWidgets\WpWidgetsShortcodes::render */
        $this->addShortcode('vcv_widgets', 'render');
    }

    /**
     * @param $atts
     * @param $content
     * @param $tag
     * @param \VisualComposer\Helpers\WpWidgets $widgets
     *
     * @return string
     */
    protected function render($atts, $content, $tag, WpWidgets $widgets)
    {
        $atts = shortcode_atts(
            [
                'tag' => 'wpWidgetsDefault',
                'key' => '',
                'instance' => '',
                'args' => '',
            ],
            $atts
        );

        if (!$atts['key']) {
            $atts['key'] = $widgets->defaultKey($atts['tag']);
        }
        $atts['key'] = urldecode($atts['key']);
        $instance = json_decode(rawurldecode($atts['instance']), true);
        if (is_array($instance) && isset($instance['widget-form'])) {
            $instance = $instance['widget-form'][1];
        }
        if (is_array($instance) && isset($instance['widget-rss'])) {
            $instance = $instance['widget-rss'][1];
        }
        $args = json_decode(rawurldecode($atts['args']), true);

        if (!vchelper('AccessUserCapabilities')->isCurrentContentTrusted()) {
            // Content saved by a user without unfiltered_html: allow core widgets only
            // and filter the attribute values.
            if (!$widgets->isDefault($atts['key'])) {
                return '';
            }
            $instance = $this->sanitizeValue($instance);
            $args = $this->sanitizeValue($args);
        }

        $args = $this->filterArgs($args);
        $output = $widgets->render($atts['key'], $args, is_array($instance) ? $instance : []);

        return $output;
    }

    /**
     * Keep only the wrapper keys the element editor sets.
     *
     * @param mixed $args
     *
     * @return array
     */
    protected function filterArgs($args)
    {
        $filtered = [
            'before_widget' => '',
            'after_widget' => '',
            'before_title' => '',
            'after_title' => '',
        ];
        if (is_array($args)) {
            foreach ($filtered as $key => $value) {
                if (isset($args[ $key ]) && is_scalar($args[ $key ])) {
                    $filtered[ $key ] = (string)$args[ $key ];
                }
            }
        }

        return $filtered;
    }

    /**
     * Recursively run wp_kses_post on every string value.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    protected function sanitizeValue($value)
    {
        if (is_array($value)) {
            $sanitized = [];
            foreach ($value as $key => $item) {
                $sanitized[ $key ] = $this->sanitizeValue($item);
            }

            return $sanitized;
        }
        if (is_string($value)) {
            return wp_kses_post($value);
        }
        if (is_scalar($value) || is_null($value)) {
            return $value;
        }

        return null;
    }

    /**
     * Remove vcv_widgets shortcode for users without unfiltered_html capability.
     *
     * @param array $data Slashed post data.
     *
     * @return array
     */
    protected function checkWidgetsShortcode($data)
    {
        if (!is_array($data) || !isset($data['post_content']) || !is_string($data['post_content'])) {
            return $data;
        }
        $data['post_content'] = $this->stripWidgetsShortcode($data['post_content']);

        return $data;
    }

    /**
     * @param string $content
     *
     * @return string
     */
    protected function stripWidgetsShortcode($content)
    {
        if (current_user_can('unfiltered_html')) {
            return $content;
        }

        if (strpos($content, 'vcv_widgets') === false) {
            return $content;
        }

        $regex = '/' . get_shortcode_regex(['vcv_widgets']) . '/';

        while (preg_match($regex, $content)) {
            $content = preg_replace($regex, '', $content);
        }

        return $content;
    }
}
