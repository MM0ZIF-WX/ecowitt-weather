(function (wp) {
    'use strict';

    if (!wp || !wp.blocks || !wp.element) return;

    var el = wp.element.createElement;
    var Fragment = wp.element.Fragment || 'div';
    var i18n = wp.i18n || {};
    var __ = i18n.__ || function (text) { return text; };
    var components = wp.components || {};
    var blockEditor = wp.blockEditor || wp.editor || {};
    var InspectorControls = blockEditor.InspectorControls || components.InspectorControls;
    var PanelBody = components.PanelBody || 'div';
    var TextControl = components.TextControl;
    var TextareaControl = components.TextareaControl || TextControl;
    var SelectControl = components.SelectControl;
    var ToggleControl = components.ToggleControl || components.CheckboxControl;
    var ServerSideRender = wp.serverSideRender || wp.ServerSideRender || components.ServerSideRender;

    function option(value, label) {
        return { value: value, label: label || value };
    }

    function setKey(setAttributes, key, value) {
        var changes = {};
        changes[key] = value;
        setAttributes(changes);
    }

    function textField(label, key, value, setAttributes, placeholder, type) {
        if (!TextControl) return null;
        return el(TextControl, {
            label: label,
            type: type || 'text',
            value: value === null || typeof value === 'undefined' ? '' : value,
            placeholder: placeholder || '',
            onChange: function (nextValue) { setKey(setAttributes, key, nextValue); }
        });
    }

    function numberField(label, key, value, setAttributes, min, max, step) {
        if (!TextControl) return null;
        return el(TextControl, {
            label: label,
            type: 'number',
            value: value === null || typeof value === 'undefined' ? '' : value,
            min: min,
            max: max,
            step: step || '1',
            onChange: function (nextValue) {
                setKey(setAttributes, key, nextValue === '' ? '' : Number(nextValue));
            }
        });
    }

    function textArea(label, key, value, setAttributes, placeholder) {
        var Control = TextareaControl || TextControl;
        if (!Control) return null;
        return el(Control, {
            label: label,
            value: value || '',
            placeholder: placeholder || '',
            onChange: function (nextValue) { setKey(setAttributes, key, nextValue); }
        });
    }

    function selectField(label, key, value, choices, setAttributes) {
        if (!SelectControl) return textField(label, key, value, setAttributes);
        return el(SelectControl, {
            label: label,
            value: value || '',
            options: choices,
            onChange: function (nextValue) { setKey(setAttributes, key, nextValue); }
        });
    }

    function toggleField(label, key, checked, setAttributes, help) {
        if (!ToggleControl) return null;
        return el(ToggleControl, {
            label: label,
            checked: !!checked,
            help: help || '',
            onChange: function (nextValue) { setKey(setAttributes, key, !!nextValue); }
        });
    }

    function panel(title, children) {
        if (!InspectorControls) return null;
        return el(
            InspectorControls,
            {},
            el(
                PanelBody,
                { title: title, initialOpen: true },
                children.filter(Boolean)
            )
        );
    }

    function rendered(blockName, attributes) {
        if (ServerSideRender) {
            return el(ServerSideRender, {
                block: blockName,
                attributes: attributes
            });
        }

        return el(
            'div',
            { className: 'ecowitt-weather-block-editor ecowitt-weather-block-editor-unrendered' },
            el('strong', {}, __( 'Ecowitt Weather', 'ecowitt-weather' )),
            el('p', {}, __( 'Frontend output renders on save; install/enable WordPress ServerSideRender for editor preview.', 'ecowitt-weather' ))
        );
    }

    function editFactory(blockName, panelTitle, fields) {
        return function (props) {
            var attributes = props.attributes || {};
            var setAttributes = props.setAttributes || function () {};
            var inspectorFields = typeof fields === 'function' ? fields(attributes, setAttributes) : fields;
            return el(
                Fragment,
                {},
                panel(panelTitle, inspectorFields || []),
                rendered(blockName, attributes)
            );
        };
    }

    function register(name, settings) {
        if (wp.blocks.getBlockType && wp.blocks.getBlockType(name)) return;
        wp.blocks.registerBlockType(name, settings);
    }

    var unitSystems = [
        option('', __( 'Saved site setting', 'ecowitt-weather' )),
        option('imperial', __( 'Imperial', 'ecowitt-weather' )),
        option('metric', __( 'Metric', 'ecowitt-weather' )),
        option('nautical', __( 'Nautical', 'ecowitt-weather' ))
    ];

    var sensorKeys = [
        'outdoor.temperature',
        'outdoor.humidity',
        'outdoor.dew_point',
        'outdoor.feels_like',
        'indoor.temperature',
        'indoor.humidity',
        'pressure.relative',
        'pressure.absolute',
        'wind.wind_speed',
        'wind.wind_gust',
        'wind.wind_direction',
        'rainfall.daily',
        'solar_and_uvi.solar',
        'solar_and_uvi.uvi',
        'lightning.count',
        'lightning.distance',
        'battery.*'
    ];

    register('ecowitt-weather/sensor', {
        title: __( 'Ecowitt Sensor', 'ecowitt-weather' ),
        description: __( 'Show one Ecowitt reading.', 'ecowitt-weather' ),
        icon: 'cloud',
        category: 'widgets',
        keywords: ['ecowitt', 'sensor', 'weather'],
        attributes: {
            sensor: { type: 'string', default: 'outdoor.temperature' },
            label: { type: 'string', default: 'true' },
            unit: { type: 'string', default: 'true' },
            time: { type: 'boolean', default: false },
            precision: { type: 'number', default: 1 },
            unit_system: { type: 'string', default: '' },
            className: { type: 'string', default: '' },
            align: { type: 'string', default: '' }
        },
        supports: { html: false, align: true, className: true, customClassName: true },
        edit: editFactory('ecowitt-weather/sensor', __( 'Sensor', 'ecowitt-weather' ), function (atts, setAttributes) {
            return [
                textField(__( 'Sensor key', 'ecowitt-weather' ), 'sensor', atts.sensor, setAttributes, 'outdoor.temperature'),
                el('p', { className: 'components-form-token-field__help' }, __( 'Any Ecowitt dot key, e.g. outdoor.temperature, indoor.humidity, battery.lightning_sensor.', 'ecowitt-weather' )),
                textField(__( 'Label (true/false/custom)', 'ecowitt-weather' ), 'label', atts.label, setAttributes, 'true'),
                textField(__( 'Unit (true/false/unit)', 'ecowitt-weather' ), 'unit', atts.unit, setAttributes, 'true'),
                toggleField(__( 'Show timestamp', 'ecowitt-weather' ), 'time', atts.time, setAttributes),
                numberField(__( 'Precision', 'ecowitt-weather' ), 'precision', atts.precision, setAttributes, 0, 10, 1),
                selectField(__( 'Unit system', 'ecowitt-weather' ), 'unit_system', atts.unit_system, unitSystems, setAttributes)
            ];
        }),
        save: function () { return null; }
    });

    register('ecowitt-weather/sensor-gauge', {
        title: __( 'Ecowitt Sensor Gauge', 'ecowitt-weather' ),
        description: __( 'Scalable radial, linear, or battery gauge.', 'ecowitt-weather' ),
        icon: 'chart-bar',
        category: 'widgets',
        keywords: ['ecowitt', 'gauge', 'battery', 'dial'],
        attributes: {
            sensor: { type: 'string', default: 'outdoor.temperature' },
            type: { type: 'string', default: 'auto' },
            title: { type: 'string', default: '' },
            label: { type: 'string', default: '' },
            units: { type: 'string', default: '' },
            min: { type: 'string', default: '' },
            max: { type: 'string', default: '' },
            size: { type: 'string', default: '' },
            scale: { type: 'string', default: '' },
            width: { type: 'string', default: '' },
            height: { type: 'string', default: '' },
            orientation: { type: 'string', default: '' },
            precision: { type: 'number', default: 1 },
            value_dec: { type: 'number', default: 1 },
            bar_width: { type: 'string', default: '' },
            stale_after: { type: 'string', default: '' },
            unit_system: { type: 'string', default: '' },
            animation: { type: 'boolean', default: true },
            refresh: { type: 'string', default: '' },
            major_ticks: { type: 'string', default: '' },
            highlights: { type: 'string', default: '' },
            className: { type: 'string', default: '' },
            align: { type: 'string', default: '' }
        },
        supports: { html: false, align: true, className: true, customClassName: true },
        edit: editFactory('ecowitt-weather/sensor-gauge', __( 'Gauge', 'ecowitt-weather' ), function (atts, setAttributes) {
            return [
                textField(__( 'Sensor key', 'ecowitt-weather' ), 'sensor', atts.sensor, setAttributes, 'outdoor.temperature'),
                selectField(__( 'Gauge type', 'ecowitt-weather' ), 'type', atts.type || 'auto', [
                    option('auto', __( 'Auto', 'ecowitt-weather' )),
                    option('radial', __( 'Radial', 'ecowitt-weather' )),
                    option('linear', __( 'Linear', 'ecowitt-weather' ))
                ], setAttributes),
                textField(__( 'Title', 'ecowitt-weather' ), 'title', atts.title, setAttributes),
                textField(__( 'Unit', 'ecowitt-weather' ), 'units', atts.units, setAttributes),
                textField(__( 'Minimum (value scale, not display size)', 'ecowitt-weather' ), 'min', atts.min, setAttributes),
                textField(__( 'Maximum (value scale, not display size)', 'ecowitt-weather' ), 'max', atts.max, setAttributes),
                selectField(__( 'Display size', 'ecowitt-weather' ), 'size', atts.size || '', [
                    option('', __( 'Default', 'ecowitt-weather' )),
                    option('50%', __( '50%', 'ecowitt-weather' )),
                    option('75%', __( '75%', 'ecowitt-weather' )),
                    option('100%', __( '100%', 'ecowitt-weather' )),
                    option('150%', __( '150%', 'ecowitt-weather' )),
                    option('200%', __( '200%', 'ecowitt-weather' ))
                ], setAttributes),
                textField(__( 'Size value / percentage (e.g. 50% or pixels)', 'ecowitt-weather' ), 'size', atts.size, setAttributes, '50%'),
                textField(__( 'Scale (0.5, 50%, etc.)', 'ecowitt-weather' ), 'scale', atts.scale, setAttributes, '0.5'),
                textField(__( 'Width px', 'ecowitt-weather' ), 'width', atts.width, setAttributes),
                textField(__( 'Height px', 'ecowitt-weather' ), 'height', atts.height, setAttributes),
                selectField(__( 'Orientation', 'ecowitt-weather' ), 'orientation', atts.orientation || '', [
                    option('', __( 'Default', 'ecowitt-weather' )),
                    option('horizontal', __( 'Horizontal', 'ecowitt-weather' )),
                    option('vertical', __( 'Vertical', 'ecowitt-weather' ))
                ], setAttributes),
                numberField(__( 'Precision', 'ecowitt-weather' ), 'precision', atts.precision, setAttributes, 0, 10, 1),
                textField(__( 'Major ticks (comma separated)', 'ecowitt-weather' ), 'major_ticks', atts.major_ticks, setAttributes, '0,20,40,60,80,100'),
                textArea(__( 'Highlights JSON', 'ecowitt-weather' ), 'highlights', atts.highlights, setAttributes, '[{"from":0,"to":20,"color":"#f44336"}]'),
                selectField(__( 'Unit system', 'ecowitt-weather' ), 'unit_system', atts.unit_system || '', unitSystems, setAttributes),
                toggleField(__( 'Animation', 'ecowitt-weather' ), 'animation', atts.animation, setAttributes),
                numberField(__( 'Stale after (seconds)', 'ecowitt-weather' ), 'stale_after', atts.stale_after === '' ? '' : atts.stale_after, setAttributes, 0, '', 1),
                textField(__( 'Refresh interval (seconds)', 'ecowitt-weather' ), 'refresh', atts.refresh, setAttributes, '300')
            ];
        }),
        save: function () { return null; }
    });

    register('ecowitt-weather/all-sensors', {
        title: __( 'Ecowitt All Sensors', 'ecowitt-weather' ),
        icon: 'list-view',
        category: 'widgets',
        keywords: ['ecowitt', 'sensors', 'table', 'weather'],
        attributes: {
            group: { type: 'string', default: '' },
            search: { type: 'string', default: '' },
            label: { type: 'string', default: 'true' },
            unit: { type: 'string', default: 'true' },
            time: { type: 'boolean', default: false },
            precision: { type: 'number', default: 1 },
            unit_system: { type: 'string', default: '' },
            className: { type: 'string', default: '' },
            align: { type: 'string', default: '' }
        },
        supports: { html: false, align: true, className: true, customClassName: true },
        edit: editFactory('ecowitt-weather/all-sensors', __( 'Sensors', 'ecowitt-weather' ), function (atts, setAttributes) {
            return [
                textField(__( 'Group', 'ecowitt-weather' ), 'group', atts.group, setAttributes, 'outdoor, indoor, battery...'),
                textField(__( 'Search', 'ecowitt-weather' ), 'search', atts.search, setAttributes),
                textField(__( 'Label (true/false/custom)', 'ecowitt-weather' ), 'label', atts.label, setAttributes, 'true'),
                textField(__( 'Unit (true/false)', 'ecowitt-weather' ), 'unit', atts.unit, setAttributes, 'true'),
                toggleField(__( 'Show timestamps', 'ecowitt-weather' ), 'time', atts.time, setAttributes),
                numberField(__( 'Precision', 'ecowitt-weather' ), 'precision', atts.precision, setAttributes, 0, 10, 1),
                selectField(__( 'Unit system', 'ecowitt-weather' ), 'unit_system', atts.unit_system || '', unitSystems, setAttributes)
            ];
        }),
        save: function () { return null; }
    });

    register('ecowitt-weather/all-gauges', {
        title: __( 'Ecowitt All Gauges', 'ecowitt-weather' ),
        description: __( 'Scaled gauges for all numeric sensors; appropriate battery profiles.', 'ecowitt-weather' ),
        icon: 'chart-bar',
        category: 'widgets',
        keywords: ['ecowitt', 'gauges', 'battery', 'dials'],
        attributes: {
            group: { type: 'string', default: '' },
            search: { type: 'string', default: '' },
            type: { type: 'string', default: 'auto' },
            size: { type: 'string', default: '' },
            scale: { type: 'string', default: '' },
            width: { type: 'string', default: '' },
            height: { type: 'string', default: '' },
            orientation: { type: 'string', default: '' },
            unit_system: { type: 'string', default: '' },
            precision: { type: 'number', default: 1 },
            animation: { type: 'boolean', default: true },
            refresh: { type: 'string', default: '' },
            className: { type: 'string', default: '' },
            align: { type: 'string', default: '' }
        },
        supports: { html: false, align: true, className: true, customClassName: true },
        edit: editFactory('ecowitt-weather/all-gauges', __( 'Gauges', 'ecowitt-weather' ), function (atts, setAttributes) {
            return [
                textField(__( 'Group', 'ecowitt-weather' ), 'group', atts.group, setAttributes, 'battery'),
                textField(__( 'Search', 'ecowitt-weather' ), 'search', atts.search, setAttributes),
                selectField(__( 'Gauge type', 'ecowitt-weather' ), 'type', atts.type || 'auto', [
                    option('auto'), option('radial'), option('linear')
                ], setAttributes),
                selectField(__( 'Display size', 'ecowitt-weather' ), 'size', atts.size || '', [
                    option('', __( 'Default', 'ecowitt-weather' )),
                    option('50%', __( '50%', 'ecowitt-weather' )),
                    option('100%', __( '100%', 'ecowitt-weather' )),
                    option('150%', __( '150%', 'ecowitt-weather' ))
                ], setAttributes),
                textField(__( 'Scale (0.5 / 50%)', 'ecowitt-weather' ), 'scale', atts.scale, setAttributes, '0.5'),
                textField(__( 'Width px', 'ecowitt-weather' ), 'width', atts.width, setAttributes),
                textField(__( 'Height px', 'ecowitt-weather' ), 'height', atts.height, setAttributes),
                selectField(__( 'Orientation', 'ecowitt-weather' ), 'orientation', atts.orientation || '', [
                    option(''), option('horizontal'), option('vertical')
                ], setAttributes),
                selectField(__( 'Unit system', 'ecowitt-weather' ), 'unit_system', atts.unit_system || '', unitSystems, setAttributes),
                toggleField(__( 'Animation', 'ecowitt-weather' ), 'animation', atts.animation, setAttributes)
            ];
        }),
        save: function () { return null; }
    });

    var chartAttributes = {
        metric: { type: 'string', default: 'pressure' },
        hours: { type: 'number', default: 24 },
        width: { type: 'number', default: 640 },
        height: { type: 'number', default: 240 },
        title: { type: 'string', default: '' },
        unknown: { type: 'string', default: '' },
        source: { type: 'string', default: 'local' },
        cycle_type: { type: 'string', default: 'auto' },
        pressure_source: { type: 'string', default: 'auto' },
        pressure_unitid: { type: 'string', default: '' },
        call_back: { type: 'string', default: '' },
        className: { type: 'string', default: '' },
        align: { type: 'string', default: '' }
    };

    function chartFields(atts, setAttributes, lockedMetric) {
        return [
            lockedMetric ? null : selectField(__( 'Metric', 'ecowitt-weather' ), 'metric', atts.metric || 'pressure', [
                option('pressure', __( 'Pressure', 'ecowitt-weather' )),
                option('indoor_humidity', __( 'Indoor humidity', 'ecowitt-weather' )),
                option('lightning', __( 'Observed lightning activity', 'ecowitt-weather' )),
                option('lightning_distance', __( 'Lightning distance', 'ecowitt-weather' ))
            ], setAttributes),
            numberField(__( 'Hours', 'ecowitt-weather' ), 'hours', atts.hours, setAttributes, 1, 720, 1),
            selectField(__( 'History source', 'ecowitt-weather' ), 'source', atts.source || 'local', [
                option('local', __( 'Locally recorded scheduled checks', 'ecowitt-weather' )),
                option('ecowitt', __( 'Ecowitt device/history', 'ecowitt-weather' ))
            ], setAttributes),
            selectField(__( 'Cycle type', 'ecowitt-weather' ), 'cycle_type', atts.cycle_type || 'auto', [
                option('auto'), option('5min'), option('30min'), option('4hour'), option('1day')
            ], setAttributes),
            selectField(__( 'Pressure source', 'ecowitt-weather' ), 'pressure_source', atts.pressure_source || 'auto', [
                option('auto'), option('relative'), option('absolute')
            ], setAttributes),
            textField(__( 'Title', 'ecowitt-weather' ), 'title', atts.title, setAttributes),
            numberField(__( 'Width', 'ecowitt-weather' ), 'width', atts.width, setAttributes, 240, 1200, 1),
            numberField(__( 'Height', 'ecowitt-weather' ), 'height', atts.height, setAttributes, 140, 800, 1),
            textField(__( 'Unknown message', 'ecowitt-weather' ), 'unknown', atts.unknown, setAttributes),
            textField(__( 'Call back override', 'ecowitt-weather' ), 'call_back', atts.call_back, setAttributes, 'pressure,indoor.humidity,lightning'),
            textField(__( 'Pressure unit ID', 'ecowitt-weather' ), 'pressure_unitid', atts.pressure_unitid, setAttributes)
        ];
    }

    register('ecowitt-weather/trend-chart', {
        title: __( 'Ecowitt Trend Chart', 'ecowitt-weather' ),
        description: __( 'Pressure, humidity, lightning, local + Ecowitt history.', 'ecowitt-weather' ),
        icon: 'chart-area',
        category: 'widgets',
        keywords: ['ecowitt', 'chart', 'trend', 'history', 'lightning', 'pressure', 'humidity'],
        attributes: chartAttributes,
        supports: { html: false, align: true, className: true, customClassName: true },
        edit: editFactory('ecowitt-weather/trend-chart', __( 'Trend chart', 'ecowitt-weather' ), function (atts, setAttributes) {
            return chartFields(atts, setAttributes, false);
        }),
        save: function () { return null; }
    });

    function registerConvenienceChart(name, title, icon, keywords, lockedMetric) {
        register(name, {
            title: title,
            icon: icon,
            category: 'widgets',
            keywords: keywords,
            attributes: chartAttributes,
            supports: { html: false, align: true, className: true, customClassName: true },
            edit: editFactory(name, title, function (atts, setAttributes) {
                return chartFields(atts, setAttributes, true);
            }),
            save: function () { return null; }
        });
    }

    registerConvenienceChart('ecowitt-weather/pressure-chart', __( 'Ecowitt Pressure Chart', 'ecowitt-weather' ), 'chart-area', ['ecowitt', 'pressure', 'chart'], 'pressure');
    registerConvenienceChart('ecowitt-weather/indoor-humidity-chart', __( 'Ecowitt Indoor Humidity Chart', 'ecowitt-weather' ), 'chart-area', ['ecowitt', 'humidity', 'indoor', 'chart'], 'indoor_humidity');
    registerConvenienceChart('ecowitt-weather/lightning-chart', __( 'Ecowitt Lightning Activity Chart', 'ecowitt-weather' ), 'chart-area', ['ecowitt', 'lightning', 'storm', 'chart'], 'lightning');
    registerConvenienceChart('ecowitt-weather/lightning-distance-chart', __( 'Ecowitt Lightning Distance Chart', 'ecowitt-weather' ), 'chart-area', ['ecowitt', 'lightning', 'distance', 'chart'], 'lightning_distance');

    register('ecowitt-weather/current-conditions', {
        title: __( 'Ecowitt Current Conditions', 'ecowitt-weather' ),
        icon: 'cloud',
        category: 'widgets',
        keywords: ['ecowitt', 'weather', 'conditions'],
        attributes: {
            label: { type: 'string', default: '' },
            unknown: { type: 'string', default: '' },
            className: { type: 'string', default: '' },
            align: { type: 'string', default: '' }
        },
        supports: { html: false, align: true, className: true, customClassName: true },
        edit: editFactory('ecowitt-weather/current-conditions', __( 'Current conditions', 'ecowitt-weather' ), function (atts, setAttributes) {
            return [
                textField(__( 'Label', 'ecowitt-weather' ), 'label', atts.label, setAttributes),
                textField(__( 'Unknown message', 'ecowitt-weather' ), 'unknown', atts.unknown, setAttributes)
            ];
        }),
        save: function () { return null; }
    });

    register('ecowitt-weather/alert-banner', {
        title: __( 'Ecowitt Alert Banner', 'ecowitt-weather' ),
        icon: 'warning',
        category: 'widgets',
        keywords: ['ecowitt', 'alert', 'frost', 'lightning'],
        attributes: {
            frost: { type: 'boolean', default: true },
            lightning: { type: 'boolean', default: true },
            title: { type: 'string', default: '' },
            empty: { type: 'string', default: '' },
            className: { type: 'string', default: '' },
            align: { type: 'string', default: '' }
        },
        supports: { html: false, align: true, className: true, customClassName: true },
        edit: editFactory('ecowitt-weather/alert-banner', __( 'Alert banner', 'ecowitt-weather' ), function (atts, setAttributes) {
            return [
                toggleField(__( 'Frost warning', 'ecowitt-weather' ), 'frost', atts.frost, setAttributes),
                toggleField(__( 'Lightning warning', 'ecowitt-weather' ), 'lightning', atts.lightning, setAttributes),
                textField(__( 'Title', 'ecowitt-weather' ), 'title', atts.title, setAttributes),
                textField(__( 'Empty message', 'ecowitt-weather' ), 'empty', atts.empty, setAttributes)
            ];
        }),
        save: function () { return null; }
    });

    register('ecowitt-weather/weather-badge', {
        title: __( 'Ecowitt Weather Badge', 'ecowitt-weather' ),
        icon: 'format-image',
        category: 'widgets',
        keywords: ['ecowitt', 'badge', 'image', 'weather'],
        attributes: {
            alt: { type: 'string', default: '' },
            label: { type: 'string', default: '' },
            width: { type: 'number', default: 480 },
            height: { type: 'number', default: 150 },
            className: { type: 'string', default: '' },
            align: { type: 'string', default: '' }
        },
        supports: { html: false, align: true, className: true, customClassName: true },
        edit: editFactory('ecowitt-weather/weather-badge', __( 'Weather badge', 'ecowitt-weather' ), function (atts, setAttributes) {
            return [
                textField(__( 'Alt text', 'ecowitt-weather' ), 'alt', atts.alt, setAttributes),
                textField(__( 'Label alias for alt', 'ecowitt-weather' ), 'label', atts.label, setAttributes),
                numberField(__( 'Display width', 'ecowitt-weather' ), 'width', atts.width, setAttributes, 1, '', 1),
                numberField(__( 'Display height', 'ecowitt-weather' ), 'height', atts.height, setAttributes, 1, '', 1)
            ];
        }),
        save: function () { return null; }
    });

    register('ecowitt-weather/shortcode', {
        title: __( 'Ecowitt Shortcode', 'ecowitt-weather' ),
        icon: 'editor-code',
        category: 'widgets',
        keywords: ['ecowitt', 'shortcode', 'weather'],
        attributes: {
            shortcode: { type: 'string', default: '[ecowitt_current_conditions]' },
            className: { type: 'string', default: '' },
            align: { type: 'string', default: '' }
        },
        supports: { html: false, align: true, className: true, customClassName: true },
        edit: editFactory('ecowitt-weather/shortcode', __( 'Shortcode', 'ecowitt-weather' ), function (atts, setAttributes) {
            return [
                textArea(__( 'Ecowitt shortcode', 'ecowitt-weather' ), 'shortcode', atts.shortcode, setAttributes, '[ecowitt_current_conditions]'),
                el('p', { className: 'components-form-token-field__help' }, __( 'Only shortcodes whose tag begins with ecowitt are rendered.', 'ecowitt-weather' ))
            ];
        }),
        save: function () { return null; }
    });
}(window.wp || {}));
