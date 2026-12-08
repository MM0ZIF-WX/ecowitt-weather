=== Ecowitt Weather ===
Author: Marcus Hazel-McGown - MM0ZIF - https://mm0zif.radio
Tags: ecowitt, weather, shortcodes, sensors, weather station
Requires at least: 5.8
Tested up to: 8.1
Requires PHP: 7.4
Stable tag: 1.2.8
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

== Email Alerts ==

Configure alerts on **Ecowitt Weather → Email Alerts**, with sections **Administrator Email Alerts**, **Subscriber Weather Alerts**, and **Subscriber Email Template**. The separate **Email Alerts** page is registered under the existing Ecowitt Weather menu; core API connection settings remain on the main **Ecowitt Weather** page. Save your Ecowitt API connection first.

Alerts are checked on WordPress scheduling. The **Check Interval** can be set from 60 to 3600 seconds (default 300). For reliable timing, run WP-Cron from your server scheduler instead of relying on website visits; the alert checks themselves do not require a reader to view a page. Checks request fresh Ecowitt readings. Temperatures, pressure, wind, and distance are evaluated in Celsius, hPa, km/h, and km respectively, regardless of the gauge display unit profile.

=== Administrator-only: Battery Low Levels ===

When **Battery Low Levels** is enabled, the WordPress administrator email receives a message for each `battery.*` sensor that enters a low condition. This administrator alert is not sent to subscriber recipients. Per-sensor latches prevent repeated messages while that sensor remains low; a sensor must return to normal before it can trigger again. Unknown readings do not incorrectly clear an active alert.

Supported Ecowitt encodings are read per sensor where documented: binary `0` normal / `1` low; pentastep `0` almost depleted, `1` battery 1–20%, `2`–`5` progressively fuller; percentage readings; and voltage readings in volts. **Battery Low Percentage** and **Battery Low Voltage** set the relevant thresholds. Voltage “low” depends on sensor hardware; check the manufacturer’s full/empty voltage. Unknown encodings are left unknown rather than guessed.

=== Subscriber recipients ===

When **Enable Subscriber Alerts** is enabled, messages go to addresses listed in **Subscriber Recipients**, one per line (commas and semicolons are also accepted). Invalid addresses are discarded. Optionally, **Include WordPress Subscribers** adds users in WordPress’s `subscriber` role. Recipients can be added with the `ecowitt_weather_subscriber_recipients` filter. The administrator-only Battery Low Levels alert is not included. Selections under **Subscriber Alert Types** apply to all included recipients; individual WordPress-subscriber users can opt out on their WordPress profile. Per-alert choices for individual users are not added.

=== Subscriber alerts ===

* **Frost warning.** Outdoor temperature at `outdoor.temperature` is at or below **Frost Threshold** in °C. Default **2 °C**. It clears when a readable outdoor temperature is above the threshold.
* **Lightning nearby.** Real Ecowitt `lightning.count` + `lightning.distance` data, not a forecast. Trigger when observed strike count increases with distance at or within **X km** (`lightning_distance_km`) in **Y minutes** (`lightning_window_minutes`). The saved settings are **Lightning Distance X (km)** and **Lightning Window Y (minutes)**. Observed event timing starts when this plugin first sees a count increase; intermediate readings that occur between checks cannot be reconstructed. Ecowitt reports a daily strike counter; count resets/rollovers and unknown readings are not treated as strikes.
* **Pressure dropping fast.** Uses `pressure.relative`, or `pressure.absolute` when relative pressure is unavailable. Converts supported pressure units to hPa. Trigger when pressure has fallen by at least **Pressure Drop (hPa)** over **Pressure Trend Window (minutes)**. The trend compares current pressure with the nearest earlier reading at least that old. The event clears when a readable trend no longer meets the drop threshold; it does not require pressure to recover to its former level.
* **Fog likely (risk, not detection).** A single station cannot confirm fog. The heuristic requires outdoor temperature within **Fog Temperature Margin** (default **1 °C**) of `outdoor.dew_point`, relative humidity at or above **Fog Humidity Minimum** (default **95%**; “near 100%” can be set explicitly), and current `wind.wind_speed` at or below **Fog Calm Wind Maximum** (default **5 km/h**). All readings are required. It clears when any readable condition no longer meets its threshold. Emails call this **fog likely**, not fog detected.
* **Extreme heat.** Outdoor temperature at or above **Extreme Heat Threshold** in °C. Clears when readable outdoor temperature falls back below the threshold. The default **30 °C** is a starting point, not a local recommendation.

=== “Only once, until it has passed” ===

Every subscriber alert and every per-sensor administrator battery alert is **edge-triggered**. When conditions become true, one template message is sent for that contiguous event. Further checks while conditions remain true do not send more. No repeated reminders are sent. The latch resets only when conditions are clearly false/evaluated as passed; missing sensors, conversion failures, unusable readings, API errors, and unknown readings leave it unchanged rather than resetting it. Once conditions clearly clear, the same event can trigger and email again if it returns. A short-lived lock prevents overlapping checks.

If WordPress `wp_mail()` returns `false`, sending is retried on later checks while the event remains active. Once `wp_mail()` returns `true`, the event is marked notified; `true` means WordPress accepted the message for sending, not proof of final inbox delivery. Mail transport, spam filtering, and mail-server delivery remain outside this plugin.

=== Subscriber template ===

The shared plain-text **Email Subject** and **Email Body** templates are used for Frost, Lightning, Pressure Dropping Fast, Fog-likely, and Extreme Heat. Use `{placeholders}` (or `{{placeholders}}`). Common placeholders:

* `{alert_name}`, `{alert_type}`, `{message}`, `{details}`
* `{current_value}`, `{unit}`, `{threshold}`, `{triggered_at}`
* `{site_name}`, `{site_url}`, `{admin_url}`
* `{sensor_key}`, `{source_value}`, `{source_unit}`
* `{temperature_c}` (Frost, Fog-likely, Extreme Heat; Fog-likely `temperature_c`, `dew_point_c`, `humidity`, `wind_speed_kmh`, `temperature_dewpoint_delta_c`)
* Lightning: `{lightning_distance_km}`, `{lightning_count}`, `{lightning_window_minutes}`, `{lightning_distance_threshold_km}`, `{latest_event_at}`
* Pressure: `{pressure_drop}`, `{pressure_drop_hpa}`, `{pressure_baseline}`, `{pressure_drop_rate_per_hour}`, `{baseline_at}`, `{pressure_drop_minutes}`, `{pressure_drop_threshold_hpa}`

Unknown placeholders are left blank only when passed as empty values; unrelated literal `{text}` is left as written. Email bodies are plain text. Developers can adjust subject, body, headers, recipients, or final mail with `ecowitt_weather_alert_email_subject`, `ecowitt_weather_alert_email_body`, `ecowitt_weather_alert_email_headers`, `ecowitt_weather_alert_email_recipients`, and `ecowitt_weather_alert_mail_result`. Condition-specific integrations can use `ecowitt_weather_battery_low`, `ecowitt_weather_alert_settings`, and `ecowitt_weather_alert_check_interval`.

== More readings, forecasts, and presentation ==

All shortcodes below render escaped output. Missing readings are reported as unknown/unavailable; no missing value is converted into invented weather data. Unit conversion uses Ecowitt readings already returned by the plugin. Additional shortcodes do not require a separate API request unless normal cached real-time data must be refreshed.

=== Pressure trend + classic Zambretti ===

* **`[ecowitt_pressure_trend]`.** Returns `rising`, `falling`, or `steady` over **3 hours**. Current pressure is compared with the nearest earlier reading at least `window_minutes="180"` old. The default `steady_threshold="0.3"` hPa over 3 hours corresponds to the classic `+/-0.1 hPa/hour` Zambretti trend boundary. `show_change="true"` appends the measured change in hPa.
* **`[ecowitt_zambretti]`.** One-line classic Zambretti forecast, for example **Fair, becoming less settled**. `[ecowitt_forecast]` is an alias. Output begins only when enough real pressure history has accumulated; it reports unknown rather than guessing. Optional `label="..."` prefixes text.
* Pressure history comes from scheduled checks. Pressure is read from `pressure.relative`, or `pressure.absolute` when relative is unavailable; supported source units are converted to hPa. Current pressure, 3-hour pressure change, wind direction (when readable; wind speed `>= 0.3 m/s` enables its classic minor adjustment), season, and northern/southern hemisphere from saved latitude are used. Northern hemisphere is assumed only when latitude is unavailable.
* The Zambretti wording used here follows the classic `pywws`/Negretti & Zambra letter tables; **D** is rendered “Fair, becoming less settled.” It is a short-range local forecast, not an official warning or guarantee. Check current conditions and official forecasts for decisions where weather matters. Save enough checks / run WP-Cron to accumulate 3 hours; `[ecowitt_pressure_trend]` can show unknown meanwhile.

=== Wind: Beaufort + compass ===

* **`[ecowitt_beaufort]`.** Outputs **`NW, force 4`** (for example). Sixteen-point compass direction + Beaufort force 0–12 are calculated from `wind.wind_direction` and `wind.wind_speed`. Source speed units are converted to metres per second. `show_name="true"` appends the Beaufort name (Calm, Light air, Light breeze, Moderate breeze, Gale, etc.). `label="..."` prefixes text. Attributes `sensor`, `direction`, `unknown`.
* **`[ecowitt_compass_point]`.** Outputs `N`, `NNE`, `NE`, `ENE`, `E`, `ESE`, `SE`, `SSE`, `S`, `SSW`, `SW`, `WSW`, `W`, `WNW`, `NW`, `NNW`. Optional `sensor="wind.wind_direction"`. This improves readability; it does not improve sensor accuracy.

=== Cloud base estimate ===

* **`[ecowitt_cloud_base precision="0"]`.** Estimated cloud base in metres using **125 × (outdoor temperature °C − dew-point °C)**. Source temperatures in supported units are converted to Celsius. Temperature/dew-point spread is clamped at zero so saturated or dew-point-exceeding readings show `0 m`, not a negative height. `precision="0..3"`.
* This is a rough estimate, not measured cloud height; humidity profiles, fog, precipitation, mixing, and local terrain matter. It requires `outdoor.temperature` + `outdoor.dew_point`.

=== Sunrise, sunset, day length, solar noon ===

* **`[ecowitt_sunrise]`.** Local sunrise time.
* **`[ecowitt_sunset]`.** Local sunset time.
* **`[ecowitt_day_length]`.** Length of daylight as `Hh Mm`.
* **`[ecowitt_solar_noon]`.** Solar noon; this implementation uses the midpoint between sunrise and sunset.
* **`[ecowitt_sun]`.** Combined sunrise, sunset, day length, solar noon sentence.
* Uses **saved latitude + longitude**. Times use the **WordPress site timezone**. `format="H:i"` controls time formatting for sunrise/sunset/solar noon (and `[ecowitt_sun]`). `date="YYYY-MM-DD"` calculates another local calendar date; empty means today. `[ecowitt_day_length]` accepts `date`. Unknown output explains missing location/date or no sunrise/sunset (for example midnight sun, polar night, or calculation unavailable).
* Civil sunrise/sunset use standard atmospheric refraction + horizon zenith. Times are calculated locally; no external service or API key is used.

=== UV advice ===

