<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { trackPajamaCheckout, trackPajamaSelection } from '../landing-pajamas-analytics.js';

const props = defineProps({
    models: Array, endpoint: String, csrf: String, requestId: String,
    reviews: { type: Array, default: () => [] },
    faq: { type: Array, default: () => [] },
    information: { type: Object, default: () => ({}) },
    analytics: { type: Object, default: () => ({}) },
});
// Одна інструкція для блоку сторінки й вікна розмірної сітки.
const fitSteps = [
    { title: 'Візьміть зручну піжаму', text: 'Застебніть сорочку схожого крою та розкладіть речі на рівній поверхні без розтягування.' },
    { title: 'Зніміть заміри', text: 'Виміряйте ширину під пахвами та по стегнах. Помножте на два: ширина 56 см = обхват 112 см.' },
    { title: 'Порівняйте з таблицею', text: 'Звірте обхвати та довжину сорочки, рукава й штанів у сітці своєї моделі.' },
];
const mediaBySku = new Map(props.models.flatMap(model =>
    model.colors.map(option => [option.sku, galleryMedia(option)]),
));
const colors = reactive(Object.fromEntries(props.models.map(model => [model.id, 0])));
const frames = reactive(Object.fromEntries(props.models.map(model => [model.id, primaryFrame(model.colors[0])])));
const sizes = reactive(Object.fromEntries(props.models.map(model => [model.id, ''])));
const activeModelId = ref(props.models[0].id);
const activeModel = computed(() => props.models.find(item => item.id === activeModelId.value));
const hasBrowsedModels = ref(false);
const visibleBuyButtons = reactive({});
const canBuyActive = computed(() => hasAvailableSize(activeModel.value));
const mobileOrderVisible = computed(() => hasBrowsedModels.value && !visibleBuyButtons[activeModelId.value]);
const paymentSummary = computed(() => props.information.payment_methods?.[0]?.title);
let cardObserver;
let buttonObserver;
const selectedModel = ref(props.models[0].id);
const model = computed(() => props.models.find(item => item.id === selectedModel.value));
const color = computed(() => colorOf(model.value));
const form = reactive({ name: '', phone: '', size: '', comment: '', company: '' });
const commentExpanded = ref(false);
const orderDialog = ref(null);
const errors = ref({});
const busy = ref(false);
const success = ref('');
const failure = ref('');
const currentRequestId = ref(props.requestId);
const formPricing = computed(() => color.value.sizes.find(size => size.label === form.size) ?? color.value);
const lightbox = ref(null);
const chartDialog = ref(null);
const chartModel = ref(null);
const chartColor = ref(null);
const chartView = ref('table');
const chartZoomed = ref(false);
const chartSelectedSize = ref('');
const chartChoice = computed(() => chartColor.value?.sizes.find(size => size.label === chartSelectedSize.value && size.available));
const chartTables = computed(() => {
    const chart = chartColor.value?.size_chart;
    if (!chart?.columns?.length || !chart?.rows?.length) return [];
    const groups = chartColor.value.size_guide?.groups ?? [{ title: '', columns: chart.columns.map((_, index) => index) }];
    return groups.map(group => ({
        title: group.title,
        columns: group.columns.map(index => chart.columns[index]),
        rows: chart.rows.map(row => group.columns.map(index => row[index])),
    }));
});
const reviewDialog = ref(null);
const activeReview = ref(null);
const hasDemoReviews = computed(() => props.reviews.some(review => review.is_demo));
const viewerModel = ref(null);
const viewerOption = ref(null);
const viewerIndex = ref(0);
const zoomed = ref(false);
let touchStart = null;
const viewerColor = computed(() => viewerModel.value ? viewerOption.value ?? colorOf(viewerModel.value) : null);
const viewerMedia = computed(() => viewerColor.value ? mediaOf(viewerColor.value) : []);
const viewerItem = computed(() => viewerMedia.value[viewerIndex.value]);
function colorOf(item) { return item.colors[colors[item.id]]; }
function hasAvailableSize(item) {
    const option = colorOf(item);
    return option.available && option.sizes.some(size => size.available);
}
function shortTitle(item) { return item.short_title ?? item.title; }
function focusModel(item) { activeModelId.value = item.id; hasBrowsedModels.value = true; }
function selectShortcut(item) {
    focusModel(item);
    trackPajamaSelection(props.analytics, colorOf(item).sku);
}
function videoOf(item) { return colorOf(item).video ? colorOf(item) : item.colors.find(option => option.video); }
function openModelVideo(item) {
    const option = videoOf(item);
    if (option) openGallery(item, mediaOf(option).findIndex(media => media.type === 'video'), option);
}
function pricingOf(item) { return colorOf(item).sizes.find(size => size.label === sizes[item.id]) ?? colorOf(item); }
function selectSize(item, size) {
    if (busy.value) return;
    focusModel(item);
    resetSuccess();
    sizes[item.id] = size;
    if (selectedModel.value === item.id) { form.size = size; delete errors.value.size; }
}
function syncDialogLock() {
    const open = [orderDialog, lightbox, chartDialog, reviewDialog].some(dialog => dialog.value?.open);
    document.body.classList.toggle('gallery-open', open);
}
function galleryMedia(option) {
    const items = option.images.map((image, index) => ({ ...image, type: 'image', label: 'Фото ' + (index + 1) }));
    if (option.video) items.push({ ...option.video, type: 'video', label: 'Відеоогляд' });
    return items.sort((first, second) => first.gallery_index - second.gallery_index);
}
function mediaOf(option) { return mediaBySku.get(option.sku); }
function primaryFrame(option) { return Math.max(0, mediaOf(option).findIndex(media => media.primary)); }
function frameOf(item) { return mediaOf(colorOf(item))[frames[item.id] ?? 0]; }
const priceFormatter = new Intl.NumberFormat('uk-UA', { maximumFractionDigits: 2 });
function money(value) { return value === null ? 'Ціну уточнюємо' : priceFormatter.format(value) + ' грн'; }
function changeColor(item, index) {
    if (busy.value) return;
    focusModel(item);
    if (colors[item.id] === index) return;
    colors[item.id] = index;
    frames[item.id] = primaryFrame(colorOf(item));
    sizes[item.id] = '';
    if (selectedModel.value === item.id) form.size = '';
    trackPajamaSelection(props.analytics, colorOf(item).sku);
    resetSuccess();
}
function moveCard(item, direction) {
    const count = mediaOf(colorOf(item)).length;
    frames[item.id] = (frames[item.id] + direction + count) % count;
}
function choose(item) {
    if (busy.value || !hasAvailableSize(item)) return;
    focusModel(item);
    resetSuccess();
    selectedModel.value = item.id;
    form.size = sizes[item.id];
    trackPajamaCheckout(props.analytics, colorOf(item).sku, form.size, formPricing.value.price);
    errors.value = {};
    failure.value = '';
    nextTick(() => { if (!orderDialog.value.open) orderDialog.value.showModal(); syncDialogLock(); });
}
function closeOrder() { if (!busy.value) orderDialog.value.close(); }
function cancelOrder(event) { if (busy.value) event.preventDefault(); }
function openGallery(item, index = frames[item.id], option = colorOf(item)) {
    focusModel(item);
    viewerModel.value = item;
    viewerOption.value = option;
    viewerIndex.value = index;
    zoomed.value = false;
    nextTick(() => {
        lightbox.value.showModal();
        syncDialogLock();
    });
}
function closeGallery() { lightbox.value?.close(); }
function onGalleryClose() {
    viewerModel.value = null;
    viewerOption.value = null;
    zoomed.value = false;
    syncDialogLock();
}
function moveViewer(direction) {
    viewerIndex.value = (viewerIndex.value + direction + viewerMedia.value.length) % viewerMedia.value.length;
    zoomed.value = false;
}
function chooseViewer(index) { viewerIndex.value = index; zoomed.value = false; }
function onViewerKey(event) {
    if (event.target.closest('video')) return;
    if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
        event.preventDefault();
        moveViewer(event.key === 'ArrowRight' ? 1 : -1);
    }
}
function onTouchStart(event) {
    if (viewerItem.value?.type === 'video' || zoomed.value) return;
    const point = event.changedTouches[0];
    touchStart = { x: point.clientX, y: point.clientY };
}
function onTouchEnd(event) {
    if (!touchStart) return;
    const point = event.changedTouches[0];
    const dx = point.clientX - touchStart.x;
    const dy = point.clientY - touchStart.y;
    if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy)) moveViewer(dx < 0 ? 1 : -1);
    touchStart = null;
}
function backdropClose(event, dialog) {
    if (event.target !== dialog || (dialog === orderDialog.value && busy.value)) return;
    const rect = dialog.getBoundingClientRect();
    if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
}
function openChart(item) {
    // Відкриття сітки з картки не змінює вже обрану піжаму у формі.
    chartModel.value = item;
    chartColor.value = colorOf(item);
    chartSelectedSize.value = sizes[item.id];
    chartView.value = chartColor.value.size_guide && !isMobileViewport() ? 'image' : 'table';
    chartZoomed.value = false;
    nextTick(() => { chartDialog.value.showModal(); syncDialogLock(); });
}
function onChartClose() {
    syncDialogLock();
    chartModel.value = null;
    chartColor.value = null;
    chartZoomed.value = false;
}
async function applyChartSize() {
    if (busy.value || !chartChoice.value) return;
    const size = chartSelectedSize.value;
    const item = chartModel.value;
    const index = item.colors.findIndex(option => option.sku === chartColor.value.sku);
    colors[item.id] = index;
    selectSize(item, size);
    chartDialog.value.close();
    // Замір переносимо у замовлення без повторного вибору моделі чи кольору.
    choose(item);
    await nextTick();
}
function openReview(review) {
    activeReview.value = review;
    nextTick(() => { reviewDialog.value.showModal(); syncDialogLock(); });
}
function onReviewClose() { activeReview.value = null; syncDialogLock(); }
async function submit() {
    if (busy.value || success.value) return;
    errors.value = {};
    failure.value = '';
    if (!form.size) errors.value.size = 'Оберіть розмір.';
    if (!form.name.trim()) errors.value.name = 'Вкажіть ім’я та прізвище.';
    if (!form.phone.trim()) errors.value.phone = 'Вкажіть телефон.';
    if (Object.keys(errors.value).length) {
        await nextTick();
        document.querySelector('#order [aria-invalid="true"]')?.focus();
        return;
    }
    busy.value = true;
    try {
        const response = await fetch(props.endpoint, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': props.csrf },
            body: JSON.stringify({ ...form, name: form.name.trim(), model: model.value.id, sku: color.value.sku, request_id: currentRequestId.value }),
        });
        const data = await response.json().catch(() => ({}));
        if (response.status === 422) {
            errors.value = Object.fromEntries(Object.entries(data.errors ?? {}).map(([key, messages]) => [key, messages[0]]));
            failure.value = Object.keys(errors.value).length ? 'Перевірте поля форми.' : 'Не вдалося оформити заявку.';
        } else if (!response.ok) {
            failure.value = response.status === 419 ? 'Сесія завершилася. Оновіть сторінку.' : response.status === 429 ? 'Забагато спроб. Спробуйте за хвилину.' : 'Не вдалося зберегти заявку. Спробуйте ще раз.';
        } else {
            success.value = data.message || 'Замовлення збережено.';
            if (data.thank_you_url) window.location.assign(data.thank_you_url);
        }
    } catch {
        failure.value = 'Немає з’єднання. Перевірте інтернет і повторіть спробу.';
    } finally {
        busy.value = false;
    }
}
function newRequest() {
    success.value = '';
    currentRequestId.value = crypto.randomUUID();
}
function resetSuccess() { if (success.value) newRequest(); }
function isMobileViewport() { return typeof window !== 'undefined' && window.matchMedia('(max-width: 767px)').matches; }
onMounted(() => {
    // Спостерігачі не додають постійного обробника прокручування.
    if (typeof IntersectionObserver === 'undefined') { hasBrowsedModels.value = true; return; }
    const cards = [...document.querySelectorAll('#models .product-card')];
    cardObserver = new IntersectionObserver(entries => {
        if (entries.some(entry => entry.isIntersecting)) hasBrowsedModels.value = true;
        if (!isMobileViewport()) return;
        const header = document.querySelector('.landing-header');
        const shortcuts = document.querySelector('.model-shortcuts');
        const anchor = (header?.offsetHeight ?? 68) + (shortcuts?.offsetHeight ?? 86) + 10;
        const current = cards.find(card => { const rect = card.getBoundingClientRect(); return rect.top <= anchor && rect.bottom > anchor; });
        if (current) activeModelId.value = current.dataset.model;
    }, { rootMargin: '-150px 0px -40% 0px', threshold: [0, .1, .2, .3, .4, .5, .75, 1] });
    cards.forEach(card => cardObserver.observe(card));
    buttonObserver = new IntersectionObserver(entries => {
        entries.forEach(entry => { visibleBuyButtons[entry.target.dataset.model] = entry.intersectionRatio >= .8; });
    }, { rootMargin: '-150px 0px -100px 0px', threshold: [0, .8, 1] });
    document.querySelectorAll('#models .product-choose').forEach(button => buttonObserver.observe(button));
});
onBeforeUnmount(() => { cardObserver?.disconnect(); buttonObserver?.disconnect(); document.body.classList.remove('gallery-open'); });
</script>

