<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require_once $root . '/includes/bootstrap.php';
require_once $root . '/includes/videos.php';
require_once $root . '/includes/gallery.php';

$fail = 0;
$report = [];
$check = static function (string $label, bool $ok) use (&$fail, &$report): void {
    $report[] = ($ok ? 'OK  ' : 'FAIL') . ' ' . $label;
    if (!$ok) {
        $fail++;
    }
};
$throws = static function (callable $fn): bool {
    try {
        $fn();
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
};

$parsed = parse_tiktok_video_url('https://www.tiktok.com/@seniors.12/video/1234567890123456789?is_from_webapp=1');
$check('TikTok id is extracted', $parsed['video_id'] === '1234567890123456789');
$check('TikTok username is extracted', $parsed['username'] === 'seniors.12');
$check('TikTok query string is not stored', $parsed['url'] === 'https://www.tiktok.com/@seniors.12/video/1234567890123456789');
$check('player URL is built only from the id', tiktok_player_url($parsed['video_id']) === 'https://www.tiktok.com/player/v1/1234567890123456789?controls=0&description=0&music_info=0&rel=0');
$check('player URL rejects a raw address', tiktok_player_url('https://evil.example/player') === '');
$check('player URL rejects a short id', tiktok_player_url('1234567') === '');
$check('player URL rejects an injected id', tiktok_player_url('12345678/../../evil') === '');
$check('non-TikTok host is rejected', $throws(static fn () => parse_tiktok_video_url('https://example.com/@name/video/12345678')));
$check('TikTok player URL cannot be saved as a video link', $throws(static fn () => parse_tiktok_video_url('https://www.tiktok.com/player/v1/1234567890123456789')));
$check('short TikTok link is rejected', $throws(static fn () => parse_tiktok_video_url('https://vm.tiktok.com/ZMabcdef/')));
$check('http TikTok link is rejected', $throws(static fn () => parse_tiktok_video_url('http://www.tiktok.com/@name/video/12345678')));
$check('javascript URL is rejected', $throws(static fn () => parse_tiktok_video_url('javascript:alert(1)')));
$check('dot-dot username is rejected', $throws(static fn () => parse_tiktok_video_url('https://www.tiktok.com/@../video/12345678')));
$check('poisoned stored URL is not used for the public link', tiktok_public_link([
    'video_id' => '12345678',
    'original_url' => 'javascript:alert(1)',
    'username' => 'class',
]) === 'https://www.tiktok.com/@class/video/12345678');
$check('public link keeps the row video id', str_ends_with((string) tiktok_public_link([
    'video_id' => '12345678',
    'original_url' => 'https://www.tiktok.com/@class/video/99999999',
    'username' => 'class',
]), '/video/12345678'));

$loose = tempnam(sys_get_temp_dir(), 'luchador-loose');
$real = tempnam(sys_get_temp_dir(), 'luchador-mp4');
$php = tempnam(sys_get_temp_dir(), 'luchador-php');
file_put_contents($loose, str_pad('notes about ftyp and isom', 64, ' '));
file_put_contents($real, pack('N', 24) . 'ftyp' . 'isom' . pack('N', 0) . 'isommp41');
file_put_contents($php, "<?php echo 'ftypisom';");
$check('text that mentions ftyp is not an MP4', upload_is_mp4($loose) === false);
$check('ftyp box at offset 4 is an MP4', upload_is_mp4($real) === true);
$fast = tempnam(sys_get_temp_dir(), 'luchador-fast');
$ftyp = pack('N', 24) . 'ftyp' . 'isom' . pack('N', 0) . 'isommp41';
$mdat = pack('N', 16) . 'mdat' . 'HELLO!!!';
$stco = pack('N', 20) . 'stco' . pack('N', 0) . pack('N', 1) . pack('N', 32);
$moov = pack('N', 28) . 'moov' . $stco;
file_put_contents($fast, $ftyp . $mdat . $moov);
$check('fast start moves the index ahead of the picture', video_faststart($fast) === true);
$rebuilt = (string) file_get_contents($fast);
$check('fast start keeps the picture bytes', str_contains($rebuilt, 'HELLO!!!'));
$check('fast start puts the index before the picture', strpos($rebuilt, 'moov') !== false && strpos($rebuilt, 'moov') < strpos($rebuilt, 'mdat'));
$check('fast start updates the picture offset', substr($rebuilt, strpos($rebuilt, 'stco') + 12, 4) === pack('N', 60));
@unlink($fast);
$check('PHP source is not an MP4', upload_is_mp4($php) === false);
@unlink($loose);
@unlink($real);
@unlink($php);

$oversize = store_video_upload([
    'name' => 'clip.mp4',
    'tmp_name' => '',
    'error' => UPLOAD_ERR_OK,
    'size' => video_upload_max_bytes() + 1,
]);
$check('MP4 over the upload limit is rejected', $oversize['ok'] === false);
$iniLimit = store_video_upload([
    'name' => 'clip.mp4',
    'tmp_name' => '',
    'error' => UPLOAD_ERR_INI_SIZE,
    'size' => 0,
]);
$check('PHP upload limit is rejected', $iniLimit['ok'] === false);
$notUploaded = store_video_upload([
    'name' => 'clip.php.mp4',
    'tmp_name' => __FILE__,
    'error' => UPLOAD_ERR_OK,
    'size' => 32,
]);
$check('a file that was not uploaded is rejected', $notUploaded['ok'] === false);
$uploadSource = (string) file_get_contents($root . '/includes/upload.php');
$check('stored video names are random mp4 names', str_contains($uploadSource, "bin2hex(random_bytes(16)) . '.mp4'"));
$check('browser extension must be mp4', str_contains($uploadSource, "\$originalExt !== 'mp4'"));

$range = static function (string $header, int $size = 10): array {
    return video_byte_range($size, $header);
};
$check('empty range serves the whole file', $range('')['status'] === 200 && $range('')['end'] === 9);
$check('open start range is partial', $range('bytes=2-') === ['status' => 206, 'start' => 2, 'end' => 9]);
$check('exact first byte is partial', $range('bytes=0-0') === ['status' => 206, 'start' => 0, 'end' => 0]);
$check('end past the file is clamped', $range('bytes=0-99') === ['status' => 206, 'start' => 0, 'end' => 9]);
$check('suffix range is partial', $range('bytes=-2') === ['status' => 206, 'start' => 8, 'end' => 9]);
$check('zero suffix is rejected', $range('bytes=-0')['status'] === 416);
$check('start past the file is rejected', $range('bytes=10-')['status'] === 416);
$check('reversed range is rejected', $range('bytes=5-4')['status'] === 416);
$check('malformed range is ignored', $range('bytes=-')['status'] === 200);
$check('multipart range is ignored', $range('bytes=0-1,2-3')['status'] === 200);
$huge = $range('bytes=' . str_repeat('9', 40) . '-');
$check('huge range cannot seek before the file', $huge['status'] === 416 && $huge['start'] >= 0);

$check('path traversal is rejected', video_safe_file('uploads/video-files/../gallery/secret.mp4', 'video-files') === null);
$check('absolute path is rejected', video_safe_file('C:/Windows/win.ini', 'video-files') === null);
$check('wrong folder is rejected', video_safe_file('uploads/video-posters/' . str_repeat('a', 32) . '.jpg', 'video-files') === null);
$check('php extension is rejected', video_safe_file('uploads/video-files/' . str_repeat('b', 32) . '.php', 'video-files') === null);
$check('extra path segment is rejected', video_safe_file('uploads/video-files/nested/' . str_repeat('c', 32) . '.mp4', 'video-files') === null);

$videoDir = $root . '/uploads/video-files';
$madeDir = false;
if (!is_dir($videoDir)) {
    $madeDir = mkdir($videoDir, 0755, true) || is_dir($videoDir);
    if ($madeDir && !is_file($videoDir . '/.htaccess')) {
        file_put_contents($videoDir . '/.htaccess', "Require all denied\n");
    }
}
$owned = [];
$cleanup = static function () use (&$owned): void {
    foreach ($owned as $path) {
        if (is_file($path) || is_link($path)) {
            @unlink($path);
        }
    }
};
try {
    $name = bin2hex(random_bytes(16)) . '.mp4';
    $full = $videoDir . '/' . $name;
    file_put_contents($full, pack('N', 24) . 'ftyp' . 'isom' . pack('N', 0) . 'isommp41');
    $owned[] = $full;
    $resolved = video_safe_file('uploads/video-files/' . $name, 'video-files');
    $check('managed mp4 resolves inside video-files', is_string($resolved) && str_ends_with(strtolower(str_replace('\\', '/', $resolved)), '/' . $name));
    discard_new_uploads(['uploads/video-files/' . $name]);
    $check('failed-upload cleanup removes the new file', !is_file($full));

    $outside = sys_get_temp_dir() . '/luchador-audit-secret.txt';
    file_put_contents($outside, 'secret');
    $owned[] = $outside;
    $linkName = bin2hex(random_bytes(16)) . '.mp4';
    $link = $videoDir . '/' . $linkName;
    if (@symlink($outside, $link)) {
        $owned[] = $link;
        $check('symlink target outside uploads is not served', video_safe_file('uploads/video-files/' . $linkName, 'video-files') === null);
    } else {
        $report[] = 'SKIP symlink could not be created';
    }
} finally {
    $cleanup();
}

$check('anonymous visitor can see a public video', can_view_video_row(['visibility' => 'public', 'published' => 1]) === true);
$check('anonymous visitor cannot see a private video', can_view_video_row(['visibility' => 'private', 'published' => 0]) === false);
$check('anonymous visitor cannot see a draft video', can_view_video_row(['visibility' => 'draft', 'published' => 0]) === false);
$check('anonymous visitor cannot see an archived video', can_view_video_row(['visibility' => 'archived', 'published' => 0]) === false);

migrate_videos(db());
migrate_videos(db());
foreach (['horizontal_videos', 'tiktok_videos'] as $table) {
    $check($table . ' exists after a repeated migration', table_exists(db(), $table));
    foreach (['visibility', 'published', 'display_order'] as $column) {
        $check($table . '.' . $column . ' exists', column_exists(db(), $table, $column));
    }
}
$check('tiktok video_id column exists', column_exists(db(), 'tiktok_videos', 'video_id'));
foreach (published_horizontal_videos() as $row) {
    $check('published hosted video is public #' . $row['id'], content_visibility_of($row) === 'public');
}
foreach (published_tiktok_videos() as $row) {
    $check('published TikTok video is public #' . $row['id'], content_visibility_of($row) === 'public');
    $check('published TikTok embed is id-only #' . $row['id'], tiktok_player_url((string) $row['video_id']) !== '');
}

$order = gallery_order_sql();
$check('gallery sorts by date, then display order', str_contains($order, 'taken_on DESC') && str_contains($order, 'display_order ASC'));
$check('public gallery shows fourteen photos', gallery_public_limit() === 14);
$check('a TikTok address is not used as a caption', video_visible_caption('https://www.tiktok.com/@senior_2k27/video/12345678') === '');
$check('a real caption is kept', video_visible_caption('Senior night') === 'Senior night');
$photo = static function (int $id, string $caption, int $spot, string $category, string $date): array {
    return [
        'id' => $id,
        'title' => $caption,
        'caption' => $caption,
        'image_path' => 'uploads/gallery/example.jpg',
        'display_order' => $spot,
        'taken_on' => $date,
        'category' => $category,
        'visibility' => 'public',
        'published' => 1,
        'download_for' => 'none',
    ];
};
$dated = [];
for ($n = 1; $n <= 16; $n++) {
    $dated[] = $photo($n, 'Photo ' . $n, $n, 'sports', '2026-09-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT));
}
$html = gallery_editorial_html($dated, true);
$mainEnd = strpos($html, 'data-album-more');
$main = $mainEnd === false ? $html : substr($html, 0, $mainEnd);
$check('public gallery does not stretch a feature row', !str_contains($html, 'film-feature'));
$check('spotted photos stay on the page in spot order', str_contains($main, 'Photo 1') && str_contains($main, 'Photo 8') && strpos($main, 'Photo 1') < strpos($main, 'Photo 2') && strpos($main, 'Photo 8') < strpos($main, 'Photo 9'));
$check('other photos follow the spots up to fourteen', str_contains($main, 'Photo 14') && !str_contains($main, 'Photo 15'));
$check('photos past the page open from view more', str_contains($html, 'data-album-more') && str_contains($html, 'Photo 15') && str_contains($html, 'Photo 16'));
$check('caption is available to the lightbox', str_contains($html, 'data-caption="Photo 1"'));
$check('photo date is available to the lightbox', str_contains($html, 'September 8, 2026'));
$plain = [];
for ($n = 1; $n <= 16; $n++) {
    $plain[] = $photo(100 + $n, 'Open ' . $n, 0, 'class', '2026-08-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT));
}
$plainHtml = gallery_editorial_html($plain, true);
$plainEnd = strpos($plainHtml, 'data-album-more');
$plainMain = $plainEnd === false ? $plainHtml : substr($plainHtml, 0, $plainEnd);
$check('unspotted gallery keeps fourteen on the page', str_contains($plainMain, 'Open 1') && str_contains($plainMain, 'Open 14') && !str_contains($plainMain, 'Open 15'));
$check('unspotted extras stay in the popup', str_contains($plainHtml, 'Open 15') && str_contains($plainHtml, 'Open 16'));
$check('category remains available to filters', str_contains($html, 'data-category="sports"'));
$check('filter empty state is present', str_contains($html, 'data-gallery-empty'));

$admin = (string) file_get_contents($root . '/admin/videos.php');
$postAt = strpos($admin, 'if (is_post())');
$csrfAt = strpos($admin, 'require_csrf()');
$permAt = strpos($admin, "require_permission('videos.manage')");
$saveAt = strpos($admin, "action === 'save_horizontal'");
$check('video changes require a CSRF token', $postAt !== false && $csrfAt !== false && $csrfAt > $postAt && $csrfAt < $saveAt);
$check('video changes require videos.manage', $permAt !== false && $permAt > $csrfAt && $permAt < $saveAt);
$check('admin boot allows view or manage', str_contains($admin, "admin_boot(['videos.view', 'videos.manage'])"));

echo implode(PHP_EOL, $report) . PHP_EOL;
echo ($fail === 0 ? 'PASS' : 'FAILED ' . $fail) . PHP_EOL;
exit($fail === 0 ? 0 : 1);
