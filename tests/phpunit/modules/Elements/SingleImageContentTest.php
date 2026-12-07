<?php

class SingleImageContentTest extends WP_UnitTestCase
{
    protected $shortcode = '[vcvSingleImage class="x" data-width="1" data-height="1" src="/m.jpg" alt="a" ]';

    protected function parse($content)
    {
        return vcfilter('setData:updatePostData:content', $content);
    }

    public function testShortcodeInTextIsReplaced()
    {
        $content = '<figure>' . $this->shortcode . '</figure><p>a < b ' . $this->shortcode . '</p>'
            . '<!-- wp:block {"a":1} -->' . $this->shortcode . '<!-- /wp:block -->';
        $output = $this->parse($content);
        $this->assertStringNotContainsString('[vcvSingleImage', $output);
        $this->assertSame(3, substr_count($output, '<img'), $output);
    }

    public function testShortcodeWithoutDoubleQuotedValuesIsKept()
    {
        foreach (['[vcvSingleImage src=x data-width=1 data-height=1]', "[vcvSingleImage src='x' data-width=\"1\"]", '[vcvSingleImage ]'] as $content) {
            $content = '<p>' . $content . '</p>';
            $this->assertSame($content, $this->parse($content));
        }
    }

    public function testShortcodeInMarkupIsKept()
    {
        $inner = '[vcvSingleImage src="x" data-width="1" data-height="1"]';
        $cases = [
            '<img alt=\'' . $inner . '\' src="a.jpg">',
            '<img alt=\'> ' . $inner . '\' src="a.jpg">',
            '<div data-a=b title=\'c > ' . $inner . '\'></div>',
            '<!-- ' . $inner . ' -->',
            '<!--><img alt=\'-->' . $inner . '\'>',
            '<!---><img alt=\'-->' . $inner . '\'>',
            '<!-- a --!><img alt=\'-->' . $inner . '\'>',
            '<script>var a = \'' . $inner . '\'</script>',
            '<SCRIPT>var a = \'' . $inner . '\'</SCRIPT >',
            '<script><!--<script></script>var a = \'' . $inner . '\'</script>',
            '<style>a{content:\'' . $inner . '\'}</style>',
            '<textarea>' . $inner . '</textarea>',
            '<svg><title><a title=\'</title>' . $inner . '\'></a></title></svg>',
            '<svg><![CDATA[ > <img alt=\' ]]><img alt=\'>' . $inner . '\'></svg>',
            '<img alt=\'' . $inner,
        ];
        foreach ($cases as $content) {
            $this->assertSame($content, $this->parse($content));
        }
    }

    public function testMixedContent()
    {
        $markup = '<img alt=\'x [vcvSingleImage src="x" data-width="1" data-height="1"] > y\' src="a.jpg">'
            . '<script>/* </scripts> */</script><svg><path d="M0 0"/><svg/></svg>';
        $content = $this->shortcode . $markup . $this->shortcode;
        $output = $this->parse($content);
        $this->assertStringContainsString($markup, $output);
        $this->assertSame(1, substr_count($output, '[vcvSingleImage'), $output);
        $this->assertSame(3, substr_count($output, '<img'), $output);
    }

    public function testLongAttributeKeepsContent()
    {
        $content = '<p>keep</p>[vcvSingleImage src="x" alt="' . str_repeat('[a]', 10000) . '"]<p>tail</p>';
        $output = $this->parse($content);
        $this->assertStringContainsString('<p>keep</p>', $output);
        $this->assertStringContainsString('<p>tail</p>', $output);
    }
}
