(function () {
    'use strict';

    function toNumber(value) {
        var number = Number(value);
        return isFinite(number) ? number : null;
    }

    function readPayload(element) {
        var raw = element.getAttribute('data-ecowitt-uplot');
        if (!raw) return null;
        try {
            return JSON.parse(raw);
        } catch (e) {
            return null;
        }
    }

    function getUplot() {
        return window.uPlot || window.uplot || window.UPlot || null;
    }

    function renderChart(element) {
        var Uplot = getUplot();
        if (!Uplot || element.ecowittUplotInitialized) return;

        var payload = readPayload(element);
        if (!payload || !payload.data || !payload.data.length || !payload.data[0].length) return;

        // uPlot expects aligned arrays; filter unusable paired samples first.
        var sourceX = payload.data[0] || [];
        var sourceY = payload.data[1] || [];
        var x = [];
        var y = [];
        var i;
        for (i = 0; i < sourceX.length; i++) {
            var xValue = toNumber(sourceX[i]);
            var yValue = toNumber(sourceY[i]);
            if (xValue === null || yValue === null) continue;
            x.push(xValue);
            y.push(yValue);
        }
        if (!x.length) return;

        var unit = payload.unit || 'Value';
        var title = payload.title || 'Trend';
        var width = Math.max(240, toNumber(payload.width) || 640);
        var chartHeight = Math.max(100, (toNumber(payload.height) || 240) - 70);
        var originalFallback = element.innerHTML;

        try {
            element.ecowittUplotInitialized = true;
            element.innerHTML = '';
            element.classList.add('ecowitt-uplot-rendered');

            var opts = {
                width: width,
                height: chartHeight,
                title: title,
                scales: {
                    x: { time: true }
                },
                series: [
                    { label: 'Time' },
                    {
                        label: unit,
                        stroke: '#2563eb',
                        width: 2,
                        points: { show: x.length <= 60 },
                        value: function (u, value) {
                            return value === null ? '' : value;
                        }
                    }
                ],
                axes: [
                    { label: 'Time' },
                    { label: unit }
                ],
                legend: { show: true },
                cursor: { show: true },
                select: { show: true }
            };

            element.ecowittUplotInstance = new Uplot(opts, [x, y], element);
        } catch (e) {
            element.ecowittUplotInitialized = false;
            element.innerHTML = originalFallback;
            element.classList.remove('ecowitt-uplot-rendered');
            if (window.console && window.console.warn) {
                window.console.warn('Ecowitt Weather uPlot rendering failed; SVG fallback retained.', e);
            }
        }
    }

    function renderAll() {
        if (!getUplot()) return;
        var charts = document.querySelectorAll('[data-ecowitt-uplot]');
        for (var i = 0; i < charts.length; i++) {
            renderChart(charts[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', renderAll, false);
    } else {
        renderAll();
    }

    // Re-scan after other renderers or cached admin/frontend scripts add charts.
    window.setTimeout(renderAll, 0);
    window.ecowittWeatherRenderUplotCharts = renderAll;
}());
