<?php
require __DIR__ . '/config.php';

$city = trim($_GET['city'] ?? '');
$weather = null;
$error = null;
$weatherClass = 'sunny';
$isNight = ((int)date('G') < 6 || (int)date('G') >= 21); // только для стартового экрана

if ($city !== '') {
    $result = fetchWeather($city);
    if ($result['error']) {
        $error = $result['error'];
    } else {
        $weather = $result['data'];
    }
    if (!$weather && !$error) {
        $error = 'Не удалось получить данные о погоде. Попробуйте позже.';
    }
}

$today = null;
$localNow = date('H:i');
$daylight = '';
$barGrad = '';
$gMin = 0;
$gMax = 0;
$arcP = 0.0;
$arcOffset = 1.0;
$arcPct = 0.0;

if ($weather) {
    $weatherClass = getWeatherClass($weather['code']);
    $today = $weather['daily'][0] ?? null;
    $localNow = $weather['local_now'] ?? date('H:i');
    $isNight = $today ? isNightAt($localNow, $today['sunrise'], $today['sunset']) : false;

    if ($today) {
        $daylight = daylightDuration($today['sunrise'], $today['sunset']);
        $arcP = arcProgress($today['sunrise'], $today['sunset'], $localNow);
        $arcOffset = round(1 - $arcP, 4);
        $arcPct = round($arcP * 100, 2);
    }
    if (!empty($weather['daily'])) {
        $gMin = min(array_column($weather['daily'], 'min'));
        $gMax = max(array_column($weather['daily'], 'max'));
        $barGrad = tempBarGradient($gMin, $gMax);
    }
}

$fxMap = ['rainy' => 'rain', 'snowy' => 'snow', 'stormy' => 'storm'];
$fx = $fxMap[$weatherClass] ?? 'none';

$quickCities = ['Москва', 'Санкт-Петербург', 'Новосибирск', 'Екатеринбург', 'Казань', 'Владивосток'];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="dark">
    <title>Погода<?= $weather ? ' — ' . e($weather['place']) : '' ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@200;300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="<?= e($weatherClass) ?> <?= $isNight ? 'night' : 'day' ?>" data-fx="<?= e($fx) ?>">
<?= wiDefs() ?>

<div class="scene" aria-hidden="true">
    <div class="sky"></div>

    <div class="sun-wrap">
        <div class="sun-par">
            <div class="sun-halo"></div>
            <div class="sun-rays"></div>
            <div class="sun-rays r2"></div>
            <div class="sun-core"></div>
            <i class="flare f1"></i><i class="flare f2"></i><i class="flare f3"></i>
        </div>
    </div>

    <div class="moon-wrap">
        <div class="moon-par">
            <div class="moon-halo"></div>
            <div class="moon-disc"></div>
        </div>
    </div>

    <div class="stars"></div>
    <div class="meteor m1"></div>
    <div class="meteor m2"></div>

    <div class="clouds">
        <?php foreach ([['l1','c1','s1'],['l1','c2','s2'],['l1','c3','s3'],['l2','c4','s2'],['l2','c5','s3'],['l2','c6','s1'],['l3','c7','s1'],['l3','c8','s3']] as [$layer, $cn, $shape]): ?>
            <div class="cloud <?= $layer ?> <?= $cn ?>"><div class="cloud-par"><div class="cloud-p <?= $shape ?>"></div></div></div>
        <?php endforeach; ?>
    </div>

    <div class="fog fog-a"></div>
    <div class="fog fog-b"></div>

    <div class="vignette"></div>
</div>