* **`[ecowitt_uv_advice]`.** General sun-protection guidance from `solar_and_uvi.uvi`; optional `sensor`, `label`.
* Bands: **UVI <3 low**; **3–5 moderate**; **6–7 high**; **8–10 very high**; **11+ extreme**. Advice includes sunscreen/protective clothing, shade, avoiding midday sun, and reapplying sunscreen as appropriate. Invalid/negative/missing UVI is unknown.
* Boundaries are practical public-information guidance, not medical advice. Individuals with sensitive skin, medication, eyesight needs, or particular medical conditions should seek appropriate professional guidance.

=== Soil moisture guidance ===

* **`[ecowitt_soil_moisture_advice sensor="soil_ch1.soilmoisture"]`.** Optional `label`.
* Rough gardening bands: **<20% dry, consider watering**; **20–39% drying/check**; **40–59% adequate/improving**; **60–79% moist**; **80%+ wet/avoid watering, check drainage**. Check soil and plant needs first. Requirements vary by soil, crop, container, recent rain, weather, and plant stage. Invalid readings are unknown. Any Ecowitt `soil_ch*.soilmoisture` key can be selected if your station provides it.

=== VPD guidance for greenhouse growers ===

* **`[ecowitt_vpd_advice sensor="outdoor.vpd"]`.** Optional `label`.
* Source supported VPD units are converted to **kPa**. Rough bands: **<0.4 low VPD / fungal risk**; **0.4–0.8 slightly low**; **0.8–1.2 favorable**; **1.2–1.5 slightly high**; **>1.5 high**. Advice concerns ventilation/drying, humidity, irrigation, cooling, and leaf temperature.
* Adjust for crop, growth stage, airflow, temperature, humidity, substrate, and target VPD. Choose an appropriate `sensor` if your VPD reading is on another channel. Not a replacement for crop-specific greenhouse controls.

=== Indoor mould risk ===

* **`[ecowitt_indoor_mould_risk sustained_minutes="360" threshold="60" show_current="true"]`.**
* Flags **Indoor mould risk** when readable `indoor.humidity` has remained **strictly above `threshold`%**, default **60%**, for `sustained_minutes`, default **360 minutes**, with scheduled readings covering the whole period and no reading at/below the threshold in that period. Reports `monitoring`, `clear`, or `unknown` otherwise. Current humidity is shown when `show_current="true"`.
* Requires scheduled checks and retained history; output cannot infer conditions before recording started. Missing invalid samples are not treated as proof of clear conditions. Humidity alone cannot confirm mould; temperature, condensation, ventilation, and surface dampness also matter. Keeping indoor humidity lower (often around 50%, appropriate for people as well as buildings) reduces risk, but plant/crop humidity needs vary.

=== Current conditions sentence ===

* **`[ecowitt_current_conditions]`.** A short homepage sentence. Example output shape:

  `10.7 °C, NW breeze, pressure rising, rain easing`

* Components are included only when readings support them; nothing is invented. Temperature is shown in Celsius. Wind shows compass + `breeze`, or `calm`; pressure shows `pressure rising/falling/steady`; rain shows `rain`, `no rain`, or `rain easing`. **Rain easing** here means no current rain plus accumulated daily rain, not a measured proof of a recently ended shower. Pressure output requires 3-hour history. Optional `label`, `unknown`.

=== Public alert banner ===

* **`[ecowitt_alert_banner]`.** Public-page version of Frost + Lightning.
* **Frost warning** uses `outdoor.temperature <= Frost Threshold`. **Lightning nearby** uses observed strikes within `Lightning Distance X (km)` in `Lightning Window Y (minutes)`. Both use saved settings from **Subscriber Weather Alerts**; this banner is independent of whether subscriber emails are enabled. Lightning requires scheduled checks and an observed count increase; unknown readings do not invent warnings.
* `frost="true|false"`, `lightning="true|false"`, `class`, `title`, `empty`. Empty output is shown only if `empty="..."`; otherwise nothing renders when clear. No email latch is consumed or reset by displaying this banner.
* `[ecowitt_alert_banner empty="No frost or lightning warnings"]`, `[ecowitt_alert_banner frost="true" lightning="false"]`.

=== Trend charts (local or Ecowitt history; SVG + bundled uPlot) ===

