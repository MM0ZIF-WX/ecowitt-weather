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

    function readingText(label, value, unit) {
        var output = String(label || 'Sensor') + ': ' + String(value);
        if (unit) output += ' ' + unit;
        return output;
    }

    function updateFallback(canvas, value, unit, title) {
        var reading = canvas.parentNode && canvas.parentNode.querySelector
            ? canvas.parentNode.querySelector('.ecowitt-gauge-reading')
            : null;

        if (reading) {
            reading.textContent = readingText(title || 'Sensor', value, unit);
            reading.setAttribute('data-ecowitt-value', String(value));
        }

        canvas.setAttribute('aria-label', readingText(title || 'Sensor', value, unit));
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
        if (value === null) return;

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

        updateFallback(canvas, value, unit || currentUnit, title);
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
