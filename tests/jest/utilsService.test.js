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
    test('Utils Service normalizeHtml decodes nested helpers only when the editor rendered them', () => {
      const attr = utils.helperTokenAttribute
      const token = utils.getHelperToken()
      const esc = utils.escapeHtmlAttribute
      const helper = (html, extra = '') => `<div class="vcvhelper"${extra} data-vcvs-html="${esc(html)}"></div>`
      expect(token).toMatch(/^[0-9a-f]{32}$/)

      // A helper in the layout is decoded.
      expect(utils.normalizeHtml(helper('<p>a</p>'))).toBe('<p>a</p>')

      // A helper that comes out of decoded data-vcvs-html (post content, dynamic field values) is removed unparsed.
      const unmarked = utils.normalizeHtml(helper('<p>a</p>' + helper('<b>x</b>') + '<span class="vcvhelper" data-vcvs-html="&lt;i&gt;y&lt;/i&gt;">t</span>'))
      expect(unmarked).toBe('<p>a</p>')
      const forged = utils.normalizeHtml(helper(helper('<b>x</b>', ` ${attr}="0000"`)))
      expect(forged).toBe('')

      // Helpers rendered by the editor (inline edited text inside a static render, lazy backgrounds) are decoded,
      // through more than one level, and the mark doesn't reach the output.
      const textHelper = helper('<p>FAQ "text"</p>', ` ${attr}="${token}"`)
      const faq = utils.normalizeHtml(helper(`<div class="faq">${textHelper}</div>`))
      expect(faq).toBe('<div class="faq"><p>FAQ "text"</p></div>')
      const twoLevels = utils.normalizeHtml(helper(helper(helper('<b>deep</b>', ` ${attr}="${token}"`), ` ${attr}="${token}"`)))
      expect(twoLevels).toBe('<b>deep</b>')
      const lazy = utils.normalizeHtml(helper(`<div class="zoom"><div class="vce-asset-background-zoom-item vcvhelper" ${attr}="${token}" data-vcvs-html="${esc('<div class="vcv-lozad"></div>')}"></div></div>`))
      expect(lazy).toBe('<div class="zoom"><div class="vcv-lozad"></div></div>')
      expect(utils.normalizeHtml(`<p ${attr}="${token}">k</p>`)).toBe('<p>k</p>')
    })
    test('Utils Service normalizeHtml keeps comments in helper children as comments', () => {
      const inner = '<div class="vcvhelper" data-vcvs-html="&lt;b class=&quot;inner&quot;&gt;x&lt;/b&gt;"></div>'
      const comment = `<!--[vcvSourceHtml]</div></div>${inner}[/vcvSourceHtml]-->`
      const layout = `<div class="row"><div class="vcvhelper" data-vcvs-html="[shortcode]"><div class="out">${comment}</div></div></div>`
      const result = utils.normalizeHtml(layout)
      expect(result).toBe('<div class="row">[shortcode]</div>')
      expect(result).not.toContain('class="inner"')

      // The text content doesn't turn the comment into markup either.
      expect(utils.getTextContent('<p>a</p><!--[vcvSourceHtml]<b>x</b>[/vcvSourceHtml]-->')).toBe('a')
    })
    test('Utils Service normalizeLayoutHtml saves helper children only as the helper data-vcvs-html', () => {
      const marker = '<span class="vcvhelper" data-vcvs-html="&lt;b class=&quot;marker&quot;&gt;m&lt;/b&gt;"></span>'
      const helper = (tag, sourceHtml, children) => {
        const node = document.createElement(tag)
        node.className = 'vcvhelper'
        node.setAttribute('data-vcvs-html', sourceHtml)
        // Set like server output in the editor: parsed with the helper as context.
        node.innerHTML = children
        return node
      }
      const layout = (...path) => {
        const root = document.createElement('div')
        let parent = root
        path.forEach((node) => {
          parent.appendChild(node)
          parent = node
        })
        return root
      }
      const link = document.createElement('a')
      link.setAttribute('href', '#')
      const cases = [
        [layout(link, helper('span', '[sc]', `<a href="#">x</a>${marker}`)), '<a href="#">[sc]</a>'],
        [layout(document.createElement('p'), helper('span', '[sc]', `<div>block</div>${marker}`)), '<p>[sc]</p>'],
        [layout(document.createElement('ul'), document.createElement('li'), helper('div', '[sc]', `<li>x</li>${marker}`)), '<ul><li>[sc]</li></ul>'],
        [layout(document.createElement('div'), document.createElement('button'), helper('div', '[sc]', `<button>x</button>${marker}`)), '<div><button>[sc]</button></div>']
      ]
      cases.forEach(([root, expected]) => {
        const result = utils.normalizeLayoutHtml(root)
        expect(result).toBe(expected)
        expect(result).not.toContain('marker')
      })

      // Nestings that parse the same keep the same output.
      const row = document.createElement('div')
      row.className = 'row'
      const token = ` ${utils.helperTokenAttribute}="${utils.getHelperToken()}"`
      const textHelper = `<div class="vcvhelper"${token} data-vcvs-html="&lt;i&gt;t&lt;/i&gt;"></div>`
      const same = layout(row, helper('div', `<p>a</p>${textHelper}`, `<p>a</p>${textHelper}<div class="vcvhelper" data-vcvs-html="&lt;u&gt;n&lt;/u&gt;"></div>`))
      expect(utils.normalizeLayoutHtml(same)).toBe(utils.normalizeHtml(same.innerHTML))
      expect(utils.normalizeLayoutHtml(same)).toBe('<div class="row"><p>a</p><i>t</i></div>')
      expect(utils.normalizeLayoutHtml(null)).toBe('')
    })
    test('Utils Service normalizeHtml gives no code shortcode from sanitized post content', () => {
      const codeShortcode = /\[\s*\/?\s*(vcv_[a-z0-9_]+|vcvSingleImage)(?![\w-])/i
      const token = ` ${utils.helperTokenAttribute}="${utils.getHelperToken()}"`
      const textBlock = (html) => `<div class="vce-text-block"><div class="vcvhelper"${token} data-vcvs-html="${utils.escapeHtmlAttribute(html)}"></div></div>`
      // Server output of UserCapabilities::sanitizeUntrustedPostContent (see UntrustedPostContentTest).
      const sanitized = [
        '<p>[vcv_<b>]</b>widgets]</p>',
        '<p>[vc<b class="x">]</b>v_widgets]</p>',
        '<b>x</b>c',
        '[vcxv_widgets]',
        '[vc<table><tr><td>x</td></tr></table>v_widgets]'
      ]
      sanitized.forEach((html) => {
        expect(utils.normalizeHtml(textBlock(html))).not.toMatch(codeShortcode)
      })
      // Without the sanitizing, a helper with content or text in a table joins the text around it.
      expect(utils.normalizeHtml(textBlock('<p>[<span class="vcvhelper">x</span>vcv_widgets]</p>'))).toMatch(codeShortcode)
      expect(utils.normalizeHtml(textBlock('[<table><tr><td>c</td></tr>vcv_widgets]</table>'))).toMatch(codeShortcode)
      const notWellFormed = [
        '[vc<table><tr><td>x</tbody>v_widgets]</table>',
        '[vc<table><td>x</tr>v_widgets]</table>',
        '[vc<table><tr><td>x<table></td></table></tr>v_widgets]</table>'
      ]
      notWellFormed.forEach((html) => {
        expect(utils.normalizeHtml(textBlock(html))).toMatch(codeShortcode)
      })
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
