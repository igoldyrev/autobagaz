import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const script = readFileSync(new URL('../../public/js/vehicle-picker.js', import.meta.url), 'utf8');

function pickerWithModels(models, empty = false, selectedConfiguration = null) {
    class Field {
        value = '';
        disabled = false;
        options = [];
        dataset = {};
        label = {};
        closest() { return this.label; }
        get selectedOptions() { return [this.options.find((item) => item.value === this.value) ?? { text: 'Zeekr' }]; }
        listeners = {};
        replaceChildren(...options) {
            this.options = options;
            this.value = options[0]?.value ?? '';
        }
        add(option) { this.options.push(option); }
        addEventListener(event, callback) { this.listeners[event] = callback; }
    }
    const elements = Object.fromEntries([
        'make', 'model', 'bodywork', 'mounting', 'configuration-input', 'year', 'submit', 'status', 'help',
    ].map((name) => [name, new Field()]));
    elements.year.value = '2024';
    const requests = [];
    const picker = {
        dataset: { selectedConfiguration },
        querySelector: (selector) => selector === '[name="vehicle_year"]' ? elements.year : elements[selector.slice('[data-vehicle-'.length, -1)],
    };
    vm.runInNewContext(script, {
        document: {
            addEventListener: (_, callback) => callback(),
            querySelectorAll: () => [picker],
        },
        Option: class { constructor(text, value) { this.text = text; this.value = value; } },
        fetch: async (url) => {
            requests.push(url);
            return {
                ok: true,
                json: async () => url.includes('/models?') ? models : empty ? [] : [{
                    id: 1546,
                    bodywork: { key: 'minivan-2022', label: 'Минивэн — 2022–н.в.' },
                    mounting: { label: 'Гладкая крыша' },
                }],
            };
        },
    });
    return { elements, requests };
}

test('single model automatically loads bodywork, years and mounting (Zeekr 009)', async () => {
    const { elements, requests } = pickerWithModels([{ id: 873, name: '009' }]);
    elements.make.value = '85';
    await elements.make.listeners.change();

    assert.deepEqual(requests, ['/podbor-avto/models?make_id=85', '/podbor-avto/configurations?model_id=873']);
    assert.equal(elements.bodywork.value, 'minivan-2022');
    assert.equal(elements.bodywork.options[1].text, 'Минивэн — 2022–н.в.');
    assert.equal(elements.mounting.value, '1546');
    assert.equal(elements['configuration-input'].value, '1546');
    assert.equal(elements.submit.disabled, false);
});

test('multiple models wait for explicit selection before loading configurations', async () => {
    const { elements, requests } = pickerWithModels([{ id: 1, name: 'A' }, { id: 2, name: 'B' }]);
    elements.make.value = '1';
    await elements.make.listeners.change();

    assert.deepEqual(requests, ['/podbor-avto/models?make_id=1']);
    assert.equal(elements.model.value, '');
    assert.equal(elements.bodywork.disabled, true);
    assert.equal(elements.submit.disabled, true);
});

test('make without models leaves dependent controls disabled', async () => {
    const { elements, requests } = pickerWithModels([]);
    elements.make.value = '1';
    await elements.make.listeners.change();

    assert.equal(requests.length, 1);
    assert.equal(elements.model.disabled, true);
    assert.equal(elements.bodywork.disabled, true);
    assert.equal(elements.submit.disabled, true);
});

test('a model with no configurations offers manual selection and clears stale data', async () => {
    const { elements } = pickerWithModels([{ id: 873, name: '009' }], true);
    elements.make.value = '85';
    await elements.make.listeners.change();
    assert.equal(elements.submit.hidden, true);
    assert.equal(elements.bodywork.label.hidden, true);
    assert.equal(elements.mounting.label.hidden, true);
    assert.equal(elements.help.dataset.model, '009');
    assert.equal(elements.help.dataset.configuration, '');
    elements.make.value = '';
    await elements.make.listeners.change();
    assert.equal(elements.help.dataset.model, '');
    assert.equal(elements.submit.hidden, false);
    assert.equal(elements.bodywork.label.hidden, false);
    assert.equal(elements.mounting.label.hidden, false);
});

test('only the saved configuration keeps its year on both submit and consultation', async () => {
    const { elements } = pickerWithModels([{ id: 873, name: '009' }], false, '1546');
    elements.make.value = '85';
    await elements.make.listeners.change();
    assert.equal(elements.help.dataset.year, '2024');
    assert.equal(elements.year.value, '2024');
    elements.make.value = '';
    await elements.make.listeners.change();
    assert.equal(elements.help.dataset.year, '');
    assert.equal(elements.year.value, '');
});
