document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-vehicle-picker]').forEach((picker) => {
        const fields = {
            make: picker.querySelector('[data-vehicle-make]'),
            model: picker.querySelector('[data-vehicle-model]'),
            bodywork: picker.querySelector('[data-vehicle-bodywork]'),
            mounting: picker.querySelector('[data-vehicle-mounting]'),
        };
        const input = picker.querySelector('[data-vehicle-configuration-input]');
        const year = picker.querySelector('[name="vehicle_year"]');
        const selectedYear = year.value;
        const submit = picker.querySelector('[data-vehicle-submit]');
        const status = picker.querySelector('[data-vehicle-status]');
        const selectedConfiguration = picker.dataset.selectedConfiguration;
        let configurations = [];
        const help = picker.querySelector('[data-vehicle-help]');
        const syncHelp = (empty = false) => {
            if (!help) return;
            help.dataset.make = fields.make.value ? fields.make.selectedOptions[0].text : '';
            help.dataset.model = fields.model.value ? fields.model.selectedOptions[0].text : '';
            help.dataset.configuration = input.value;
            year.value = input.value && input.value === selectedConfiguration ? selectedYear : '';
            help.dataset.year = year.value;
            fields.bodywork.closest('label').hidden = empty;
            fields.mounting.closest('label').hidden = empty;
            help.dataset.details = input.value ? [fields.bodywork.selectedOptions[0].text, fields.mounting.selectedOptions[0].text].join(' · ') : '';
            help.textContent = empty || input.value ? 'Заказать индивидуальный подбор' : 'Не нашли автомобиль? Заказать индивидуальный подбор';
            submit.hidden = empty;
        };
        let requestId = 0;

        const reset = (select, placeholder) => {
            select.replaceChildren(new Option(placeholder, ''));
            select.disabled = true;
        };

        const setOptions = (select, values, placeholder, desired = '') => {
            select.replaceChildren(new Option(placeholder, ''));
            values.forEach(({ value, label }) => select.add(new Option(label, String(value))));
            select.disabled = values.length === 0;
            if (values.some((value) => String(value.value) === String(desired))) {
                select.value = String(desired);
            } else if (values.length === 1) {
                select.value = String(values[0].value);
            }
        };

        const uniqueBodyworks = () => {
            const options = new Map();
            configurations.forEach((configuration) => options.set(configuration.bodywork.key, {
                value: configuration.bodywork.key,
                label: configuration.bodywork.label,
            }));

            return [...options.values()];
        };

        const updateMountings = (desiredConfiguration = '') => {
            const values = configurations
                .filter((configuration) => configuration.bodywork.key === fields.bodywork.value)
                .map((configuration) => ({ value: configuration.id, label: configuration.mounting.label }));
            setOptions(fields.mounting, values, 'Выберите тип крепления', desiredConfiguration);
            input.value = fields.mounting.value;
            submit.disabled = !input.value;
            syncHelp();
        };

        const populateConfigurations = () => {
            const selected = configurations.find((configuration) => String(configuration.id) === String(selectedConfiguration));
            setOptions(fields.bodywork, uniqueBodyworks(), 'Выберите кузов и годы', selected?.bodywork.key);
            updateMountings(selected?.id);
        };

        const loadConfigurations = async () => {
            const id = ++requestId;
            configurations = [];
            input.value = '';
            submit.disabled = true;
            reset(fields.bodywork, 'Загрузка…');
            reset(fields.mounting, 'Ожидание выбора');
            status.textContent = '';
            syncHelp();
            if (!fields.model.value) {
                reset(fields.bodywork, 'Сначала выберите модель');
                return;
            }

            try {
                const response = await fetch(`/podbor-avto/configurations?model_id=${encodeURIComponent(fields.model.value)}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!response.ok) throw new Error('Unable to load configurations');
                const result = await response.json();
                if (id !== requestId) return;
                configurations = result;
                if (configurations.length === 0) {
                    reset(fields.bodywork, 'Нет доступных вариантов');
                    status.textContent = 'Для этой модели менеджер подберёт оборудование вручную.';
                    syncHelp(true);
                    return;
                }
                populateConfigurations();
            } catch (_) {
                if (id !== requestId) return;
                reset(fields.bodywork, 'Не удалось загрузить список');
                status.textContent = 'Не удалось загрузить конфигурации. Обновите страницу и попробуйте снова.';
            }
        };

        fields.make.addEventListener('change', async () => {
            const id = ++requestId;
            reset(fields.model, fields.make.value ? 'Загрузка…' : 'Сначала выберите марку');
            reset(fields.bodywork, 'Ожидание выбора');
            reset(fields.mounting, 'Ожидание выбора');
            input.value = '';
            submit.disabled = true;
            status.textContent = '';
            syncHelp();
            if (!fields.make.value) return;

            try {
                const response = await fetch(`/podbor-avto/models?make_id=${encodeURIComponent(fields.make.value)}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!response.ok) throw new Error('Unable to load models');
                const models = await response.json();
                if (id !== requestId) return;
                if (!models.length) {
                    reset(fields.model, 'Нет доступных моделей');
                    syncHelp(true);
                    return;
                }
                setOptions(fields.model, models.map((model) => ({ value: model.id, label: model.name })), 'Модель автомобиля');
                if (fields.model.value) await loadConfigurations();
            } catch (_) {
                if (id !== requestId) return;
                reset(fields.model, 'Не удалось загрузить список');
            }
        });
        fields.model.addEventListener('change', loadConfigurations);
        fields.bodywork.addEventListener('change', () => updateMountings());
        fields.mounting.addEventListener('change', () => {
            input.value = fields.mounting.value;
            submit.disabled = !input.value;
            syncHelp();
        });

        syncHelp();
        if (fields.model.value) loadConfigurations();
    });
});
