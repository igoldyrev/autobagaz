import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const script = readFileSync(new URL('../../public/js/home.js', import.meta.url), 'utf8');

function callbackDialog({ invalidPhone = false } = {}) {
    const listeners = {};
    const document = {
        addEventListener(type, callback) {
            if (type === 'DOMContentLoaded') callback();
            else listeners[type] = callback;
        },
        body: { classList: { add() {}, remove() {} } },
    };
    const element = () => {
        const classes = new Set();
        return {
            dataset: {},
            tabIndex: 0,
            attributes: {},
            classList: {
                contains: (name) => classes.has(name),
                add: (name) => classes.add(name),
                remove: (name) => classes.delete(name),
            },
            setAttribute(name, value) { this.attributes[name] = value; },
            removeAttribute(name) { delete this.attributes[name]; },
            addEventListener(type, callback) { this[type] = callback; },
            getClientRects: () => [{}],
            closest: () => null,
            focus() { document.activeElement = this; },
        };
    };
    const close = element();
    const name = element();
    const phone = element();
    const submit = element();
    const honeypot = element();
    honeypot.tabIndex = -1;
    const modal = element();
    if (invalidPhone) {
        modal.classList.add('is-open');
        phone.setAttribute('aria-invalid', 'true');
        phone.setAttribute('aria-describedby', 'callback-phone-error');
    }
    const fields = element();
    const inputs = Object.fromEntries(['request_type', 'source', 'vehicle_configuration_id', 'vehicle_make', 'vehicle_model',
        'vehicle_year', 'comment', 'equipment_type'].map((key) => [key, element()]));
    const invalidFields = () => phone.attributes['aria-invalid'] ? [phone] : [];
    modal.querySelector = (selector) => selector === '[aria-invalid="true"]'
        ? invalidFields()[0] ?? null
        : ({ form: { elements: inputs }, '[data-selection-fields]': fields, '[type="submit"]': submit, 'input[name="name"]': name })[selector] ?? element();
    modal.querySelectorAll = (selector) => {
        if (selector === '[aria-invalid="true"]') return invalidFields();
        return selector.includes('error') ? [] : [close, name, phone, honeypot, submit];
    };
    const trigger = element();
    const overlay = element();
    document.querySelector = (selector) => ({
        '[data-callback-modal]': modal,
        '[data-callback-overlay]': overlay,
        '[data-callback-close]': close,
    })[selector] ?? null;
    document.querySelectorAll = (selector) => selector === '[data-callback-open]' ? [trigger] : [];
    const goals = [];
    const window = {
        matchMedia: () => ({ addEventListener() {} }),
        autobagazAnalytics: { reachGoal: (goal) => goals.push(goal) },
    };
    vm.runInNewContext(script, { document, window });
    return {
        document, modal, trigger, name, phone, close, submit, goals, fields, inputs,
        link(href) { listeners.click({ target: { closest: () => ({ getAttribute: () => href }) } }); },
        key(key, shiftKey = false) {
            let prevented = false;
            listeners.keydown({ key, shiftKey, preventDefault() { prevented = true; } });
            return prevented;
        },
    };
}

test('callback dialog keeps keyboard focus inside and Escape restores its opener', () => {
    const page = callbackDialog();
    page.trigger.click();
    assert.equal(page.document.activeElement, page.name);
    assert.equal(page.modal.attributes['aria-hidden'], 'false');
    page.submit.focus();
    assert.equal(page.key('Tab'), true);
    assert.equal(page.document.activeElement, page.close);
    assert.equal(page.key('Tab', true), true);
    assert.equal(page.document.activeElement, page.submit);
    page.key('Escape');
    assert.equal(page.modal.attributes['aria-hidden'], 'true');
    assert.equal(page.document.activeElement, page.trigger);
    assert.equal(page.key('Tab'), false);
});

test('callback dialog reopened after a validation error focuses the invalid field', () => {
    const page = callbackDialog({ invalidPhone: true });
    assert.equal(page.document.activeElement, page.phone);

    page.key('Escape');
    assert.equal(page.document.activeElement, page.trigger);

    page.trigger.click();
    assert.equal(page.document.activeElement, page.name);
    assert.equal(page.phone.attributes['aria-invalid'], undefined);
    assert.equal(page.phone.attributes['aria-describedby'], undefined);
});

