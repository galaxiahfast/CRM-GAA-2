// Gráficas de «Gráficos Generales» (Chart.js). Cada gráfica toma sus colores de las variables del panel, así se ve bien en el
// tema claro y en el oscuro, y se vuelve a dibujar sola al cambiar de tema. Se dibuja cuando su pestaña es visible (con tamaño).
// Sin tooltip al pasar el cursor: solo se resalta la barra tocada (ver attachManualHover más abajo).
const waitForChart = () => new Promise((resolve) => {
    if (window.Chart) return resolve(window.Chart);
    let tries = 0;
    const timer = setInterval(() => {
        tries++;
        if (window.Chart || tries > 200) {
            clearInterval(timer);
            resolve(window.Chart || null);
        }
    }, 50);
});

const shorten = (text, max) => (String(text).length > max ? `${String(text).slice(0, max - 1)}…` : String(text));

// ===== Cifras de ancho fijo en los ejes, igual que en las tablas del resto de la app (la letra Poppins no es
// tabular, así que sin esto los números del eje no quedan alineados). Chart.js dibuja el texto de los ejes en el
// lienzo (no con HTML), así que cada dígito se mide y se dibuja con una fuente monoespaciada (todas sus cifras
// miden lo mismo de verdad, a diferencia de un ancho fijo calculado a ojo) mientras el resto del texto (el punto,
// la «h») sigue con la fuente normal de la gráfica. =====
const DIGIT_FONT_STACK = 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace';

const charWidth = (ctx, ch, font, digitFont) => {
    ctx.font = /\d/.test(ch) ? digitFont : font;

    return ctx.measureText(ch).width;
};

const tabularWidth = (ctx, text, font, digitFont) => {
    let width = 0;
    for (const ch of text) width += charWidth(ctx, ch, font, digitFont);

    return width;
};

const drawTabularText = (ctx, text, x, y, align, font, digitFont) => {
    const total = tabularWidth(ctx, text, font, digitFont);
    let cursor = align === 'center' ? x - total / 2 : align === 'right' ? x - total : x;
    ctx.textAlign = 'left';
    for (const ch of text) {
        const width = charWidth(ctx, ch, font, digitFont);
        ctx.fillText(ch, cursor, y);
        cursor += width;
    }
};

// El texto nativo del eje se deja transparente (ocupa su espacio igual, para no mover el resto de la gráfica) y
// este plugin dibuja encima la versión con cifras alineadas.
const tabularAxesPlugin = {
    id: 'tabularAxes',
    afterDraw(chart) {
        const axes = chart.$tabularAxes;
        if (!axes) return;

        const { ctx } = chart;
        const fontSize = 15;
        const font = `400 ${fontSize}px ${chart.$tabularFont}`;
        const digitFont = `400 ${fontSize}px ${DIGIT_FONT_STACK}`;
        ctx.save();
        ctx.fillStyle = chart.$tabularColor;
        ctx.textBaseline = 'middle';

        if (axes.x) {
            // scale.bottom es el borde exterior del lienzo (no deja lugar para el texto): el hueco para la
            // etiqueta empieza donde termina el área de dibujo, chartArea.bottom.
            const scale = chart.scales.x;
            const y = chart.chartArea.bottom + (scale.options.ticks.padding ?? 10) + fontSize / 2;
            scale.ticks.forEach((tick, i) => {
                // Las fechas pronosticadas y las de días inhábiles van en gris
                ctx.fillStyle = (tick.value === chart.$selectedIndex && chart.$selectedTick) || chart.$tickColorAt?.(tick.value) || chart.$tabularColor;
                drawTabularText(ctx, String(tick.label ?? ''), scale.getPixelForTick(i), y, 'center', font, digitFont);
            });
            ctx.fillStyle = chart.$tabularColor;
        }
        if (axes.y) {
            // Igual en el otro eje: scale.left es el borde exterior; el hueco termina en chartArea.left.
            const scale = chart.scales.y;
            const x = chart.chartArea.left - (scale.options.ticks.padding ?? 10);
            scale.ticks.forEach((tick, i) => drawTabularText(ctx, String(tick.label ?? ''), x, scale.getPixelForTick(i), 'right', font, digitFont));
        }

        ctx.restore();
    },
};

// ===== Márgenes parejos =====
// Chart.js deja huecos propios alrededor de lo que dibuja (más abajo y a la izquierda que arriba y a la derecha). Aquí cada eje
// mide justo lo que ocupa su texto, para que la gráfica quede a la misma distancia de los cuatro bordes de la tarjeta.
const TICK_GAP = 15;

