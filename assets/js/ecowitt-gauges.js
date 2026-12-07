(function () {
    'use strict';

    function readConfig(canvas) {
        var raw = canvas.getAttribute('data-ecowitt-gauge');
        if (!raw) return null;
        try {
            return JSON.parse(raw);
        } catch (e) {
            return null;
        }
    }

    function toNumber(value) {
        var number = parseFloat(value);
        return isFinite(number) ? number : null;
    }

    function hasOwn(object, key) {
        return Object.prototype.hasOwnProperty.call(object || {}, key);
    }

    function findSensor(sensors, key) {
        if (!sensors || !key || !hasOwn(sensors, key)) return null;
        return sensors[key];
    }

    function sensorValue(sensor) {
        if (!sensor) return null;
        return toNumber(sensor.value);
    }

    function sensorUnit(sensor) {
        return sensor && sensor.unit ? String(sensor.unit) : '';
    }

    function readingDecimals(instance) {
        var options = (instance && instance.config && instance.config.options) || {};
        var decimals = toNumber(options.valueDec);
        if (decimals === null) decimals = 1;
        return Math.max(0, Math.min(10, Math.floor(decimals)));
    }

    function formatReadingNumber(value, decimals) {
        var number = toNumber(value);
        if (number === null) return String(value || '');
        return number.toFixed(Math.max(0, Math.min(10, Math.floor(decimals))));
    }

    function readingText(label, value, unit, decimals) {
        var output = String(label || 'Sensor') + ': ' + formatReadingNumber(value, decimals === undefined ? 1 : decimals);
        if (unit) output += ' ' + unit;
        return output;
    }

    function sensorTimestamp(sensor) {
        if (!sensor || sensor.time === null || typeof sensor.time === 'undefined') return null;
        var raw = sensor.time;
        if (typeof raw === 'string') raw = raw.trim();
        if (raw === '' || raw === '-') return null;

        var numeric = Number(raw);
        if (isFinite(numeric) && numeric > 0) {
            if (numeric > 9999999999) numeric = numeric / 1000;
            return Math.floor(numeric);
        }

        var parsed = Date.parse(String(raw));
        if (isFinite(parsed) && parsed > 0) return Math.floor(parsed / 1000);
        return null;
    }

    function formatTimestamp(timestamp) {
        if (timestamp === null) return 'unknown';
        var date = new Date(timestamp * 1000);
        if (!isFinite(date.getTime())) return 'unknown';
        return date.toLocaleString();
    }

    function freshnessState(instance, sensor) {
        var config = instance.config || {};
        var staleAfter = toNumber(config.stale_after);
        if (staleAfter === null || staleAfter < 0) staleAfter = 300;
        staleAfter = Math.floor(staleAfter);
        if (staleAfter === 0) return 'disabled';

        var timestamp = sensorTimestamp(sensor);
        if (timestamp === null) return 'unknown';
        if ((Math.floor(Date.now() / 1000) - timestamp) > staleAfter) return 'stale';
        return 'fresh';
    }

    function freshnessMessage(instance, sensor) {
        var state = freshnessState(instance, sensor);
        var timestamp = sensorTimestamp(sensor);
        var updated = timestamp === null ? 'unknown' : formatTimestamp(timestamp);
        if (state === 'stale') return 'Stale · Last updated ' + updated;
        if (state === 'unknown') return 'Last updated unknown';
        return 'Last updated ' + updated;
    }

    function updateFreshness(instance, sensor, title, value, unit) {
        var canvas = instance.canvasElement;
        var wrapper = canvas.parentNode;
        if (!wrapper) return;

        var state = freshnessState(instance, sensor);
        var timestamp = sensorTimestamp(sensor);
        var message = freshnessMessage(instance, sensor);

        wrapper.classList.remove('ecowitt-gauge-stale');
        wrapper.classList.remove('ecowitt-gauge-age-unknown');
        wrapper.classList.remove('ecowitt-gauge-freshness-disabled');
        if (state === 'stale') wrapper.classList.add('ecowitt-gauge-stale');
        else if (state === 'unknown') wrapper.classList.add('ecowitt-gauge-age-unknown');
        else if (state === 'disabled') wrapper.classList.add('ecowitt-gauge-freshness-disabled');

        wrapper.setAttribute('data-ecowitt-stale', state === 'stale' ? 'true' : 'false');
        wrapper.setAttribute('data-ecowitt-stale-state', state);
        wrapper.setAttribute('data-ecowitt-last-updated', timestamp === null ? '' : String(timestamp));

        var meta = wrapper.querySelector ? wrapper.querySelector('.ecowitt-gauge-freshness') : null;
        if (meta) {
            meta.classList.remove('ecowitt-gauge-stale-badge');
            meta.classList.remove('ecowitt-gauge-age-unknown');
            if (state === 'stale') meta.classList.add('ecowitt-gauge-stale-badge');
            else if (state === 'unknown') meta.classList.add('ecowitt-gauge-age-unknown');
            meta.textContent = message;
        }

        var label = readingText(title || 'Sensor', value, unit, readingDecimals(instance));
        if (state === 'stale') label += ' Stale';
        label += ' ' + message;
        canvas.setAttribute('aria-label', label);
    }

    function updateFallback(canvas, value, unit, title, decimals) {
        var reading = canvas.parentNode && canvas.parentNode.querySelector
            ? canvas.parentNode.querySelector('.ecowitt-gauge-reading')
            : null;

        if (reading) {
            reading.textContent = readingText(title || 'Sensor', value, unit, decimals);
            reading.setAttribute('data-ecowitt-value', String(value));
        }

        canvas.setAttribute('aria-label', readingText(title || 'Sensor', value, unit, decimals));
    }

    function createGauge(canvas, config) {
        var options = (config && config.options) || {};
        var GaugeType;

        if (config.type === 'linear') {
            GaugeType = window.LinearGauge;
        } else {
            GaugeType = window.RadialGauge;
        }

        if (!GaugeType) {
            throw new Error('Canvas Gauges library was not loaded.');
        }

        options.renderTo = canvas;
        var gauge = new GaugeType(options);
        gauge.draw();
        return gauge;
    }

    function updateGauge(instance, sensors) {
        var canvas = instance.canvasElement;
        var config = instance.config;
        var sensor = findSensor(sensors, config.sensor);
        var value = sensorValue(sensor);
        if (value === null) {
            // Keep the last known reading, but re-evaluate whether it is still current.
            var wrapper = canvas.parentNode;
            var currentValue = toNumber(instance.gauge.options && instance.gauge.options.value);
            var currentUnit = instance.gauge.options && instance.gauge.options.units ? String(instance.gauge.options.units) : '';
            var currentTitle = instance.gauge.options && instance.gauge.options.title ? String(instance.gauge.options.title) : '';
            var freshnessSource = sensor || {};
            if (sensorTimestamp(freshnessSource) === null && wrapper) {
                var previousTimestamp = Number(wrapper.getAttribute('data-ecowitt-last-updated')) || 0;
                if (previousTimestamp > 0) freshnessSource = { time: previousTimestamp };
            }
            updateFreshness(instance, freshnessSource, currentTitle, currentValue === null ? '' : currentValue, currentUnit);
            return;
        }

        try {
            instance.gauge.value = value;
        } catch (e) {
            return;
        }

        var unit = sensorUnit(sensor);
        var currentUnit = instance.gauge.options && instance.gauge.options.units
            ? String(instance.gauge.options.units)
            : '';
        var title = instance.gauge.options && instance.gauge.options.title
            ? String(instance.gauge.options.title)
            : '';

        if (unit && unit !== currentUnit && !instance.config.unit_override && instance.gauge.update) {
            try {
                instance.gauge.update({ units: unit });
            } catch (e) {
                // Value update has already been applied.
            }
        }

        updateFallback(canvas, value, unit || currentUnit, title, readingDecimals(instance));
        updateFreshness(instance, sensor, title, value, unit || currentUnit);
    }

    function requestSensors(instance) {
        var settings = window.ecowittWeatherGauges || {};
        var ajaxUrl = settings.ajaxUrl || '';

        if (!ajaxUrl || !window.fetch) {
            return Promise.resolve({ sensors: {} });
        }

        var config = (instance && instance.config) || {};
        var query = 'action=ecowitt_weather_sensors';
        query += '&sensor=' + encodeURIComponent(config.sensor || '');
        query += '&unit_system=' + encodeURIComponent(config.unit_system || '');
        query += '&units=' + encodeURIComponent(config.requested_unit || '');

        var separator = ajaxUrl.indexOf('?') === -1 ? '?' : '&';
        return window.fetch(ajaxUrl + separator + query, {
            credentials: 'same-origin'
        }).then(function (response) {
            if (!response.ok) throw new Error('Sensor refresh failed.');
            return response.json();
        }).then(function (payload) {
            if (!payload || !payload.success || !payload.data) return { sensors: {} };
            return payload.data;
        }).catch(function () {
            return { sensors: {} };
        });
    }

    function refreshInstance(instance) {
        requestSensors(instance).then(function (data) {
            updateGauge(instance, data.sensors || {});
        });
    }

    function start() {
        var canvases = document.querySelectorAll('canvas[data-ecowitt-gauge]');
        var instances = [];
        var i;

        for (i = 0; i < canvases.length; i++) {
            var canvas = canvases[i];
            if (canvas.ecowittGaugeInitialized) continue;
            canvas.ecowittGaugeInitialized = true;

            var config = readConfig(canvas);
            if (!config) continue;

            try {
                var instance = {
                    canvasElement: canvas,
                    config: config,
                    gauge: createGauge(canvas, config)
                };
                instances.push(instance);

                if (config.refresh && config.refresh > 0) {
                    var milliseconds = Number(config.refresh) * 1000;
                    window.setInterval(function (capturedInstance) {
                        return function () {
                            refreshInstance(capturedInstance);
                        };
                    }(instance), milliseconds);
                }
            } catch (e) {
                canvas.className += ' ecowitt-gauge-unavailable';
                if (window.console && window.console.error) {
                    window.console.error(e);
                }
            }
        }

        return instances;
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, false);
    } else {
        start();
    }
}());
