<?php

namespace singleImage\singleImage;

if (!defined('ABSPATH')) {
    header('Status: 403 Forbidden');
    header('HTTP/1.1 403 Forbidden');
    exit;
}

use VisualComposer\Framework\Container;
use VisualComposer\Framework\Illuminate\Support\Module;
use VisualComposer\Helpers\Traits\EventsFilters;

class ResizeController extends Container implements Module
{
    use EventsFilters;

    protected $rawTextElements = ['style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript'];

    public function __construct()
    {
        $this->addFilter('setData:updatePostData:content vcv:templates:create:content', 'parseContent');
    }

    /**
     * Replace Single Image shortcodes with images, only where they are text: never inside a tag, a comment,
     * a raw text element (script, style, textarea, ...) or svg/math content.
     *
     * @param string $content
     *
     * @return string
     */
    protected function parseContent($content)
    {
        if (!is_string($content) || stripos($content, '[vcvSingleImage') === false) {
            return $content;
        }
        $parsedContent = '';
        foreach ($this->splitHtml($content) as $part) {
            $parsedContent .= $part['isText'] ? $this->parseText($part['html']) : $part['html'];
        }

        return $parsedContent;
    }

    protected function parseText($text)
    {
        $parsedText = preg_replace_callback(
            // Regex pattern allowing for nested square brackets within the attributes.
            '/\[vcvSingleImage ([^\[\]]*(?:\[[^\[\]]*\][^\[\]]*)*)\]/si',
            function ($matches) {
                // The editor writes every value double-quoted; anything else is left as it is.
                if (!preg_match('/^(?:\s*[a-z][a-z0-9-]*="[^"]*")+\s*$/i', $matches[1])) {
                    return $matches[0];
                }

                return vchelper('Image')->parseImage($matches);
            },
            $text
        );

        return is_string($parsedText) ? $parsedText : $text;
    }

    /**
     * Split HTML into text and markup parts, following how a browser tokenizes it.
     *
     * @param string $html
     *
     * @return array
     */
    protected function splitHtml($html)
    {
        $parts = [];
        $length = strlen($html);
        $offset = 0;
        $textStart = 0;
        while ($offset < $length) {
            $start = strpos($html, '<', $offset);
            if ($start === false) {
                break;
            }
            $end = $this->getMarkupEnd($html, $start);
            if ($end === false) {
                // A "<" that doesn't start markup is text.
                $offset = $start + 1;
                continue;
            }
            $parts[] = ['html' => substr($html, $textStart, $start - $textStart), 'isText' => true];
            $parts[] = ['html' => substr($html, $start, $end - $start), 'isText' => false];
            $offset = $end;
            $textStart = $end;
        }
        $parts[] = ['html' => substr($html, $textStart), 'isText' => true];

        return $parts;
    }

    /**
     * End offset of the markup that starts at $start, or false when the "<" is text.
     * Raw text elements and svg/math elements are returned whole, with their content and end tag.
     *
     * @param string $html
     * @param int $start
     *
     * @return int|false
     */
    protected function getMarkupEnd($html, $start)
    {
        $next = substr($html, $start + 1, 1);
        $isEndTag = $next === '/';
        $nameStart = $isEndTag ? $start + 2 : $start + 1;
        $end = false;
        if (substr($html, $start, 4) === '<!--') {
            $end = $this->getCommentEnd($html, $start);
        } elseif ($this->isAsciiLetter(substr($html, $nameStart, 1))) {
            $name = $this->getTagName($html, $nameStart);
            $isSelfClosing = false;
            $end = $this->getTagEnd($html, $nameStart + strlen($name), $isSelfClosing);
            if (!$isEndTag) {
                $end = $this->getElementEnd($html, $end, strtolower($name), $isSelfClosing);
            }
        } elseif ($next === '!' || $next === '?' || $isEndTag) {
            // Bogus comment or doctype: ends at the first ">".
            $end = strpos($html, '>', $start);
            $end = $end === false ? strlen($html) : $end + 1;
        }

        return $end;
    }

