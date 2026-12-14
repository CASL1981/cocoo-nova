import {
    Livewire,
    Alpine
} from '../../vendor/livewire/livewire/dist/livewire.esm';

// ========================================
// css de qompac-ui
// ========================================

// import '../css/qompac-ui.css';
// import '../css/datatables-qompac.css';

// ========================================
// librerias de terceros
// ========================================

import $ from 'jquery';

window.$ = $;
window.jQuery = $;

import DataTable from 'datatables.net-bs5';
import 'datatables.net-bs5/css/dataTables.bootstrap5.min.css';

DataTable.use(window.jQuery);

window.DataTable = DataTable;

import * as bootstrap from 'bootstrap';

window.bootstrap = bootstrap;

import * as Popper from '@popperjs/core'; //  Solución recomendada
window.Popper = Popper;

import select2 from 'select2';

select2(window.jQuery);

import _ from 'lodash';

window._ = _;

import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.min.css';

window.flatpickr = flatpickr;

import Swiper from 'swiper';

window.Swiper = Swiper;

import Scrollbar from 'smooth-scrollbar';

window.Scrollbar = Scrollbar;

import ApexCharts from 'apexcharts';

window.ApexCharts = ApexCharts;

// ========================================
// Qompac dependencias desde resources/js/qompac
// ========================================

import iqUtils from './qompac/utility';
import IQSetting from './qompac/setting';
import initSetting from './qompac/setting-init';

import initFlatpickr from './qompac/flatpickr';
import sliderTab from './qompac/slider-tabs';
import initSwiperSliders from './qompac/swiper-slider';
import initWidgetCharts from './qompac/widgetcharts';
import initDashboard from './qompac/dashboard';
import initializeQompac from './qompac/qompac-ui';
import initSidebar from './qompac/sidebar';
import 'bootstrap-icons/font/bootstrap-icons.css';

// ========================================
// Qompac
// ========================================

sliderTab.initializeAll();

initSwiperSliders();

initSetting();


function initializeQompacAfterNavigation() {
    initSidebar();
    initFlatpickr();
    initWidgetCharts();
    initDashboard();

    window.IQSetting?.refreshListeners();

    requestAnimationFrame(() => {
        syncCustomizerRadios();
    });
}

function syncCustomizerRadios() {
    const settings = window.IQSetting?.options?.setting;

    if (!settings) {
        return;
    }

    Object.entries(settings).forEach(
        ([key, option]) => {
            if (!option || Array.isArray(option.value)) {
                return;
            }

            document
                .querySelectorAll(
                    `input[name="${key}"]`
                )
                .forEach((input) => {
                    input.checked =
                        input.value === option.value;
                });
        }
    );

    const sidebarTypes =
        settings.sidebar_type?.value ?? [];

    document
        .querySelectorAll(
            'input[name="sidebar_type"]'
        )
        .forEach((input) => {
            input.checked =
                sidebarTypes.includes(input.value);
        });
}

document.addEventListener('livewire:navigated', () => {
    initializeQompacAfterNavigation();
});

// F1 abre la guía de usuario en el tema de la pantalla actual (2026-12-11), como F2 abre el buscador de menús.
// Pulsa el botón "?" de la barra superior (#guide-help), cuyo enlace ya lleva ?context={ruta}; preventDefault
// evita que el navegador abra su propia ayuda. El listener se registra una sola vez: la navegación SPA no recarga
// este archivo, y el botón se busca en cada pulsación porque la barra se vuelve a pintar al navegar.
document.addEventListener('keydown', (event) => {
    if (event.key !== 'F1' || event.ctrlKey || event.altKey || event.metaKey) {
        return;
    }

    const help = document.getElementById('guide-help');

    if (! help) {
        return;
    }

    event.preventDefault();
    help.click();
});

// ========================================
// Livewire
// ========================================