<template>
    <section id="models" class="container landing-section" aria-labelledby="models-title">
        <div class="section-heading"><h2 id="models-title">Оберіть свою піжаму</h2><p>Порівняйте чотири моделі й виберіть розмір.</p></div>
        <nav class="model-shortcuts" aria-label="Швидкий вибір піжами">
            <a v-for="item in models" :key="item.id" :href="'#model-' + item.id" :aria-current="activeModelId === item.id ? 'location' : undefined" @click="selectShortcut(item)">
                <img :src="colorOf(item).images[0].thumb" alt="" width="180" height="180" loading="lazy">
                <span>{{ shortTitle(item) }}</span>
            </a>
        </nav>
        <div class="product-grid">
            <article v-for="item in models" :key="item.id" :id="'model-' + item.id" :data-model="item.id" class="product-card">
                <div class="product-gallery">
                    <button class="product-gallery__open" type="button" @click="openGallery(item)" :aria-label="'Відкрити галерею: ' + item.title">
                        <img class="product-photo" :src="frameOf(item).type === 'video' ? frameOf(item).poster : frameOf(item).src" :alt="item.title + ' — ' + colorOf(item).label" loading="lazy" :width="frameOf(item).width" :height="frameOf(item).height">
                        <span class="gallery-zoom"><svg class="lp-icon"><use href="#lp-zoom"/></svg></span>
                        <span v-if="frameOf(item).type === 'video'" class="play-circle"><svg class="lp-icon"><use href="#lp-play"/></svg></span>
                        <span class="gallery-counter">{{ frames[item.id] + 1 }} / {{ mediaOf(colorOf(item)).length }}</span>
                    </button>
                    <button class="gallery-arrow gallery-arrow--prev" type="button" @click="moveCard(item, -1)" aria-label="Попереднє фото">‹</button>
                    <button class="gallery-arrow gallery-arrow--next" type="button" @click="moveCard(item, 1)" aria-label="Наступне фото">›</button>
                </div>
                <div class="media-thumbnails" :aria-label="'Фото й відео: ' + item.title">
                    <button v-for="(media, index) in mediaOf(colorOf(item))" :key="media.src" type="button" class="media-thumbnail" :class="{ 'is-active': frames[item.id] === index }" :aria-pressed="frames[item.id] === index" :aria-label="media.label" @click="frames[item.id] = index; media.type === 'video' && openGallery(item, index)">
                        <img :src="media.thumb" alt="" loading="lazy" width="180" height="180">
                        <span v-if="media.type === 'video'" class="thumbnail-video">▶<small>Відео</small></span>
                    </button>
                </div>
                <fieldset v-if="item.colors.length > 1" class="color-picker"><legend>Колір</legend>
                    <button v-for="(option, index) in item.colors" :key="option.sku" type="button" class="color-option" :class="{ 'is-active': colors[item.id] === index }" :aria-pressed="colors[item.id] === index" :disabled="busy" @click="changeColor(item, index)"><span class="fabric-swatch" :class="{ 'fabric-swatch--solid': item.id === 'hearts' }" :style="{ '--swatch': option.swatch }"></span><small>{{ option.label }}</small></button>
                </fieldset>
                <div class="product-title-row"><h3>{{ item.title }}</h3></div>
                <div class="product-card-meta">
                    <p class="product-sku">Арт. {{ colorOf(item).sku }}</p>
                    <button v-if="videoOf(item)" type="button" class="product-video-link" @click="openModelVideo(item)">
                        <svg class="lp-icon" aria-hidden="true"><use href="#lp-play"/></svg>
                        <span>Відео<span v-if="videoOf(item).sku !== colorOf(item).sku"> · {{ videoOf(item).label }}</span></span>
                    </button>
                </div>
                <div class="product-pricing">
                    <span class="product-price">{{ money(pricingOf(item).price) }}</span>
                    <del v-if="pricingOf(item).original_price" class="original-price" aria-label="Звичайна ціна">{{ money(pricingOf(item).original_price) }}</del>
                    <span v-if="pricingOf(item).discount_percent" class="discount-badge">−{{ pricingOf(item).discount_percent }}%</span>
                </div>
                <fieldset class="card-sizes" :aria-label="'Розмір: ' + item.title">
                    <legend class="visually-hidden">Розмір</legend>
                    <div class="card-size-heading"><strong>Розмір</strong><button type="button" class="size-chart-link" @click="openChart(item)"><svg class="lp-icon"><use href="#lp-ruler"/></svg>Розмірна сітка</button></div>
                    <div v-if="colorOf(item).sizes.length" class="size-buttons">
                        <button v-for="size in colorOf(item).sizes" :key="size.label" type="button"
                            :aria-pressed="sizes[item.id] === size.label"
                            :aria-label="size.available ? undefined : size.label + ', немає в наявності'"
                            :disabled="busy || !size.available" @click="selectSize(item, size.label)">
                            {{ size.label }}
                        </button>
                    </div>
                    <p v-else class="fit-hint">Немає доступних розмірів.</p>
                </fieldset>
                <button type="button" class="btn btn-brand product-choose" :data-model="item.id" :disabled="busy || !hasAvailableSize(item)" @click="choose(item)">{{ hasAvailableSize(item) ? 'Купити' : 'Немає в наявності' }}</button>
                <a v-if="colorOf(item).product_url" :href="colorOf(item).product_url" class="product-catalog-link">Сторінка товару</a>
                <div v-if="information.links" class="purchase-information"><p>Нова пошта<span v-if="paymentSummary"> · {{ paymentSummary }}</span></p><a :href="information.links.delivery">Доставка й оплата</a><span aria-hidden="true"> · </span><a :href="information.links.returns">Умови обміну</a></div>
                <div class="product-information"><p class="product-description">{{ item.description }}</p>
                    <details v-if="item.specifications?.length" class="product-specifications">
                        <summary>Характеристики та догляд</summary>
                        <dl><template v-for="spec in item.specifications" :key="spec.label"><dt>{{ spec.label }}</dt><dd>{{ spec.value }}</dd></template></dl>
                    </details>
                </div>
            </article>
        </div>
    </section>

    <section v-if="reviews.length" id="reviews" class="container reviews-section landing-section" aria-labelledby="reviews-title">
        <div class="section-heading"><h2 id="reviews-title">Відгуки з Instagram</h2><p v-if="hasDemoReviews">Тестові приклади для макета. Пізніше тут будуть справжні скріншоти.</p><p v-else>Враження покупчинь про свої піжами.</p></div>
        <div class="reviews-grid" tabindex="0" role="region" aria-label="Відгуки покупчинь"><article v-for="review in reviews" :key="review.id" class="review-card">
            <header><span class="review-avatar" aria-hidden="true">♡</span><div><strong>{{ review.label }}</strong><small>{{ review.is_demo ? 'Приклад відгуку' : 'Instagram' }}</small></div><span v-if="review.is_demo" class="demo-badge">Тестовий</span></header>
            <button v-if="review.image" type="button" class="review-image" @click="openReview(review)" aria-label="Збільшити скріншот відгуку"><img :src="review.image" :alt="review.alt || 'Скріншот відгуку про піжаму'" loading="lazy"></button>
            <template v-else><p class="review-message">{{ review.text }}</p><p v-if="review.reply" class="review-reply">{{ review.reply }}</p></template>
        </article></div>
        <p v-if="reviews.length > 1" class="reviews-swipe-hint">Гортайте, щоб прочитати інші відгуки →</p>
    </section>

    <section id="size-help" class="container landing-section fit-guide-section" aria-labelledby="fit-guide-title">
        <div class="fit-guide-panel">
            <div class="fit-guide-intro"><p class="eyebrow">Обираємо комфорт</p><h2 id="fit-guide-title">Вільна посадка для вашого комфорту</h2><p>Вільний крій залишає простір для руху. У таблиці — заміри готової піжами, не тіла.</p><a href="#models" class="text-link">Обрати модель і переглянути заміри →</a></div>
            <ol class="fit-steps"><li v-for="(step, index) in fitSteps" :key="step.title"><span class="fit-step-number" aria-hidden="true">{{ index + 1 }}</span><div><h3>{{ step.title }}</h3><p>{{ step.text }}</p></div></li></ol>
        </div>
    </section>

    <section v-if="information.links" class="shopping-info-section landing-section" aria-labelledby="shopping-info-title"><div class="container">
        <div class="section-heading"><h2 id="shopping-info-title">Доставка, оплата й допомога</h2><p>Уточнимо всі деталі перед відправленням.</p></div>
        <div class="shopping-info-grid">
            <div><h3>Нова пошта</h3><p>Доставляємо по Україні. Термін підтвердить менеджер.</p><p v-if="information.free_threshold > 0">Безкоштовна доставка від {{ money(information.free_threshold) }}.</p><a :href="information.links.delivery" class="text-link">Умови доставки →</a></div>
            <div><h3>Зручна оплата</h3><p v-for="method in information.payment_methods" :key="method.title"><strong>{{ method.title }}</strong><br>{{ method.text }}</p><a :href="information.links.delivery" class="text-link">Доставка й оплата →</a></div>
            <div><h3>Допоможемо з вибором</h3><p>Сумніваєтеся щодо розміру? Залиште питання в заявці або зв’яжіться з нами.</p><a v-if="information.phone" :href="'tel:' + information.phone" class="shopping-phone">{{ information.phone }}</a><a :href="information.links.returns" class="text-link">Обмін та повернення →</a></div>
        </div>
    </div></section>

    <section v-if="faq.length" class="container faq-section landing-section" aria-labelledby="faq-title">
        <div class="section-heading"><h2 id="faq-title">Коротко про головне</h2></div>
        <div class="faq-list"><details v-for="item in faq" :key="item.question"><summary>{{ item.question }}</summary><p>{{ item.answer }}</p></details></div>
    </section>

    <section id="how-to-order" class="container how-to-order landing-section" aria-labelledby="how-title">
        <h2 id="how-title">Як замовити</h2><p>Оберіть піжаму й розмір → натисніть «Купити» → залиште ім’я та телефон. Менеджер підтвердить замовлення й уточнить доставку.</p>
    </section>

    <div v-show="mobileOrderVisible" class="mobile-order-bar" aria-label="Швидке замовлення">
        <div class="mobile-order-choice"><strong>{{ shortTitle(activeModel) }}</strong><span>Арт. {{ colorOf(activeModel).sku }}<span v-if="sizes[activeModel.id]"> · {{ sizes[activeModel.id] }}</span></span></div>
        <button type="button" class="btn btn-brand mobile-order-buy" :disabled="busy || !canBuyActive" @click="choose(activeModel)">{{ !canBuyActive ? 'Немає в наявності' : sizes[activeModel.id] ? 'Купити — ' + money(pricingOf(activeModel).price) : 'Обрати розмір' }}</button>
    </div>

    <dialog id="order" ref="orderDialog" class="order-dialog" aria-labelledby="order-title" @close="syncDialogLock" @cancel="cancelOrder" @click="backdropClose($event, orderDialog)">
        <div class="dialog-heading"><div><p class="eyebrow">Ваш вибір</p><h2 id="order-title">Замовити піжаму</h2></div><button type="button" class="icon-button" :disabled="busy" @click="closeOrder" aria-label="Закрити замовлення"><svg class="lp-icon"><use href="#lp-close"/></svg></button></div>
        <div class="order-product"><img :src="color.images[0].thumb" :alt="model.title" width="180" height="180"><div><h3>{{ model.title }}</h3><p class="order-choice">{{ color.label }}<span v-if="form.size"> · Розмір {{ form.size }}</span></p>
            <div class="product-pricing"><span class="product-price">{{ money(formPricing.price) }}</span><del v-if="formPricing.original_price" class="original-price">{{ money(formPricing.original_price) }}</del><span v-if="formPricing.discount_percent" class="discount-badge">−{{ formPricing.discount_percent }}%</span></div>
        </div></div>
        <form class="landing-form" @submit.prevent="submit" novalidate :aria-busy="busy">
            <fieldset :disabled="busy || !!success">
                <legend class="visually-hidden">Замовлення піжами</legend>
                <fieldset class="size-picker"><legend class="visually-hidden">Розмір</legend>
                    <div class="card-size-heading"><strong>Розмір</strong><button type="button" class="size-chart-link" @click="openChart(model)"><svg class="lp-icon"><use href="#lp-ruler"/></svg>Розмірна сітка</button></div>
                    <div class="size-buttons"><button v-for="size in color.sizes" :key="size.label" type="button" :aria-pressed="form.size === size.label" :disabled="!size.available" :aria-invalid="!!errors.size" :aria-describedby="errors.size ? 'size-error' : undefined" @click="selectSize(model, size.label)">{{ size.label }}</button></div>
                    <p class="fit-hint">Вільний крій · перевірте заміри</p>
                    <p v-if="errors.size" id="size-error" class="field-error" role="alert">{{ errors.size }}</p>
                </fieldset>
                <p v-if="errors.sku" class="field-error" role="alert">{{ errors.sku }}</p>
                <div class="form-fields">
                    <div><label for="landing-name">Ім’я та прізвище</label><input id="landing-name" v-model="form.name" class="form-control" autocomplete="name" maxlength="100" placeholder="Як до вас звертатися?" required :aria-invalid="!!errors.name" :aria-describedby="errors.name ? 'name-error' : undefined"><small v-if="errors.name" id="name-error" class="field-error">{{ errors.name }}</small></div>
                    <div><label for="landing-phone">Телефон</label><input id="landing-phone" v-model="form.phone" class="form-control" type="tel" inputmode="tel" autocomplete="tel" maxlength="25" placeholder="067 123 45 67" required :aria-invalid="!!errors.phone" :aria-describedby="errors.phone ? 'phone-error' : undefined"><small v-if="errors.phone" id="phone-error" class="field-error">{{ errors.phone }}</small></div>
                </div>
                <button v-if="!commentExpanded" type="button" class="comment-toggle" @click="commentExpanded = true" aria-expanded="false" aria-controls="landing-comment-field">+ Додати коментар <small>(необов’язково)</small></button>
                <div v-else id="landing-comment-field" class="comment-field"><label for="landing-comment">Коментар <small>(необов’язково)</small></label><textarea id="landing-comment" v-model="form.comment" class="form-control" rows="2" maxlength="1000" placeholder="Питання щодо розміру чи доставки" :aria-invalid="!!errors.comment"></textarea><small v-if="errors.comment" class="field-error">{{ errors.comment }}</small></div>
                <div class="honeypot" aria-hidden="true"><label for="landing-company">Компанія</label><input id="landing-company" v-model="form.company" tabindex="-1" autocomplete="off"></div>
                <button class="btn btn-brand order-submit" type="submit" :disabled="!color.available || !color.sizes.some(size => size.available)">{{ busy ? 'Зберігаємо…' : 'Замовити' }}</button>
            </fieldset>
            <p class="form-note">Зателефонуємо для підтвердження та уточнимо доставку й оплату.</p>
            <p v-if="information.links?.privacy" class="privacy-note"><a :href="information.links.privacy" target="_blank" rel="noopener">Політика конфіденційності</a></p>
            <p v-if="failure" class="alert alert-danger" role="alert">{{ failure }}</p>
            <div v-if="success" class="alert alert-success" role="status"><p>{{ success }}</p><button type="button" class="btn btn-outline-brand btn-sm" @click="newRequest">Ще одна заявка</button></div>
            <p v-if="analytics?.is_preview" class="preview-note">Тестове замовлення в локальній базі DomMood.</p>
        </form>
    </dialog>

    <dialog ref="lightbox" class="gallery-dialog" aria-labelledby="gallery-title" @close="onGalleryClose" @click="backdropClose($event, lightbox)" @keydown="onViewerKey">
        <template v-if="viewerModel && viewerItem">
            <div class="dialog-heading"><h2 id="gallery-title">{{ viewerModel.title }} · {{ viewerColor.label }}</h2><div>
                <button v-if="viewerItem.type === 'image'" type="button" class="icon-button" :aria-pressed="zoomed" @click="zoomed = !zoomed" aria-label="Збільшити або зменшити фото"><svg class="lp-icon"><use href="#lp-zoom"/></svg></button>
                <button type="button" class="icon-button" @click="closeGallery" aria-label="Закрити галерею"><svg class="lp-icon"><use href="#lp-close"/></svg></button>
            </div></div>
            <div class="viewer-stage" @touchstart.passive="onTouchStart" @touchend.passive="onTouchEnd">
                <div class="viewer-media" :class="{ 'is-zoomed': zoomed }">
                    <img v-if="viewerItem.type === 'image'" :src="viewerItem.src" :alt="viewerModel.title + ' — ' + viewerColor.label"
                        :width="viewerItem.width" :height="viewerItem.height" decoding="async">
                    <video v-else :key="viewerItem.src" :src="viewerItem.src" :poster="viewerItem.poster"
                        :width="viewerItem.width" :height="viewerItem.height" :aria-label="'Відеоогляд: ' + viewerModel.title"
                        controls playsinline preload="none"></video>
                </div>
                <button type="button" class="gallery-arrow gallery-arrow--prev" @click="moveViewer(-1)" aria-label="Попереднє фото">‹</button><button type="button" class="gallery-arrow gallery-arrow--next" @click="moveViewer(1)" aria-label="Наступне фото">›</button>
            </div>
            <p class="viewer-counter" aria-live="polite">{{ viewerIndex + 1 }} / {{ viewerMedia.length }}</p>
            <div class="media-thumbnails viewer-thumbnails"><button v-for="(media, index) in viewerMedia" :key="media.src" type="button" class="media-thumbnail" :class="{ 'is-active': viewerIndex === index }" :aria-pressed="viewerIndex === index" :aria-label="media.label" @click="chooseViewer(index)"><img :src="media.thumb" alt="" loading="lazy"><span v-if="media.type === 'video'" class="thumbnail-video">▶<small>Відео</small></span></button></div>
            <p class="viewer-hint">Гортайте фото або відкрийте відео</p>
        </template>
    </dialog>
    <dialog ref="chartDialog" class="size-dialog" aria-labelledby="size-chart-title" @close="onChartClose" @click="backdropClose($event, chartDialog)">
        <template v-if="chartModel && chartColor">
            <div class="dialog-heading"><h2 id="size-chart-title">Розмірна сітка · {{ chartModel.title }}</h2><button type="button" class="icon-button" @click="chartDialog.close()" aria-label="Закрити таблицю"><svg class="lp-icon"><use href="#lp-close"/></svg></button></div>
            <p class="size-guide-caption">{{ chartColor.size_guide?.title ?? chartColor.label }} · Заміри виробу, не тіла</p>
            <div v-if="chartColor.size_guide" class="size-guide-toolbar">
                <div class="size-guide-switch" role="group" aria-label="Вигляд розмірної сітки"><button type="button" :aria-pressed="chartView === 'image'" @click="chartView = 'image'">Схема та заміри</button><button type="button" :aria-pressed="chartView === 'table'" @click="chartView = 'table'">Таблиця</button></div>
                <button v-if="chartView === 'image'" type="button" class="size-guide-zoom" :aria-pressed="chartZoomed" @click="chartZoomed = !chartZoomed">{{ chartZoomed ? 'Зменшити' : 'Збільшити' }}<svg class="lp-icon"><use href="#lp-zoom"/></svg></button>
            </div>
            <div v-if="chartView === 'image' && chartColor.size_guide" class="size-guide-viewport" :class="{ 'is-zoomed': chartZoomed }"><img class="size-guide-image" :src="chartColor.size_guide.image" :width="chartColor.size_guide.width" :height="chartColor.size_guide.height" alt="Схема замірів сорочки й штанів та таблиця S, M, L для рожевої й блакитної піжам у дрібну клітинку" decoding="async"></div>
            <div v-else-if="chartTables.length" class="size-guide-tables">
                <div v-for="part in chartTables" :key="part.title" class="table-responsive"><table class="table table-bordered align-middle">
                    <caption v-if="part.title">{{ part.title }} · см</caption><thead><tr><th v-for="(column, index) in part.columns" :key="index" scope="col">{{ column }}</th></tr></thead>
                    <tbody><tr v-for="row in part.rows" :key="row[0]" :class="{ 'is-selected': row[0] === chartSelectedSize }"><template v-for="(cell, index) in row" :key="index"><th v-if="index === 0" scope="row">{{ cell }}</th><td v-else>{{ cell }}</td></template></tr></tbody>
                </table></div>
                <p class="size-guide-units">Усі заміри — у сантиметрах. Обхват грудей, талії та стегон = ширина виробу × 2.</p>
            </div>
            <p v-else class="size-guide-caption">Точні заміри цієї моделі уточнюємо. Залиште свої побажання в коментарі — допоможемо підібрати розмір.</p>
            <details class="measurement-help"><summary>Як правильно виміряти</summary>
                <p class="measurement-intro">Порівнюйте заміри зі зручною піжамою схожого крою. Цифри в таблиці — заміри виробу.</p>
                <ol><li v-for="step in fitSteps" :key="step.title"><strong>{{ step.title }}.</strong> {{ step.text }}</li></ol>
                <p>Довжину штанів вимірюйте по зовнішньому краю — від верху пояса до низу. Ширину пояса на гумці вимірюйте без розтягування; діапазон розтягування уточніть у менеджера.</p>
            </details>
            <p class="size-help-note">Сумніваєтеся? Залиште питання в коментарі до замовлення — допоможемо підібрати розмір.</p>
            <div v-if="chartTables.length" class="size-guide-selection"><div class="size-guide-size-buttons"><strong>Розмір:</strong><button v-for="size in chartColor.sizes" :key="size.label" type="button" :aria-pressed="chartSelectedSize === size.label" :disabled="busy || !size.available" @click="chartSelectedSize = size.label">{{ size.label }}</button></div>
                <button type="button" class="btn btn-brand" :disabled="busy || !chartChoice" @click="applyChartSize">{{ chartChoice ? 'Обрати розмір ' + chartSelectedSize : 'Оберіть розмір' }}</button>
            </div>
        </template>
    </dialog>
    <dialog ref="reviewDialog" class="review-dialog" aria-labelledby="review-dialog-title" @close="onReviewClose" @click="backdropClose($event, reviewDialog)">
        <template v-if="activeReview"><div class="dialog-heading"><h2 id="review-dialog-title">Відгук · {{ activeReview.label }}</h2><button type="button" class="icon-button" @click="reviewDialog.close()" aria-label="Закрити відгук"><svg class="lp-icon"><use href="#lp-close"/></svg></button></div><img :src="activeReview.image" :alt="activeReview.alt || 'Скріншот відгуку про піжаму'"></template>
    </dialog>
</template>