    /**
     * End offset of an element whose start tag ends at $tagEnd: raw text, plaintext and svg/math elements include
     * their content and end tag, other elements only the start tag.
     *
     * @param string $html
     * @param int $tagEnd
     * @param string $name
     * @param bool $isSelfClosing
     *
     * @return int
     */
    protected function getElementEnd($html, $tagEnd, $name, $isSelfClosing)
    {
        $end = $tagEnd;
        if ($tagEnd >= strlen($html) || $name === 'plaintext') {
            // Plaintext runs to the end of the HTML, even past "</plaintext>".
            $end = strlen($html);
        } elseif ($name === 'script') {
            $end = $this->getScriptEnd($html, $tagEnd);
        } elseif (in_array($name, $this->rawTextElements, true)) {
            $end = $this->getRawTextEnd($html, $tagEnd, $name);
        } elseif (in_array($name, ['svg', 'math'], true) && !$isSelfClosing) {
            $end = $this->getForeignEnd($html, $tagEnd);
        }

        return $end;
    }

    protected function isAsciiLetter($char)
    {
        return $char !== '' && strpos('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', $char) !== false;
    }

    protected function getTagName($html, $offset)
    {
        return substr($html, $offset, strcspn($html, " \t\n\r\f/>", $offset));
    }

    /**
     * End offset of a comment like a browser: "<!-->", "<!--->", or the first "-->" or "--!>".
     *
     * @param string $html
     * @param int $start
     *
     * @return int
     */
    protected function getCommentEnd($html, $start)
    {
        $length = strlen($html);
        if (substr($html, $start + 4, 1) === '>') {
            $end = $start + 5;
        } elseif (substr($html, $start + 4, 2) === '->') {
            $end = $start + 6;
        } elseif (preg_match('/--!?>/', $html, $match, PREG_OFFSET_CAPTURE, $start + 4)) {
            $end = $match[0][1] + strlen($match[0][0]);
        } else {
            $end = $length;
        }

        return $end;
    }

    /**
     * End offset of a tag, from the position after its name. Quotes only count around attribute values.
     *
     * @param string $html
     * @param int $offset
     * @param bool $isSelfClosing Set to true when the tag ends with "/>" (not a "/" inside an unquoted value)
     *
     * @return int
     */
    protected function getTagEnd($html, $offset, &$isSelfClosing = false)
    {
        $length = strlen($html);
        $whitespace = " \t\n\r\f";
        $isSelfClosing = false;
        while ($offset < $length) {
            $skipped = strspn($html, $whitespace . '/', $offset);
            $offset += $skipped;
            if ($offset >= $length || $html[ $offset ] === '>') {
                $isSelfClosing = $offset < $length && $skipped > 0 && $html[ $offset - 1 ] === '/';
                break;
            }
            // Attribute name: the first character is part of it even when it is "=".
            $offset += 1 + strcspn($html, $whitespace . '/>=', $offset + 1);
            $offset += strspn($html, $whitespace, $offset);
            if ($offset >= $length || $html[ $offset ] !== '=') {
                continue;
            }
            $offset++;
            $offset += strspn($html, $whitespace, $offset);
            $quote = substr($html, $offset, 1);
            if ($quote === '"' || $quote === '\'') {
                $close = strpos($html, $quote, $offset + 1);
                $offset = $close === false ? $length : $close + 1;
            } else {
                $offset += strcspn($html, $whitespace . '>', $offset);
            }
        }

        return $offset >= $length ? $length : $offset + 1;
    }

    /**
     * Offset of the next "<$name" or "</$name" tag (followed by whitespace, "/" or ">") from $offset, or false.
     *
     * @param string $html
     * @param int $offset
     * @param string $tag "<name" or "</name"
     *
     * @return int|false
     */
    protected function findTag($html, $offset, $tag)
    {
        $found = false;
        while ($found === false && ($position = stripos($html, $tag, $offset)) !== false) {
            $after = substr($html, $position + strlen($tag), 1);
            if ($after === '' || strpos(" \t\n\r\f/>", $after) !== false) {
                $found = $position;
            }
            $offset = $position + 1;
        }

        return $found;
    }

    /**
     * End offset of a raw text element: after its end tag, or the end of the HTML.
     *
     * @param string $html
     * @param int $offset Offset after the start tag
     * @param string $name
     *
     * @return int
     */
    protected function getRawTextEnd($html, $offset, $name)
    {
        $close = $this->findTag($html, $offset, '</' . $name);

        return $close === false ? strlen($html) : $this->getTagEnd($html, $close + strlen($name) + 2);
    }