document.addEventListener('livewire:navigated', () => {
    if (!window.IQSetting) {
        return;
    }

    const settings = window.IQSetting.options?.setting;

    if (!settings) {
        return;
    }

    const root = document.documentElement;

    // Tema claro / oscuro
    if (settings.theme_scheme?.value) {
        root.setAttribute(
            'data-bs-theme',
            settings.theme_scheme.value
        );
    }

    // Color del tema
    if (settings.theme_color?.value) {
        root.setAttribute(
            'data-bs-theme-color',
            settings.theme_color.value
        );
    }

    // Dirección
    if (settings.theme_scheme_direction?.value) {
        root.setAttribute(
            'dir',
            settings.theme_scheme_direction.value
        );
    }

    // Tamaño de fuente
    if (settings.theme_font_size?.value) {
        root.classList.remove(
            'theme-fs-sm',
            'theme-fs-md',
            'theme-fs-lg'
        );

        root.classList.add(
            settings.theme_font_size.value
        );
    }
});

// Campo en pesos colombianos (<x-forms.money>): "value" es el número que recibe Livewire
// (1234567.89, enlazado con x-modelable) y "display" lo que ve el usuario (1.234.567,89).
Alpine.data('moneyInput', ({ negative = false } = {}) => ({
    value: null,
    display: '',

    init() {
        this.display = this.format(this.value);

        // Valor que llega del servidor (al abrir o reiniciar el formulario): se vuelve a formatear,
        // salvo que ya coincida con lo escrito (evita mover lo que el usuario está tecleando).
        this.$watch('value', (value) => {
            if (this.normalize(this.parse(this.display)) !== this.normalize(value)) {
                this.display = this.format(value);
            }
        });
    },

    // "45000000.00" → "45000000": sin ceros decimales sobrantes, para comparar y mostrar.
    normalize(value) {
        if (value === null || value === undefined || value === '') {
            return null;
        }

        const [integer, decimals = ''] = String(value).split('.');
        const trimmed = decimals.replace(/0+$/, '');

        return trimmed ? `${integer}.${trimmed}` : integer;
    },

    // Texto del usuario ("-1.234.567,5") → número sin formato ("-1234567.5"), o null si está vacío.
    parse(text) {
        const sign = negative && String(text).trim().startsWith('-') ? '-' : '';
        const [integer, ...rest] = String(text).replace(/[^\d,]/g, '').split(',');
        const digits = integer.replace(/^0+(?=\d)/, '');
        const decimals = rest.join('').slice(0, 2);

        if (digits === '' && decimals === '') {
            return null;
        }

        return `${sign}${digits || '0'}${decimals ? `.${decimals}` : ''}`;
    },

    // Número → "1.234.567,5" (punto de miles y coma decimal, formato colombiano).
    format(value) {
        const normalized = this.normalize(value);

        if (normalized === null) {
            return '';
        }

        const sign = normalized.startsWith('-') ? '-' : '';
        const [integer, decimals] = normalized.replace('-', '').split('.');

        return `${sign}${integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${decimals ? `,${decimals}` : ''}`;
    },

    // Al escribir: actualiza el número y reformatea conservando la coma y los decimales tecleados.
    sync(event) {
        const text = this.display;
        const raw = this.parse(text);
        const comma = text.indexOf(',');
        let formatted = raw === null ? '' : this.format(raw.split('.')[0]);

        if (comma !== -1) {
            formatted = `${formatted || '0'},${text.slice(comma + 1).replace(/\D/g, '').slice(0, 2)}`;
        } else if (raw === null && negative && text.trim() === '-') {
            formatted = '-';
        }

        this.value = raw;
        this.display = formatted;
        this.$nextTick(() => event.target.setSelectionRange(formatted.length, formatted.length));
    },
}));

// Tooltip Bootstrap declarativo: x-tooltip="'Texto'" (ubicación opcional: x-tooltip.bottom;
// x-tooltip.wide para párrafos largos, ver .tooltip-wide en app.css).
// Se crea y destruye con el elemento, así no quedan tooltips huérfanos tras los re-renderizados
// de Livewire. Uso habitual a través del componente Blade <x-tooltip>.
Alpine.directive('tooltip', (el, { modifiers, expression }, { evaluate, cleanup }) => {
    const tooltip = new bootstrap.Tooltip(el, {
        title: evaluate(expression),
        placement: modifiers.find((modifier) => ['top', 'bottom', 'left', 'right'].includes(modifier)) ?? 'top',
        trigger: modifiers.includes('wide') ? 'hover focus' : 'hover',
        customClass: modifiers.includes('wide') ? 'tooltip-wide' : '',
    });

    // Al abrir un modal o una confirmación el puntero no sale del botón: se oculta al hacer clic.
    const hide = () => tooltip.hide();
    el.addEventListener('click', hide);

    cleanup(() => {
        el.removeEventListener('click', hide);
        tooltip.dispose();
    });
});

