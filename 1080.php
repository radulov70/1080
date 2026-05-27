<?php

/*
|--------------------------------------------------------------------------
| CONFIG
|--------------------------------------------------------------------------
*/

define(
    'CACHE_FILE',
    __DIR__ . '/video.m3u8'
);

define(
    'LAST_VIDEO_FILE',
    __DIR__ . '/last_video.txt'
);

/*
|--------------------------------------------------------------------------
| яохянй бхден
|--------------------------------------------------------------------------
*/

$VIDEOS = [
    'https://rutube.ru/video/cc9b79b6ee8d998cec514d7c743d812c/',
    'https://rutube.ru/video/0b19970589a00bc0bed04e800603a66e/',
    'https://rutube.ru/video/87d3c112e42451d3ff9a899599f449f4/',
    'https://rutube.ru/video/4df11df7b7b5e50a2d91800627def9b2/',
];

/*
|--------------------------------------------------------------------------
| бшанп яксвюимнцн бхден аег онбрнпю ондпъд
|--------------------------------------------------------------------------
*/

$lastVideo = null;

if (file_exists(LAST_VIDEO_FILE)) {
    $lastVideo = trim(
        file_get_contents(
            LAST_VIDEO_FILE
        )
    );
}

$availableVideos = $VIDEOS;

if (
    $lastVideo &&
    count($VIDEOS) > 1
) {
    $availableVideos = array_values(
        array_diff(
            $VIDEOS,
            [$lastVideo]
        )
    );
}

$VIDEO_URL = $availableVideos[
    array_rand($availableVideos)
];

file_put_contents(
    LAST_VIDEO_FILE,
    $VIDEO_URL
);

/*
|--------------------------------------------------------------------------
| CURL
|--------------------------------------------------------------------------
*/

function request($url)
{
    $ch = curl_init($url);

    curl_setopt_array($ch, [

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_FOLLOWLOCATION => true,

        CURLOPT_SSL_VERIFYPEER => false,

        CURLOPT_HTTPHEADER => [

            'User-Agent: Mozilla/5.0',

            'Referer: https://rutube.ru/',

            'Origin: https://rutube.ru'
        ]
    ]);

    $response = curl_exec($ch);

    curl_close($ch);

    return $response;
}

/*
|--------------------------------------------------------------------------
| ABSOLUTE URL
|--------------------------------------------------------------------------
*/

function absoluteUrl(
    $base,
    $relative
) {

    if (
        parse_url(
            $relative,
            PHP_URL_SCHEME
        )
    ) {
        return $relative;
    }

    $p = parse_url($base);

    $scheme = $p['scheme'];

    $host = $p['host'];

    $path =
        dirname(
            $p['path']
        );

    if (
        substr(
            $relative,
            0,
            1
        ) === '/'
    ) {
        return
            $scheme .
            '://' .
            $host .
            $relative;
    }

    return
        $scheme .
        '://' .
        $host .
        $path .
        '/' .
        $relative;
}

/*
|--------------------------------------------------------------------------
| VIDEO ID
|--------------------------------------------------------------------------
*/

preg_match(
    '~/video/([a-z0-9]+)~i',
    $VIDEO_URL,
    $m
);

$videoId =
    $m[1] ?? null;

if (!$videoId) {
    exit('Video ID error');
}

/*
|--------------------------------------------------------------------------
| API
|--------------------------------------------------------------------------
*/

$api =
    "https://rutube.ru/api/play/options/$videoId/" .
    "?no_404=true&referer=https://rutube.ru";

$json =
    request($api);

if (!$json) {
    exit('API error');
}

$data =
    json_decode(
        $json,
        true
    );

$master =
    $data['video_balancer']['m3u8']
    ?? null;

if (!$master) {
    exit('Master m3u8 not found');
}

/*
|--------------------------------------------------------------------------
| LOAD MASTER PLAYLIST
|--------------------------------------------------------------------------
*/

$playlist =
    request($master);

if (!$playlist) {
    exit('Playlist error');
}

/*
|--------------------------------------------------------------------------
| FIND BEST QUALITY
|--------------------------------------------------------------------------
*/

$lines =
    explode(
        "\n",
        $playlist
    );

$best = null;
$bestPx = 0;

foreach ($lines as $i => $line) {

    if (
        preg_match(
            '/RESOLUTION=(\d+)x(\d+)/',
            $line,
            $m
        )
    ) {

        $px =
            ((int)$m[1]) *
            ((int)$m[2]);

        $url =
            trim(
                $lines[$i + 1]
                ?? ''
            );

        $url =
            absoluteUrl(
                $master,
                $url
            );

        if ($px > $bestPx) {

            $bestPx = $px;

            $best = $url;
        }
    }
}

if (!$best) {
    exit('Best quality not found');
}

/*
|--------------------------------------------------------------------------
| CREATE LOCAL M3U8
|--------------------------------------------------------------------------
*/

$m3u8 =
    "#EXTM3U\n" .
    "#EXT-X-VERSION:3\n" .
    "#EXT-X-STREAM-INF:BANDWIDTH=8000000,RESOLUTION=1920x1080\n" .
    $best;

/*
|--------------------------------------------------------------------------
| SAVE LOCAL FILE
|--------------------------------------------------------------------------
*/

file_put_contents(
    CACHE_FILE,
    $m3u8
);

/*
|--------------------------------------------------------------------------
| OUTPUT
|--------------------------------------------------------------------------
*/

header(
    'Content-Type: application/vnd.apple.mpegurl'
);

echo $m3u8;

exit;

?>