<main class="app">
    <header class="lg toolbar rise" style="--i:0">
        <a class="brand" href="./" aria-label="На главную">
            <?= getWeatherIcon(2, false, 'brand-i') ?>
            <span>Погода</span>
        </a>

        <nav class="chips" aria-label="Быстрый выбор города">
            <?php foreach ($quickCities as $qc): ?>
                <a href="?city=<?= urlencode($qc) ?>" class="chip<?= $qc === $city ? ' active' : '' ?>"<?= $qc === $city ? ' aria-current="page"' : '' ?>><?= e($qc) ?></a>
            <?php endforeach; ?>
        </nav>

        <form method="get" action="" class="search" role="search">
            <?= uiIcon('search') ?>
            <input type="text" name="city" id="city" value="<?= e($city) ?>"
                   placeholder="Город, село или деревня" required autocomplete="off"
                   accesskey="s" aria-label="Название населённого пункта">
            <button type="submit" aria-label="Найти">
                <?= uiIcon('arrow') ?>
            </button>
        </form>
    </header>

    <?php if ($error): ?>
        <div class="lg card status rise" style="--i:1" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (!$weather && !$error): ?>
        <section class="lg card welcome rise" style="--i:1">
            <div class="welcome-icon"><?= getWeatherIcon(2, $isNight, 'anim') ?></div>
            <h2>Где смотрим погоду?</h2>
            <p>Введите населённый пункт — покажу погоду сейчас, по часам и на 16 дней вперёд.</p>
        </section>
    <?php endif; ?>

    <?php if ($weather): ?>
        <section class="lg hero rise" style="--i:1">
            <div class="hero-top">
                <div>
                    <h1 class="place"><?= e($weather['place']) ?></h1>
                    <p class="sub">Местное время <?= e($localNow) ?></p>
                </div>
            </div>

            <div class="hero-main">
                <div class="hero-left">
                    <div class="temp" aria-label="Температура <?= e(fmtTemp($weather['temp'])) ?> градусов">
                        <span class="temp-num"><?= e(fmtTemp($weather['temp'])) ?></span><span class="deg">°</span>
                    </div>
                    <p class="desc"><?= e($weather['desc']) ?></p>
                    <p class="hl">
                        <?php if ($today): ?>
                            <span>Макс. <?= e(fmtTemp($today['max'])) ?>°</span>
                            <span>Мин. <?= e(fmtTemp($today['min'])) ?>°</span>
                        <?php endif; ?>
                        <span>Ощущается как <?= e(fmtTemp($weather['feels'])) ?>°</span>
                    </p>
                </div>
                <div class="hero-icon"><?= getWeatherIcon($weather['code'], $isNight, 'anim') ?></div>
            </div>

            <?php if (!empty($weather['hourly'])): ?>
                <div class="hourly">
                    <h3 class="card-h"><?= uiIcon('clock') ?><span>Ближайшие часы</span></h3>
                    <div class="hourly-row">
                        <?php foreach ($weather['hourly'] as $n => $h):
                            $hn = isNightAt($h['time'], $today['sunrise'] ?? null, $today['sunset'] ?? null); ?>
                            <div class="tile hour" style="--n:<?= $n ?>">
                                <span class="hour-t"><?= $n === 0 ? 'Сейчас' : e($h['time']) ?></span>
                                <?= getWeatherIcon($h['code'], $hn) ?>
                                <span class="hour-v"><?= e(fmtTemp($h['temp'])) ?>°</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <aside class="side">
            <section class="lg card stats rise" style="--i:2">
                <h3 class="card-h"><?= uiIcon('gauge') ?><span>Подробности</span></h3>
                <div class="stat-grid">
                    <div class="tile stat" style="--n:0">
                        <div class="tile-h"><?= uiIcon('wind') ?><span>Ветер</span></div>
                        <div class="wind-row">
                            <div class="tile-v"><?= e($weather['wind']) ?><small>км/ч</small></div>
                            <div class="compass" style="--rot: <?= (int)($weather['wind_deg'] ?? 0) ?>deg" title="Ветер <?= e($weather['wind_dir']) ?>">
                                <span class="cn">С</span><i class="needle"></i>
                            </div>
                        </div>
                        <div class="tile-s"><?= e($weather['wind_dir']) ?></div>
                    </div>
                    <div class="tile stat" style="--n:1">
                        <div class="tile-h"><?= uiIcon('drop') ?><span>Влажность</span></div>
                        <div class="tile-v"><?= e($weather['humidity']) ?><small>%</small></div>
                        <div class="meter"><i style="--v:<?= max(0, min(100, (int)$weather['humidity'])) ?>%"></i></div>
                    </div>
                    <div class="tile stat" style="--n:2">
                        <div class="tile-h"><?= uiIcon('uv') ?><span>УФ-индекс</span></div>
                        <div class="tile-v"><?= e($weather['uv']) ?></div>
                        <div class="uv-scale"><i style="--v:<?= max(0, min(100, (int)$weather['uv'] / 11 * 100)) ?>%"></i></div>
                    </div>
                    <div class="tile stat" style="--n:3">
                        <div class="tile-h"><?= uiIcon('gauge') ?><span>Давление</span></div>
                        <div class="tile-v"><?= e($weather['pressure']) ?><small>гПа</small></div>
                    </div>
                    <div class="tile stat" style="--n:4">
                        <div class="tile-h"><?= uiIcon('eye') ?><span>Видимость</span></div>
                        <div class="tile-v"><?= e($weather['visibility']) ?><small>км</small></div>
                    </div>
                    <div class="tile stat" style="--n:5">
                        <div class="tile-h"><?= uiIcon('rain') ?><span>Осадки сегодня</span></div>
                        <div class="tile-v"><?= $today ? e($today['precip']) : '0' ?><small>мм</small></div>
                    </div>
                </div>
            </section>

            <?php if ($today): ?>
            <section class="lg card sun-card rise" style="--i:3">
                <h3 class="card-h"><?= uiIcon('sunrise') ?><span>Солнце</span></h3>
                <div class="sunarc" data-night="<?= $arcP <= 0 || $arcP >= 1 ? '1' : '0' ?>">
                    <svg viewBox="0 0 300 140" aria-hidden="true">
                        <defs>
                            <linearGradient id="arcGrad" x1="0" y1="0" x2="1" y2="0">
                                <stop offset="0" stop-color="#ffd36a"/><stop offset="1" stop-color="#ff9f43"/>
                            </linearGradient>
                            <radialGradient id="arcSun"><stop offset="0" stop-color="#fffbe0"/><stop offset=".55" stop-color="#ffd45a"/><stop offset="1" stop-color="#ffae33" stop-opacity="0"/></radialGradient>
                        </defs>
                        <path class="arc-bg" d="M 25 118 A 125 96 0 0 1 275 118"/>
                        <path class="arc-fg" d="M 25 118 A 125 96 0 0 1 275 118"
                              pathLength="1"
                              stroke-dasharray="1"
                              stroke-dashoffset="<?= $arcOffset ?>"/>
                        <line class="horizon" x1="8" y1="118" x2="292" y2="118"/>
                        <g class="arc-sun"
                           style="offset-path: path('M 25 118 A 125 96 0 0 1 275 118'); offset-distance: <?= $arcPct ?>%;">
                            <circle r="20" fill="url(#arcSun)"/>
                            <circle r="7" fill="#fff6c9"/>
                        </g>
                    </svg>
                    <div class="sunarc-times">
                        <div><span>Восход</span><b><?= e($today['sunrise']) ?></b></div>
                        <?php if ($daylight): ?><div class="mid"><span>Световой день</span><b><?= e($daylight) ?></b></div><?php endif; ?>
                        <div><span>Закат</span><b><?= e($today['sunset']) ?></b></div>
                    </div>
                </div>
            </section>
            <?php endif; ?>
        </aside>

        <?php if (!empty($weather['daily'])):
            $days = $weather['daily'];
            $rows = (int)ceil(count($days) / 2); ?>
        <section class="lg card forecast rise" style="--i:4;--bar:<?= e($barGrad) ?>;--rows:<?= $rows ?>">
            <h3 class="card-h"><?= uiIcon('calendar') ?><span>Прогноз на <?= count($days) ?> <?= count($days) >= 5 ? 'дней' : 'дня' ?></span></h3>
            <ol class="fc-list">
                <?php foreach ($days as $k => $d):
                    $span = max(1, $gMax - $gMin);
                    $width = max(10, ($d['max'] - $d['min']) / $span * 100);
                    $left = ($d['min'] - $gMin) / $span * 100;
                    if ($left + $width > 100) $left = 100 - $width;
                    $bgSize = 10000 / $width;
                    $bgPos = $width >= 100 ? 0 : $left / (100 - $width) * 100;
                    $dot = null;
                    if ($k === 0 && $d['max'] > $d['min']) {
                        $dot = max(0, min(100, ((float)$weather['temp'] - $d['min']) / ($d['max'] - $d['min']) * 100));
                    }
                    $label = $k === 0 ? 'Сегодня' : ($k === 1 ? 'Завтра' : ($d['dow'] ?? $d['day']));
                ?>
                <li class="fc-row<?= ($k === 0 || $k === $rows) ? ' first' : '' ?>" style="--k:<?= $k ?>">
                    <div class="fc-day"><b><?= e($label) ?></b><small><?= e($d['date']) ?></small></div>
                    <div class="fc-icon"><?= getWeatherIcon($d['code'], false) ?></div>
                    <div class="fc-precip"><?php if ($d['precip'] > 0): ?><?= uiIcon('drop') ?><span><?= e($d['precip']) ?> мм</span><?php endif; ?></div>
                    <span class="fc-min"><?= e(fmtTemp($d['min'])) ?>°</span>
                    <div class="bar"><i style="left:<?= round($left, 2) ?>%;width:<?= round($width, 2) ?>%;background-size:<?= round($bgSize, 2) ?>% 100%;background-position:<?= round($bgPos, 2) ?>% 0"><?php if ($dot !== null): ?><em style="left:<?= round($dot, 1) ?>%"></em><?php endif; ?></i></div>
                    <span class="fc-max"><?= e(fmtTemp($d['max'])) ?>°</span>
                </li>
                <?php endforeach; ?>
            </ol>
        </section>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>