// Techo del eje en un número redondo: la última línea de la cuadrícula queda en el borde de la gráfica.
const niceScale = (peakHours, headroom, intervals = 10) => {
    const target = Math.max(peakHours * headroom, 1);
    const step = [0.5, 1, 2, 5, 10, 20, 50, 100, 200, 500].find((value) => target / value <= intervals) ?? 1000;

    return { max: Math.ceil(target / step) * step, step };
};

const widestLabel = (scale, family, tabular) => {
    const { ctx } = scale;
    const font = `400 15px ${family}`;
    const digitFont = `400 15px ${DIGIT_FONT_STACK}`;
    ctx.save();
    const widths = scale.ticks.map((tick) => {
        const label = String(tick.label ?? '');
        if (tabular) return tabularWidth(ctx, label, font, digitFont);
        ctx.font = font;

        return ctx.measureText(label).width;
    });
    ctx.restore();

    return Math.ceil(Math.max(0, ...widths));
};

// Eje de abajo: el hueco hasta las barras y la altura de las cifras, sin sobrante.
const fitBottomAxis = (scale) => { scale.height = TICK_GAP + 13; };

// Globo del valor dentro del lienzo: arriba para barras verticales y a la derecha para horizontales.
const hoverLabelPlugin = {
    id: 'hoverLabel',
    afterDraw(chart) {
        const active = chart.getActiveElements()[0];
        if (!active) return;

        const meta = chart.getDatasetMeta(active.datasetIndex).data[active.index];
        if (!meta) return;

        const seconds = Math.round(Number(chart.$valueAt ? chart.$valueAt(active.index) : chart.$config?.values?.[active.index] ?? chart.data.datasets[active.datasetIndex].data[active.index] * 3600));
        const pad2 = (n) => String(n).padStart(2, '0');
        let value = `${String(Math.floor(seconds / 3600)).padStart(3, '0')}h ${pad2(Math.floor(seconds % 3600 / 60))}m ${pad2(seconds % 60)}s`;
        const total = Number(chart.$config?.total || 0);
        if (chart.$config?.kind === 'rank' && total > 0) value += ` · ${(seconds / total * 100).toFixed(1)}%`;
        const title = String(chart.$titleAt ? chart.$titleAt(active.index) : chart.$config?.labels?.[active.index] ?? '');
        const { ctx } = chart;
        const fontSize = 15;
        ctx.save();
        ctx.font = `400 ${fontSize}px ${chart.$tabularFont || 'sans-serif'}`;
        const padding = 20;
        const pointer = 8;
        const gap = 20;
        const lineGap = 15;
        const valueFont = `600 ${fontSize}px ${chart.$tabularFont || 'sans-serif'}`;
        const titleW = ctx.measureText(title).width;
        ctx.font = valueFont;
        const valueW = ctx.measureText(value).width;
        const boxW = Math.ceil(Math.max(titleW, valueW)) + padding * 2;
        const boxH = fontSize * 2 + lineGap + padding * 2;

        let boxX;
        let boxY;
        if (meta.horizontal) {
            boxX = meta.x + gap + pointer;
            boxY = meta.y - boxH / 2;
        } else {
            boxX = meta.x - boxW / 2;
            boxY = meta.y - gap - pointer - boxH;
        }

        boxX = Math.max(1, Math.min(boxX, chart.width - boxW - 1));
        boxY = Math.max(1, Math.min(boxY, chart.height - boxH - 1));

        ctx.fillStyle = chart.$hoverSurface || '#ffffff';
        ctx.strokeStyle = chart.$hoverBorder || '#d4d4d8';
        ctx.lineWidth = 1;
        const radius = 6;
        ctx.beginPath();
        if (meta.horizontal) {
            const tipY = Math.max(boxY + 12, Math.min(meta.y, boxY + boxH - 12));
            ctx.moveTo(boxX + radius, boxY);
            ctx.lineTo(boxX + boxW - radius, boxY);
            ctx.quadraticCurveTo(boxX + boxW, boxY, boxX + boxW, boxY + radius);
            ctx.lineTo(boxX + boxW, boxY + boxH - radius);
            ctx.quadraticCurveTo(boxX + boxW, boxY + boxH, boxX + boxW - radius, boxY + boxH);
            ctx.lineTo(boxX + radius, boxY + boxH);
            ctx.quadraticCurveTo(boxX, boxY + boxH, boxX, boxY + boxH - radius);
            ctx.lineTo(boxX, tipY + pointer);
            ctx.lineTo(boxX - pointer, tipY);
            ctx.lineTo(boxX, tipY - pointer);
            ctx.lineTo(boxX, boxY + radius);
            ctx.quadraticCurveTo(boxX, boxY, boxX + radius, boxY);
        } else {
            const tipX = Math.max(boxX + 12, Math.min(meta.x, boxX + boxW - 12));
            ctx.moveTo(boxX + radius, boxY);
            ctx.lineTo(boxX + boxW - radius, boxY);
            ctx.quadraticCurveTo(boxX + boxW, boxY, boxX + boxW, boxY + radius);
            ctx.lineTo(boxX + boxW, boxY + boxH - radius);
            ctx.quadraticCurveTo(boxX + boxW, boxY + boxH, boxX + boxW - radius, boxY + boxH);
            ctx.lineTo(tipX + pointer, boxY + boxH);
            ctx.lineTo(tipX, boxY + boxH + pointer);
            ctx.lineTo(tipX - pointer, boxY + boxH);
            ctx.lineTo(boxX + radius, boxY + boxH);
            ctx.quadraticCurveTo(boxX, boxY + boxH, boxX, boxY + boxH - radius);
            ctx.lineTo(boxX, boxY + radius);
            ctx.quadraticCurveTo(boxX, boxY, boxX + radius, boxY);
        }
        ctx.closePath();
        ctx.fill();
        ctx.stroke();

        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        ctx.fillStyle = chart.$hoverText || '#000000';
        ctx.font = `400 ${fontSize}px ${chart.$tabularFont || 'sans-serif'}`;
        ctx.fillText(title, boxX + padding, boxY + padding + fontSize / 2);
        ctx.fillStyle = chart.$hoverAccent || '#000000';
        ctx.font = valueFont;
        ctx.fillText(value, boxX + padding, boxY + padding + fontSize + lineGap + fontSize / 2);
        ctx.restore();
    },
};

