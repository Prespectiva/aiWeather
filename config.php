<?php
// ============================================
// Совместимость с устаревшими версиями cURL
// ============================================
// Константы CURL_SSLVERSION_TLSv1_2 / TLSv1_3 появились в cURL 7.34 / 7.52.
// Если библиотека старая — определяем их вручную, чтобы не было fatal error.
if (!defined('CURL_SSLVERSION_TLSv1_2')) {
    define('CURL_SSLVERSION_TLSv1_2', 6);
}
if (!defined('CURL_SSLVERSION_TLSv1_3')) {
    define('CURL_SSLVERSION_TLSv1_3', 7);
}

// ============================================
// Настройки
// ============================================
define('WEATHER_LANG', 'ru');
define('WEATHER_TIMEOUT', 10);
define('WEATHER_USER_AGENT', 'Mozilla/5.0 (compatible; WeatherApp/4.0)');

// ============================================
// Хелперы
// ============================================
function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function httpGet(string $url): array {
    $attempts = [
        ['verify' => true,  'tls' => CURL_SSLVERSION_TLSv1_2],
        ['verify' => true,  'tls' => CURL_SSLVERSION_TLSv1_3],
        ['verify' => false, 'tls' => CURL_SSLVERSION_TLSv1_2],
    ];
    $lastError = '';
    foreach ($attempts as $a) {
        $ch = curl_init($url);
        if ($ch === false) {
            $lastError = 'curl_init failed';
            continue;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => WEATHER_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_USERAGENT      => WEATHER_USER_AGENT,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_SSL_VERIFYPEER => $a['verify'],
            CURLOPT_SSL_VERIFYHOST => $a['verify'] ? 2 : 0,
            CURLOPT_SSLVERSION     => $a['tls'],
            CURLOPT_ENCODING       => '',
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        if ($body !== false && $code === 200) {
            return ['body' => $body, 'code' => $code, 'error' => null];
        }
        $lastError = $err !== '' ? $err : ('HTTP ' . $code);
    }
    return ['body' => null, 'code' => 0, 'error' => $lastError];
}

// ============================================
// Единая таблица кодов погоды (WWO + WMO)
// ============================================
// Одна таблица вместо трёх дублирующихся списков.
// Каждый код → класс (для body/CSS), тип иконки и подпись.
function weatherTable(): array {
    static $t = null;
    if ($t !== null) return $t;
    $t = [];
    $add = function (array $codes, string $class, string $icon, string $desc) use (&$t) {
        foreach ($codes as $c) $t[$c] = ['class' => $class, 'icon' => $icon, 'desc' => $desc];
    };
    // Ясно
    $add([113, 0], 'sunny', 'clear', 'Ясно');
    // Малооблачно / переменная облачность
    $add([116, 1], 'cloudy', 'partly', 'Преимущественно ясно');
    $add([2], 'cloudy', 'partly', 'Переменная облачность');
    // Пасмурно
    $add([119, 122, 3], 'cloudy', 'overcast', 'Пасмурно');
    // Туман
    $add([143, 248, 260, 45, 48], 'cloudy', 'fog', 'Туман');
    // Морось
    $add([176, 263, 266, 293, 296, 353, 51, 53, 55, 56, 57], 'rainy', 'drizzle', 'Морось');
    // Дождь
    $add([299, 302, 305, 308, 356, 359, 61, 63, 65, 66, 67, 80, 81, 82], 'rainy', 'rain', 'Дождь');
    // Гроза
    $add([200, 386, 389, 392, 395, 95, 96, 99], 'stormy', 'storm', 'Гроза');
    // Снег
    $add([179, 182, 185, 227, 230, 317, 320, 323, 326, 329, 332, 335, 338, 350, 362, 365, 368, 371, 374, 377, 71, 73, 75, 77, 85, 86], 'snowy', 'snow', 'Снег');
    return $t;
}

function getWeatherClass(int $code): string {
    return weatherTable()[$code]['class'] ?? 'cloudy';
}

function getWeatherDesc(int $code, string $fallback = 'Погода'): string {
    return weatherTable()[$code]['desc'] ?? $fallback;
}

function getWeatherIconType(int $code): string {
    return weatherTable()[$code]['icon'] ?? 'overcast';
}

// ============================================
// Геокодер Open-Meteo
// ============================================
function geocodeOpenMeteo(string $city): ?array {
    $url = 'https://geocoding-api.open-meteo.com/v1/search?name='
         . urlencode($city) . '&count=1&language=' . WEATHER_LANG . '&format=json';
    $res = httpGet($url);
    if ($res['error'] || !$res['body']) return null;
    $data = json_decode($res['body'], true);
    return $data['results'][0] ?? null;
}

// ============================================
// Основной источник: Open-Meteo
// ============================================
function fetchFromOpenMeteo(string $city): array {
    $geo = geocodeOpenMeteo($city);
    if (!$geo) {
        return ['data' => null, 'error' => 'Населённый пункт не найден. Попробуйте другое название.'];
    }

    $lat = $geo['latitude'];
    $lon = $geo['longitude'];
    $place = $geo['name'];
    if (!empty($geo['country_code'])) $place .= ', ' . $geo['country_code'];

    $url = 'https://api.open-meteo.com/v1/forecast'
         . '?latitude=' . $lat
         . '&longitude=' . $lon
         . '&current=temperature_2m,relative_humidity_2m,apparent_temperature,'
         . 'surface_pressure,weather_code,wind_speed_10m,wind_direction_10m,'
         . 'visibility,uv_index'
         . '&daily=weather_code,temperature_2m_max,temperature_2m_min,'
         . 'sunrise,sunset,uv_index_max,precipitation_sum'
         . '&hourly=temperature_2m,weather_code'
         . '&wind_speed_unit=kmh&timezone=auto&forecast_days=16';

    $res = httpGet($url);
    if ($res['error'] || !$res['body']) {
        return ['data' => null, 'error' => 'open-meteo: ' . ($res['error'] ?? 'пустой ответ')];
    }

    $w = json_decode($res['body'], true);
    if (!isset($w['current'])) {
        return ['data' => null, 'error' => 'Не удалось получить данные о погоде.'];
    }

    $cur = $w['current'];

    // Почасовой прогноз: ближайшие 6 часов.
    // API уже отдаёт время в поясе города (timezone=auto). Читаем как UTC-«наивное»,
    // чтобы не зависеть от часового пояса сервера.
    $hourly = $w['hourly'] ?? [];
    $now = strtotime(($cur['time'] ?? gmdate('Y-m-d\TH:i')) . ' UTC');
    $hourlyList = [];
    if (!empty($hourly['time'])) {
        foreach ($hourly['time'] as $i => $t) {
            $ts = strtotime($t . ' UTC');
            if ($ts > $now - 3600 && count($hourlyList) < 6) {
                $hourlyList[] = [
                    'time' => gmdate('H:i', $ts),
                    'temp' => round($hourly['temperature_2m'][$i]),
                    'code' => (int)$hourly['weather_code'][$i],
                ];
            }
        }
    }

    // Дневной прогноз (16 дней)
    $daily = $w['daily'] ?? [];
    $dailyList = [];
    $dows = ['Пн','Вт','Ср','Чт','Пт','Сб','Вс'];
    if (!empty($daily['time'])) {
        $total = count($daily['time']);
        for ($i = 0; $i < $total; $i++) {
            $label = 'Сегодня';
            if ($i === 1) $label = 'Завтра';
            elseif ($i > 1) $label = date('d.m', strtotime($daily['time'][$i]));
            $dailyList[] = [
                'date'    => date('d.m', strtotime($daily['time'][$i])),
                'dow'     => $dows[(int)gmdate('N', strtotime($daily['time'][$i] . ' UTC')) - 1],
                'day'     => $label,
                'max'     => round($daily['temperature_2m_max'][$i]),
                'min'     => round($daily['temperature_2m_min'][$i]),
                'code'    => (int)$daily['weather_code'][$i],
                'sunrise' => date('H:i', strtotime($daily['sunrise'][$i])),
                'sunset'  => date('H:i', strtotime($daily['sunset'][$i])),
                'precip'  => round($daily['precipitation_sum'][$i] ?? 0, 1),
            ];
        }
    }

    $windDir = $cur['wind_direction_10m'] ?? 0;
    $dirs = ['С','СВ','В','ЮВ','Ю','ЮЗ','З','СЗ'];
    $windDirText = $dirs[((int)round($windDir / 45)) % 8];

    return [
        'data' => [
            'place'      => $place,
            'temp'       => (string)round($cur['temperature_2m']),
            'feels'      => (string)round($cur['apparent_temperature']),
            'desc'       => getWeatherDesc((int)$cur['weather_code']),
            'humidity'   => (string)$cur['relative_humidity_2m'],
            'wind'       => (string)round($cur['wind_speed_10m']),
            'wind_dir'   => $windDirText,
            'wind_deg'   => (int)round($windDir),
            'local_now'  => gmdate('H:i', $now),
            'pressure'   => (string)round($cur['surface_pressure']),
            'visibility' => (string)round(($cur['visibility'] ?? 0) / 1000),
            'uv'         => (string)round($cur['uv_index'] ?? 0),
            'code'       => (int)$cur['weather_code'],
            'hourly'     => $hourlyList,
            'daily'      => $dailyList,
        ],
        'error' => null,
    ];
}

// ============================================
// Запасной источник: wttr.in
// ============================================
function fetchFromWttr(string $city): array {
    $url = 'https://wttr.in/' . urlencode($city) . '?format=j1&lang=' . WEATHER_LANG;
    $res = httpGet($url);
    if ($res['error'] || !$res['body']) {
        return ['data' => null, 'error' => 'wttr.in: ' . ($res['error'] ?? 'пустой ответ')];
    }
    $json = json_decode($res['body'], true);
    if (!isset($json['current_condition'][0])) {
        return ['data' => null, 'error' => null];
    }

    $c = $json['current_condition'][0];
    $area = $json['nearest_area'][0] ?? null;
    $place = $area['areaName'][0]['value'] ?? $city;

    // Транслит → русское название из геокодера
    if (preg_match('/^[a-zA-Z\s\-]+$/', $place)) {
        $geo = geocodeOpenMeteo($city);
        if ($geo && !empty($geo['name'])) {
            $place = $geo['name'];
            if (!empty($geo['country_code'])) $place .= ', ' . $geo['country_code'];
        }
    }

    return [
        'data' => [
            'place'      => $place,
            'temp'       => $c['temp_C'],
            'feels'      => $c['FeelsLikeC'],
            'desc'       => $c['lang_ru'][0]['value'] ?? $c['weatherDesc'][0]['value'],
            'humidity'   => $c['humidity'],
            'wind'       => $c['windspeedKmph'],
            'wind_dir'   => $c['winddir16Point'] ?? '',
            'wind_deg'   => (int)($c['winddirDegree'] ?? 0),
            'local_now'  => null,
            'pressure'   => $c['pressure'],
            'visibility' => $c['visibility'] ?? '',
            'uv'         => $c['uvIndex'] ?? '0',
            'code'       => (int)$c['weatherCode'],
            'hourly'     => [],
            'daily'      => [],
        ],
        'error' => null,
    ];
}

function fetchWeather(string $city): array {
    $r = fetchFromOpenMeteo($city);
    if ($r['data']) return $r;
    $fallback = fetchFromWttr($city);
    if ($fallback['data']) return $fallback;
    return $r['error'] ? $r : $fallback;
}

// ============================================
// День/ночь, формат температуры
// ============================================
function isNightAt(string $hhmm, ?string $sunrise, ?string $sunset): bool {
    if (!$sunrise || !$sunset) return false;
    return $hhmm < $sunrise || $hhmm >= $sunset;
}

function fmtTemp($v): string {
    return str_replace('-', '−', (string)$v);
}

// ============================================
// Длительность светового дня
// ============================================
function daylightDuration(?string $sunrise, ?string $sunset): string {
    if (!$sunrise || !$sunset) return '';
    [$rh, $rm] = array_map('intval', explode(':', $sunrise));
    [$sh, $sm] = array_map('intval', explode(':', $sunset));
    $mins = ($sh * 60 + $sm) - ($rh * 60 + $rm);
    if ($mins <= 0) return '';
    return intdiv($mins, 60) . ' ч ' . ($mins % 60) . ' мин';
}

// ============================================
// Прогресс дуги солнца (0..1) — раньше считал JS
// ============================================
function arcProgress(?string $rise, ?string $set, string $now): float {
    if (!$rise || !$set) return 0.0;
    [$rh, $rm] = array_map('intval', explode(':', $rise));
    [$sh, $sm] = array_map('intval', explode(':', $set));
    [$nh, $nm] = array_map('intval', explode(':', $now));
    $riseMin = $rh * 60 + $rm;
    $setMin  = $sh * 60 + $sm;
    $nowMin  = $nh * 60 + $nm;
    if ($setMin <= $riseMin) return 0.0;
    return max(0.0, min(1.0, ($nowMin - $riseMin) / ($setMin - $riseMin)));
}

// ============================================
// Цвет полосы температуры (как в Apple Weather)
// ============================================
function tempColorAt(float $t): array {
    $pal = [
        [-30, [138, 120, 255]], [-15, [90, 160, 255]], [-5, [90, 200, 250]],
        [5, [100, 215, 215]], [12, [130, 220, 140]], [20, [250, 215, 60]],
        [28, [255, 160, 40]], [38, [255, 80, 60]],
    ];
    if ($t <= $pal[0][0]) return $pal[0][1];
    for ($i = 1; $i < count($pal); $i++) {
        if ($t <= $pal[$i][0]) {
            [$t0, $c0] = $pal[$i - 1];
            [$t1, $c1] = $pal[$i];
            $k = ($t - $t0) / ($t1 - $t0);
            return [
                (int)round($c0[0] + ($c1[0] - $c0[0]) * $k),
                (int)round($c0[1] + ($c1[1] - $c0[1]) * $k),
                (int)round($c0[2] + ($c1[2] - $c0[2]) * $k),
            ];
        }
    }
    return $pal[count($pal) - 1][1];
}

function tempBarGradient(float $min, float $max): string {
    $stops = [];
    $n = 6;
    for ($i = 0; $i <= $n; $i++) {
        $t = $min + ($max - $min) * $i / $n;
        [$r, $g, $b] = tempColorAt($t);
        $stops[] = "rgb($r,$g,$b) " . round($i / $n * 100) . '%';
    }
    return 'linear-gradient(90deg,' . implode(',', $stops) . ')';
}

// ============================================
// Иконки погоды (SVG, многоцветные, анимированные)
// ============================================
function wiDefs(): string {
    return '<svg class="wi-defs" width="0" height="0" aria-hidden="true" focusable="false"><defs>'
        . '<linearGradient id="wg-sun" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFEB94"/><stop offset="1" stop-color="#FFA423"/></linearGradient>'
        . '<linearGradient id="wg-moon" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFFFFF"/><stop offset="1" stop-color="#BFC9E8"/></linearGradient>'
        . '<linearGradient id="wg-cloud" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFFFFF"/><stop offset="1" stop-color="#C9D8EE"/></linearGradient>'
        . '<linearGradient id="wg-cloud-grey" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#E4EAF3"/><stop offset="1" stop-color="#97A6BD"/></linearGradient>'
        . '<linearGradient id="wg-cloud-dark" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#8E9AB0"/><stop offset="1" stop-color="#4C566C"/></linearGradient>'
        . '<linearGradient id="wg-bolt" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFF4B0"/><stop offset="1" stop-color="#FFB400"/></linearGradient>'
        . '</defs></svg>';
}

function wiCloud(string $grad = 'wg-cloud', string $tf = ''): string {
    return '<g' . ($tf !== '' ? ' transform="' . $tf . '"' : '') . '>'
        . '<path class="wi-cloud" d="M20 50a11 11 0 0 1-1.5-21.9A14 14 0 0 1 45.5 24.6A10.5 10.5 0 0 1 46 50Z" fill="url(#' . $grad . ')" stroke="rgba(255,255,255,.75)" stroke-width=".6"/>'
        . '</g>';
}

function wiSun(float $cx, float $cy, float $r): string {
    $o = '<g transform="translate(' . $cx . ' ' . $cy . ')"><g class="wi-rays" stroke="#FFC53D" stroke-width="2.6" stroke-linecap="round">';
    for ($k = 0; $k < 8; $k++) {
        $o .= '<line x1="0" y1="' . (-($r + 4.5)) . '" x2="0" y2="' . (-($r + 8.5)) . '" transform="rotate(' . ($k * 45) . ')"/>';
    }
    return $o . '</g><circle class="wi-disc" r="' . $r . '" fill="url(#wg-sun)"/></g>';
}

function wiMoon(string $tf = ''): string {
    return '<g' . ($tf !== '' ? ' transform="' . $tf . '"' : '') . '><g class="wi-moon">'
        . '<path d="M38 10a21 21 0 1 0 17 33A17 17 0 0 1 38 10Z" fill="url(#wg-moon)"/>'
        . '<circle class="wi-star s1" cx="50" cy="16" r="1.5" fill="#fff"/>'
        . '<circle class="wi-star s2" cx="57" cy="28" r="1.1" fill="#fff"/>'
        . '<circle class="wi-star s3" cx="46" cy="31" r="1" fill="#fff"/>'
        . '</g></g>';
}

function wiDrops(array $xs, float $y = 50): string {
    $o = '<g class="wi-drops" stroke="#62B7FF" stroke-width="2.4" stroke-linecap="round">';
    foreach ($xs as $i => $x) {
        $o .= '<line class="wi-drop" style="animation-delay:' . round($i * 0.28, 2) . 's" x1="' . $x . '" y1="' . $y . '" x2="' . ($x - 1.6) . '" y2="' . ($y + 5) . '"/>';
    }
    return $o . '</g>';
}

function wiFlakes(array $xs, float $y = 52): string {
    $o = '<g class="wi-flakes" fill="#fff">';
    foreach ($xs as $i => $x) {
        $o .= '<circle class="wi-flake" style="animation-delay:' . round($i * 0.45, 2) . 's" cx="' . $x . '" cy="' . $y . '" r="2"/>';
    }
    return $o . '</g>';
}

function getWeatherIcon(int $code, bool $night = false, string $class = ''): string {
    $t = getWeatherIconType($code);
    $o = '<svg class="wi wi-' . $t . ($class !== '' ? ' ' . $class : '') . '" viewBox="0 0 64 64" aria-hidden="true" focusable="false">';
    switch ($t) {
        case 'clear':
            $o .= $night ? wiMoon() : wiSun(32, 32, 12.5);
            break;
        case 'partly':
            $o .= $night ? wiMoon('translate(12 -3) scale(.72)') : wiSun(41, 22, 10);
            $o .= wiCloud('wg-cloud', 'translate(-3 9) scale(.9)');
            break;
        case 'overcast':
            $o .= wiCloud('wg-cloud-grey', 'translate(15 -3) scale(.74)');
            $o .= wiCloud('wg-cloud', 'translate(-2 5) scale(.92)');
            break;
        case 'fog':
            $o .= wiCloud('wg-cloud-grey', 'translate(0 -6)');
            $o .= '<g class="wi-fog" stroke="rgba(255,255,255,.85)" stroke-width="2.6" stroke-linecap="round">'
                . '<line x1="14" y1="49" x2="50" y2="49"/><line x1="20" y1="55" x2="56" y2="55"/><line x1="12" y1="61" x2="42" y2="61"/></g>';
            break;
        case 'drizzle':
            $o .= wiCloud('wg-cloud-grey', 'translate(0 -4)') . wiDrops([26, 38], 51);
            break;
        case 'rain':
            $o .= wiCloud('wg-cloud-grey', 'translate(0 -5)') . wiDrops([22, 31, 40, 49], 49);
            break;
        case 'snow':
            $o .= wiCloud('wg-cloud', 'translate(0 -5)') . wiFlakes([24, 33, 42], 51);
            break;
        case 'storm':
            $o .= wiCloud('wg-cloud-dark', 'translate(0 -6)');
            $o .= '<polygon class="wi-bolt" points="35,40 26,54 32,54 28,64 42,47 35,47 40,40" fill="url(#wg-bolt)" stroke="rgba(255,255,255,.6)" stroke-width=".5" stroke-linejoin="round"/>';
            $o .= wiDrops([20, 47], 49);
            break;
    }
    return $o . '</svg>';
}

// ============================================
// Мелкие иконки интерфейса (линейные)
// ============================================
function uiIcon(string $name): string {
    $paths = [
        'search'   => '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>',
        'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'drop'     => '<path d="M12 3.5c3.2 4 5.5 6.9 5.5 9.9a5.5 5.5 0 0 1-11 0c0-3 2.3-5.9 5.5-9.9z"/>',
        'gauge'    => '<path d="M4.5 17a8 8 0 1 1 15 0"/><path d="m12 15 3.6-5"/>',
        'uv'       => '<circle cx="12" cy="12" r="3.6"/><path d="M12 3v2.2M12 18.8V21M3 12h2.2M18.8 12H21M5.6 5.6l1.6 1.6M16.8 16.8l1.6 1.6M18.4 5.6l-1.6 1.6M7.2 16.8l-1.6 1.6"/>',
        'eye'      => '<path d="M2.5 12S6 5.8 12 5.8 21.5 12 21.5 12 18 18.2 12 18.2 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/>',
        'wind'     => '<path d="M3 9h10.5a2.5 2.5 0 1 0-2.5-2.5M3 13.5h14.5a2.5 2.5 0 1 1-2.5 2.5M3 18h6"/>',
        'rain'     => '<path d="M7 14.5a4 4 0 0 1 .4-8A5.6 5.6 0 0 1 18 8a3.3 3.3 0 0 1-.5 6.5"/><path d="m9 17.5-1 2.5M13 17.5l-1 2.5M17 17.5l-1 2.5"/>',
        'calendar' => '<rect x="3.5" y="5" width="17" height="15" rx="3.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'clock'    => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
        'sunrise'  => '<path d="M3 19h18M6.5 19a5.5 5.5 0 0 1 11 0M12 6v3M5.2 10.2l1.7 1.7M18.8 10.2l-1.7 1.7"/>',
        'sun'      => '<circle cx="12" cy="12" r="4"/><path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6 7 7M17 17l1.4 1.4M18.4 5.6 17 7M7 17l-1.4 1.4"/>',
    ];
    $p = $paths[$name] ?? '';
    return '<svg class="ui-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}