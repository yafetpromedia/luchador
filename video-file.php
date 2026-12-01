<?php

declare(strict_types=1);

define('APP_STREAM', true);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/videos.php';

$kind = request_str('kind') === 'tiktok' ? 'tiktok' : 'horizontal';
$part = request_str('part');
if (!in_array($part, ['file', 'image'], true)) {
    $part = 'file';
}
if ($kind === 'tiktok') {
    $part = 'image';
}

stream_video_asset(request_int('id'), $kind, $part, request_str('download') === '1');
