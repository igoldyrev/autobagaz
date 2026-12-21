document.addEventListener('DOMContentLoaded', () => {
    const reachMetrikaGoal = (goal, params) => window.autobagazAnalytics?.reachGoal(goal, params);

    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (! link) return;

        const href = link.getAttribute('href')?.toLowerCase() ?? '';
        if (href.startsWith('tel:')) reachMetrikaGoal('contact_phone');
        if (href.startsWith('mailto:')) reachMetrikaGoal('contact_email');
    });

    document.querySelectorAll('[data-placeholder]').forEach((link) => {
        link.addEventListener('click', (event) => event.preventDefault());
    });

    const menuButton = document.querySelector('#pull');
    const mobileMenu = document.querySelector('#mobile-menu');
    const mobileMenuBackdrop = document.querySelector('[data-mobile-menu-close]');

    const closeMobileMenu = ({ restoreFocus = false } = {}) => {
        if (! mobileMenu?.classList.contains('is-open')) return;

        mobileMenu.classList.remove('is-open');
        mobileMenu.setAttribute('aria-hidden', 'true');
        mobileMenu.setAttribute('inert', '');
        menuButton?.setAttribute('aria-expanded', 'false');
        mobileMenuBackdrop?.classList.remove('is-open');
        document.body.classList.remove('mobile-navigation-open');

        if (restoreFocus) menuButton?.focus();
    };

    menuButton?.addEventListener('click', (event) => {
        event.preventDefault();
        const isOpen = mobileMenu.classList.toggle('is-open');
        menuButton.setAttribute('aria-expanded', String(isOpen));
        mobileMenu.setAttribute('aria-hidden', String(! isOpen));
        mobileMenu.toggleAttribute('inert', ! isOpen);
        mobileMenuBackdrop?.classList.toggle('is-open', isOpen);
        document.body.classList.toggle('mobile-navigation-open', isOpen);
    });

    mobileMenuBackdrop?.addEventListener('click', () => closeMobileMenu());
    window.matchMedia('(min-width: 768px)').addEventListener('change', (event) => {
        if (event.matches) closeMobileMenu();
    });

    const catalogSidebarSections = document.querySelectorAll('[data-catalog-sidebar-section]');
    const catalogSidebarViewport = window.matchMedia('(max-width: 767px)');
    const updateCatalogSidebar = () => {
        catalogSidebarSections.forEach((section) => {
            section.open = !catalogSidebarViewport.matches;
        });
    };

    catalogSidebarViewport.addEventListener('change', updateCatalogSidebar);

    const tabletFiltersViewport = window.matchMedia('(max-width: 820px)');
    const mobileFiltersViewport = window.matchMedia('(max-width: 520px)');

    document.querySelectorAll('.catalog-filters--horizontal').forEach((filters) => {
        const groups = [...filters.querySelectorAll(':scope > .catalog-filter')];
        const toggle = filters.querySelector('[data-catalog-filters-toggle]');
        let expanded = false;

        if (! toggle) return;

        const visibleGroupCount = () => {
            if (mobileFiltersViewport.matches) return 1;
            if (tabletFiltersViewport.matches) return 2;

            return 3;
        };

        const updateFilters = () => {
            const limit = visibleGroupCount();
            const hasMore = groups.length > limit;

            groups.forEach((group, index) => {
                group.hidden = hasMore && ! expanded && index >= limit;
            });

            toggle.hidden = ! hasMore;
            toggle.setAttribute('aria-expanded', String(expanded));
            toggle.textContent = expanded ? 'Скрыть' : 'Показать еще';
        };

        toggle.addEventListener('click', () => {
            expanded = ! expanded;
            updateFilters();
        });

        filters.addEventListener('invalid', (event) => {
            if (event.target.closest('.catalog-filter[hidden]')) {
                expanded = true;
                updateFilters();
            }
        }, true);

        tabletFiltersViewport.addEventListener('change', updateFilters);
        mobileFiltersViewport.addEventListener('change', updateFilters);
        updateFilters();
    });

    const modal = document.querySelector('[data-callback-modal]');
    const overlay = document.querySelector('[data-callback-overlay]');
    const openButtons = document.querySelectorAll('[data-callback-open]');
    const closeButton = document.querySelector('[data-callback-close]');
    const consultation = modal?.querySelector('form')?.elements;
    const setMode = (mode, context = null) => {
        if (!consultation) return;
        const selection = mode === 'vehicle_selection';
        const installation = mode === 'installation';
        const fields = modal.querySelector('[data-selection-fields]');
        fields.hidden = fields.disabled = !selection;
        consultation.request_type.value = selection || installation ? mode : 'callback';
        modal.querySelector('h2').textContent = selection ? 'Индивидуальный подбор' : installation ? 'Заявка на установку' : 'Заказать обратный звонок';
        modal.querySelector('.callback-widget__lead').textContent = selection ? 'Менеджер проверит совместимость и перезвонит вам.'
            : installation ? 'Менеджер перезвонит, чтобы согласовать время установки.' : 'Оставьте контакты — менеджер перезвонит вам в ближайшее время.';
        modal.querySelector('[type="submit"]').textContent = selection ? 'Заказать подбор' : installation ? 'Отправить заявку' : 'Жду звонка';
        if (context) {
            consultation.source.value = context.source || 'widget';
            consultation.vehicle_configuration_id.value = context.configuration || '';
            consultation.vehicle_make.value = context.make || '';
            consultation.vehicle_model.value = context.model || '';
            consultation.vehicle_year.value = context.year || '';
            const summary = modal.querySelector('[data-vehicle-summary]');
            summary.textContent = context.details || '';
            summary.hidden = !context.details;
            consultation.comment.value = context.configuration ? '' : context.details || '';
            consultation.equipment_type.value = 'rack';
            modal.querySelectorAll('.callback-widget__error, .personal-data-consent__error').forEach((error) => error.hidden = true);
            modal.querySelectorAll('[aria-invalid="true"]').forEach((field) => {
                field.removeAttribute('aria-invalid');
                field.removeAttribute('aria-describedby');
            });
        }
        consultation.vehicle_make.readOnly = consultation.vehicle_model.readOnly = Boolean(consultation.vehicle_configuration_id.value);
    };
    if (consultation) setMode(consultation.request_type.value);
    let modalTrigger;

    modal?.setAttribute('role', 'dialog');
    modal?.setAttribute('aria-modal', 'true');
    modal?.setAttribute('aria-hidden', String(! modal.classList.contains('is-open')));

    const closeModal = () => {
        if (! modal?.classList.contains('is-open')) return;

        modal?.classList.remove('is-open');
        modal?.setAttribute('aria-hidden', 'true');
        overlay?.classList.remove('is-open');
        document.body.classList.remove('callback-widget-open');
        modalTrigger?.focus();
    };

    openButtons.forEach((openButton) => openButton.addEventListener('click', () => {
        modalTrigger = openButton;
        setMode(openButton.dataset.requestType, openButton.dataset);
        const goal = openButton.dataset.metrikaGoal;
        if (goal) reachMetrikaGoal(goal);

        modal?.classList.add('is-open');
        modal?.setAttribute('aria-hidden', 'false');
        overlay?.classList.add('is-open');
        document.body.classList.add('callback-widget-open');
        modal?.querySelector('input[name="name"]')?.focus();
    }));

    closeButton?.addEventListener('click', closeModal);
    overlay?.addEventListener('click', (event) => {
        if (event.target === overlay) closeModal();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Tab' && modal?.classList.contains('is-open')) {
            const controls = [...modal.querySelectorAll('a[href], button, input, select, textarea, [tabindex]')]
                .filter((element) => ! element.disabled && element.tabIndex >= 0 && element.getClientRects().length > 0 && ! element.closest('[aria-hidden="true"]'));
            const first = controls[0];
            const last = controls[controls.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last?.focus();
            } else if (! event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first?.focus();
            }
        }
        if (event.key === 'Escape') {
            closeModal();
            closeMobileMenu({ restoreFocus: true });
        }
    });

    if (modal?.classList.contains('is-open')) {
        document.body.classList.add('callback-widget-open');
        modalTrigger = [...openButtons].find((button) => (button.dataset.requestType || 'callback') === consultation.request_type.value);
        (modal.querySelector('[aria-invalid="true"]') ?? closeButton)?.focus();
    }

    document.querySelectorAll('[data-model-picker]').forEach((picker) => {
        const search = picker.querySelector('[data-model-search]');
        const list = picker.querySelector('[data-model-list]');
        const cards = [...picker.querySelectorAll('[data-model-card]')];
        const empty = picker.querySelector('[data-model-empty]');
        const mobileViewport = window.matchMedia('(max-width: 640px)');

        const updateListVisibility = () => {
            list.open = !mobileViewport.matches || Boolean(search?.value.trim());
        };

        updateListVisibility();
        mobileViewport.addEventListener('change', updateListVisibility);

        search?.addEventListener('input', () => {
            const query = search.value.trim().toLocaleLowerCase('ru-RU');
            let matches = 0;

            cards.forEach((card) => {
                const visible = !query || card.dataset.modelName.includes(query);
                card.hidden = !visible;
                matches += Number(visible);
            });

            updateListVisibility();
            empty.hidden = !query || matches > 0;
        });
    });

    document.querySelectorAll('[data-brand-picker]').forEach((picker) => {
        const search = picker.querySelector('[data-brand-search]');
        const cards = [...picker.querySelectorAll('[data-category-card]')];
        const empty = picker.querySelector('[data-brand-empty]');
        const toggle = picker.querySelector('[data-brand-toggle]');
        const mobileViewport = window.matchMedia('(max-width: 640px)');
        let expanded = false;

        const updateCards = () => {
            const query = search?.value.trim().toLocaleLowerCase('ru-RU') || '';
            const limit = mobileViewport.matches ? 4 : 12;
            let matches = 0;

            cards.forEach((card, index) => {
                const visible = query
                    ? card.dataset.brandName.includes(query)
                    : !toggle || expanded || index < limit;
                card.hidden = !visible;
                if (visible) {
                    const image = card.querySelector('[data-brand-src]');
                    if (image) {
                        image.src = image.dataset.brandSrc;
                        image.removeAttribute('data-brand-src');
                    }
                }
                matches += Number(visible);
            });

            empty.hidden = !query || matches > 0;
            if (toggle) {
                toggle.hidden = Boolean(query) || cards.length <= limit;
                toggle.setAttribute('aria-expanded', String(expanded));
                toggle.textContent = expanded ? 'Свернуть марки' : 'Показать все марки';
            }
        };

        search?.addEventListener('input', updateCards);
        toggle?.addEventListener('click', () => {
            expanded = !expanded;
            updateCards();
            if (!expanded) picker.scrollIntoView({ block: 'start' });
        });
        mobileViewport.addEventListener('change', updateCards);
        updateCards();
    });

});
