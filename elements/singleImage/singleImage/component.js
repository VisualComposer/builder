import React from 'react'
import { getService } from 'vc-cake'

const vcvAPI = getService('api')
const renderProcessor = getService('renderProcessor')
const { getBlockRegexp, parseDynamicBlock, escapeHtmlAttribute } = getService('utils')
const blockRegexp = getBlockRegexp()
const dataManager = getService('dataManager')

// The shortcode string is saved as text, so its attribute values are decoded once more
// than element attributes and quotes can't be kept as entities there.
const getShortcodeUrlAttribute = (name, value) => {
  const url = String(value).replace(/[\s"'`<>|[\]\\]/g, (char) => {
    const encoded = encodeURIComponent(char)
    return encoded !== char ? encoded : '%' + char.charCodeAt(0).toString(16).toUpperCase()
  })
  return `${name}="${escapeHtmlAttribute(url)}"`
}
const getShortcodeTextAttribute = (name, value) => {
  let text = String(value)
  if (!/^[^[\]]*(?:\[[^[\]]*\][^[\]]*)*$/.test(text)) {
    text = text.replace(/[[\]]/g, '')
  }
  text = text.replace(/src=/g, 'src =')
  let quote = '"'
  if (text.includes('"')) {
    if (text.includes('\'')) {
      text = text.replace(/"/g, '\'')
    } else {
      quote = '\''
    }
  }
  return `${name}=${quote}${escapeHtmlAttribute(text)}${quote}`
}

export default class SingleImageElement extends vcvAPI.elementComponent {
  promise = null

  static image = null

  constructor (props) {
    super(props)

    this.state = {
      imgElement: null,
      parsedWidth: null,
      parsedHeight: null,
      naturalWidth: null,
      naturalHeight: null
    }

    this.setImage = this.setImage.bind(this)
    this.setImageState = this.setImageState.bind(this)
    this.setError = this.setError.bind(this)
  }

  componentDidMount () {
    this.promise = new window.Promise((resolve) => {
      this.resolve = resolve
      this.setImage(this.props)
    })
    renderProcessor.add(this.promise)
  }

  componentWillUnmount () {
    this.resolve && this.resolve(true)
    SingleImageElement.image && SingleImageElement.image.removeEventListener('load', this.setImageState)
    SingleImageElement.image && SingleImageElement.image.removeEventListener('error', this.setError)
  }

  componentDidUpdate (prevProps) {
    if (prevProps.atts.image !== this.props.atts.image) {
      this.setImage(this.props)
    } else if (prevProps.atts.size !== this.props.atts.size) {
      this.resetImageSizeState()
    } else if (prevProps.atts.shape !== this.props.atts.shape) {
      this.resetImageSizeState()
    }
  }

  parseSize (size, isRound, naturalWidth, naturalHeight) {
    let crop = true
    if (typeof size === 'string') {
      size = size.replace(/\s/g, '').replace(/px/g, '').toLowerCase().split('x')
    } else if (typeof size === 'object') {
      crop = size.crop
      size = [size.width, size.height]
    }

    naturalWidth = parseInt(naturalWidth)
    naturalHeight = parseInt(naturalHeight)

    const cropHorizontal = parseInt(size[0]) < naturalWidth
    const cropVertical = parseInt(size[1]) < naturalHeight

    if (crop) {
      size[0] = parseInt(size[0]) < naturalWidth ? parseInt(size[0]) : naturalWidth
      size[1] = parseInt(size[1]) < naturalHeight ? parseInt(size[1]) : naturalHeight
    } else {
      size[0] = cropHorizontal ? parseInt(size[0]) : naturalWidth
      size[1] = cropVertical ? parseInt(size[1]) : naturalHeight

      if (cropHorizontal && !cropVertical) {
        const prop = size[0] / naturalWidth
        size[1] = parseInt(naturalHeight * prop)
      }

      if (cropVertical && !cropHorizontal) {
        const prop = size[1] / naturalHeight
        size[0] = parseInt(naturalWidth * prop)
      }

      if (cropVertical && cropHorizontal) {
        if (naturalHeight < naturalWidth) {
          const prop = size[0] / naturalWidth
          size[1] = parseInt(naturalHeight * prop)
        } else {
          const prop = size[1] / naturalHeight
          size[0] = parseInt(naturalWidth * prop)
        }
      }
    }

    if (isRound) {
      const smallestSize = size[0] >= size[1] ? size[1] : size[0]
      size = {
        width: smallestSize,
        height: smallestSize
      }
    } else {
      size = {
        width: size[0],
        height: size[1]
      }
    }
    return size
  }

  checkRelatedSize (size) {
    let relatedSize = null
    if (window.vcvImageSizes && window.vcvImageSizes[size]) {
      relatedSize = window.vcvImageSizes[size]
    }
    return relatedSize
  }

  getSizes (atts, img) {
    if (!img) {
      return {
        width: '',
        height: ''
      }
    }
    let { size, shape } = atts
    size = size.replace(/\s/g, '').replace(/px/g, '').toLowerCase()

    let parsedSize = ''

    if (size.match(/\d+(x)\d+/)) {
      parsedSize = this.parseSize(size, shape === 'round', img.width, img.height)
    } else {
      parsedSize = this.checkRelatedSize(size)

      if (parsedSize) {
        parsedSize = this.parseSize(parsedSize, shape === 'round', img.width, img.height)
      } else {
        parsedSize = this.parseSize({ width: img.width, height: img.height }, shape === 'round', img.width, img.height)
      }
    }

    return {
      width: parsedSize.width,
      height: parsedSize.height
    }
  }

  setImage (props) {
    const imgSrc = this.getImageUrl(props.atts.image)

    SingleImageElement.image && SingleImageElement.image.removeEventListener('load', this.setImageState)
    SingleImageElement.image && SingleImageElement.image.removeEventListener('error', this.setError)

    SingleImageElement.image = new window.Image()

    SingleImageElement.image.addEventListener('load', this.setImageState)
    SingleImageElement.image.addEventListener('error', this.setError)

    if (imgSrc) {
      SingleImageElement.image.src = imgSrc
    } else {
      this.setError()
    }
    if (!imgSrc) {
      this.setState({
        imgElement: null,
        parsedWidth: null,
        parsedHeight: null,
        naturalWidth: null,
        naturalHeight: null
      })
    }
  }

  setImageState (e) {
    const img = e.currentTarget
    const sizes = this.getSizes(this.props.atts, img)

    this.setState({
      imgElement: img,
      parsedWidth: sizes.width,
      parsedHeight: sizes.height,
      naturalWidth: img.width,
      naturalHeight: img.height
    }, () => {
      this.resolve && this.resolve(true)
    })
  }

  resetImageSizeState () {
    const sizes = this.getSizes(this.props.atts, this.state.imgElement)
    this.setState({
      parsedWidth: sizes.width,
      parsedHeight: sizes.height
    })
  }

  setError () {
    this.resolve && this.resolve(false)
  }

  getImageShortcode (options) {
    const { props, classes, isDefaultImage, src, isDynamicImage, naturalSizes } = options
    const imageSource = dataManager.get('isWpNativeLazyLoadExist') ? src : ''
    let imageClasses = classes
    let lazyLoadAttr = ''

    if (!dataManager.get('isWpNativeLazyLoadExist')) {
      imageClasses += ' vcv-lozad'
      lazyLoadAttr = getShortcodeUrlAttribute('data-src', src)
    }
    let shortcode = `[vcvSingleImage ${getShortcodeTextAttribute('class', imageClasses)} ${lazyLoadAttr} ${getShortcodeTextAttribute('data-width', this.state.parsedWidth || 0)} ${getShortcodeTextAttribute('data-height', this.state.parsedHeight || 0)} ${getShortcodeUrlAttribute('src', imageSource)} ${getShortcodeUrlAttribute('data-img-src', props['data-img-src'])} ${getShortcodeTextAttribute('data-attachment-id', props['data-attachment-id'])} `

    let alt = props.alt
    let title = props.title
    if (isDefaultImage) {
      shortcode += ' data-default-image="true"'
    }

    if (isDynamicImage) {
      const blockInfo = parseDynamicBlock(this.props.rawAtts.image.full)
      shortcode += ` ${getShortcodeTextAttribute('data-dynamic', blockInfo.blockAtts.value)}`
      try {
        const url = new URL(blockInfo.blockAtts.currentValue)
        const urlParams = new URLSearchParams(url.search)

        if (urlParams.get('alt')) {
          alt = urlParams.get('alt')
        }

        if (urlParams.get('title')) {
          title = urlParams.get('title')
        }
      } catch (e) {
        // In case if dynamicField (noValue)
        console.warn('URL is not valid, skipping', blockInfo, blockInfo.blockAtts.currentValue)
      }

      if (naturalSizes) {
        shortcode += ' data-dynamic-natural-size="true"'
      }
    }

    shortcode += ` ${getShortcodeTextAttribute('alt', alt)} ${getShortcodeTextAttribute('title', title)} ]`
    if (!dataManager.get('isWpNativeLazyLoadExist')) {
      shortcode += `<noscript>
        <img class="${escapeHtmlAttribute(classes)}" src="${escapeHtmlAttribute(src)}" width="${escapeHtmlAttribute(this.state.parsedWidth || 0)}" height="${escapeHtmlAttribute(this.state.parsedHeight || 0)}" alt="${escapeHtmlAttribute(alt)}" title="${escapeHtmlAttribute(title)}" />
      </noscript>`
    }

    return shortcode
  }

  render () {
    const { id, atts, editor } = this.props
    const { shape, clickableOptions, showCaption, customClass, size, alignment, metaCustomId, image, extraDataAttributes } = atts
    let containerClasses = 'vce-single-image-container'
    const wrapperClasses = 'vce vce-single-image-wrapper'
    let classes = 'vce-single-image-inner vce-single-image--absolute'
    const imageClasses = 'vce-single-image'
    const figureInnerClasses = 'vce-single-image-figure-inner'

    let customProps = {}
    const containerProps = this.getExtraDataAttributes(extraDataAttributes)
    const wrapperProps = {}
    let CustomTag = 'div'
    const customImageProps = {}
    const imgSrc = this.getImageUrl(image)

    const rawImage = this.props.rawAtts.image && this.props.rawAtts.image.full
    const isDynamic = Array.isArray(typeof rawImage === 'string' && rawImage.match(blockRegexp))

    customImageProps['data-img-src'] = imgSrc
    customImageProps['data-attachment-id'] = image && image.id ? image.id : 0
    customImageProps.alt = image && image.alt ? image.alt : ''
    customImageProps.title = image && image.title ? image.title : ''

    const captionText = image && image.caption ? image.caption : ''

    if (typeof customClass === 'string' && customClass) {
      containerClasses += ' ' + customClass
    }

    if (clickableOptions === 'url' && image && image.link && image.link.url) {
      CustomTag = 'a'
      const { url, title, targetBlank, relNofollow } = image.link
      customProps = {
        href: url,
        title: title,
        target: targetBlank ? '_blank' : undefined,
        rel: relNofollow ? 'nofollow' : undefined
      }
    } else if (clickableOptions === 'imageNewTab') {
      CustomTag = 'a'
      customProps = {
        href: imgSrc,
        target: '_blank'
      }
    } else if (clickableOptions === 'lightbox') {
      CustomTag = 'a'
      customProps = {
        href: imgSrc,
        'data-lightbox': `lightbox-${id}`
      }
    } else if (clickableOptions === 'zoom') {
      classes += ' vce-single-image-zoom-container'
    } else if (clickableOptions === 'photoswipe') {
      CustomTag = 'a'
      customProps = {
        href: imgSrc,
        'data-photoswipe-image': id,
        'data-photoswipe-index': 0
      }
      wrapperProps['data-photoswipe-item'] = `photoswipe-${id}`
      if (showCaption) {
        customProps['data-photoswipe-caption'] = image.caption
      }
      containerProps['data-photoswipe-gallery'] = id
    }

    if (alignment) {
      containerClasses += ` vce-single-image--align-${alignment}`
    }

    if (shape === 'rounded') {
      classes += ' vce-single-image--border-rounded'
    }

    if (shape === 'round') {
      classes += ' vce-single-image--border-round'
    }

    if (metaCustomId) {
      containerProps.id = metaCustomId
    }

    const doAll = this.applyDO('all')
    const isCaptionTextHidden = !captionText
    const caption = (
      <figcaption hidden={isCaptionTextHidden}>
        {captionText}
      </figcaption>
    )
    const imageForFilter = image && image.urls && image.urls.length ? image.urls[0] : image

    if (imageForFilter && imageForFilter.filter && imageForFilter.filter !== 'normal') {
      classes += ` vce-image-filter--${imageForFilter.filter}`
    }

    let imgElement = ''
    let naturalDynamicSizes = false
    if (isDynamic && ((this.state.naturalWidth === 1 && this.state.naturalHeight === 1) || ((!size || size === 'full') && shape !== 'round'))) {
      customProps['data-vce-delete-attr'] = 'style'
      naturalDynamicSizes = true
    }

    const isLazyLoad = !dataManager.get('isWpNativeLazyLoadExist')

    const shortcodeOptions = {
      props: customImageProps,
      classes: imageClasses,
      isDefaultImage: !(image && image.id),
      src: imgSrc,
      isDynamicImage: isDynamic,
      naturalSizes: naturalDynamicSizes,
      lazyLoad: isLazyLoad
    }

    if (imgSrc) {
      imgElement = (
        <img className={`${imageClasses} vcvhelper`} src={imgSrc} {...customImageProps} data-vcvs-html={this.getImageShortcode(shortcodeOptions)} />
      )
    }

    // Set original image if not resized
    if ((!size || size === 'full') && shape !== 'round' && !isDynamic) {
      imgElement = (
        <img className={imageClasses} src={imgSrc} {...customImageProps} />
      )
    }

    return (
      <div className={containerClasses} {...editor} {...containerProps}>
        <div className={wrapperClasses} {...wrapperProps} id={'el-' + id} {...doAll}>
          <figure>
            <div className={figureInnerClasses} style={{ width: this.state.parsedWidth }}>
              <CustomTag {...customProps} className={classes} style={{ paddingBottom: `${(this.state.parsedHeight / this.state.parsedWidth) * 100}%`, width: '100%' }}>
                {imgElement}
              </CustomTag>
            </div>
            {caption}
          </figure>
        </div>
      </div>
    )
  }
}
