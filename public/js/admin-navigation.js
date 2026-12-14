(() => {
    const navigation = document.querySelector('.admin-section-nav');
    if (!navigation) return;

    const shell = navigation.closest('.admin-shell');
    const toggle = shell.querySelector('.admin-nav-toggle');
    const user = shell.querySelector('.user-menu');
    const mobile = window.matchMedia('(max-width: 1199px)');
    const drawer = document.createElement('dialog');
    drawer.className = 'admin-drawer';
    drawer.setAttribute('aria-label', 'Меню');
    navigation.before(drawer);

    // Keep navigation and help usable when browser storage is disabled.
    const read = (key) => {
        try { return localStorage.getItem(key) === '1'; } catch { return false; }
    };
    const save = (key, value) => {
        try { localStorage.setItem(key, value ? '1' : '0'); } catch { /* Session only. */ }
    };

    let compact = read('admin.nav.compact');
    const updateToggle = () => {
        const expanded = mobile.matches ? drawer.open : !compact;
        const label = mobile.matches ? 'Открыть меню' : (compact ? 'Развернуть меню' : 'Свернуть меню');
        shell.classList.toggle('is-compact', !mobile.matches && compact);
        toggle.setAttribute('aria-expanded', String(expanded));
        toggle.setAttribute('aria-label', label);
        toggle.title = label;
    };
    const updateLayout = () => {
        if (mobile.matches) {
            drawer.append(navigation);
        } else {
            drawer.close();
            drawer.after(navigation);
        }
        updateToggle();
    };
    toggle.addEventListener('click', () => {
        user.open = false;
        if (mobile.matches) {
            drawer.showModal();
        } else {
            compact = !compact;
            save('admin.nav.compact', compact);
        }
        updateToggle();
    });
    drawer.addEventListener('close', updateToggle);
    drawer.addEventListener('click', (event) => {
        if (event.target === drawer || event.target.closest('.admin-nav-close')) drawer.close();
    });
    mobile.addEventListener('change', updateLayout);
    updateLayout();
    toggle.classList.add('is-ready');

    document.addEventListener('click', (event) => {
        if (!user.contains(event.target)) user.open = false;
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && user.open) {
            user.open = false;
            user.querySelector('summary').focus();
        }
    });

    document.querySelectorAll('details[data-help]').forEach((help) => {
        const key = 'admin.help.' + help.dataset.help;
        help.open = read(key);
        help.addEventListener('toggle', () => save(key, help.open));
    });
})();
