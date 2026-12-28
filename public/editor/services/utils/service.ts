import { getService, addService } from 'vc-cake'
import { deflate } from 'pako'
import base64 from 'base-64'
import { EditorWindow } from 'public/types/window'

declare const window: EditorWindow
declare const Blob: {
  prototype: Blob
  new (blobParts:Uint8Array[], options:{type:string}): Blob
}

// disabling lint, because data can be a object with different properties
type ObjectProperty = any // eslint-disable-line

type Argument = ObjectProperty|{
  [item:string]: ObjectProperty
}

interface ArgumentsObject {
  [item:string]: Argument
}

interface AllElements {
  // disabling lint, because element data can be a object with different properties
  [item:string]: any // eslint-disable-line
}

interface AjaxData {
  [item:string]: string
}

type AjaxCallback = (response: {status:number, response:string}) => void

type Callback = (response:string) => void

type Arguments = ArgumentsObject|Blob

type Variable = {
  key: string,
  type: string,
  value: []
}

// compute once, optimization for recalculate styles
const isRTL = window.getComputedStyle(document.body).direction === 'rtl'

// Marks the helpers the editor renders itself (see normalizeHtml). It changes on every editor load,
// so markup stored in posts or other data can't carry it.
const helperToken = (() => {
  const bytes = new Uint8Array(16)
  if (window.crypto && window.crypto.getRandomValues) {
    window.crypto.getRandomValues(bytes)
  } else {
    bytes.forEach((byte, index) => { bytes[index] = Math.floor(Math.random() * 256) })
  }
  return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('')
})()