// Semanas y días inhábiles de «Por día» (los domingos ya no vienen):
// - entre una semana y otra, una línea vertical fina; arriba de cada semana dice cuál es, alineado a su izquierda (solo si cabe);
// - los días inhábiles sin tiempo dicen «Inhábil» en vertical, sin barra.
// Lunes de la semana de una fecha AAAA-MM-DD, y las fechas agrupadas por semana: [{ key, first, last }] (índices)
const mondayOf = (iso) => {
    const [y, m, d] = iso.split('-').map(Number);
    const day = new Date(Date.UTC(y, m - 1, d));
    day.setUTCDate(day.getUTCDate() - ((day.getUTCDay() + 6) % 7));

    return day.toISOString().slice(0, 10);
};
const groupWeeks = (dates) => {
    const weeks = [];
    dates.forEach((iso, index) => {
        const key = mondayOf(iso);
        if (weeks.at(-1)?.key === key) weeks.at(-1).last = index;
        else weeks.push({ key, first: index, last: index });
    });

    return weeks;
};

// Nombre de la semana contando desde la actual: «Esta semana», «Semana pasada», «Hace 3 semanas», «Próxima semana»…
const weekName = (monday, todayIso) => {
    if (!todayIso) return `Semana del ${monday.slice(8, 10)}/${monday.slice(5, 7)}`;
    const days = (Date.parse(`${monday}T00:00:00Z`) - Date.parse(`${mondayOf(todayIso)}T00:00:00Z`)) / 86400000;
    const n = Math.round(days / 7);
    if (n === 0) return 'Esta semana';
    if (n === -1) return 'Semana pasada';
    if (n === 1) return 'Próxima semana';

    return n < 0 ? `Hace ${-n} semanas` : `En ${n} semanas`;
};

const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
// «14 – 19 dic» o, si cambia el mes, «29 dic – 3 ene»
const weekRange = (first, last) => {
    const [, m1, d1] = first.split('-').map(Number);
    const [, m2, d2] = last.split('-').map(Number);
    if (first === last) return `${d1} ${MONTHS[m1 - 1]}`;

    return m1 === m2 ? `${d1} – ${d2} ${MONTHS[m2 - 1]}` : `${d1} ${MONTHS[m1 - 1]} – ${d2} ${MONTHS[m2 - 1]}`;
};