// Texto completo de celdas recortadas: si el contenido de una celda de tabla no cabe
// (ancho fijo con "…"), al pasar el mouse se muestra en un tooltip como el de los botones.
// Delegado en document: aplica a todas las tablas, incluidas las que Livewire re-renderiza.
// Solo hay un tooltip de celda a la vez; se descarta al salir, al desplazarse o si Livewire
// reemplaza la celda (al siguiente movimiento del mouse).
let cellTooltip = null;

const hideCellTooltip = () => {
    cellTooltip?.tooltip.dispose();
    cellTooltip = null;
};

document.addEventListener('mouseover', (event) => {
    const cell = event.target.closest?.('.table td, .table th') ?? null;

    if (cellTooltip && (cellTooltip.cell !== cell || ! cellTooltip.cell.isConnected)) {
        hideCellTooltip();
    }

    if (! cell || cellTooltip || cell.querySelector('input, select, textarea, button, a, .dropdown-menu')) {
        return;
    }

    if (cell.scrollWidth <= cell.clientWidth + 1) {
        return;
    }

    const text = cell.textContent.replace(/\s+/g, ' ').trim();

    if (text === '') {
        return;
    }

    const tooltip = new bootstrap.Tooltip(cell, { title: text, placement: 'top', trigger: 'manual', container: 'body' });
    cellTooltip = { cell, tooltip };
    tooltip.show();
});

document.addEventListener('scroll', hideCellTooltip, { capture: true, passive: true });

// Texto para buscadores en memoria: minúsculas y sin tildes ("asignación" coincide con "asignacion").
const normalizeSearch = (text) => String(text).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();

// Select con buscador (components/forms/searchable-select). `value` llega enlazado a Livewire con
// $wire.$entangle: un texto (simple) o un arreglo de textos (múltiple). Filtra en memoria.
Alpine.data('searchableSelect', ({ value, options = [], multiple = false }) => {
    const indexed = options.map((option) => ({ ...option, search: normalizeSearch(option.label) }));

    return {
        value,
        open: false,
        query: '',
        active: 0,

        init() {
            // Al escribir, se resalta la primera coincidencia.
            this.$watch('query', () => { this.active = 0; });
        },

        selectedValues() {
            if (multiple) {
                return Array.isArray(this.value) ? this.value.map(String) : [];
            }

            return this.value === null || this.value === undefined || this.value === '' ? [] : [String(this.value)];
        },

        hasValue() {
            return this.selectedValues().length > 0;
        },

        isSelected(optionValue) {
            return this.selectedValues().includes(String(optionValue));
        },

        selectedOptions() {
            return this.selectedValues().map((selected) => indexed.find((option) => option.value === selected) ?? { value: selected, label: selected });
        },

        selectedLabel() {
            return this.selectedOptions()[0]?.label ?? '';
        },

        // Todas las palabras escritas deben aparecer en la opción.
        filtered() {
            const words = normalizeSearch(this.query).split(/\s+/).filter(Boolean);

            return indexed.filter((option) => words.every((word) => option.search.includes(word)));
        },

        toggle() {
            this.open ? this.close() : this.openList();
        },

        openList() {
            this.open = true;
            this.query = '';
            const selectedIndex = this.filtered().findIndex((option) => this.isSelected(option.value));
            this.active = Math.max(selectedIndex, 0);
            this.$nextTick(() => {
                this.$refs.search?.focus();
                this.$el.querySelector('.searchable-select-options .active')?.scrollIntoView({ block: 'nearest' });
            });
        },

        close(focusToggle = false) {
            this.open = false;
            this.query = '';

            if (focusToggle) {
                this.$refs.toggle?.focus();
            }
        },

        move(step) {
            const total = this.filtered().length;

            if (total === 0) {
                return;
            }

            this.active = (this.active + step + total) % total;
            this.$nextTick(() => this.$el.querySelector('.searchable-select-options .active')?.scrollIntoView({ block: 'nearest' }));
        },

        choose(index) {
            const option = this.filtered()[index];

            if (! option) {
                return;
            }

            if (multiple) {
                // Múltiple: marca o desmarca y deja la lista abierta para seguir eligiendo.
                const current = this.selectedValues();
                this.value = current.includes(option.value) ? current.filter((item) => item !== option.value) : [...current, option.value];

                return;
            }

            this.value = option.value;
            this.close(true);
        },

        remove(optionValue) {
            this.value = this.selectedValues().filter((item) => item !== String(optionValue));
        },

        clear() {
            this.value = multiple ? [] : null;
            this.close(true);
        },
    };
});