const API = {
  ajaxRequests: <{tag:string, data:AjaxData, successCallback:Callback, errorCallback:Callback}[]>[],
  ajaxCall: false,
  base64encode: base64.encode,
  base64decode: base64.decode,
  createKey: () => {
    let uuid = ''

    for (let i = 0; i < 8; i++) {
      const random = Math.random() * 16 | 0
      if (i === 8 || i === 12 || i === 16 || i === 20) {
        uuid += '-'
      }
      uuid += (i === 12 ? 4 : (i === 16 ? (random & 3 | 8) : random))
        .toString(16)
    }

    return uuid
  },
  setCookie (cName:string, value:string, exDays = 256) {
    const exDate = new Date()
    exDate.setDate(exDate.getDate() + exDays)
    const cValue = encodeURIComponent(value) + (exDays === null ? '' : '; expires=' + exDate.toUTCString())
    document.cookie = cName + '=' + cValue
  },
  getCookie (cName:string) {
    let i, x, y
    const ARRcookies = document.cookie.split(';')
    for (i = 0; i < ARRcookies.length; i++) {
      x = ARRcookies[i].substr(0, ARRcookies[i].indexOf('='))
      y = ARRcookies[i].substr(ARRcookies[i].indexOf('=') + 1)
      x = x.replace(/(^\s+|\s+)$/g, '')
      if (x === cName) {
        return decodeURIComponent(y)
      }
    }
  },
  hasCookie (cName:string) {
    return !!this.getCookie(cName)
  },
  getRealWidth: ($el:HTMLElement, $container:HTMLElement) => {
    const $tempEl = $el.cloneNode(true) as HTMLElement
    let realWidth = 0

    $tempEl.style.position = 'fixed'

    $container.appendChild($tempEl)

    realWidth = $tempEl.offsetWidth
    if (realWidth === 0) {
      $tempEl.remove()
      return 0
    }
    const style = window.getComputedStyle($tempEl, null)
    realWidth += parseInt(style.marginLeft) + parseInt(style.marginRight)
    $tempEl.remove()
    return realWidth
  },
  compressData (data:Arguments) {
    const binaryStringBuffer = deflate(JSON.stringify(data))
    const dataManager = getService('dataManager')

    // @ts-ignore accessing object property via bracket notation
    if (data['vcv-check-content-zip-type'] || dataManager.get('isBinaryContent')) {
      data = new Blob([new Uint8Array(binaryStringBuffer)], { type: 'application/octet-stream' })
    } else {
      let binary = ''
      const bytes = new Uint8Array(binaryStringBuffer)
      const len = bytes.byteLength
      for (let i = 0; i < len; i++) {
        binary += String.fromCharCode(bytes[i])
      }

      data = base64.encode(binary)
    }

    return data
  },
  ajax: (data:AjaxData, successCallback:AjaxCallback, failureCallback:AjaxCallback) => {
    const dataManager = getService('dataManager')
    const request = new window.XMLHttpRequest()
    request.open('POST', dataManager.get('adminAjaxUrl'), true)
    request.onload = () => {
      if (request.status >= 200 && request.status < 400) {
        successCallback(request)
      } else {
        if (typeof failureCallback === 'function') {
          failureCallback(request)
        }
      }
    }
    request.onerror = () => {
      if (typeof failureCallback === 'function') {
        failureCallback(request)
      }
    }

    let sendArgs:string|Blob = window.jQuery.param(data)

    if (dataManager.get('isEnvJsSaveZip')) {
      const utils = getService('utils')
      const compressed = utils.compressData(data)

      if (compressed instanceof Blob) {
        request.setRequestHeader('Content-type', 'application/octet-stream')
        request.setRequestHeader('Content-Transfer-Encoding', 'binary')
        sendArgs = compressed
      } else {
        request.setRequestHeader('Content-type', 'application/x-www-form-urlencoded')

        data = {
          'vcv-zip': compressed
        }
        sendArgs = window.jQuery.param(data)
      }
    } else {
      request.setRequestHeader('Content-type', 'application/x-www-form-urlencoded')
    }

    request.send(sendArgs)

    return request
  },
  // Escape a value for use inside a quoted HTML attribute in string-built markup
  escapeHtmlAttribute (value:unknown):string {
    const entities:{[key:string]:string} = {
      '&': '&amp;',
      '"': '&quot;',
      '\'': '&#39;',
      '<': '&lt;',
      '>': '&gt;',
      '`': '&#96;'
    }
    return String(value).replace(/[&"'<>`]/g, (char) => entities[char])
  },
  // Escape a text value for a double-quoted attribute of a shortcode built inside data-vcvs-html.
  // normalizeHtml() parses that markup once, so &, quotes, brackets and backslashes are encoded twice: the saved shortcode
  // keeps them as entities (they can't end the value or the shortcode), PHP decodes them once and esc_attr()
  // keeps the resulting entities, so the browser shows the original text.
  escapeShortcodeAttribute (value:unknown):string {
    const entities:{[key:string]:string} = {
      '&': '&amp;',
      '"': '&quot;',
      '\'': '&#39;',
      '[': '&#91;',
      ']': '&#93;',
      '\\': '&#92;'
    }
    return API.escapeHtmlAttribute(String(value).replace(/[&"'[\]\\]/g, (char) => entities[char]))
  },
  // Percent-encode characters that could end a CSS url() value
  escapeCssUrl (value:unknown):string {
    return String(value).replace(/[\s"'()\\<>]/g, (char) => {
      const encoded = encodeURIComponent(char)
      return encoded !== char ? encoded : '%' + char.charCodeAt(0).toString(16).toUpperCase().padStart(2, '0')
    })
  },
  // Remove editor-only data-vcv-* attributes by name on the parsed nodes (not with a regex on the HTML string).
  removeEditorAttributes (fragment:DocumentFragment) {
    fragment.querySelectorAll('*').forEach((node) => {
      Array.from(node.attributes).forEach((attribute) => {
        if (attribute.name.indexOf('data-vcv-') === 0) {
          node.removeAttribute(attribute.name)
        }
      })
    })
  },
  helperTokenAttribute: 'data-vcv-helper-token',
  // Value for the helperTokenAttribute of helpers the editor renders, when they can end up inside another helper's
  // data-vcvs-html (inline edited text, HTML editor and dynamic field values, lazy loaded backgrounds).
  getHelperToken ():string {
    return helperToken
  },
  // Helpers inside decoded data-vcvs-html are decoded too only when the editor rendered them. Any other helper
  // (from post content, dynamic field values, ...) is removed without reading its data-vcvs-html.
  removeUnmarkedHelpers (fragment:DocumentFragment) {
    fragment.querySelectorAll('vcvhelper, .vcvhelper').forEach((node) => {
      if (node.parentNode && node.getAttribute(API.helperTokenAttribute) !== helperToken) {
        node.parentNode.removeChild(node)
      }
    })
  },
  // Saved markup of a layout node. The markup is made from a copy in an inert document whose helpers have no
  // children: only a helper's data-vcvs-html is saved, so its children (editor previews, server output) are not
  // serialized and parsed again outside the helper.
  normalizeLayoutHtml (node:Element|null|undefined):string {
    if (!node) {
      return ''
    }
    const inertDocument = document.implementation.createHTMLDocument('')
    const copy = inertDocument.importNode(node, true) as Element
    copy.querySelectorAll('vcvhelper, .vcvhelper').forEach((helper) => {
      helper.textContent = ''
    })
    return API.normalizeHtml(copy.innerHTML)
  },
  normalizeHtml (data:string) {
    // .replace(/&quot;/g, "'")
    const range = document.createRange()
    const documentFragment = range.createContextualFragment(data)
    API.removeEditorAttributes(documentFragment)

    let helper = documentFragment.querySelector('vcvhelper, .vcvhelper')

    while (helper) {
      const parentNode = helper.parentNode as HTMLElement
      const sourceHtml = helper.getAttribute('data-vcvs-html')
      if (sourceHtml) {
        const textNode = range.createContextualFragment(sourceHtml)
        API.removeUnmarkedHelpers(textNode)
        parentNode.insertBefore(textNode, helper)
      }
      parentNode.removeChild(helper)
      helper = documentFragment.querySelector('vcvhelper, .vcvhelper')
    }
    documentFragment.querySelectorAll(`[${API.helperTokenAttribute}]`).forEach((node) => {
      node.removeAttribute(API.helperTokenAttribute)
    })

    const deleteAttribute = 'data-vce-delete-attr'
    const deleteAttrElements = Array.from(documentFragment.querySelectorAll(`[${deleteAttribute}]`))
    deleteAttrElements.forEach((node) => {
      const attributesToDelete = node.getAttribute(deleteAttribute)
      attributesToDelete?.split(' ').forEach((attr) => {
        node.removeAttribute(attr)
      })
      node.removeAttribute(deleteAttribute)
    })

    let html = ''
    let elementChildren = [].slice.call(documentFragment.childNodes)
    elementChildren = elementChildren.filter((child: {nodeType: number}) => {
      return child.nodeType === document.ELEMENT_NODE || child.nodeType === document.COMMENT_NODE
    })

    for (let i = 0; i < elementChildren.length; i++) {
      const elementChild:HTMLElement = elementChildren[i]
      if (elementChild.nodeType === document.ELEMENT_NODE) {
        html += elementChild.outerHTML
      } else if (elementChild.nodeType === document.COMMENT_NODE && elementChild.nodeValue) {
        html += `<!-- ${elementChild.nodeValue.trim()} -->`
      }
    }
    const urlRegex = /url\(\s*(['"]?)(.*?)\1\s*\)/g
    const encodedUrls = html.match(urlRegex)
    if (encodedUrls && encodedUrls.length) {
      const decodedUrls = encodedUrls.map(url => url.replace(/&quot;/g, '\''))
      encodedUrls.forEach((url, i) => {
        html = html.replace(url, () => decodedUrls[i])
      })
    }

    return html
  },
  getTextContent (data:string) {
    data = data
      .replace(/<\//g, ' </')
    // .replace(/&quot;/g, "'")
    // TODO: filter HTML for shortcodes
    const range = document.createRange()
    const documentFragment = range.createContextualFragment(data)
    API.removeEditorAttributes(documentFragment)

    let helper = documentFragment.querySelector('style, script, noscript, meta, title, .vcv-ui-blank-row-container, .vcv-row-control-container')

    while (helper) {
      const parentNode = helper.parentNode as HTMLElement
      parentNode.removeChild(helper)
      helper = documentFragment.querySelector('style, script, noscript, meta, title, .vcv-ui-blank-row-container, .vcv-row-control-container')
    }

    return documentFragment && documentFragment?.textContent?.trim()
  },
  slugify (str:string) {
    str = str || ''
    return str.toString().toLowerCase()
      .replace(/[^\w\s-]/g, '') // remove non-word [a-z0-9_], non-whitespace, non-hyphen characters
      .replace(/[\s_-]+/g, '-') // swap any length of whitespace, underscore, hyphen characters with a single -
      .replace(/(\s+$)|(^\s+)/g, '').trim() // remove leading, trailing -
  },
  wpAutoP (string:string, id = 'content') {
    if (window.tinyMCEPreInit.mceInit[id] && window.tinyMCEPreInit.mceInit[id].wpautop &&
      window.switchEditors && window.switchEditors.wpautop) {
      return window.switchEditors.wpautop(string)
    }
    return string
  },
  checkIfElementIsHidden (el: {parent:string, id:string, hidden:boolean}):boolean {
    const documentManager = getService('document')
    if (el.hidden) {
      return true
    } else if (el.parent) {
      const elParent = documentManager.get(el.parent)
      if (elParent) {
        if (elParent.parent && elParent.parent === el.id) {
          return true
        } else {
          return this.checkIfElementIsHidden(elParent)
        }
      } else {
        return false
      }
    } else {
      return false
    }
  },
  getVisibleElements (allElements:AllElements) {
    const visibleElements = Object.assign({}, allElements)
    const checkIfHidden = (el:{parent:string, id:string, hidden:boolean}):boolean => {
      if (el.hidden) {
        return true
      } else if (el.parent && allElements[el.parent]) {
        const elParent = allElements[el.parent]
        if (elParent.parent && elParent.parent === el.id) {
          // For templates with corrupted data (to remove infinite loading VC-434)
          return true
        } else {
          return checkIfHidden(allElements[el.parent])
        }
      } else {
        return false
      }
    }

    Object.keys(visibleElements).forEach((id) => {
      const currentElement = visibleElements[id]
      const isHidden = checkIfHidden(currentElement)
      if (isHidden) {
        delete visibleElements[id]
      }
    })
    return visibleElements
  },
  fixCorruptedElements (allElements:AllElements) {
    // it checks for corrupted element data, when it goes in loop - parent element is the child of his own child
    const elements = Object.assign({}, allElements)
    let parentIds:string[] = []
    const checkIfValidParent = (el:{parent:string|boolean, id:string, hidden:boolean}):boolean => {
      if (el && el.parent && typeof el.parent === 'string') {
        if (parentIds.indexOf(el.parent) >= 0) {
          el.parent = false
          return false
        } else {
          parentIds.push(el.parent)
          return checkIfValidParent(elements[el.parent])
        }
      } else {
        parentIds = []
        return true
      }
    }

    Object.keys(elements).forEach((id) => {
      const currentElement = elements[id]
      checkIfValidParent(currentElement)
      parentIds = []
    })
    return elements
  },
  buildVariables (variables:Variable[]) {
    if (variables.length) {
      variables.forEach((item:Variable) => {
        // @ts-ignore accessing object property via bracket notation
        if (typeof window[item.key] === 'undefined') {
          if (item.type === 'constant') {
            // @ts-ignore accessing object property via bracket notation
            window[item.key] = function () { return item.value }
          } else {
            // @ts-ignore accessing object property via bracket notation
            window[item.key] = item.value
          }
        }
      })
    }
  },
  isRTL () {
    return isRTL
  },
  startDownload (tag:string, data:AjaxData, successCallback:Callback, errorCallback:Callback) {
    this.ajaxRequests.push({ tag: tag, data: data, successCallback: successCallback, errorCallback: errorCallback })
    this.nextDownload()
  },
  nextDownload () {
    if (this.ajaxRequests.length === 0) {
      return
    }
    if (this.ajaxCall) {
      return
    }
    this.ajaxCall = true
    const dataProcessor = getService('dataProcessor')
    const req:{tag:string, data:AjaxData, successCallback:Callback, errorCallback:Callback} = this.ajaxRequests[0]
    dataProcessor.appAdminServerRequest(req.data).then(
      (response:string) => {
        this.ajaxCall = false
        this.ajaxRequests.splice(0, 1)

        const parseResponse = JSON.parse(response)

        const isProcessAdditionalActions =
          parseResponse.additionalActionList &&
          Object.keys(parseResponse.additionalActionList).length > 0

        if (isProcessAdditionalActions) {
          const dataManager = getService('dataManager')
          let actionNumber = Object.keys(parseResponse.additionalActionList).length
          for (const [id, path] of Object.entries(parseResponse.additionalActionList)) {
            dataProcessor.appAdminServerRequest({
              'vcv-action': 'hub:update:attachment:meta:adminNonce',
              'vcv-attachment-id': id,
              'vcv-attachment-path': path,
              'vcv-nonce': dataManager.get('nonce')
            }).then(() => {
              actionNumber--

              if (actionNumber === 0) {
                req.successCallback && req.successCallback(response)
                this.nextDownload()
              }
            }, () => {
              // error processing
              actionNumber--

              if (actionNumber === 0) {
                req.successCallback && req.successCallback(response)
                this.nextDownload()
              }
            })
          }
        } else {
          req.successCallback && req.successCallback(response)
          this.nextDownload()
        }
      },
      (response:string) => {
        this.ajaxCall = false
        this.ajaxRequests.splice(0, 1)
        req.errorCallback && req.errorCallback(response)
        this.nextDownload()
      }
    )
  },

  getShortcodesRegexp () {
    return new RegExp('\\[(\\[?)([\\w|-]+\\b)(?![\\w-])([^\\]\\/]*(?:\\/(?!\\])[^\\]\\/]*)*?)(?:(\\/)\\]|\\](?:([^\\[]*(?:\\[(?!\\/\\2\\])[^\\[]*)*)(\\[\\/\\2\\]))?)(\\]?)')
  },
  getEmbedRegexp () {
    return new RegExp('https?:\\/\\/', 'g')
  },
  getBlockRegexp (onlyVcvDynamic = true) {
    // NOTE!! This should be used only for dynamic fields!
    if (onlyVcvDynamic) {
      return new RegExp(/<!--\s+(\/)?wp:(vcv-gutenberg-blocks\/)(dynamic-field-block)\s+({(?:(?=([^}]+|}+(?=})|(?!}\s+\/?-->)[^])*)\5|[^]*?)}\s+)?(\/)?-->/g)
    }

    return new RegExp(/<!--\s+(\/)?wp:([a-z][a-z0-9_-]*\/)?([a-z][a-z0-9_-]*)\s+({(?:(?=([^}]+|}+(?=})|(?!}\s+\/?-->)[^])*)\5|[^]*?)}\s+)?(\/)?-->/g)
  },
  parseDynamicBlock (value:string) {
    if (value.match(API.getBlockRegexp())) {
      const blockInfo = value.split(API.getBlockRegexp())
      return {
        value: value,
        blockScope: blockInfo[2],
        blockName: blockInfo[3],
        blockAtts: JSON.parse(blockInfo[4].trim()),
        blockContent: blockInfo[7],
        beforeBlock: blockInfo[0] || '',
        afterBlock: blockInfo[14] || ''
      }
    }

    return false
  },
  generateQuerySelector (el:HTMLElement):string {
    if (el?.tagName.toLowerCase() === 'html') {
      return 'HTML'
    }

    let str = el.tagName
    str += (el.id !== '') ? '#' + el.id : ''
    if (el.className && typeof el.className === 'string') {
      const classes = el.className.split(/\s/)
      for (let i = 0; i < classes.length; i++) {
        str += '.' + classes[i]
      }
    }
    // @ts-ignore parentNode will never be null or falsy in this place, because of top condition
    return API.generateQuerySelector(el.parentNode) + ' > ' + str
  },
  // disabling lint because array can contain any type of items
  arrayMove (arr:any[], oldIndex:number, newIndex:number) { // eslint-disable-line
    const newArr = [...arr]
    while (oldIndex < 0) {
      oldIndex += newArr.length
    }
    while (newIndex < 0) {
      newIndex += newArr.length
    }
    if (newIndex >= newArr.length) {
      let k = newIndex - newArr.length + 1
      while (k--) {
        newArr.push(undefined)
      }
    }
    newArr.splice(newIndex, 0, newArr.splice(oldIndex, 1)[0])
    return newArr
  }
}
addService('utils', API)
