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
            . '<!-- wp:block {"a":1} -->' . $this->shortcode . '<!-- /wp:block -->'
            . '<script><!--><script></script><p>' . $this->shortcode . '</p>'
            . '<svg/><p>' . $this->shortcode . '</p>';
        $output = $this->parse($content);
        $this->assertStringNotContainsString('[vcvSingleImage', $output);
        $this->assertSame(5, substr_count($output, '<img'), $output);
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
        // A shortcode that is converted when it is text.
        $inner = $this->shortcode;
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
            '<svg><foreignObject><script>var x = "</svg>"; var y = \'' . $inner . '\';</script></foreignObject></svg>',
            '<svg data-x=foo/><text>' . $inner . '</text></svg>',
            '<plaintext>' . $inner . '</plaintext><p>' . $inner . '</p>',
            '<svg><style><a title=\'</style></svg>' . $inner . '\'></a></style></svg>',
            '<math><script><a title=\'</script></math>' . $inner . '\'></a></script></math>',
            '<svg><foreignObject><script/>var x = "</svg>"; var y = \'' . $inner . '\';</script></foreignObject></svg>',
            '<svg><foreignObject><![CDATA[ > <img alt=\' ]]></svg>' . $inner . '\'></foreignObject></svg>',
            '<script></script a=\'</script>' . $inner,
            '<math><annotation-xml encoding="application/xml"><style><a title=\'</style></math>' . $inner . '\'></a></style></annotation-xml></math>',
            '<svg><foreignObject><svg><![CDATA[ > </svg></svg>' . $inner . ' ]]></svg></foreignObject></svg>',
            '<svg><foreignObject><desc></desc><script>var x = "</svg>"; var y = \'' . $inner . '\';</script></foreignObject></svg>',
            '<math><annotation-xml data-x=\' encoding="text/html"\' encoding="application/xml"><style><a title=\'</style></annotation-xml></math>' . $inner . '\'></a></style></annotation-xml></math>',
            '<math><annotation-xml encoding=text/htmlx><style><a title=\'</style></annotation-xml></math>' . $inner . '\'></a></style></annotation-xml></math>',
            '<math><annotation-xml ENCODING="Text/HTML"><script>var x = "</math>"; var y = \'' . $inner . '\';</script></annotation-xml></math>',
            '<img alt=\'' . $inner,
        ];
        foreach ($cases as $content) {
            $this->assertSame($content, $this->parse($content));
        }
    }

    public function testMixedContent()
    {
        $markup = '<img alt=\'x ' . $this->shortcode . ' > y\' src="a.jpg">'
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