test('only contact links and the installation trigger send their respective goals', () => {
    const page = callbackDialog();
    page.link('/contacts');
    page.link('tel:+70000000000');
    page.link('mailto:store@example.test');
    page.trigger.click();
    page.trigger.dataset.metrikaGoal = 'installation_booking_opened';
    page.trigger.click();
    assert.deepEqual(page.goals, ['contact_phone', 'contact_email', 'installation_booking_opened']);
});

test('consultation restores the regular callback without vehicle data', () => {
    const { trigger, inputs, fields, submit } = callbackDialog();
    trigger.dataset = { requestType: 'vehicle_selection', source: 'catalog', configuration: '14', make: 'Toyota', model: 'Camry' };
    trigger.click();
    assert.equal(fields.disabled, false);
    assert.equal(inputs.vehicle_model.value, 'Camry');
    assert.equal(inputs.vehicle_model.readOnly, true);
    assert.equal(inputs.vehicle_configuration_id.value, '14');
    trigger.dataset = { requestType: 'installation', source: 'installation' };
    trigger.click();
    assert.equal(fields.disabled, true);
    assert.equal(inputs.request_type.value, 'installation');
    assert.equal(inputs.vehicle_configuration_id.value, '');
    trigger.dataset = {};
    trigger.click();
    assert.equal(inputs.request_type.value, 'callback');
    assert.equal(submit.textContent, 'Жду звонка');
});

function brandPicker(mobile = false) {
    const media = { matches: mobile, addEventListener(type, callback) { this[type] = callback; } };
    const control = () => ({
        value: '', hidden: false, attributes: {},
        addEventListener(type, callback) { this[type] = callback; },
        setAttribute(name, value) { this.attributes[name] = value; },
    });
    const search = control();
    const toggle = control();
    const empty = control();
    const cards = Array.from({ length: 20 }, (_, index) => {
        const image = {
            dataset: { brandSrc: `/logos/${index}.webp` },
            src: 'placeholder', deferred: true,
            removeAttribute() { this.deferred = false; },
        };
        return {
            hidden: false, dataset: { brandName: `марка ${index}` }, image,
            querySelector() { return image.deferred ? image : null; },
        };
    });
    const picker = {
        querySelector: (selector) => ({ '[data-brand-search]': search, '[data-brand-toggle]': toggle, '[data-brand-empty]': empty })[selector],
        querySelectorAll: () => cards,
        scrollIntoView() {},
    };
    const document = {
        addEventListener(type, callback) { if (type === 'DOMContentLoaded') callback(); },
        querySelector: () => null,
        querySelectorAll: (selector) => selector === '[data-brand-picker]' ? [picker] : [],
    };
    vm.runInNewContext(script, { document, window: { matchMedia: () => media } });
    return { cards, search, toggle, empty, media };
}

test('brand picker loads only visible logos and loads a previously hidden search result', () => {
    const page = brandPicker();
    assert.equal(page.cards.filter(card => !card.hidden).length, 12);
    assert.equal(page.cards.filter(card => card.image.src !== 'placeholder').length, 12);
    page.search.value = 'МАРКА 19';
    page.search.input();
    assert.equal(page.cards.filter(card => !card.hidden).length, 1);
    assert.equal(page.cards[19].image.src, '/logos/19.webp');
    assert.equal(page.cards[18].image.src, 'placeholder');
    assert.equal(page.empty.hidden, true);
    assert.equal(page.toggle.hidden, true);
    page.search.value = 'нет такой марки';
    page.search.input();
    assert.equal(page.empty.hidden, false);
});

test('brand picker reveals logos on expand and respects mobile and desktop limits', () => {
    const page = brandPicker(true);
    assert.equal(page.cards.filter(card => !card.hidden).length, 4);
    assert.equal(page.cards.filter(card => card.image.src !== 'placeholder').length, 4);
    page.media.matches = false;
    page.media.change();
    assert.equal(page.cards.filter(card => card.image.src !== 'placeholder').length, 12);
    page.toggle.click();
    assert.equal(page.cards.filter(card => !card.hidden).length, 20);
    assert.equal(page.cards.filter(card => card.image.src !== 'placeholder').length, 20);
    assert.equal(page.toggle.attributes['aria-expanded'], 'true');
    page.toggle.click();
    assert.equal(page.cards.filter(card => !card.hidden).length, 12);
    assert.equal(page.toggle.attributes['aria-expanded'], 'false');
});