    /**
     * End offset of a script element, with the browser's escaped ("<!--") and double escaped ("<!--<script")
     * script states.
     *
     * @param string $html
     * @param int $offset Offset after the start tag
     *
     * @return int
     */
    protected function getScriptEnd($html, $offset)
    {
        $length = strlen($html);
        $state = 'data';
        $end = $length;
        $found = false;
        $pattern = '/<!--|-->|<\/?script(?=[\t\n\f\r \/>]|$)/i';
        while (!$found && preg_match($pattern, $html, $match, PREG_OFFSET_CAPTURE, $offset)) {
            $token = strtolower($match[0][0]);
            $position = $match[0][1];
            // Only two characters ahead, so "<!-->" and "--->" also find their "-->".
            $offset = $position + 2;
            if ($token === '</script' && $state !== 'double') {
                $end = $this->getTagEnd($html, $position + 8);
                $found = true;
            } elseif ($token === '</script' || ($token === '<!--' && $state === 'data')) {
                $state = 'escaped';
            } elseif ($token === '-->') {
                $state = 'data';
            } elseif ($token === '<script' && $state === 'escaped') {
                $state = 'double';
            }
        }

        return $end;
    }

    /**
     * End offset of an svg/math element. Its content is never replaced, so this only needs to find the end:
     * nested svg/math tags are counted, comments and CDATA are skipped, and script and raw text elements (which
     * HTML integration points like foreignObject can contain) are skipped like in HTML.
     *
     * @param string $html
     * @param int $offset Offset after the start tag
     *
     * @return int
     */
    protected function getForeignEnd($html, $offset)
    {
        $length = strlen($html);
        // Open svg/math elements, and open HTML integration points (foreignObject, desc, title, mi, ...).
        $context = ['depth' => 1, 'html' => 0];
        while ($context['depth'] > 0 && $offset < $length) {
            $start = strpos($html, '<', $offset);
            if ($start === false) {
                $offset = $length;
                break;
            }
            $offset = $this->getForeignTokenEnd($html, $start, $context);
        }

        return min($offset, $length);
    }

    /**
     * End offset of one token in svg/math content; updates the svg/math and integration point depths.
     * Inside an integration point, script and raw text elements follow the HTML rules (also with "/>");
     * CDATA sections only exist outside them.
     *
     * @param string $html
     * @param int $start
     * @param array $context
     *
     * @return int
     */
    protected function getForeignTokenEnd($html, $start, &$context)
    {
        $length = strlen($html);
        $isEndTag = substr($html, $start + 1, 1) === '/';
        $nameStart = $isEndTag ? $start + 2 : $start + 1;
        $end = $start + 1;
        if (substr($html, $start, 9) === '<![CDATA[' && $context['html'] === 0) {
            $close = strpos($html, ']]>', $start + 9);
            $end = $close === false ? $length : $close + 3;
        } elseif (substr($html, $start, 4) === '<!--') {
            $end = $this->getCommentEnd($html, $start);
        } elseif ($this->isAsciiLetter(substr($html, $nameStart, 1))) {
            $name = strtolower($this->getTagName($html, $nameStart));
            $isSelfClosing = false;
            $end = $this->getTagEnd($html, $nameStart + strlen($name), $isSelfClosing);
            $integrationPoints = ['foreignobject', 'desc', 'title', 'mi', 'mo', 'mn', 'ms', 'mtext', 'annotation-xml'];
            $htmlRawText = array_merge(['script', 'plaintext'], $this->rawTextElements);
            if (in_array($name, ['svg', 'math'], true)) {
                $context['depth'] += $this->getDepthChange($isEndTag, $isSelfClosing);
            } elseif (!$isEndTag && $context['html'] > 0 && in_array($name, $htmlRawText, true)) {
                $end = $this->getElementEnd($html, $end, $name, true);
            } elseif (in_array($name, $integrationPoints, true)) {
                $context['html'] = max(0, $context['html'] + $this->getDepthChange($isEndTag, $isSelfClosing));
            }
        } elseif (in_array(substr($html, $start + 1, 1), ['!', '?', '/'], true)) {
            $close = strpos($html, '>', $start);
            $end = $close === false ? $length : $close + 1;
        }

        return $end;
    }

    protected function getDepthChange($isEndTag, $isSelfClosing)
    {
        $change = $isSelfClosing ? 0 : 1;

        return $isEndTag ? -1 : $change;
    }
}
