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
     * Editor helper attributes and markers are removed from post values sent to the editor.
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
        if (!is_string($value) || !preg_match('/data-vcvs-|vcvSourceHtml/i', $value)) {
            return $value;
        }

        return $this->removeHelperAttributes($value);
    }

    /**
     * Remove whole data-vcvs-* attributes from tags and comments with vcvSourceHtml markers.
     * Read from left to right as a browser reads HTML; text and other attributes stay as they are.
     *
     * @param string $html
     *
     * @return string
     */
    protected function removeHelperAttributes($html)
    {
        $output = '';
        $length = strlen($html);
        $position = 0;
        while (($start = strpos($html, '<', $position)) !== false) {
            $output .= substr($html, $position, $start - $position);
            $next = substr($html, $start + 1, 1);
            $afterNext = substr($html, $start + 2, 1);
            if (substr($html, $start, 4) === '<!--') {
                $end = $this->getCommentEnd($html, $start);
                $comment = substr($html, $start, $end - $start);
                // Replaced, not removed, so the text around it can't join into a tag.
                $output .= stripos($comment, 'vcvSourceHtml') === false ? $this->disableHelperNames($comment) : '<!---->';
                $position = $end;
            } elseif (ctype_alpha($next) || ($next === '/' && ctype_alpha($afterNext))) {
                list($tag, $position) = $this->readTag($html, $start);
                $output .= $tag;
                if (ctype_alpha($next)) {
                    // The content of these elements is text up to their end tag.
                    $textEnd = $this->getRawTextEnd($html, $tag, $position);
                    $output .= $this->disableHelperNames(substr($html, $position, $textEnd - $position));
                    $position = $textEnd;
                }
            } elseif ($next === '!' || $next === '?' || $next === '/') {
                // A bogus comment, ends at the first ">".
                $end = strpos($html, '>', $start + 1);
                $end = $end === false ? $length : $end + 1;
                $output .= $this->disableHelperNames(substr($html, $start, $end - $start));
                $position = $end;
            } else {
                $output .= '<';
                $position = $start + 1;
            }
        }

        return $output . substr($html, $position);
    }

    /**
     * Rename helper attributes and markers in parts that are copied as they are (comments, raw text),
     * in case a browser reads them as markup.
     *
     * @param string $html
     *
     * @return string
     */
    protected function disableHelperNames($html)
    {
        return (string)preg_replace(['/data-vcvs-/i', '/vcvSourceHtml/i'], ['data-vcvx-', 'vcvxourceHtml'], $html);
    }

    /**
     * @param string $html
     * @param int $start Position of "<!--".
     *
     * @return int Position after the comment.
     */
    protected function getCommentEnd($html, $start)
    {
        if (preg_match('/\G<!--(?:>|->)/', $html, $matches, 0, $start)) {
            return $start + strlen($matches[0]);
        }
        if (preg_match('/--!?>/', $html, $matches, PREG_OFFSET_CAPTURE, $start + 4)) {
            return $matches[0][1] + strlen($matches[0][0]);
        }

        return strlen($html);
    }

    /**
     * @param string $html
     * @param string $tag The start tag that was read.
     * @param int $position Position after the start tag.
     *
     * @return int Position of the end tag of a raw text element, or $position for other elements.
     */
    protected function getRawTextEnd($html, $tag, $position)
    {
        if (!preg_match('/^<([a-zA-Z][^\t\n\f\r \/>]*)/', $tag, $matches)) {
            return $position;
        }
        $name = strtolower($matches[1]);
        if ($name === 'plaintext') {
            return strlen($html);
        }
        $rawText = ['textarea', 'title', 'script', 'style', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript'];
        if (!in_array($name, $rawText, true)) {
            return $position;
        }
        if (preg_match('/<\/' . $name . '[\t\n\f\r \/>]/i', $html, $end, PREG_OFFSET_CAPTURE, $position)) {
            return $end[0][1];
        }

        return strlen($html);
    }

    /**
     * Read a start or end tag and write it without data-vcvs-* attributes.
     *
     * @param string $html
     * @param int $start Position of "<".
     *
     * @return array The tag and the position after it.
     */
    protected function readTag($html, $start)
    {
        $whitespace = " \t\n\f\r";
        $length = strlen($html);
        $position = $start + 1;
        $position += strcspn($html, $whitespace . '/>', $position);
        $tag = substr($html, $start, $position - $start);
        while ($position < $length) {
            $char = $html[ $position ];
            if ($char === '>') {
                return [$tag . '>', $position + 1];
            }
            if (strpos($whitespace . '/', $char) !== false) {
                $tag .= $char;
                $position++;
                continue;
            }
            // The first character of a name can be "=".
            $nameStart = $position;
            $position++;
            $position += strcspn($html, $whitespace . '/>=', $position);
            $name = substr($html, $nameStart, $position - $nameStart);
            $valueEnd = $position + strspn($html, $whitespace, $position);
            if (substr($html, $valueEnd, 1) === '=') {
                $valueEnd++;
                $valueEnd += strspn($html, $whitespace, $valueEnd);
                $quote = substr($html, $valueEnd, 1);
                if ($quote === '"' || $quote === "'") {
                    $closing = strpos($html, $quote, $valueEnd + 1);
                    $valueEnd = $closing === false ? $length : $closing + 1;
                } elseif ($quote !== '>') {
                    $valueEnd += strcspn($html, $whitespace . '>', $valueEnd);
                }
                $position = $valueEnd;
            }
            // A space in place of the attribute, so the attributes around it stay apart.
            $tag .= stripos($name, 'data-vcvs-') === 0 ? ' ' : substr($html, $nameStart, $position - $nameStart);
        }

        // A tag at the end of the value: markup can follow it in the editor.
        return [$tag, $length];
    }
}
