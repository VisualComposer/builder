<?php

namespace VisualComposer\Modules\Editors\DataAjax;

if (!defined('ABSPATH')) {
    header('Status: 403 Forbidden');
    header('HTTP/1.1 403 Forbidden');
    exit;
}

use VisualComposer\Framework\Container;
use VisualComposer\Framework\Illuminate\Support\Module;
use VisualComposer\Helpers\PostData;
use VisualComposer\Helpers\Traits\EventsFilters;

/**
 * Class PostDataController
 * @package VisualComposer\Modules\Editors\DataAjax
 */
class PostDataController extends Container implements Module
{
    use EventsFilters;

    /**
     * Use for dynamic fields components
     * PostDataController constructor.
     */
    public function __construct()
    {
        $this->addFilter(
            'vcv:dataAjax:getData vcv:ajax:getDynamicPost:adminNonce',
            'getPostData'
        );
    }

    /**
     * @param $response
     * @param $payload
     *
     * @param \VisualComposer\Helpers\PostData $postDataHelper
     *
     * @return mixed
     */
    protected function getPostData($response, $payload, PostData $postDataHelper)
    {
        if (!is_array($response)) {
            $response = ['status' => true];
        }

        $post = get_post($payload['sourceId']);
        // @codingStandardsIgnoreLine
        if (!isset($post) || $post->post_status === 'trash') {
            $response['postData'] = [];
            $response['postFields']['htmleditor'] = [];

            return $response;
        }

        if (isset($response['forceAddField'])) {
            $payload = array_merge($payload, ['forceAddField' => $response['forceAddField']]);
        }

        $postData = vcfilter(
            'vcv:editor:data:postData',
            $postDataHelper->getDefaultPostData($payload['sourceId']),
            $payload
        );
        $response['postData'] = $this->removeEditorHelperMarkup($postData);

        return $response;
    }

    /**
     * Values of other posts (excerpt, custom fields) are shown in the editor's helpers, which decode
     * data-vcvs-* attributes and remove vcvSourceHtml comment markers. No post value needs them, so they are removed
     * from every value, whoever wrote it.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    protected function removeEditorHelperMarkup($value)
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[ $key ] = $this->removeEditorHelperMarkup($item);
            }

            return $value;
        }
        if (!is_string($value)) {
            return $value;
        }
        do {
            $previous = $value;
            // Removing one can join the text around it into another.
            $value = (string)preg_replace('/data-vcvs-|vcvSourceHtml/i', '', $value);
        } while ($value !== $previous);

        return $value;
    }
}
