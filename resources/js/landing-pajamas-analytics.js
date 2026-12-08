function landingContext(payload) {
    return { ...payload, landing_page: 'pajamas', is_preview: payload.is_preview ?? true };
}
const trackedLeads = new Set();

function pushEcommerce(eventName, ecommerce) {
    window.StorefrontAnalytics?.pushEcommerce?.(eventName, landingContext(ecommerce));
}

function selectedItem(list, sku) {
    return list?.items?.find((item) => String(item.item_id) === String(sku));
}

export function trackPajamaList(list) {
    if (list?.items?.length) {
        pushEcommerce('view_item_list', list);
    }
}

export function trackPajamaSelection(list, sku) {
    const item = selectedItem(list, sku);

    if (item) {
        pushEcommerce('select_item', { ...list, items: [item] });
    }
}

export function trackPajamaCheckout(list, sku, size = '', price = null) {
    const item = selectedItem(list, sku);

    if (!item) {
        return;
    }

    const selected = { ...item };

    if (Number.isFinite(price)) {
        selected.price = price;
    }

    if (size) {
        selected.item_variant = [selected.item_variant, size].filter(Boolean).join(' / ');
    }

    const ecommerce = { ...list, items: [selected] };

    if (Number.isFinite(selected.price)) {
        ecommerce.value = selected.price;
    }

    pushEcommerce('begin_checkout', ecommerce);
}

export function trackPajamaLead(conversion) {
    const eventId = conversion?.event_id;
    const analytics = window.StorefrontAnalytics;

    if (!eventId || trackedLeads.has(eventId) || typeof analytics?.pushEvent !== 'function') {
        return;
    }

    const namespace = conversion.is_preview === false ? 'live' : 'preview';
    const storageKey = 'dommood_pajamas_' + namespace + '_lead_' + eventId;

    try {
        if (window.localStorage.getItem(storageKey)) {
            return;
        }
    } catch {
        // У приватному режимі залишаємо дедуплікацію в пам’яті сторінки.
    }

    analytics.pushEvent('generate_lead', landingContext(conversion));
    trackedLeads.add(eventId);

    try {
        window.localStorage.setItem(storageKey, '1');
    } catch {
        // Форма і сторінка подяки працюють за вимкненого сховища.
    }
}