// Matriz de permisos del modal de Roles (livewire/roles/role-permissions-modal). Filtra módulos por
// nombre, marca o desmarca una fila completa y cuenta lo marcado. Escribe en $wire.matrix sin
// petición (live = false): el servidor solo recibe la matriz al pulsar Guardar.
Alpine.data('permissionMatrix', ({ modules = {}, actions = [] } = {}) => {
    const names = Object.fromEntries(Object.entries(modules).map(([slug, label]) => [slug, normalizeSearch(label)]));

    return {
        search: '',
        actions,

        init() {
            // El modal conserva el DOM al cerrarse con Cancelar: cada apertura empieza sin filtro.
            this.$watch('open', (value) => { if (value) this.search = ''; });
        },

        // Todas las palabras escritas deben aparecer en el nombre del módulo.
        matches(slug) {
            const words = normalizeSearch(this.search).split(/\s+/).filter(Boolean);

            return words.every((word) => names[slug]?.includes(word));
        },

        groupVisible(slugs) {
            return slugs.some((slug) => this.matches(slug));
        },

        noResults() {
            return ! Object.keys(names).some((slug) => this.matches(slug));
        },

        rowCount(slug) {
            const row = this.$wire.matrix?.[slug] ?? {};

            return actions.filter((action) => row[action]).length;
        },

        total() {
            return Object.keys(names).reduce((sum, slug) => sum + this.rowCount(slug), 0);
        },

        toggleRow(slug, checked) {
            actions.forEach((action) => this.$wire.$set(`matrix.${slug}.${action}`, checked, false));
        },
    };
});

// Gráficos de las pantallas de indicadores (menú Home, componente x-indicators.chart). Recibe las opciones de
// App\Support\Indicators\ChartOptions; aquí se agregan los colores del tema, la cuadrícula y la escala en enteros.
// El contenedor lleva un wire:key con la huella de los datos: cada cambio crea un gráfico nuevo y el anterior se
// destruye al salir del DOM. money = valores en pesos ($ 1.234.567).
Alpine.data('kpiChart', (options = {}) => ({
    chart: null,
    init() {
        const css = getComputedStyle(document.documentElement);
        const color = (name, fallback) => css.getPropertyValue(name).trim() || fallback;
        const { money = false, chart = {}, themeColors = [], ...rest } = options;
        const donut = chart.type === 'donut';
        const horizontal = rest.plotOptions?.bar?.horizontal === true;
        const format = (value) => money
            ? '$ ' + Math.round(value).toLocaleString('es-CO')
            : Math.round(value).toLocaleString('es-CO');
        // Escala en enteros: con cifras pequeñas, una marca por unidad (evita 0, 1, 1, 2, 2).
        const max = Math.max(1, ...(rest.series ?? []).flatMap((serie) => serie?.data ?? []));
        const scale = { min: 0, max: !money && max <= 4 ? max : undefined, tickAmount: money ? 4 : Math.min(4, max), labels: { formatter: format } };
        const palette = [color('--bs-primary', '#3a57e8'), color('--bs-success', '#1aa053'), color('--bs-warning', '#f16a1b'),
            color('--bs-danger', '#c03221'), color('--bs-info', '#08b1ba'), color('--bs-secondary', '#8a92a6'), color('--bs-dark', '#212529')];

        this.chart = new window.ApexCharts(this.$el, {
            chart: { type: 'bar', height: donut ? 280 : 260, toolbar: { show: false }, fontFamily: 'inherit', animations: { enabled: false }, ...chart },
            colors: themeColors.length ? themeColors.map((name) => color(`--bs-${name}`, '#8a92a6')) : palette,
            dataLabels: { enabled: false },
            grid: { borderColor: color('--bs-border-color', '#e9ecef'), strokeDashArray: 3 },
            legend: { position: 'top', horizontalAlign: 'right' },
            tooltip: { y: { formatter: format } },
            ...(donut ? {} : horizontal ? { xaxis: { labels: { formatter: format } } } : { yaxis: scale }),
            ...rest,
            ...(horizontal && rest.xaxis ? { xaxis: { ...rest.xaxis, labels: { formatter: format } } } : {}),
        });
        this.chart.render();
    },
    destroy() {
        this.chart?.destroy();
    },
}));