* **`[ecowitt_trend_chart metric="pressure" hours="24" source="ecowitt" cycle_type="5min" width="640" height="240"]`.** Accessible inline SVG sparkline/line chart with title, range, latest value, timestamps, accessible summary, responsive `max-width`, and optional `title`, `class`, `unknown`. Bundled **uPlot 1.6.32** (MIT) automatically upgrades it to interactive output.
* **`metric="pressure"`.** Recorded pressure in hPa. With local history, relative/absolute pressure is normalized by scheduled checks. With Ecowitt history, `pressure.relative` / `pressure.absolute` source units are converted.
* **`metric="indoor_humidity"`.** Recorded indoor humidity percentage. Aliases `humidity`, `mould`, `mold`.
* **`metric="lightning"` / `metric="lightning_activity"`.** Observed count increases per hourly bucket. `count_delta` contributes multiple reported strikes when available; otherwise each observed count increase contributes one. This chart does not invent unobserved strikes. `metric="lightning_count"` alias.
* **`metric="lightning_distance"`.** Event-distance time series of observed lightning-event distances in km; events without readable distance are omitted. `metric="lightning_distance_km"` alias.
* Convenience shortcodes: **`[ecowitt_pressure_chart]`**, **`[ecowitt_lightning_chart]`**, **`[ecowitt_lightning_distance_chart]`**, **`[ecowitt_indoor_humidity_chart]`**. All accept `hours`, `width`, `height`, `title`, `class`, `unknown`, plus the history attributes below.
* **Available local history.** `source="local"` (default) uses scheduled checks. Pressure history is retained for at least 24 hours; observed lightning events are retained up to 24 hours; indoor humidity is retained for up to 24 hours. Requested `hours` can be 1–720, but only samples actually recorded are shown. Charts render “Not enough recorded...” rather than padded/fabricated values. Unknown or insufficiently recorded readings are not converted to zero.
* **Ecowitt history source.** `source="ecowitt"` (aliases `api`, `history`, `cloud`) retrieves real Ecowitt `device/history` data for `pressure`, `indoor_humidity`, `lightning`, and `lightning_distance`. It requests `pressure`, `indoor.humidity`, or `lightning`; `call_back="..."` can override the field/group. `start_date`, `end_date`, `application_key`, `api_key`, `mac`/`imei`, and `call_back` are supplied internally. Required Ecowitt account keys, device identifier, station retention, and station support still apply. No readings are padded or invented; `"-"`, null, invalid, missing, unknown, `data: []`, insufficient, or out-of-range readings remain omitted. API, HTTP, JSON, and Ecowitt errors are shown honestly when no chart can be rendered.
  * `hours` sets both requested Ecowitt range and output filtering; `cycle_type="auto"` (default), `5min`, `30min`, `4hour`, or `1day` is forwarded. `cycle_type="5min"` is suitable for a 24-hour `hours="24"` chart when station retention permits. Available `cycle_type` values can depend on range/station. `hours="24"` cannot recover readings Ecowitt never recorded.
  * Pressure uses `pressure.relative`, falling back to `pressure.absolute`, in `hPa`. `pressure_source="relative"`, `pressure_source="absolute"`, or `pressure_source="auto"` selects source. `pressure_unitid` can request a supported Ecowitt unit ID; returned source `unit` values are converted. Pressure history remains distinct between relative and absolute.
  * `indoor.humidity` percentage readings are read from Ecowitt; integer or numeric valid values in `0–100` are accepted, invalid values omitted.
  * Lightning uses Ecowitt `lightning.count`, a **running daily counter**, plus readable `lightning.distance`. Positive count increases are recorded as observed `count_delta`; count reset/rollover, lower count, unchanged count, unknown readings, and count-only readings create no new inference. Count increases and distance must not be treated as invented per-strike data. `lightning_distance` includes only observed count-increase events with readable numeric distance; output distance is km and returned `unit` (e.g. km/mi) is converted when supported. `lightning` counts observed count increases, with `count_delta` when Ecowitt history supports it. `lightning_distance` events without readable distance are omitted.
  * Arbitrary sensors are not added. Other trends require additional retention or another `device/history` field adapter. Real-time shortcodes alone cannot produce historical charts.
  * Developer `Ecowitt_Weather_API::get_history()` accepts `start_date`, `end_date`, `call_back`, `cycle_type`, `mac`, `imei`, `pressure_unitid`, `temp_unitid`, `wind_speed_unitid`, `rainfall_unitid`, `solar_irradiance_unitid`, `capacity_unitid`. `HISTORY_ENDPOINT = device/history`. `Ecowitt_Weather_API::history_series()` / `history_series_at()` convert `{unit,list}` series to `[timestamp,value]`, skipping `"-"`, null, invalid, unknown, and unsupported-unit readings. Requests use WordPress-local `Y-m-d H:i:s` start/end values; confirm Ecowitt’s expected timezone and actual station response. Filter `ecowitt_weather_history_query`.
* **Lightning Count gauge.** `[ecowitt_lightning_count_gauge]` / generated Lightning Count uses a horizontal integer bar rather than a misleading percentage. Ecowitt reports a **daily strike counter**, not strikes percentage. Scale starts at 0, integer ticks include 0/1/5/10/25/50/100, expands dynamically for higher values, and can be overridden with `min`, `max`, `major_ticks`, `orientation`, `width`, `height`, `bar_width`, etc. The daily count alone does not show recent proximity or severity; use `[ecowitt_lightning_chart]`, `[ecowitt_lightning_distance_chart]`, `[ecowitt_alert_banner]`, or Lightning nearby email for observed recent strikes within X km in Y minutes.

=== Bundled uPlot rendering ===

