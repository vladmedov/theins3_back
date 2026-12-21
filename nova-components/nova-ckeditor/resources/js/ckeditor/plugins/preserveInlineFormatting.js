/** Styles kept when wrapping text with termin / hint. */
export const PRESERVED_INLINE_ATTRIBUTES = ['bold', 'italic', 'subscript', 'superscript']

/** Styles removed from termin / hint wraps (clash with tooltip UX). */
export const STRIPPED_INLINE_ATTRIBUTES = [
    'underline',
    'strikethrough',
    'linkHref',
    'linkIsTargetBlank',
    'linkIsNoFollow',
]

/**
 * Attributes shared across the whole selection, with a fallback to the first
 * text item (covers mixed carets / partially uniform ranges).
 */
export function collectPreservedInlineAttributes(selection, range) {
    const attrs = {}

    for (const key of PRESERVED_INLINE_ATTRIBUTES) {
        if (selection.hasAttribute(key)) {
            attrs[key] = selection.getAttribute(key)
        }
    }

    if (Object.keys(attrs).length > 0 || !range) {
        return attrs
    }

    for (const item of range.getItems()) {
        if (!item.is('$text') && !item.is('$textProxy')) {
            continue
        }

        for (const key of PRESERVED_INLINE_ATTRIBUTES) {
            if (item.hasAttribute(key)) {
                attrs[key] = item.getAttribute(key)
            }
        }

        break
    }

    return attrs
}

export function stripDisallowedInlineAttributes(writer, range) {
    for (const key of STRIPPED_INLINE_ATTRIBUTES) {
        writer.removeAttribute(key, range)
    }
}

export function selectedPlainText(range) {
    if (!range) {
        return ''
    }

    return Array.from(range.getItems())
        .filter(item => item.is('$text') || item.is('$textProxy'))
        .map(item => item.data)
        .join('')
}
