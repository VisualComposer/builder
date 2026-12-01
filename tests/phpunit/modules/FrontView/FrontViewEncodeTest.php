<?php

class FrontViewEncodeTest extends \WP_UnitTestCase
{
    public function testEncodeDecodeRoundTrip()
    {
        $content = '<!--vcv no format--><div class="vce-row">row</div><!--vcv no format-->';
        $encoded = vcfilter('vcv:frontView:content:encode', $content);
        $this->assertStringNotContainsString('<div class="vce-row">', $encoded);

        $decoded = vcfilter('vcv:frontView:content:decode', $encoded);
        $this->assertStringContainsString('<div class="vce-row">row</div>', $decoded);
    }

    public function testDecodeIgnoresMarkersNotCreatedByEncode()
    {
        $content = '<p><!--vcv no format-->' . base64_encode('<b>test</b>') . '<!--vcv no format--></p>';
        $decoded = vcfilter('vcv:frontView:content:decode', $content);

        $this->assertStringNotContainsString('<b>test</b>', $decoded);
    }
}