// Buscador de menús de la barra superior (navbar). Recibe las pantallas de App\Support\MenuCatalog
// ya filtradas por permiso en el servidor y filtra en memoria, sin peticiones mientras se escribe.
// F2 o Ctrl+K lo abren; ↑/↓ mueven la selección y Enter abre la pantalla con navegación SPA.
Alpine.data('menuSearch', (items = []) => {
    const normalize = normalizeSearch;

    const indexed = items.map((item) => ({
        ...item,
        label_n: normalize(item.label),
        haystack: normalize([item.label, ...item.path, ...item.keywords].join(' ')),
    }));

    return {
        open: false,
        query: '',
        active: 0,

        // Todas las palabras deben aparecer (nombre, ruta de menús o sinónimos). Primero las que
        // empiezan por lo escrito, luego las que lo contienen en el nombre y al final el resto.
        get results() {
            const query = normalize(this.query);

            if (query === '') {
                return indexed;
            }

            const words = query.split(/\s+/);
            const rank = (item) => (item.label_n.startsWith(query) ? 0 : item.label_n.includes(query) ? 1 : 2);

            return indexed
                .filter((item) => words.every((word) => item.haystack.includes(word)))
                .sort((a, b) => rank(a) - rank(b));
        },

        onGlobalKeydown(event) {
            const shortcut = event.key === 'F2' || ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k');

            if (! shortcut) {
                return;
            }

            event.preventDefault();
            this.show();
        },

        show() {
            // El buscador vive en la barra superior: si el usuario bajó en la página (ej. al final de la guía),
            // se sube al inicio para que quede a la vista (2026-12-11).
            if (window.scrollY > 0) {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }

            this.open = true;
            this.active = 0;
            this.$nextTick(() => this.$refs.input.select());
        },

        toggle() {
            this.open ? this.close() : this.show();
        },

        close() {
            this.open = false;
            this.query = '';
        },

        move(step) {
            const total = this.results.length;

            if (total === 0) {
                return;
            }

            this.active = (this.active + step + total) % total;
            this.$nextTick(() => this.$refs.list.querySelector('.menu-search-item.active')?.scrollIntoView({ block: 'nearest' }));
        },

        go() {
            const item = this.results[this.active];

            if (! item) {
                return;
            }

            this.close();
            Livewire.navigate(item.url);
        },
    };
});

Livewire.start();

// ========================================
// Librerías de terceros sweetalert2
// ========================================

import Swal from 'sweetalert2';

window.confirmAction = function ({
    title = '¿Estás seguro?',
    text = 'Esta acción no se puede deshacer.',
    icon = 'warning',
    confirmButtonText = 'Sí, continuar',
    cancelButtonText = 'Cancelar',
} = {}) {
    return Swal.fire({
        title,
        text,
        icon,
        showCancelButton: true,
        confirmButtonText,
        cancelButtonText,
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d',
        reverseButtons: true,
        focusCancel: true,
    }).then((result) => {
        if (! result.isConfirmed) {
            return Promise.reject('cancelled');
        }
    });
};
