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
            $end = $this->getTagEnd($html, $nameStart + strlen($name));
            if (!$isEndTag) {
                $end = $this->getElementEnd($html, $start, $end, strtolower($name));
            }
        } elseif ($next === '!' || $next === '?' || $isEndTag) {
            // Bogus comment or doctype: ends at the first ">".
            $end = strpos($html, '>', $start);
            $end = $end === false ? strlen($html) : $end + 1;
        }

        return $end;
    }

    /**
     * End offset of an element whose start tag ends at $tagEnd: raw text and svg/math elements include their
     * content and end tag, other elements only the start tag.
     *
     * @param string $html
     * @param int $start
     * @param int $tagEnd
     * @param string $name
     *
     * @return int
     */
    protected function getElementEnd($html, $start, $tagEnd, $name)
    {
        $rawTextElements = ['style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript'];
        $isSelfClosing = substr($html, $tagEnd - 2, 1) === '/';
        $end = $tagEnd;
        if ($tagEnd >= strlen($html)) {
            $end = strlen($html);
        } elseif ($name === 'script') {
            $end = $this->getScriptEnd($html, $tagEnd);
        } elseif (in_array($name, $rawTextElements, true)) {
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
        } else {
            $close = strpos($html, '-->', $start + 4);
            $bangClose = strpos($html, '--!>', $start + 4);
            $end = $close === false ? $length : $close + 3;
            if ($bangClose !== false && $bangClose + 4 < $end) {
                $end = $bangClose + 4;
            }
        }

        return $end;
    }

    /**
     * End offset of a tag, from the position after its name. Quotes only count around attribute values.
     *
     * @param string $html
     * @param int $offset
     *
     * @return int
     */
    protected function getTagEnd($html, $offset)
    {
        $length = strlen($html);
        $whitespace = " \t\n\r\f";
        while ($offset < $length) {
            $offset += strspn($html, $whitespace . '/', $offset);
            if ($offset >= $length || $html[ $offset ] === '>') {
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
        while ($offset < $length && $end === $length) {
            $tokens = [
                'close' => $this->findTag($html, $offset, '</script'),
                'commentStart' => $state === 'data' ? strpos($html, '<!--', $offset) : false,
                'commentEnd' => $state !== 'data' ? strpos($html, '-->', $offset) : false,
                'open' => $state === 'escaped' ? $this->findTag($html, $offset, '<script') : false,
            ];
            $tokens = array_filter($tokens, 'is_int');
            if (empty($tokens)) {
                break;
            }
            $token = array_search(min($tokens), $tokens, true);
            $position = $tokens[ $token ];
            if ($token === 'close' && $state !== 'double') {
                $end = $this->getTagEnd($html, $position + 8);
            } elseif ($token === 'close') {
                $state = 'escaped';
            } elseif ($token === 'commentStart') {
                $state = 'escaped';
            } elseif ($token === 'commentEnd') {
                $state = 'data';
            } else {
                $state = 'double';
            }
            $advance = ['commentStart' => 4, 'commentEnd' => 3];
            $offset = $position + (isset($advance[ $token ]) ? $advance[ $token ] : 1);
        }

        return $end;
    }

    /**
     * End offset of an svg/math element. Its content is never replaced, so this only needs to find the end:
     * nested svg/math tags are counted, comments and CDATA are skipped, there are no raw text elements.
     *
     * @param string $html
     * @param int $offset Offset after the start tag
     *
     * @return int
     */
    protected function getForeignEnd($html, $offset)
    {
        $length = strlen($html);
        $depth = 1;
        while ($depth > 0 && $offset < $length) {
            $start = strpos($html, '<', $offset);
            if ($start === false) {
                $offset = $length;
                break;
            }
            $offset = $this->getForeignTokenEnd($html, $start, $depth);
        }

        return min($offset, $length);
    }

    /**
     * End offset of one token in svg/math content; updates the svg/math nesting depth.
     *
     * @param string $html
     * @param int $start
     * @param int $depth
     *
     * @return int
     */
    protected function getForeignTokenEnd($html, $start, &$depth)
    {
        $length = strlen($html);
        $isEndTag = substr($html, $start + 1, 1) === '/';
        $nameStart = $isEndTag ? $start + 2 : $start + 1;
        $end = $start + 1;
        if (substr($html, $start, 9) === '<![CDATA[') {
            $close = strpos($html, ']]>', $start + 9);
            $end = $close === false ? $length : $close + 3;
        } elseif (substr($html, $start, 4) === '<!--') {
            $end = $this->getCommentEnd($html, $start);
        } elseif ($this->isAsciiLetter(substr($html, $nameStart, 1))) {
            $name = strtolower($this->getTagName($html, $nameStart));
            $end = $this->getTagEnd($html, $nameStart + strlen($name));
            if (in_array($name, ['svg', 'math'], true)) {
                $isSelfClosing = substr($html, $end - 2, 1) === '/';
                if ($isEndTag) {
                    $depth--;
                } elseif (!$isSelfClosing) {
                    $depth++;
                }
            }
        } elseif (in_array(substr($html, $start + 1, 1), ['!', '?', '/'], true)) {
            $close = strpos($html, '>', $start);
            $end = $close === false ? $length : $close + 1;
        }

        return $end;
    }
}