const weekBandsPlugin = {
    id: 'weekBands',
    beforeDatasetsDraw(chart) {
        const dates = chart.$dayDates;
        if (!dates?.length) return;

        const { ctx, chartArea, scales } = chart;
        const x = scales.x;
        const slot = dates.length > 1 ? x.getPixelForValue(1) - x.getPixelForValue(0) : chartArea.right - chartArea.left;
        const edge = (index) => x.getPixelForValue(index) - slot / 2;
        const weeks = groupWeeks(dates);
        // Con las flechas solo se ven algunas semanas: lo demás queda fuera del área de la gráfica y no se dibuja
        const inside = (px) => px > chartArea.left + 1 && px < chartArea.right - 1;

        ctx.save();
        ctx.beginPath();
        ctx.rect(chartArea.left, chartArea.top, chartArea.right - chartArea.left, chartArea.bottom - chartArea.top);
        ctx.clip();
        ctx.font = `400 15px ${chart.$tabularFont || 'sans-serif'}`;
        ctx.textBaseline = 'top';
        const captionY = chartArea.top + 10;
        // Las líneas empiezan debajo del renglón de títulos, para no cruzar el nombre de la semana
        const lineTop = Math.min(chartArea.bottom, captionY + 15 + 10);

        // Separadores y nombre de cada semana
        ctx.strokeStyle = chart.$weekLine;
        ctx.lineWidth = 1;
        weeks.forEach((week) => {
            const left = Math.max(chartArea.left, edge(week.first));
            const right = Math.min(chartArea.right, edge(week.last + 1));
            if (right - left < 2) return;
            // La primera semana visible no lleva línea
            if (inside(edge(week.first))) {
                ctx.beginPath();
                ctx.moveTo(Math.round(left) + 0.5, lineTop);
                ctx.lineTo(Math.round(left) + 0.5, chartArea.bottom);
                ctx.stroke();
            }
            // Nombre («Semana pasada») y, si cabe, sus fechas en un gris más claro
            const caption = weekName(week.key, chart.$todayIso);
            const range = `  ·  ${weekRange(dates[week.first], dates[week.last])}`;
            const start = left + 10;
            const captionWidth = ctx.measureText(caption).width;
            const fits = (width) => start + width + 10 <= right;
            if (fits(captionWidth)) {
                ctx.textAlign = 'left';
                ctx.fillStyle = chart.$weekText;
                ctx.fillText(caption, start, captionY);
                if (fits(captionWidth + ctx.measureText(range).width)) {
                    ctx.fillStyle = chart.$weekRangeText;
                    ctx.fillText(range, start + captionWidth, captionY);
                }
            }
        });

        // «Inhábil» en vertical, al pie del día
        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        ctx.fillStyle = chart.$offText;
        (chart.$dayOff || []).forEach((name, index) => {
            if (!name) return;
            ctx.save();
            ctx.translate(x.getPixelForValue(index), chartArea.bottom - 10);
            ctx.rotate(-Math.PI / 2);
            ctx.fillText('Inhábil', 0, 0);
            ctx.restore();
        });
        ctx.restore();
    },
};

