/* global describe, test, expect */
import vcCake from 'vc-cake'
import '../../public/variables'

// Services & Storages
import '../../public/editor/services/dataManager/service'
import '../../public/editor/services/roleManager/service'
import '../../public/editor/services/utils/service'
import '../../public/editor/services/document/service'
import '../../public/editor/services/cook/service'
import '../../public/editor/services/modernAssetsStorage/service'
import '../../public/editor/services/api/service'
import '../../public/config/wp-attributes'
import '../../public/editor/stores/elements/elementsStorage'
import '../../public/editor/stores/elements/elementSettings'

// Elements
import '../../elements/row/row/index'
import '../../elements/column/column/index'
import '../../elements/textBlock/textBlock/index'

jest.useFakeTimers()

describe('Test utilsService', () => {
  const utils = vcCake.getService('utils')

  vcCake.env('VCV_DEBUG', true)
  vcCake.start(() => {
    test('Utils Service normalizeHtml removes editor attributes by name', () => {
      const html = '<div class="a" data-vcv-element="x"><img alt="data-vcv-x" title=""><span data-vcvs-keep="1">t</span></div>'
      const result = utils.normalizeHtml(html)
      const container = document.createElement('div')
      container.innerHTML = result
      const img = container.querySelector('img')
      expect(container.querySelector('[data-vcv-element]')).toBe(null)
      expect(img.getAttribute('alt')).toBe('data-vcv-x')
      expect(img.getAttribute('title')).toBe('')
      expect(img.attributes.length).toBe(2)
      expect(container.querySelector('span').getAttribute('data-vcvs-keep')).toBe('1')
    })
    test('Utils Service escapeHtmlAttribute', () => {
      expect(utils.escapeHtmlAttribute('a"b\'c<d>e&f`g')).toBe('a&quot;b&#39;c&lt;d&gt;e&amp;f&#96;g')
      expect(utils.escapeHtmlAttribute(0)).toBe('0')

      const url = 'https://example.com/a.jpg?x=1&y=2'
      const text = 'Tom & Jerry\'s "café" <b>'
      const container = document.createElement('div')
      container.innerHTML = `<img src="${utils.escapeHtmlAttribute(url)}" alt='${utils.escapeHtmlAttribute(text)}'>`
      const img = container.querySelector('img')
      expect(img.attributes.length).toBe(2)
      expect(img.getAttribute('src')).toBe(url)
      expect(img.getAttribute('alt')).toBe(text)
    })

    test('Utils Service escapeShortcodeAttribute keeps text through normalizeHtml', () => {
      const texts = ['Tom\'s "café" [draft & more]', 'Edition [draft', '&quot; <b>', 'C:\\new \\x22', '']
      texts.forEach((text) => {
        const shortcode = `[vcvSingleImage alt="${utils.escapeShortcodeAttribute(text)}" ]`
        const saved = utils.normalizeHtml(`<figure><img class="vcvhelper" data-vcvs-html="${utils.escapeHtmlAttribute(shortcode)}"></figure>`)
        // The saved shortcode has no quote or bracket inside the value.
        const match = saved.match(/^<figure>\[vcvSingleImage alt="([^"'[\]]*)" \]<\/figure>$/)
        expect(match).not.toBe(null)
        // PHP decodes the value once and esc_attr() keeps the entities.
        const decoder = document.createElement('textarea')
        decoder.innerHTML = match[1]
        const container = document.createElement('div')
        container.innerHTML = `<img alt="${decoder.value.replace(/</g, '&lt;').replace(/>/g, '&gt;')}">`
        expect(container.querySelector('img').getAttribute('alt')).toBe(text)
      })
    })

    test('Utils Service normalizeHtml keeps url() text as it is', () => {
      const result = utils.normalizeHtml('<div title="url($`) url($&amp;)" style="background-image: url(&quot;a.jpg&quot;)"></div>')
      const container = document.createElement('div')
      container.innerHTML = result
      expect(container.firstChild.attributes.length).toBe(2)
      expect(container.firstChild.getAttribute('title')).toBe('url($`) url($&)')
    })

    test('Utils Service normalizeHtml keeps numeric quote entities in noscript url() text', () => {
      // Single Image writes noscript quotes as &#34;: &quot; inside url(...) is rewritten to a single quote.
      const result = utils.normalizeHtml('<figure><noscript><img alt="url(&#34;draft&#34;)"></noscript></figure>')
      expect(result).toBe('<figure><noscript><img alt="url(&#34;draft&#34;)"></noscript></figure>')
      expect(utils.normalizeHtml('<figure><noscript><img alt="url(&quot;draft&quot;)"></noscript></figure>')).toContain('url(\'draft\')')
    })

    test('Utils Service escapeCssUrl', () => {
      expect(utils.escapeCssUrl('https://example.com/a.jpg?x=1&y=2')).toBe('https://example.com/a.jpg?x=1&y=2')
      expect(utils.escapeCssUrl('a b\'c"d(e)f\\g<h>i\nj')).toBe('a%20b%27c%22d%28e%29f%5Cg%3Ch%3Ei%0Aj')
      expect(utils.escapeCssUrl('data:image/png;base64,AAA%20')).toBe('data:image/png;base64,AAA%20')

      const container = document.createElement('div')
      container.innerHTML = `<div style="background-image: url(${utils.escapeHtmlAttribute(utils.escapeCssUrl('x.jpg"); color: red; x: ("'))})"></div>`
      expect(container.firstChild.attributes.length).toBe(1)
      expect(container.firstChild.style.color).toBe('')
    })

    test('Utils Service blockRegexp dynamic fields', () => {
      const vcBlocksRegexp = utils.getBlockRegexp()
      const wpBlocksRegexp = utils.getBlockRegexp(false)

      // Falsy
      expect(''.match(vcBlocksRegexp)).toBe(null)
      expect('<!-- wp:latest-comments /-->'.match(vcBlocksRegexp)).toStrictEqual(null)
      expect('<!-- wp:core-embed/spotify {"url":"http://example.com"} -->'.match(vcBlocksRegexp)).toStrictEqual(null)
      expect(`<!-- wp:core-embed/spotify {"url":"http://example.com"} -->
<figure class="wp-block-embed-spotify wp-block-embed"><div class="wp-block-embed__wrapper">
http://example.com
</div></figure>
<!-- /wp:core-embed/spotify -->`.match(vcBlocksRegexp)).toStrictEqual(null)

      // templateBlock is not and dynamic fields so it must not pass
      expect('<!-- wp:vcv-gutenberg-blocks/template-block {"vcwbTemplate":"907"} /-->'.match(vcBlocksRegexp)).toBe(null)

      // dynamic fields
      expect('<!-- wp:vcv-gutenberg-blocks/dynamic-field-block --><!-- /wp:vcv-gutenberg-blocks/dynamic-field-block -->'.match(vcBlocksRegexp)).toStrictEqual([
        "<!-- wp:vcv-gutenberg-blocks/dynamic-field-block -->",
        "<!-- /wp:vcv-gutenberg-blocks/dynamic-field-block -->",
      ])

      // Truths
      expect('<!-- wp:latest-comments /-->'.match(wpBlocksRegexp)).toStrictEqual(["<!-- wp:latest-comments /-->"])
      expect('<!-- wp:core-embed/spotify {"url":"http://example.com"} -->'.match(wpBlocksRegexp)).toStrictEqual(["<!-- wp:core-embed/spotify {\"url\":\"http://example.com\"} -->"])
      expect(`<!-- wp:core-embed/spotify {"url":"http://example.com"} -->
<figure class="wp-block-embed-spotify wp-block-embed"><div class="wp-block-embed__wrapper">
http://example.com
</div></figure>
<!-- /wp:core-embed/spotify -->`.match(wpBlocksRegexp)).toStrictEqual(["<!-- wp:core-embed/spotify {\"url\":\"http://example.com\"} -->", "<!-- /wp:core-embed/spotify -->"])
      expect('<!-- wp:vcv-gutenberg-blocks/template-block {"vcwbTemplate":"907"} /-->'.match(wpBlocksRegexp)).toStrictEqual(["<!-- wp:vcv-gutenberg-blocks/template-block {\"vcwbTemplate\":\"907\"} /-->"])

      // dynamic fields also should match wpBlocks
      expect('<!-- wp:vcv-gutenberg-blocks/dynamic-field-block --><!-- /wp:vcv-gutenberg-blocks/dynamic-field-block -->'.match(wpBlocksRegexp)).toStrictEqual([
        "<!-- wp:vcv-gutenberg-blocks/dynamic-field-block -->",
        "<!-- /wp:vcv-gutenberg-blocks/dynamic-field-block -->",
      ])
    })
  })
})
