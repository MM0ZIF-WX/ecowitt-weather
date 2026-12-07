=== Ecowitt Weather ===
Author: Marcus Hazel-McGown - MM0ZIF - https://mm0zif.radio
Tags: ecowitt, weather, shortcodes, sensors, weather station
Requires at least: 5.8
Tested up to: 8.1
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Display Ecowitt.net weather station sensors. Every sensor has its own shortcode, plus an all-sensors shortcode.

== Description ==

Ecowitt Weather connects WordPress to the [Ecowitt.net](https://www.ecowitt.net) API v3 real-time endpoint.

* **Per-sensor shortcodes.** Sensors returned by Ecowitt are flattened into dot-separated keys (for example `outdoor.temperature`, `outdoor.humidity`, `wind.wind_speed`, `rainfall.daily`, `pressure.relative`, `temp_and_humidity_ch1.temperature`, `soil_ch1.soilmoisture`, `pm25_ch1.pm25`). Each sensor gets its own shortcode:

  * `outdoor.temperature` → `[ecowitt_outdoor_temperature]`
  * `outdoor.humidity` → `[ecowitt_outdoor_humidity]`
  * `indoor.temperature` → `[ecowitt_indoor_temperature]`
  * `wind.wind_speed` → `[ecowitt_wind_wind_speed]`
  * `rainfall.daily` → `[ecowitt_rainfall_daily]`
  * `temp_and_humidity_ch1.temperature` → `[ecowitt_temp_and_humidity_ch1_temperature]`

* **All sensors:** `[ecowitt_all_sensors]` renders a table of every sensor in the last/current real-time response. Alias: `[ecowitt_all]`.

* **Generic:** `[ecowitt sensor="outdoor.temperature"]`, alias `[ecowitt_sensor sensor="outdoor.temperature"]`.

Shortcode attributes:

* Single sensor: `label`, `unit`, `time`, `precision`, `class`, `unit_system`. `unit` accepts `true`/`false`. `label` accepts `true`, `false`, or custom label text. `precision` rounds numeric output. `unit_system` accepts `imperial`, `metric`, or `nautical`.
* All sensors: `group`, `search`, `label`, `unit`, `time`, `precision`, `class`, `unit_system`. `group="outdoor"`, `group="wind"`, etc. `unit_system` accepts `imperial`, `metric`, or `nautical`.

Examples:

    [ecowitt_outdoor_temperature]
    [ecowitt_outdoor_humidity precision="0"]
    [ecowitt_rainfall_daily label="Rain today"]
    [ecowitt_all_sensors group="outdoor"]
    [ecowitt sensor="pressure.relative" unit="false"]

== Canvas Gauges ==

The bundled, dependency-free **HTML Canvas Gauges v2.1.7** `RadialGauge` + `LinearGauge` library is vendored at `assets/js/gauge.min.js` (MIT license included). No separate `canvas-gauges-master` upload is needed. Styles are provided at `assets/css/ecowitt-gauges.css`. Assets are enqueued automatically when a gauge shortcode is used.

**One numeric sensor:**

    [ecowitt_gauge sensor="outdoor.temperature"]
    [ecowitt_gauge sensor="outdoor.temperature" type="radial" title="Outdoor temperature" precision="1"]
    [ecowitt_gauge sensor="wind.wind_direction" type="radial" size="360"]
    [ecowitt_gauge sensor="rainfall.daily" type="linear" min="0" max="4" units="in"]
    [ecowitt_gauge sensor="outdoor.humidity" type="linear" min="0" max="100" units="%"]

Alias: `[ecowitt_sensor_gauge sensor="..."]`.

Every known or discovered sensor also gets `[ecowitt_<sensor_key>_gauge]`; dots in `<sensor_key>` become underscores. Examples:

    [ecowitt_outdoor_temperature_gauge]
    [ecowitt_outdoor_humidity_gauge]
    [ecowitt_wind_wind_speed_gauge]
    [ecowitt_wind_wind_direction_gauge]
    [ecowitt_wind_wind_gust_gauge]
    [ecowitt_pressure_relative_gauge]
    [ecowitt_rainfall_daily_gauge]
    [ecowitt_indoor_temperature_gauge]
    [ecowitt_temp_and_humidity_ch1_temperature_gauge]

**All numeric sensors:**

    [ecowitt_all_gauges]
    [ecowitt_all_gauges group="outdoor"]
    [ecowitt_all_gauges group="wind" type="radial"]
    [ecowitt_all_gauges search="temperature" size="240"]

Only numeric readings can be gauged; text/battery-state sensors are omitted from `[ecowitt_all_gauges]`.

**Gauge + readings unit system.** The admin **Gauge Unit System** switch applies to every compatible gauge and readings table; `[ecowitt_all_gauges]`, `[ecowitt_all_sensors]`, `[ecowitt_all]`, individual `[ecowitt_gauge]` / `[ecowitt_sensor_gauge]`, `[ecowitt_sensor]`, `[ecowitt]`, generated per-sensor `_gauge`, and generated plain per-sensor shortcodes, initial rendering, and AJAX gauge refreshes all use it. Choose `imperial`, `metric`, or `nautical`. A shortcode can override the saved switch with `unit_system="metric"`, `unit_system="nautical"`, or `unit_system="imperial"`. Existing per-gauge `units`, `min`, `max`, `major_ticks`, `highlights`, etc. remain authoritative for that gauge; they are not silently rewritten by the global profile. Per-gauge `units` can request a supported output unit directly and converts the numeric reading when conversion is possible. Unknown/source-specific sensors and quantities with no supported conversion remain unchanged.

Profiles:

* **Imperial:** temperature °F; pressure inHg; wind speed in mph; rainfall in inches; rain rate in inches/hr; distance in miles; VPD inHg.
* **Metric:** temperature °C; pressure hPa; wind speed km/h; rainfall mm; rain rate mm/h; distance km; VPD kPa.
* **Nautical:** temperature °C; pressure hPa; wind speed knots; rainfall mm; rain rate mm/h; distance nautical miles; VPD kPa.

Solar irradiance remains W/m²; UVI, humidity, wind direction, battery, CO2, PM, soil, lightning counts and other sensors without a supported conversion remain unchanged. Recognised source temperature (°C/°F/K), pressure (hPa, kPa, Pa, inHg, mmHg, etc.), speed (mph, km/h, m/s, knots, etc.), rainfall (inches/mm/cm/m where applicable), rain-rate, distance, and VPD units are converted from the unit returned by Ecowitt. This unit profile applies to **Canvas Gauges and readings tables**, while honouring existing per-gauge output overrides. Explicit `units`, `min`, `max`, `major_ticks`, `highlights`, and similar shortcode attributes take precedence; if supplied, they must already be in the intended output unit. Inferred ranges, ticks, highlights, value, unit, fallback and aria output are generated together for gauges without explicit overrides.

Gauge attributes:

* `sensor` / `key` / `field`: Ecowitt dot-separated sensor key.
* `stale_after`: seconds since the **sensor’s own** last-updated timestamp before showing **Stale**, with a visible last-updated timestamp and dimmed `ecowitt-gauge-stale` state. Default: saved **Stale Data Threshold**, normally `300`. `stale_after="600"` overrides per dial; `stale_after="0"` disables checking for that dial. Sensors without a valid timestamp show **Last updated unknown**. Missing/unusable readings on refresh retain the last known value while freshness is re-evaluated. Fresh, stale, unknown-age, and disabled states are exposed through `data-ecowitt-stale-state`, `data-ecowitt-stale`, `data-ecowitt-last-updated`, and accessible text. Hiding stale readings is not required; their value remains visible. `type="radial"` or `type="linear"`; `auto` infers a sensible type.
* `title` or `label`; `units`; explicit `min`, `max`; `value` is read from Ecowitt.
* `precision`; numeric display precision passed to Canvas Gauges.
* `width`, `height`, `size`; `orientation="horizontal"` for horizontal linear gauges.
* `class`.
* `animation="true|false"`, `animation_duration`.
* `refresh`: polling interval in seconds; default `300`, `refresh="0"` disables updates; positive values below `30` are raised to `30`. Cached Ecowitt readings refresh according to plugin cache duration.
* `highlights`: JSON, e.g. `highlights='[{"from":0,"to":50,"color":"#4caf50"},{"from":50,"to":100,"color":"#f44336"}]'`.
* `major_ticks`: comma-separated ticks. Numeric entries are converted to numbers.
* `needle_type="arrow|line"`, `bar_width`, `border_radius`, `color_plate`, `color_numbers`.
* `group`, `search`, `size`, `class`, etc. on `[ecowitt_all_gauges]`.

**Sensible inferred mappings.** Unless overridden, temperature uses a locale-appropriate numeric range based on reported `°C`/`°F`, title comes from sensor key, units come from Ecowitt, humidity/soil moisture use `0–100`, `wind.wind_direction` uses `0–360` compass ticks and `ticksAngle=360`, `wind.wind_speed` / `wind.wind_gust` use speed-appropriate scales, pressure uses reported pressure-unit ranges, rainfall uses `LinearGauge`, `solar_and_uvi.uvi` uses `0–11`, `solar_and_uvi.solar` uses `LinearGauge`, CO2 uses `0–2000 ppm`, and PM sensors use suitable scales. Out-of-range current readings expand inferred maxima; explicit `min` / `max` always win.

Initial server rendering includes value/unit fallback text. Browser JavaScript initializes `RadialGauge` or `LinearGauge`, applies value, unit, title, range, ticks, highlights, progress and animation options, updates readings through read-only WordPress AJAX, and silently leaves the last good gauge value in place if refresh fails. No Ecowitt keys are sent to browser JavaScript.

== Configuration ==

1. Register/login at ecowitt.net.
2. Open **Private Center** and create an **Application Key** and **API Key**.
3. Find your weather station **MAC address** (e.g. `FF:FF:FF:FF:FF:FF`). Some devices use **IMEI** instead. At least one of MAC or IMEI is required.
4. In WordPress, open **Ecowitt Weather** in the admin menu.
5. Enter **Application Key**, **API Key**, **Device MAC Address** (or **Device IMEI**), **Latitude (Lat)**, **Longitude (Lon)**.
   * Latitude must be between -90 and 90. Longitude must be between -180 and 180.
   * Latitude/longitude are saved for weather purposes later; current Ecowitt real-time reading retrieval does not require them.
6. **Save Settings**, then press **Test Connection & Fetch Latest Records**.

The test button requests `https://api.ecowitt.net/api/v3/device/real_time` with `call_back=all`, displays the **raw response**, shows every returned sensor, lists value/unit/timestamp, and lists the per-sensor shortcode for each sensor. It returns the last set of records returned by Ecowitt.

== API details ==

* Required identification: `application_key`, `api_key`, plus `mac` or `imei`.
* Ecowitt returns `{code, msg, time, data}`; sensor leaves contain `value`, `unit`, `time`. `code = 0` means success. Common errors include 40010 illegal application key, 40011 illegal API key, 40012 illegal MAC/IMEI, 40017 missing application key, 40018 missing API key, 40019 missing MAC/IMEI.
* Real-time readings are requested in one call and cached briefly (default 300 seconds) to respect Ecowitt rate limits. The test button forces a fresh request.
* Optional unit ids can be injected with the `ecowitt_weather_real_time_query` filter (`temp_unitid`, `pressure_unitid`, `wind_speed_unitid`, `rainfall_unitid`, `solar_irradiance_unitid`, `capacity_unitid`).
* Ecowitt also offers `device/list`, `device/callbacks`, `device/info`, and `device/history`; this plugin's shortcodes use `device/real_time`. `Ecowitt_Weather_API::get_device_list()`, `Ecowitt_Weather_API::get_available_callbacks()`, `Ecowitt_Weather_API::get_location()` are available for later weather features.

== Privacy ==

API keys are stored in WordPress options. They are never rendered into shortcode output or included in request URLs shown to readers. Output is escaped. On uninstall, plugin settings and caches are removed.

== Installation ==

Upload this folder to `wp-content/plugins/ecowitt-weather` and activate **Ecowitt Weather** in WordPress.

== Frequently Asked Questions ==

= Which shortcode shows every sensor? =

`[ecowitt_all_sensors]`.

= What is a sensor key? =

A dot-separated path in Ecowitt's `data` response, e.g. `outdoor.temperature`. The per-sensor shortcode replaces dots with underscores and prefixes `ecowitt_`, e.g. `[ecowitt_outdoor_temperature]`. The admin page lists discovered sensors after a test.

= Why does a sensor shortcode say sensor not found? =

The sensor was not returned by Ecowitt for your device, or the key name differs. Run **Test Connection & Fetch Latest Records** and check the discovered sensor list.

= Are latitude and longitude sent to Ecowitt? =

Not for current real-time retrieval. They are saved for weather purposes later.

== Changelog ==

= 1.2.0 =
* Adds a single **Gauge Unit System** switch: Imperial, Metric, Nautical. Converts compatible gauge values, units, inferred scales, initial output, and AJAX refreshes while leaving unsupported sensors and explicit per-gauge overrides alone.
* Extends `unit_system` conversion and per-shortcode overrides to plain readings tables and readings shortcodes, with saved-profile defaults.
* Rounds canvas text, caption/fallback, accessible, and aria readings to match each gauge’s `valueDec` / `precision`; temperature defaults to one decimal and pressure to two.
* Adds per-dial and global stale-data detection: last-updated timestamps, configurable `stale_after`, Stale / Age unknown states, dimmed styling, accessible text, and AJAX re-evaluation.

= 1.1.0 =
Canvas Gauges v2.1.7 integration: `[ecowitt_gauge]`, per-sensor `_gauge` shortcodes, `[ecowitt_all_gauges]`, radial/linear inference, sensor-specific ranges/units/highlights, automatic assets, live read-only refresh, responsive CSS, accessible value fallbacks.

= 1.0.0 =
Initial release: Ecowitt API v3 settings, test button, per-sensor shortcodes, all-sensors shortcode, cached real-time data, latitude/longitude, MAC/IMEI, application key/API key.

== Upgrade Notice ==

= 1.2.0 =
Adds a global gauge unit-system switch. Existing per-gauge output and range overrides still take precedence; Imperial remains the default.

= 1.1.0 =
Adds optional canvas gauge shortcodes; existing value shortcodes are unchanged.

= 1.0.0 =
Initial release.