// ===== Qué barra/día está bajo el dedo o el cursor =====
// El zoom del apartado (--app-zoom) usa la propiedad CSS `zoom`, así que el tamaño del gráfico (chart.width) no es
// el que ocupa en pantalla (getBoundingClientRect). El manejo de puntero de Chart.js no lo tiene en cuenta, por eso
// aquí se reescala a mano. Se usa chart.width (píxeles CSS, las unidades de chartArea y de las escalas) y no
// canvas.width (píxeles del mapa de bits, que además van multiplicados por el escalado de Windows: con 125% el
// puntero se iba corriendo hacia la derecha y al final del gráfico señalaba el día siguiente).
// Eventos «pointer» (no «mouse») para que también funcione al tocar con el dedo.
const attachManualHover = (chart, categoryAxisKey) => {
    const canvas = chart.canvas;
    let activeIndex = null;
    const activate = (index) => {
        if (index === activeIndex) return;
        activeIndex = index;
        const datasetIndex = chart.data.datasets.findIndex((set) => set.data[index] !== null && set.data[index] !== undefined);
        chart.setActiveElements(index === null || datasetIndex < 0 ? [] : [{ datasetIndex, index }]);
        // update('none'): sin animación (si no, la barra tardaba los 250ms de la gráfica en resaltarse) y sin
        // rehacer el montaje completo (layout/leyenda), que es lo que rompía el gráfico con update() a secas.
        chart.update('none');
    };

    const locate = (clientX, clientY) => {
        const rect = canvas.getBoundingClientRect();
        const scaleX = chart.width / rect.width;
        const scaleY = chart.height / rect.height;
        const localX = (clientX - rect.left) * scaleX;
        const localY = (clientY - rect.top) * scaleY;
        // Fuera del área de la gráfica no hay barra que resaltar.
        if (localX < chart.chartArea.left || localX > chart.chartArea.right || localY < chart.chartArea.top || localY > chart.chartArea.bottom) {
            activate(null);

            return;
        }
        const scale = chart.scales[categoryAxisKey];
        let index = scale.getValueForPixel(categoryAxisKey === 'x' ? localX : localY);
        if (index === undefined || index === null) { activate(null); return; }
        // En periodos largos Chart.js omite etiquetas visibles (autoSkip), pero cada día conserva su barra.
        // scale.ticks.length solo cuenta las etiquetas mostradas y cortaba el hover antes del final.
        // Con las flechas, solo los días que se ven (min/max del eje)
        const lowest = Number.isFinite(scale.min) ? scale.min : 0;
        const highest = Number.isFinite(scale.max) ? scale.max : chart.getDatasetMeta(0).data.length - 1;
        index = Math.max(lowest, Math.min(highest, Math.round(index)));
        activate(index);
    };

    // Con el dedo no hay «hover»: se muestra al tocar y se queda hasta que se suelta o se toca otra barra.
    canvas.addEventListener('pointerdown', (event) => locate(event.clientX, event.clientY));
    canvas.addEventListener('pointermove', (event) => locate(event.clientX, event.clientY));
    canvas.addEventListener('pointercancel', () => activate(null));
    canvas.addEventListener('pointerleave', () => activate(null));

    // Gráficas que se pueden tocar (las del becario, dentro de [data-gc-pick]): la mano sobre una barra y, al
    // tocarla, avisa a la vista cuál fue (un día, un cliente, una actividad o una semana) con el evento «gc-pick».
    if (!canvas.closest('[data-gc-pick]')) return;
    canvas.addEventListener('pointermove', () => { canvas.style.cursor = activeIndex === null ? '' : 'pointer'; });
    canvas.addEventListener('click', (event) => {
        locate(event.clientX, event.clientY);
        if (activeIndex === null) return;
        const config = chart.$config || {};
        canvas.dispatchEvent(new CustomEvent('gc-pick', {
            bubbles: true,
            detail: { kind: config.kind, filter: config.filter || null, index: activeIndex, key: config.keys?.[activeIndex] ?? null },
        }));
    });
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('generalChart', (config) => {
        // Fuera de los datos reactivos de Alpine a propósito (variables normales de la función, no `this.x`):
        // Chart.js guarda referencias circulares y getters internos que, envueltos en el proxy reactivo de
        // Alpine/Livewire, terminaban en un desbordamiento de pila («Maximum call stack size exceeded») nada
        // más leerlos. Solo `empty` es reactivo porque la plantilla lo usa con x-show.
        let chart = null;
        let drawing = false;
        let sizeObserver = null;
        let themeObserver = null;
        let selectHandler = null;
        // «Por día» con muchas semanas: se ven solo las que caben con 20px entre fecha y fecha, y se cambia con las flechas.
        // view = { min, max } (índices visibles) o null si cabe todo; ui = el objeto de Alpine (para mostrar las flechas).
        let view = null;
        let ui = null;
        const DATE_GAP = 20;
        const ARROW_SPACE = 47 + 15;

        // Páginas fijas, sin días repetidos entre una y otra: semanas completas contadas desde la más reciente hacia atrás
        // (la primera página puede quedar más corta). Si ni una semana cabe, tramos de «fit» días.
        const buildPages = (weeks, fit, total) => {
            const pages = [];
            if (weeks.length && weeks.every((week) => week.last - week.first + 1 <= fit)) {
                for (let end = weeks.length - 1; end >= 0;) {
                    let start = end;
                    while (start - 1 >= 0 && weeks[end].last - weeks[start - 1].first + 1 <= fit) start--;
                    pages.unshift({ min: weeks[start].first, max: weeks[end].last });
                    end = start - 1;
                }

                return pages;
            }
            for (let max = total - 1; max >= 0; max -= fit) pages.unshift({ min: Math.max(0, max - fit + 1), max });

            return pages;
        };
        let pages = [];

        // Decide si hacen falta las flechas, dónde van y qué días se ven. «want»: { page: n } o { contain: índice del día }.
        // - Si caben todos los días (20px entre fecha y fecha), no hay flechas.
        // - Si con las flechas a los lados cabe al menos una semana completa, van a los lados.
        // - Si no (celular o ventana angosta), van abajo de la gráfica con las fechas que se ven al centro, y si aún así no
        //   cabe una semana, cada fecha muestra solo el día («07»; el mes ya lo dice «Semana del…»).
        const layoutPages = (want = {}) => {
            if (!chart || config.kind !== 'day' || !chart.chartArea) return;
            const labels = chart.data.labels;
            const total = labels.length;
            // Ancho del lienzo menos el eje de las horas: no depende de la página que se ve (chartArea sí cambia unos
            // píxeles según las fechas de la orilla, y eso hacía que cupieran 6 o 7 días según la página y se encimaran)
            const available = chart.width - chart.scales.y.width - 6;
            const font = `400 15px ${chart.$tabularFont || 'sans-serif'}`;
            const digitFont = `400 15px ${DIGIT_FONT_STACK}`;
            const widthOf = (texts) => Math.max(0, ...texts.map((text) => tabularWidth(chart.ctx, String(text), font, digitFont)));
            const longSlot = widthOf(labels) + DATE_GAP;
            const shortSlot = widthOf(labels.map((label) => String(label).slice(0, 2))) + DATE_GAP;
            const weeks = groupWeeks(chart.$dayDates || []);
            const weekLength = Math.max(1, ...weeks.map((week) => week.last - week.first + 1));

            let place = null;
            let short = false;
            let fit = total;
            if (total * longSlot > available) {
                const sideFit = Math.floor((available - ARROW_SPACE * 2) / longSlot);
                if (sideFit >= weekLength) {
                    place = 'side';
                    fit = sideFit;
                } else {
                    place = 'bottom';
                    fit = Math.floor(available / longSlot);
                    if (fit < weekLength) {
                        short = true;
                        fit = Math.floor(available / shortSlot);
                    }
                }
                fit = Math.max(1, fit);
            }
            const paged = place !== null;

            pages = paged ? buildPages(weeks, fit, total) : [];
            const pageOf = (index) => Math.max(0, pages.findIndex((page) => index >= page.min && index <= page.max));
            let page = -1;
            if (paged && Number.isInteger(want.page)) page = Math.max(0, Math.min(pages.length - 1, want.page));
            else if (paged && Number.isInteger(want.contain)) page = pageOf(want.contain);
            // Al abrir: la página del día elegido o la del último día
            else if (paged) page = pageOf(selected ?? total - 1);
            view = paged ? { ...pages[page] } : null;

            chart.options.layout = {
                padding: place === 'side' ? { left: ARROW_SPACE, right: ARROW_SPACE } : place === 'bottom' ? { bottom: ARROW_SPACE } : 0,
            };
            chart.options.scales.x.min = view ? view.min : undefined;
            chart.options.scales.x.max = view ? view.max : undefined;
            chart.options.scales.x.ticks.callback = function (value) {
                const label = String(this.getLabelForValue(value));

                return short ? label.slice(0, 2) : label;
            };
            chart.update('none');

            if (ui) {
                ui.paged = paged;
                ui.place = place;
                ui.canPrev = paged && page > 0;
                ui.canNext = paged && page < pages.length - 1;
                ui.arrowTop = place === 'bottom'
                    ? Math.round(chart.height - 47)
                    : Math.round(chart.chartArea.top + chart.chartArea.height / 2 - 47 / 2);
                ui.rangeText = view ? `${labels[view.min]} – ${labels[view.max]}` : '';
            }
        };
        const turnPage = (step) => {
            if (!chart || !view) return;
            const page = pages.findIndex((item) => item.min === view.min);
            layoutPages({ page: page + step });
        };
        // Día elegido en la vista (para pintarlo de azul); llega con el evento «gc-select-day»
        let selected = null;

        const colors = (el) => {
            const style = getComputedStyle(el);
            const read = (name, fallback) => style.getPropertyValue(name).trim() || fallback;

            const dark = document.documentElement.classList.contains('module-dark-theme');
            const text = read('--panel-text', '#000000');

            // Barras en el azul marino de los filtros. Con un día elegido, ese día queda en el azul completo y los demás en
            // un azul suave (al pasar el cursor recuperan el color).
            const navy = dark ? '#7ea6f7' : '#1e3a8a';
            return {
                accent: text,
                bar: navy,
                soft: dark ? '#34507f' : '#a9b6da',
                hover: dark ? '#a5c0fa' : '#2f4fb5',
                selected: navy,
                muted: dark ? '#3f3f46' : '#d5dae4',
                text,
                border: read('--panel-border', '#d4d4d8'),
                grid: dark ? 'rgba(255, 255, 255, 0.07)' : '#eef0f4',
                surface: read('--panel-surface', '#ffffff'),
                weekLine: dark ? 'rgba(255, 255, 255, 0.1)' : '#e3e7ee',
                weekText: dark ? '#a1a1aa' : '#64748b',
                weekRangeText: dark ? '#71717a' : '#a3acbb',
                offText: dark ? '#52525b' : '#b8c0cf',
                mutedTick: dark ? '#71717a' : '#a3acbb',
                font: style.fontFamily || 'Poppins, sans-serif',
            };
        };

        const barColors = (c) => {
            if (!config.review && selected === null) return c.bar;

            return config.values.map((value, i) => (config.review?.[i] ? c.muted : selected === null || i === selected ? c.bar : c.soft));
        };

        // Repinta un gráfico ya creado con los colores del tema actual (claro/oscuro), sin destruirlo.
        const applyColors = (c) => {
            if (!chart) return;

            chart.data.datasets[0].backgroundColor = barColors(c);
            chart.data.datasets[0].hoverBackgroundColor = c.hover;

            const axes = chart.$tabularAxes || {};
            ['x', 'y'].forEach((key) => {
                const scale = chart.options.scales[key];
                if (!scale) return;
                if (scale.grid) scale.grid.color = c.grid;
                if (scale.border) scale.border.color = c.border;
                // Los ejes con cifras de ancho fijo quedan transparentes a propósito (los dibuja tabularAxesPlugin);
                // los demás (p. ej. los nombres de cliente/actividad) sí llevan el color del tema normal.
                if (scale.ticks && !axes[key]) scale.ticks.color = c.text;
            });

            chart.$tabularColor = c.text;
            chart.$tabularFont = c.font;
            chart.$hoverSurface = c.surface;
            chart.$hoverBorder = c.border;
            chart.$hoverText = c.text;
            chart.$hoverAccent = c.accent;
            chart.$weekText = c.weekText;
            chart.$weekRangeText = c.weekRangeText;
            chart.$weekLine = c.weekLine;
            chart.$offText = c.offText;
            chart.$mutedTick = c.mutedTick;
            chart.$selectedTick = c.selected;
            chart.update();
        };

        const draw = async (el, canvas) => {
            // Varios disparadores (el ResizeObserver y los reintentos de init()) pueden llamar a draw() casi a
            // la vez; sin este candado, dos podían quedar esperando Chart.js a la vez y crear el gráfico dos
            // veces sobre el mismo lienzo (uno de los dos queda con un tamaño insignificante y se ve estirado).
            if (drawing || chart) return;
            drawing = true;
            const Chart = await waitForChart();
            if (!Chart || chart || !canvas || el.clientWidth === 0) { drawing = false; return; }

            const c = colors(el);
            const font = { family: c.font, size: 15, weight: '400' };
            const grid = { color: c.grid, drawTicks: false };
            const ticks = { color: c.text, font, padding: 15 };
            // Mismo texto y tamaño, pero invisible: Chart.js sigue reservando el espacio del eje y tabularAxesPlugin
            // dibuja encima la versión con cifras de ancho fijo (ver más arriba).
            const tabularTicks = { ...ticks, color: 'transparent' };

            if (config.kind === 'day') {
                const dayScale = niceScale(Math.max(0, ...config.values) / 3600, 1.2, 6);
                chart = new Chart(canvas, {
                    data: {
                        labels: config.labels,
                        datasets: [
                            {
                                type: 'bar',
                                label: 'Tiempo',
                                data: config.values.map((seconds) => seconds / 3600),
                                backgroundColor: barColors(c),
                                hoverBackgroundColor: c.hover,
                                borderRadius: 6,
                                maxBarThickness: 48,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: { duration: 250 },
                        // El manejo de ratón automático de Chart.js no tiene en cuenta el zoom del apartado y
                        // señalaba un día distinto del que se tocaba; se apaga y se calcula a mano (más abajo).
                        events: [],
                        plugins: {
                            legend: { display: false },
                            tooltip: { enabled: false },
                        },
                        scales: {
                            x: { grid: { display: false }, border: { color: c.border }, ticks: { ...tabularTicks, maxRotation: 0, autoSkip: true }, afterFit: fitBottomAxis },
                            y: {
                                beginAtZero: true,
                                max: dayScale.max,
                                grid,
                                border: { display: false },
                                // «0h, 2h, 4h…» (con decimal solo si la escala lo necesita)
                                ticks: { ...tabularTicks, stepSize: dayScale.step, callback: (value) => `${Number.isInteger(dayScale.step) ? Number(value) : Number(value).toFixed(1)}h` },
                                afterFit: (scale) => {
                                    scale.width = widestLabel(scale, c.font, true) + TICK_GAP;
                                    scale.paddingTop = 6;
                                },
                            },
                        },
                    },
                    plugins: [weekBandsPlugin, tabularAxesPlugin, hoverLabelPlugin],
                });
                chart.$tabularAxes = { x: true, y: true };
                chart.$tabularFont = c.font;
                chart.$tabularColor = c.text;
                chart.$hoverSurface = c.surface;
                chart.$hoverBorder = c.border;
                chart.$hoverText = c.text;
                chart.$hoverAccent = c.accent;
                chart.$weekText = c.weekText;
                chart.$weekRangeText = c.weekRangeText;
                chart.$weekLine = c.weekLine;
                chart.$offText = c.offText;
                chart.$mutedTick = c.mutedTick;
                chart.$selectedTick = c.selected;
                chart.$selectedIndex = selected;
                chart.$todayIso = config.today || null;
                chart.$dayDates = config.isoDates || [];
                // «Inhábil»: días inhábiles del periodo sin tiempo
                chart.$dayOff = (config.off || []).map((name, i) => (name && !config.values[i] ? name : null));
                chart.$tickColorAt = (i) => (chart.$dayOff[i] ? chart.$mutedTick : null);
                chart.$valueAt = (i) => config.values[i] ?? 0;
                chart.$titleAt = (i) => config.labels[i];
                chart.$config = config;
                attachManualHover(chart, 'x');
                layoutPages();
                drawing = false;

                return;
            }

            // Ranking por cliente o por actividad: barras horizontales con el tiempo y el porcentaje del total
            const rankScale = niceScale(Math.max(0, ...config.values) / 3600, 1.1);
            chart = new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: config.labels,
                    datasets: [{
                        label: 'Tiempo',
                        data: config.values.map((s) => s / 3600),
                        backgroundColor: c.bar,
                        hoverBackgroundColor: c.hover,
                        borderRadius: 6,
                        maxBarThickness: 32,
                    }],
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: { duration: 250 },
                    events: [],
                    plugins: {
                        legend: { display: false },
                        tooltip: { enabled: false },
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            max: rankScale.max,
                            grid,
                            border: { display: false },
                            ticks: { ...tabularTicks, stepSize: rankScale.step, callback: (value) => `${Number(value).toFixed(1)}h` },
                            afterFit: (scale) => {
                                fitBottomAxis(scale);
                                // La última cifra va centrada en el borde: solo se reserva su mitad
                                const last = String(scale.ticks.at(-1)?.label ?? '');
                                scale.paddingRight = Math.ceil(tabularWidth(scale.ctx, last, `400 15px ${c.font}`, `400 15px ${DIGIT_FONT_STACK}`) / 2);
                            },
                        },
                        y: {
                            // tickLength 0: si no, Chart.js separa el nombre 8px de más y le corta las primeras letras
                            grid: { display: false, tickLength: 0 },
                            border: { color: c.border },
                            ticks: { ...ticks, autoSkip: false, callback(value) { return shorten(this.getLabelForValue(value), 28); } },
                            afterFit: (scale) => {
                                scale.width = widestLabel(scale, c.font, false) + TICK_GAP;
                                scale.paddingTop = 0;
                            },
                        },
                    },
                },
                plugins: [tabularAxesPlugin, hoverLabelPlugin],
            });
            chart.$tabularAxes = { x: true };
            chart.$tabularFont = c.font;
            chart.$tabularColor = c.text;
            chart.$hoverSurface = c.surface;
            chart.$hoverBorder = c.border;
            chart.$hoverText = c.text;
            chart.$hoverAccent = c.accent;
            chart.$config = config;
            attachManualHover(chart, 'y');
            drawing = false;
        };

        return {
            empty: !(config.values || []).some((value) => value > 0),
            // Chart.js no llegó (sin internet o bloqueado): se avisa en lugar de dejar la tarjeta en blanco
            failed: false,
            // Flechas de «Por día» (solo cuando no caben todos los días con 20px entre fecha y fecha)
            paged: false,
            place: null,
            rangeText: '',
            canPrev: false,
            canNext: false,
            arrowTop: 0,
            prev() { turnPage(-1); },
            next() { turnPage(1); },

            init() {
                ui = this;
                waitForChart().then((loaded) => { if (!loaded) this.failed = true; });
                if (config.kind === 'day') {
                    selectHandler = (event) => {
                        const index = event.detail?.index;
                        selected = Number.isInteger(index) && index >= 0 && index < config.values.length ? index : null;
                        if (!chart) return;
                        chart.data.datasets[0].backgroundColor = barColors(colors(this.$el));
                        chart.$selectedIndex = selected;
                        chart.update('none');
                        // Si el día elegido quedó en otra página, se va a esa página
                        if (selected !== null) layoutPages({ contain: selected });
                    };
                    window.addEventListener('gc-select-day', selectHandler);
                }
                sizeObserver = new ResizeObserver(() => {
                    if (this.$el.clientWidth === 0 || this.$el.clientHeight === 0) return;
                    if (!chart) draw(this.$el, this.$refs.canvas);
                    // Al angostar la ventana (o al abrir las herramientas del navegador) se vuelve a medir enseguida
                    else {
                        chart.resize();
                        layoutPages(view ? { contain: view.max } : {});
                    }
                });
                sizeObserver.observe(this.$el);
                // El primer aviso del ResizeObserver a veces no llega (p. ej. si la pestaña ya estaba visible al
                // observar): sin esto el lienzo se queda con su tamaño por defecto (300×150) y luego se ve
                // estirado y desalineado. Se insiste unas cuantas veces hasta que el dibujo quede hecho.
                draw(this.$el, this.$refs.canvas);
                [50, 150, 400, 900].forEach((delay) => {
                    setTimeout(() => { if (!chart) draw(this.$el, this.$refs.canvas); }, delay);
                });
                // Cambio de tema claro/oscuro: se repinta con los colores nuevos (sin destruir el gráfico: hacerlo
                // justo cuando aún se estaba creando por primera vez podía dejarlo roto).
                themeObserver = new MutationObserver(() => {
                    if (chart) applyColors(colors(this.$el));
                });
                themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
            },

            destroy() {
                if (selectHandler) window.removeEventListener('gc-select-day', selectHandler);
                sizeObserver?.disconnect();
                themeObserver?.disconnect();
                chart?.destroy();
                chart = null;
            },
        };
    });
});
