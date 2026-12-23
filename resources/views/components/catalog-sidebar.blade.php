<aside class="catalog-sidebar" aria-label="Навигация по каталогу">
    <details class="catalog-sidebar__section" data-catalog-sidebar-section open>
        <summary>☰ Категории</summary>
        <nav class="catalog-sidebar__categories" aria-label="Категории каталога">
            {{ $slot }}
        </nav>
    </details>
    <script>
        if (window.matchMedia('(max-width: 767px)').matches) {
            document.currentScript.previousElementSibling.open = false;
        }
    </script>
</aside>