* The built-in **inline SVG** chart is always rendered first as accessible fallback.
* **[uPlot](https://github.com/leeoniya/uPlot) 1.6.32** (MIT licensed) is bundled. `assets/js/ecowitt-uplot.js` automatically uses it and replaces matching SVG fallback inside `.ecowitt-uplot-target`. SVG remains when rendering fails.
* Bundled files:
  ```text
  assets/vendor/uPlot/dist/uPlot.iife.min.js
  assets/vendor/uPlot/dist/uPlot.min.css
  assets/vendor/uPlot/LICENSE
  ```
  An already-registered/enqueued `uplot` / `uPlot` script from another plugin is reused. Other detected paths include `assets/vendor/uplot/dist/...`, `assets/vendor/uPlot/dist/uPlot.iife.js`, `assets/vendor/uPlot/dist/uPlot.min.js`, `assets/js/uPlot.iife.min.js`, and `assets/js/uPlot.min.js`.
* uPlot copyright + MIT license notice are retained in `assets/vendor/uPlot/LICENSE`. SVG-only rendering remains available if interactive rendering fails.
* uPlot rendering includes time scale, unit series label, title, legend, cursor/selection, responsive width CSS, real recorded samples only, and SVG restoration on rendering failure. It does not add unrecorded data.
* `render_trend_chart` emits real `data-ecowitt-uplot` payloads containing aligned Unix-timestamp + value arrays. Convenience shortcodes use the same path.
* CSS hook `.ecowitt-uplot-target`, `.ecowitt-uplot-rendered`, `.ecowitt-trend-scroll`; JS rescan API `window.ecowittWeatherRenderUplotCharts()`. Developer filter `ecowitt_weather_uplot_available`.
* Re-render injected shortcodes/charts by calling `window.ecowittWeatherRenderUplotCharts()`.

=== Weather badge PNG for forum signatures ===

* **`[ecowitt_weather_badge]`.** Alias `[ecowitt_badge]`. Renders an `<img>` pointing to a dynamically generated **PNG sticker**. It does not wrap it in a link.
* **Public image URL:** `admin-post.php?action=ecowitt_weather_badge`, prefixed by your WordPress admin URL. `Ecowitt_Weather_Badge::badge_url()` returns it. Logged-in and logged-out visitors can request the image; no Ecowitt keys, API secrets, admin credentials, or raw diagnostic responses are exposed.
* The **Ecowitt Weather** plugin name, current-conditions sentence, cloud-base/pressure details when available, and generated-badge footer appear on the sticker. Missing weather data renders an honest “Weather data unavailable” badge rather than made-up readings.
* `class`, `alt` (or `label` for alt text), `width`, `height`. Actual generated image dimensions are 480 × 150; width/height affect display size.
* `[ecowitt_weather_badge class="signature-weather" alt="Current weather from Ecowitt Weather"]`.
* **PHP GD required.** If GD is not installed, rendering returns HTTP 503 rather than a fake PNG. A readable system font is used when available; GD’s built-in font is a fallback. Text/rendering details vary by host.
* PNG output is cached for 300 seconds when transients are available. Administrators can add `refresh=1`. `Ecowitt_Weather_Badge::clear_cache()` clears it. No separate image file is written into the plugin folder.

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

Only numeric readings can be gauged; non-numeric text states are omitted from `[ecowitt_all_gauges]`. Numeric `battery.*` readings are included and use horizontal battery profiles.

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
* `width`, `height`; `size` numeric pixels, `size="50%"`, or `scale="0.5"` / `scale="50%"`. `size="50%"` scales the normal width + height to half; `scale="0.5"` / `scale="50%"` does the same and can also scale explicit `width`, `height`, or numeric `size`. Scale accepts `0.1`–`4` (`10%`–`400%`); clamped. Existing numeric `size` remains pixels. `orientation="horizontal"` for horizontal linear gauges.
* `class`.
* `animation="true|false"`, `animation_duration`.
* `refresh`: polling interval in seconds; default `300`, `refresh="0"` disables updates; positive values below `30` are raised to `30`. Cached Ecowitt readings refresh according to plugin cache duration.
* `highlights`: JSON, e.g. `highlights='[{"from":0,"to":50,"color":"#4caf50"},{"from":50,"to":100,"color":"#f44336"}]'`.
* `major_ticks`: comma-separated ticks. Numeric entries are converted to numbers.
* `needle_type="arrow|line"`, `bar_width`, `border_radius`, `color_plate`, `color_numbers`.
* `bar_progress="true|false"`. Voltage/unknown battery progress is disabled without a real range; explicit numeric `min` + `max` re-enables it; `bar_progress` can override.
* `group`, `search`, `size`, `class`, etc. on `[ecowitt_all_gauges]`.

**Battery gauges.** All numeric `battery.*` sensors default to horizontal `LinearGauge`, rather than an unrelated temperature/humidity profile or a misleading percentage-of-full scale. Explicit `type="radial"`, `type="linear"`, `orientation`, `min`, `max`, size, and tick attributes still take precedence.

* **Percentage battery:** `0–100`, integer `%`, e.g. `battery.ws6006_console`; ticks `0/20/40/60/80/100`; red `0–20`, yellow `20–50`, green `50–100`. `min`, `max`, `major_ticks`, `highlights` can override.
* **Binary low/normal:** `0 = normal`, `1 = low`, **not** `1 = full`; ticks `Normal` / `Low`. Applies to documented Ecowitt binary keys such as `battery.t_rh_p_sensor`, `battery.outdoor_t_rh_sensor`, `battery.sensor_array`, `battery.temp_humidity_sensor_ch1`–`8`.
* **Pentastep battery:** integer `0–5`; `0` almost depleted, `1` battery `1–20%`, `2–5` progressively fuller; **not** percentage. Applies to `battery.lightning_sensor`, `battery.aqi_combo_sensor`, selected leak + PM sensors, etc. `0–1` red, `1–2` yellow, `2–5` green.
* **Voltage battery:** numeric voltage reading, integer precision `2`, but **no invented full/empty scale** and no percentage progress. Supply hardware-correct `min`, `max`, `major_ticks` if known. Applies to documented voltage keys + `V` unit. Check manufacturer full/empty voltage.
* **Other/unknown battery:** horizontal numeric reading, no invented percentage scale; unknown readings are not converted to invented values. No reading is shown as `0`, `full`, `normal`, or `low` without an actual matching reading.

For example:

    [ecowitt_gauge sensor="battery.ws6006_console" size="50%"]
    [ecowitt_gauge sensor="battery.lightning_sensor" scale="0.5"]
    [ecowitt_gauge sensor="battery.console" min="3.2" max="4.2" scale="50%"]
    [ecowitt_battery_ws6006_console_gauge size="50%"]

**Sensible inferred mappings.** Unless overridden, temperature uses a locale-appropriate numeric range based on reported `°C`/`°F`, title comes from sensor key, units come from Ecowitt, humidity/soil moisture use `0–100`, `wind.wind_direction` uses `0–360` compass ticks and `ticksAngle=360`, `wind.wind_speed` / `wind.wind_gust` use speed-appropriate scales, pressure uses reported pressure-unit ranges, rainfall uses `LinearGauge`, `solar_and_uvi.uvi` uses `0–11`, `solar_and_uvi.solar` uses `LinearGauge`, CO2 uses `0–2000 ppm`, and PM sensors use suitable scales. Out-of-range current readings expand inferred maxima; explicit `min` / `max` always win.

Initial server rendering includes value/unit fallback text. Browser JavaScript initializes `RadialGauge` or `LinearGauge`, applies value, unit, title, range, ticks, highlights, progress and animation options, updates readings through read-only WordPress AJAX, and silently leaves the last good gauge value in place if refresh fails. No Ecowitt keys are sent to browser JavaScript.

== Configuration ==

**Saving safeguards.** Existing Application Key, API Key, MAC, and IMEI values are retained when those fields are omitted or rendered/submitted blank, preventing an accidental blank rendered form from erasing saved credentials. Enter replacements to change values. To intentionally remove saved API details, check **Clear saved API details on save**; leave fields blank or enter replacements as needed. Other submitted values are saved normally. (This applies to API detail fields; it does not disable normal editing or replacement.)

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

== Gutenberg Blocks ==

All existing shortcodes remain supported. In the block editor, open **+ / Blocks → Ecowitt Weather**. Blocks are **server-rendered**; `save` returns no duplicated frontend markup, frontend rendering reuses existing renderers, and no React/npm build, API keys, or separate scripts are required. Editor preview uses WordPress **ServerSideRender** when available, with a clear fallback message otherwise. Blocks require Gutenberg + WordPress **5.8+**; shortcode rendering doesn’t depend on blocks. No block wraps or alters shortcode output; `className`, `align`, `class`, `size`, `scale`, `min`, `max`, `title`, `unit`, `precision`, `unit_system`, `type`, `orientation`, and related shortcode options map to existing output. **Unknown readings are not invented.**

=== Blocks ===

* **Ecowitt Sensor** `ecowitt-weather/sensor`
  - `sensor`, e.g. `outdoor.temperature`, `indoor.humidity`, `pressure.relative`, `lightning.count`, `battery.lightning_sensor`
  - `label`, `unit`, `time`, `precision`, `unit_system`, `className`, `align`
* **Ecowitt Sensor Gauge** `ecowitt-weather/sensor-gauge`
  - `sensor`, `type="auto|radial|linear"`, `title`, `label`, `units`, `min`, `max`
  - `size="50%"`, `size="320"`, `scale="0.5"`, `scale="50%"`, `width`, `height`, `orientation="horizontal|vertical"`
  - `bar_width`, `major_ticks`, `highlights`, `stale_after`, `animation`, `refresh`, `unit_system`, `precision`
  - **All `battery.*` numeric sensors** use correct percentage / binary `0 normal, 1 low` / pentastep `0–5` / voltage / unknown profiles where known. Battery `1` is not rendered as `full`. Explicit `min`, `max`, `type`, `orientation`, `size`, `scale`, `major_ticks`, etc. remain authoritative.
* **Ecowitt All Sensors** `ecowitt-weather/all-sensors`
  - `group="battery|outdoor|indoor|wind|..."`, `search`, `label`, `unit`, `time`, `precision`, `unit_system`
* **Ecowitt All Gauges** `ecowitt-weather/all-gauges`
  - `group="battery"`, `search`, `type`, `size="50%"`, `scale="0.5"`, `width`, `height`, `orientation`, `unit_system`, `precision`, `animation`, `refresh`
  - `size="50%"` halves rendered width + height without changing `min` / `max`; `scale="50%"` / `scale="0.5"` scales output; `scale="2"` doubles. Values accepted are clamped `10%`–`400%` / `0.1`–`4`; numeric `size`, `width`, `height`, explicit `min`, `max`, etc. remain supported.
* **Ecowitt Trend Chart** `ecowitt-weather/trend-chart`
  - `metric="pressure|indoor_humidity|lightning|lightning_distance"`, `hours`, `width`, `height`, `title`, `unknown`, `class`
  - `source="local|ecowitt"`, `cycle_type="auto|5min|30min|4hour|1day"`, `pressure_source="auto|relative|absolute"`, `pressure_unitid`, `call_back`
* **Convenience charts**
  - `ecowitt-weather/pressure-chart`
  - `ecowitt-weather/indoor-humidity-chart`
  - `ecowitt-weather/lightning-chart`
  - `ecowitt-weather/lightning-distance-chart`
* **Ecowitt Current Conditions** `ecowitt-weather/current-conditions`
* **Ecowitt Alert Banner** `ecowitt-weather/alert-banner`
  - `frost`, `lightning`, `title`, `empty`, `className`, `align`
  - Public warnings use saved thresholds; doesn’t consume/reset email latches.
* **Ecowitt Weather Badge** `ecowitt-weather/weather-badge`
  - `alt`, `label`, `width`, `height`, `className`, `align`; actual generated image `480 × 150`; PHP GD required; `width`, `height` affect display size.
* **Ecowitt Shortcode** `ecowitt-weather/shortcode`
  - `shortcode`, e.g. `[ecowitt_current_conditions]`, `[ecowitt_outdoor_temperature]`, `[ecowitt_pressure_chart hours="24"]`
  - Scoped to shortcode tags beginning `ecowitt`; doesn’t render arbitrary non-Ecowitt shortcodes. Use WordPress core Shortcode only when needed.
  - `className`, `align` are block wrapper attributes; shortcode-specific `class` can be included inside `shortcode`.

=== Example saved block markup ===

```html
<!-- wp:ecowitt-weather/sensor-gauge {"sensor":"battery.lightning_sensor","size":"50%","title":"Lightning battery"} /-->
<!-- wp:ecowitt-weather/all-gauges {"group":"battery","size":"50%"} /-->
<!-- wp:ecowitt-weather/pressure-chart {"source":"ecowitt","cycle_type":"5min","hours":24,"width":720,"height":280} /-->
<!-- wp:ecowitt-weather/trend-chart {"metric":"lightning","source":"ecowitt","hours":24} /-->
<!-- wp:ecowitt-weather/sensor {"sensor":"outdoor.temperature","precision":1,"unit_system":"metric"} /-->
<!-- wp:ecowitt-weather/current-conditions /-->
<!-- wp:ecowitt-weather/alert-banner /-->
```

=== Developer notes ===

* PHP `Ecowitt_Weather_Blocks::register()`, hooks `init` priority `30` after shortcodes. Block names `ecowitt-weather/*`. Renderers reuse `Ecowitt_Weather_Shortcodes`, `Ecowitt_Weather_Gauges`, `Ecowitt_Weather_Extras`, `Ecowitt_Weather_Badge`.
* Attributes are scalar-sanitized; shortcode renderers escape output. `render_callback` returns frontend HTML; no arbitrary HTML inside block saved markup. `supports.html=false`, `align`, `className`, `customClassName`; `api_version=2`.
* Editor `assets/js/ecowitt-blocks.js`, WordPress `wp-blocks`, `wp-element`, `wp-i18n`, `wp-components`, `wp-block-editor`, `wp-server-side-render`. JS registration has `InspectorControls`, `PanelBody`, `TextControl`, `TextareaControl`, `SelectControl`, `ToggleControl`, `ServerSideRender`, and `save=null`.
* Shortcode shortcut `[ecowitt_*]` remains easiest for custom templates; no shortcode registrations replaced or removed. Block registration doesn’t call `do_shortcode` for arbitrary content except scoped **Ecowitt Shortcode**.
* Conditional availability + block styles are host theme responsibility; core `.ecowitt-*`, `.alignwide`, `.alignfull`, `.alignleft`, `.alignright`, `.aligncenter`, `.ecowitt-gauge`, `.ecowitt-weather`, `.ecowitt-uplot-target`, etc. remain. Half-size gauges shrink canvas; CSS `max-width:100%` may shrink but won’t upscale. Gauge **value range** vs **display scale** are separate.
* No real WordPress editor test in repo; tests cover PHP registration/render + JS registration + ServerSideRender; actual Gutenberg insertion/save + frontend + theme styles + ServerSideRender need staging verification.

== Updates ==

=== GitHub updates + automatic updates ===

* This plugin checks **GitHub** for newer versions: `MM0ZIF-WX/ecowitt-weather`, branch `main`. Override with `ecowitt_weather_update_repo`, `ecowitt_weather_update_branch`, `ecowitt_weather_update_metadata`, `ecowitt_weather_update_package`, `ecowitt_weather_update_cache_ttl`.
* It checks, in priority order, the latest **GitHub Release** and `ecowitt-weather.php` on `main`, choosing the higher `Version`. If GitHub Releases aren’t used, bump `Version` + readme `Stable tag`, then commit/push to `main`; a matching tag/release is not invented.
* WordPress reads `Update URI`, checks periodically, and can show **Update available** in **WordPress Admin → Plugins**. Use **Dashboard → Updates** or **Check Again**, `wp-cron`, or `wp plugin update ecowitt-weather`. WordPress’ **Force check** clears the short cache; `?force-check=1` on WordPress updates requests fresh metadata. Results are cached for 12 hours; empty/error results for 15 minutes.
* WordPress 5.8+ per-plugin **Enable auto-updates** can be selected in **Plugins**. This updater preserves core’s choice. It can also be enabled in `wp-config.php` with `define( 'ECOWITT_WEATHER_AUTO_UPDATE', true );`, by setting `ecowitt_weather_auto_update`, or with `add_filter( 'ecowitt_weather_auto_update', '__return_true' );`. `add_filter( 'ecowitt_weather_auto_update', '__return_false' );` can force-disable. Auto-updates still depend on WordPress automatic-update configuration, filesystem permissions, WP-Cron, and GitHub package availability.
* Core `Requires at least`, `Requires PHP`, version, package, slug, homepage, changelog details, and tested metadata are supplied. No update is offered when GitHub can’t be reached, versions are invalid, versions are equal/lower, packages aren’t ready, or GitHub access is blocked. Unknown versions aren’t guessed. No WordPress.org listing is required.
* Release packaging: GitHub source archives can install when WordPress can rename their single root directory. Recommended GitHub Release asset `ecowitt-weather.zip`, containing top-level `ecowitt-weather/`, includes only plugin runtime files + `readme.txt` + license + assets + includes; don’t include `uPlot-master`, downloaded archives, `.git`, or accidental ZIPs. Bump **plugin header `Version` + readme `Stable tag` + changelog**, test PHP 7.4 + JavaScript, rebuild, then tag/release `vX.Y.Z`. A release asset named `ecowitt-weather.zip` or another ZIP attached to the Release is preferred.
* Private GitHub repositories may need `ECOWITT_WEATHER_GITHUB_TOKEN`, an `ECOWITT_WEATHER_GITHUB_TOKEN` environment variable, or `ecowitt_weather_github_token`. Package downloads may additionally need a WordPress `http_request_args` GitHub authorization filter; no token is stored in WordPress options or printed.
* **Back up** plugin + settings before updating. Existing Ecowitt settings, API keys, scheduled alerts, saved readings, uPlot assets, and shortcodes are not reset; normal WordPress plugin replacement keeps `wp_options`. Check PHP + WordPress requirements, admin + frontend, cache purge, scheduled checks, API settings, and sample shortcodes after update.
* Source directory normalization renames a GitHub source archive’s single nested folder to `ecowitt-weather` when needed. If source can’t be normalized or filesystem permissions block replacement, update the `wp-content/plugins/ecowitt-weather*` plugin folder manually from verified `ecowitt-weather.zip`.
* Update cache + `ecowitt_weather_auto_update` are removed on uninstall. Cache is cleared after upgrader completion. Multisite caches are cleared per-site on network uninstall.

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

= 1.2.8 =
* Adds **server-rendered Gutenberg blocks**: Sensor; Sensor Gauge; All Sensors; All Gauges; Trend; Pressure; Indoor Humidity; Lightning Activity; Lightning Distance; Current Conditions; Alert Banner; Weather Badge; scoped Ecowitt Shortcode.
* Blocks reuse existing renderers + shortcodes, preserving output + settings; no npm/React build; SVG/uPlot, battery profiles, size `50%`, `scale="0.5"`, `scale="50%"`, min/max + layout attributes; local + Ecowitt history + metric + cycle + pressure + unit options.
* Registers `ecowitt-weather/*`, block inspector `assets/js/ecowitt-blocks.js`, `ServerSideRender`, `InspectorControls`, WordPress `wp-block-editor`, `wp-server-side-render`, `save=null`, `render_callback`, `api_version=2`; all shortcodes remain supported.
* Adds documentation + version + changelog; rebuild verified `ecowitt-weather.zip`.

= 1.2.7 =
* Publishes verified GitHub Release asset **`ecowitt-weather.zip`**, correctly rooted under `ecowitt-weather/`, for WordPress plugins-dashboard + auto-update testing; aligns version + stable tag + changelog; excludes accidental/downloaded packaging content.

= 1.2.6 =
* Bumps version to **1.2.6**; aligns plugin header, `ECOWITT_WEATHER_VERSION`, `Ecowitt_Weather_Plugin::VERSION`, readme stable tag, and changelog.
* Adds self-contained **GitHub update checker** for `MM0ZIF-WX/ecowitt-weather`, checking latest GitHub Release + `main` `Version`, offering WordPress plugins-dashboard updates, `plugins_api`, safe source-directory normalization, cache, `Update URI`, optional auto-update, release ZIP packaging guidance, and secret-safe token filters.
* Supports WordPress per-plugin auto-update, `ECOWITT_WEATHER_AUTO_UPDATE`, `ecowitt_weather_auto_update`, `ecowitt_weather_auto_update` filter; GitHub repo/branch/metadata/package/cache filters; `ECOWITT_WEATHER_GITHUB_TOKEN`; update cache + option cleanup on uninstall.

= 1.2.5 =
* Adds `Ecowitt_Weather_API::get_history()` for Ecowitt `device/history`, `{unit,list}` conversion, source-unit conversion, invalid/unknown reading omission, safe errors, and secret scrubbing.
* Adds `source="ecowitt"` trend-chart history for pressure, indoor humidity, observed lightning activity, and lightning distance; supports `hours`, `cycle_type`, `call_back`, pressure source/unit selection, local fallback source, and reset/unknown lightning handling.
* Bundles uPlot **1.6.32** (MIT): `uPlot.iife.min.js`, `uPlot.min.css`, `LICENSE`; accessible SVG fallback; automatic interactive rendering.
* Makes every numeric `battery.*` gauge default to horizontal appropriate scaling: percentage `0–100`, binary `0 normal / 1 low`, pentastep `0–5`, honest numeric voltage/unknown readings, no invented percentage-of-full. Known documented Ecowitt battery keys are recognised; explicit type/scale/range/ticks remain authoritative.
* Adds gauge sizing `size="50%"`, `scale="0.5"`, `scale="50%"`; percentage scaling `10%`–`400%`, numeric scaling `0.1`–`4`; numeric `size`, `width`, `height`, `min`, `max`, `size="50%"`, etc. remain supported. `size="50%"` / `scale="0.5"` render half-size; `size="50%"` scales default dimensions, while `scale` also scales explicit dimensions.
* Aligns plugin header, runtime `ECOWITT_WEATHER_VERSION`, `Ecowitt_Weather_Plugin::VERSION`, and readme stable tag at **1.2.5**.

= 1.2.1 =
* Adds scheduled edge-triggered email alerts: administrator Battery Low Levels; subscriber Frost, Lightning nearby, Pressure dropping fast, Fog-likely risk, and Extreme heat.
* Adds subscriber recipients, WordPress Subscriber-role recipients, per-alert switches, configurable thresholds, reusable plain-text email template, one-event latching, trend history, retry-on-`wp_mail()`-failure, concurrency locking, and cleanup.
* Handles documented Ecowitt binary, pentastep, percentage, voltage, and other battery readings where reported; unknown readings do not clear active events.
* Adds pressure trend + classic Zambretti forecast; Beaufort force + compass; cloud base; sunrise/sunset/day length/solar noon; UV advice; soil-moisture + VPD guidance; sustained indoor mould risk; current-conditions sentence; public Frost/Lightning alert banner.
* Adds dynamically generated PNG weather badge for forum signatures with `[ecowitt_weather_badge]`, `[ecowitt_badge]`, public image URL, optional PHP GD rendering, and cache. Requires PHP GD for PNG output.
* Adds `[ecowitt_pressure_trend]`, `[ecowitt_zambretti]`, `[ecowitt_forecast]`, `[ecowitt_beaufort]`, `[ecowitt_compass_point]`, `[ecowitt_cloud_base]`, `[ecowitt_sunrise]`, `[ecowitt_sunset]`, `[ecowitt_day_length]`, `[ecowitt_solar_noon]`, `[ecowitt_sun]`, `[ecowitt_uv_advice]`, `[ecowitt_soil_moisture_advice]`, `[ecowitt_vpd_advice]`, `[ecowitt_indoor_mould_risk]`, `[ecowitt_current_conditions]`, and `[ecowitt_alert_banner]`.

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
