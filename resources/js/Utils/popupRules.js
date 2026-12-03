export function popupIdFromHref(href) {
    const id = Number(/^#popup-([1-9]\d*)$/.exec(href ?? '')?.[1]);
    return Number.isSafeInteger(id) ? id : null;
}

export function pageScrollPercent(top, height, viewport) {
    const limit = height - viewport;
    return limit > 0 ? Math.max(0, Math.min(100, top / limit * 100)) : 0;
}
