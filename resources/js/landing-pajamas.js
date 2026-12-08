import { trackPajamaLead, trackPajamaList } from './landing-pajamas-analytics.js';

const root = document.getElementById('pajama-landing-app');
const data = document.getElementById('pajama-landing-data');
const conversion = document.getElementById('pajama-landing-conversion');

if (root && data) {
    const props = JSON.parse(data.textContent);
    trackPajamaList(props.analytics);

    Promise.all([import('vue'), import('./components/PajamaLanding.vue')])
        .then(([{ createApp }, { default: PajamaLanding }]) => createApp(PajamaLanding, props).mount(root));
}

if (conversion) {
    trackPajamaLead(JSON.parse(conversion.textContent));
}
