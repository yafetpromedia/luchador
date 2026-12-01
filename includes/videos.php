<?php

declare(strict_types=1);

require_once __DIR__ . '/queries.php';

function parse_tiktok_video_url(string $url): array
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 255) {
        throw new InvalidArgumentException('Enter a TikTok video link.');
    }
    if (!preg_match('#^https://(?:www\.)?tiktok\.com/@([A-Za-z0-9._]{2,24})/video/(\d{8,30})(?:[/?\#].*)?$#', $url, $matches)) {
        throw new InvalidArgumentException('Enter a TikTok video link like https://www.tiktok.com/@name/video/1234567890.');
    }
    $username = $matches[1];
    if ($username === '.' || $username === '..' || str_contains($username, '..')) {
        throw new InvalidArgumentException('Enter a TikTok video link like https://www.tiktok.com/@name/video/1234567890.');
    }
    $videoId = $matches[2];
    return [
        'username' => $username,
        'video_id' => $videoId,
        'url' => 'https://www.tiktok.com/@' . $username . '/video/' . $videoId,
    ];
}

function video_visible_caption(string $caption): string
{
    $caption = trim($caption);
    if ($caption === '' || preg_match('#https?://|tiktok\.com#i', $caption)) {
        return '';
    }
    return $caption;
}

function tiktok_player_url(string $videoId): string
{
    if (!preg_match('/^\d{8,30}$/', $videoId)) {
        return '';
    }
    return 'https://www.tiktok.com/player/v1/' . $videoId . '?controls=0&description=0&music_info=0&rel=0';
}

function tiktok_public_link(array $row): string
{
    $videoId = (string) ($row['video_id'] ?? '');
    if (tiktok_player_url($videoId) === '') {
        return '';
    }
    try {
        $parsed = parse_tiktok_video_url((string) ($row['original_url'] ?? ''));
        if ($parsed['video_id'] === $videoId) {
            return $parsed['url'];
        }
    } catch (InvalidArgumentException) {
        // The stored link is not a TikTok video URL. Rebuild from the id.
    }
    $username = ltrim((string) ($row['username'] ?? ''), '@');
    if (!preg_match('/^[A-Za-z0-9._]{2,24}$/', $username) || $username === '.' || $username === '..' || str_contains($username, '..')) {
        $username = 'video';
    }
    return 'https://www.tiktok.com/@' . $username . '/video/' . $videoId;
}

function video_categories(): array
{
    $categories = function_exists('gallery_categories') ? gallery_categories() : [];
    unset($categories['all']);
    return $categories !== [] ? $categories : ['class' => 'Class'];
}

function posted_video_category(): string
{
    $category = posted('category');
    return array_key_exists($category, video_categories()) ? $category : 'class';
}

function posted_video_event_id(): ?int
{
    $id = (int) posted('event_id');
    if ($id < 1 || !table_exists(db(), 'events')) {
        return null;
    }
    $stmt = db()->prepare('SELECT id FROM events WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ? $id : null;
}

function video_event_options(): array
{
    if (!table_exists(db(), 'events')) {
        return [];
    }
    return db()->query('SELECT id, title FROM events ORDER BY (event_date IS NULL), event_date DESC, id DESC LIMIT 200')->fetchAll();
}

function format_video_duration(?int $seconds): string
{
    if ($seconds === null || $seconds < 1) {
        return '';
    }
    return intdiv($seconds, 60) . ':' . str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
}

function can_download_hosted_video(array $row): bool
{
    return can_view_video_row($row) && is_logged_in();
}

function video_download_url(int $id): string
{
    return url('video-file.php?id=' . $id . '&kind=horizontal&part=file&download=1');
}

function video_download_filename(array $row): string
{
    $title = preg_replace('/[^a-zA-Z0-9]+/', '-', (string) ($row['title'] ?? 'film')) ?? 'film';
    $title = trim($title, '-');
    if (strlen($title) > 80) {
        $title = rtrim(substr($title, 0, 80), '-');
    }
    if ($title === '') {
        $title = 'film';
    }
    return $title . '-' . (int) ($row['id'] ?? 0) . '.mp4';
}

function can_view_video_row(array $row): bool
{
    $visibility = content_visibility_of($row);
    if ($visibility === 'public') {
        return true;
    }
    if (is_logged_in() && function_exists('has_staff_portal_access') && has_staff_portal_access()) {
        return true;
    }
    if (is_logged_in() && !is_student()) {
        return true;
    }
    if ($visibility === 'private') {
        return is_logged_in();
    }
    return false;
}

function published_horizontal_videos(): array
{
    if (!table_exists(db(), 'horizontal_videos')) {
        return [];
    }
    return visible_content_rows('horizontal_videos', 'public', 'ORDER BY display_order ASC, id DESC');
}

function published_tiktok_videos(): array
{
    if (!table_exists(db(), 'tiktok_videos')) {
        return [];
    }
    return visible_content_rows('tiktok_videos', 'public', 'ORDER BY display_order ASC, id DESC');
}

function videos_has_public(): bool
{
    return published_horizontal_videos() !== [] || published_tiktok_videos() !== [];
}

function find_horizontal_video(int $id): ?array
{
    if ($id < 1 || !table_exists(db(), 'horizontal_videos')) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM horizontal_videos WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function find_tiktok_video(int $id): ?array
{
    if ($id < 1 || !table_exists(db(), 'tiktok_videos')) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM tiktok_videos WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function video_asset_url(int $id, string $part, string $kind = 'horizontal'): string
{
    return url('video-file.php?id=' . $id . '&kind=' . rawurlencode($kind) . '&part=' . rawurlencode($part));
}

/** Public films are served by the web server so playback is not fed through PHP. */
function video_public_file_url(array $row): string
{
    $relative = str_replace('\\', '/', trim((string) ($row['video_path'] ?? '')));
    if (preg_match('#^uploads/video-files/[a-f0-9]{32}\.mp4$#', $relative)) {
        $full = APP_ROOT . '/' . $relative;
        if (is_file($full) && !is_link($full)) {
            $lock = fopen($full . '.lock', 'c');
            if ($lock !== false && flock($lock, LOCK_EX | LOCK_NB)) {
                video_faststart($full);
                flock($lock, LOCK_UN);
                fclose($lock);
                @unlink($full . '.lock');
            } elseif ($lock !== false) {
                fclose($lock);
            }
        }
        return url($relative);
    }
    return video_asset_url((int) ($row['id'] ?? 0), 'file');
}

function video_safe_file(string $relative, string $folder): ?string
{
    $relative = str_replace('\\', '/', trim($relative));
    $folder = preg_replace('/[^a-z0-9_-]/', '', $folder) ?? '';
    $prefix = 'uploads/' . $folder . '/';
    if ($folder === '' || $relative === '' || str_contains($relative, "\0") || str_contains($relative, '..') || !str_starts_with($relative, $prefix)) {
        return null;
    }
    $name = substr($relative, strlen($prefix));
    // Only the random names produced by the upload helpers. This rejects
    // directory names, extra path segments, and executable extensions.
    if (!preg_match('/^[a-f0-9]{32}\.(mp4|jpe?g|png|webp|gif)$/', $name)) {
        return null;
    }
    if ($folder === 'video-files' && !str_ends_with($name, '.mp4')) {
        return null;
    }
    if ($folder !== 'video-files' && str_ends_with($name, '.mp4')) {
        return null;
    }
    $full = APP_ROOT . '/' . $prefix . $name;
    if (is_link($full)) {
        return null;
    }
    $uploads = realpath(APP_ROOT . '/uploads');
    $root = realpath(APP_ROOT . '/uploads/' . $folder);
    $real = realpath($full);
    if ($uploads === false || $root === false || $real === false || !is_file($real) || is_link($real)) {
        return null;
    }
    $norm = static function (string $path): string {
        return rtrim(str_replace('\\', '/', $path), '/') . '/';
    };
    $uploadsNorm = strtolower($norm($uploads));
    $rootNorm = strtolower($norm($root));
    $realNorm = strtolower(str_replace('\\', '/', $real));
    if (!str_starts_with($rootNorm, $uploadsNorm) || !str_starts_with($realNorm, $rootNorm)) {
        return null;
    }
    return $real;
}

function discard_new_uploads(array $paths): void
{
    foreach ($paths as $path) {
        if (is_string($path) && $path !== '') {
            delete_upload($path);
        }
    }
}

function video_range_int(string $digits): int
{
    if ($digits === '' || !ctype_digit($digits)) {
        return 0;
    }
    if (strlen($digits) > 18) {
        return PHP_INT_MAX;
    }
    return (int) $digits;
}

/**
 * @return array{status:int,start:int,end:int}
 */
function video_byte_range(int $size, string $header): array
{
    $last = max(0, $size - 1);
    $full = ['status' => 200, 'start' => 0, 'end' => $last];
    $header = trim($header);
    if ($header === '' || $size < 1) {
        return $full;
    }
    // One byte range only. Multipart and malformed ranges are ignored.
    if (!preg_match('/^bytes=(\d*)-(\d*)$/', $header, $matches)) {
        return $full;
    }
    if ($matches[1] === '' && $matches[2] === '') {
        return $full;
    }
    $start = 0;
    $end = $last;
    if ($matches[1] === '') {
        $suffix = video_range_int($matches[2]);
        if ($suffix < 1) {
            return ['status' => 416, 'start' => 0, 'end' => 0];
        }
        $start = $suffix >= $size ? 0 : $size - $suffix;
    } else {
        $start = video_range_int($matches[1]);
        if ($matches[2] !== '') {
            $end = video_range_int($matches[2]);
        }
    }
    if ($end > $last) {
        $end = $last;
    }
    if ($start > $end || $start >= $size) {
        return ['status' => 416, 'start' => 0, 'end' => 0];
    }
    return ['status' => 206, 'start' => $start, 'end' => $end];
}

function stream_ranged_file(string $path, string $mime, string $filename, bool $publicCache, bool $attachment = false): void
{
    $size = filesize($path);
    if ($size === false || $size < 1) {
        http_response_code(404);
        echo 'Not found.';
        exit;
    }
    $range = $attachment
        ? ['status' => 200, 'start' => 0, 'end' => max(0, $size - 1)]
        : video_byte_range($size, (string) ($_SERVER['HTTP_RANGE'] ?? ''));
    if ($range['status'] === 416) {
        header('Content-Range: bytes */' . $size);
        header('Accept-Ranges: bytes');
        header('Content-Length: 0');
        http_response_code(416);
        exit;
    }
    $start = $range['start'];
    $end = $range['end'];
    $length = $end - $start + 1;
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        http_response_code(404);
        echo 'Not found.';
        exit;
    }
    @ini_set('zlib.output_compression', '0');
    @ini_set('implicit_flush', '1');
    if (function_exists('apache_setenv')) {
        @apache_setenv('no-gzip', '1');
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($range['status']);
    $safeName = str_replace(['"', "\r", "\n"], '', $filename);
    header('Content-Type: ' . $mime);
    if (!$attachment) {
        header('Accept-Ranges: bytes');
    }
    header('Content-Length: ' . (string) $length);
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . ($attachment ? 'attachment' : 'inline') . '; filename="' . $safeName . '"');
    header('Cache-Control: ' . (!$attachment && $publicCache ? 'public, max-age=86400' : 'private, no-store'));
    if ($range['status'] === 206) {
        header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
    }
    fseek($handle, $start);
    $left = $length;
    while ($left > 0 && !feof($handle)) {
        $chunk = fread($handle, (int) min(1048576, $left));
        if ($chunk === false || $chunk === '') {
            break;
        }
        echo $chunk;
        $left -= strlen($chunk);
        flush();
        if (connection_aborted()) {
            break;
        }
    }
    fclose($handle);
    exit;
}

function stream_video_asset(int $id, string $kind, string $part, bool $download = false): void
{
    $kind = $kind === 'tiktok' ? 'tiktok' : 'horizontal';
    $row = $kind === 'tiktok' ? find_tiktok_video($id) : find_horizontal_video($id);
    if (!$row || !can_view_video_row($row)) {
        http_response_code(404);
        echo 'Not found.';
        exit;
    }
    $public = content_visibility_of($row) === 'public';
    if ($kind === 'horizontal' && $part === 'file') {
        if ($download) {
            if (!can_download_hosted_video($row)) {
                require_login();
                deny_access('You cannot download this video.');
            }
        }
        $path = video_safe_file((string) ($row['video_path'] ?? ''), 'video-files');
        if ($path === null) {
            http_response_code(404);
            echo 'Not found.';
            exit;
        }
        $name = $download ? video_download_filename($row) : 'video-' . $id . '.mp4';
        stream_ranged_file($path, 'video/mp4', $name, $public && !$download, $download);
    }
    if ($download) {
        http_response_code(404);
        echo 'Not found.';
        exit;
    }
    $folder = $kind === 'tiktok' ? 'video-avatars' : 'video-posters';
    $column = $kind === 'tiktok' ? 'avatar_path' : 'poster_path';
    if ($part !== 'image') {
        http_response_code(404);
        echo 'Not found.';
        exit;
    }
    $path = video_safe_file((string) ($row[$column] ?? ''), $folder);
    if ($path === null) {
        http_response_code(404);
        echo 'Not found.';
        exit;
    }
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if (!isset(upload_allowed_types()[$mime])) {
        http_response_code(404);
        echo 'Not found.';
        exit;
    }
    stream_ranged_file($path, $mime, 'image-' . $id . '.' . upload_allowed_types()[$mime], $public);
}

function videos_public_section(): void
{
    $films = published_horizontal_videos();
    $clips = published_tiktok_videos();
    if ($films === [] && $clips === []) {
        return;
    }
    $categories = video_categories();
    $first = $films[0] ?? null;
    ?>
<section class="section section-visual videos-stage" id="videos" data-videos>
    <div class="container">
        <div class="visual-head">
            <div>
                <p class="eyebrow"><?= e(t('videos.eyebrow')) ?></p>
                <h2><?= e(t('videos.title')) ?></h2>
            </div>
        </div>
        <p class="videos-lede"><?= e(t('videos.lede')) ?></p>
        <div class="device-stage<?= ($films === [] || $clips === []) ? ' is-single' : '' ?>">
            <?php if ($films !== []): ?>
            <article class="device device-mac" data-mac>
                <h3><?= e(t('videos.horizontal')) ?></h3>
                <div class="mac-shell" data-mac-screen>
                    <div class="mac-display" tabindex="0">
                        <video data-mac-video preload="auto" playsinline<?php if (!empty($first['poster_path'])): ?> poster="<?= e(video_asset_url((int) $first['id'], 'image')) ?>"<?php endif; ?> src="<?= e(video_public_file_url($first)) ?>"></video>
                        <p class="mac-veil" data-mac-loading hidden><?= e(t('videos.loading')) ?></p>
                        <p class="mac-veil mac-error" data-mac-error data-no-picture="<?= e(t('videos.no_picture')) ?>" hidden><?= e(t('videos.unavailable')) ?></p>
                        <button type="button" class="mac-play" data-mac-play data-play="<?= e(t('videos.play')) ?>" data-pause="<?= e(t('videos.pause')) ?>" aria-label="<?= e(t('videos.play')) ?>"><span class="mac-icon mac-icon-play" aria-hidden="true"></span><span class="mac-icon mac-icon-pause" aria-hidden="true"></span></button>
                        <button type="button" class="clip-nav clip-prev" data-mac-prev aria-label="<?= e(t('videos.previous')) ?>">‹</button>
                        <button type="button" class="clip-nav clip-next" data-mac-next aria-label="<?= e(t('videos.next')) ?>">›</button>
                        <div class="mac-controls">
                            <button type="button" data-mac-play data-play="<?= e(t('videos.play')) ?>" data-pause="<?= e(t('videos.pause')) ?>" aria-label="<?= e(t('videos.play')) ?>"><span class="mac-icon mac-icon-play" aria-hidden="true"></span><span class="mac-icon mac-icon-pause" aria-hidden="true"></span></button>
                            <span data-mac-time>0:00</span>
                            <input data-mac-seek type="range" min="0" max="1000" value="0" aria-label="<?= e(t('videos.seek')) ?>">
                            <span data-mac-duration><?= e(format_video_duration(isset($first['duration_seconds']) ? (int) $first['duration_seconds'] : null) ?: '0:00') ?></span>
                            <button type="button" data-mac-mute aria-label="<?= e(t('videos.mute')) ?>" aria-pressed="false"><span aria-hidden="true">♫</span></button>
                            <input data-mac-volume class="mac-volume" type="range" min="0" max="1" step="0.05" value="1" aria-label="<?= e(t('videos.volume')) ?>">
                            <button type="button" data-mac-theater data-label="<?= e(t('videos.theater')) ?>" data-exit="<?= e(t('videos.exit_theater')) ?>" aria-pressed="false"><?= e(t('videos.theater')) ?></button>
                            <button type="button" data-mac-full data-label="<?= e(t('videos.fullscreen')) ?>" data-exit="<?= e(t('videos.exit_fullscreen')) ?>" aria-pressed="false"><?= e(t('videos.fullscreen')) ?></button>
                        </div>
                    </div>
                </div>
                <div class="mac-foot" aria-hidden="true"></div>
                <div class="mac-copy-row">
                    <div class="mac-copy" data-mac-copy>
                        <strong><?= e((string) $first['title']) ?></strong>
                        <?php if (!empty($first['description'])): ?><p><?= e((string) $first['description']) ?></p><?php endif; ?>
                    </div>
                    <?php if (can_download_hosted_video($first)): ?>
                        <a class="btn btn-sm mac-download" data-mac-download href="<?= e(video_download_url((int) $first['id'])) ?>"><?= icon('download', 16) ?> <?= e(t('videos.download')) ?></a>
                    <?php endif; ?>
                </div>
                <ol class="mac-playlist" data-mac-playlist aria-label="<?= e(t('videos.playlist')) ?>">
                    <?php foreach ($films as $i => $film): ?>
                    <?php
                        $cat = $categories[(string) ($film['category'] ?? '')] ?? '';
                        $duration = format_video_duration(isset($film['duration_seconds']) ? (int) $film['duration_seconds'] : null);
                    ?>
                    <li>
                        <button type="button" class="mac-item<?= $i === 0 ? ' is-active' : '' ?>" data-mac-item data-src="<?= e(video_public_file_url($film)) ?>" data-poster="<?= e(!empty($film['poster_path']) ? video_asset_url((int) $film['id'], 'image') : '') ?>" data-title="<?= e((string) $film['title']) ?>" data-description="<?= e((string) ($film['description'] ?? '')) ?>" data-meta="<?= e(trim($cat . ($duration !== '' ? ' · ' . $duration : ''))) ?>"<?php if (can_download_hosted_video($film)): ?> data-download="<?= e(video_download_url((int) $film['id'])) ?>"<?php endif; ?>>
                            <?php if (!empty($film['poster_path'])): ?>
                                <img src="<?= e(video_asset_url((int) $film['id'], 'image')) ?>" alt="" loading="lazy" decoding="async">
                            <?php else: ?>
                                <span class="mac-thumb" aria-hidden="true"></span>
                            <?php endif; ?>
                            <span>
                                <strong><?= e((string) $film['title']) ?></strong>
                                <em><?= e(trim($cat . ($duration !== '' ? ' · ' . $duration : '')) ?: t('videos.horizontal')) ?></em>
                            </span>
                        </button>
                    </li>
                    <?php endforeach; ?>
                </ol>
            </article>
            <?php endif; ?>

            <?php if ($clips !== []): ?>
            <?php
                $payload = [];
                foreach ($clips as $clip) {
                    $player = tiktok_player_url((string) $clip['video_id']);
                    $page = tiktok_public_link($clip);
                    if ($player === '' || $page === '') {
                        continue;
                    }
                    $payload[] = [
                        'id' => (string) $clip['video_id'],
                        'embed' => $player,
                        'url' => $page,
                        'username' => (string) ($clip['username'] ?? ''),
                        'avatar' => !empty($clip['avatar_path']) ? video_asset_url((int) $clip['id'], 'image', 'tiktok') : '',
                        'caption' => video_visible_caption((string) ($clip['caption'] ?? '')),
                        'category' => (string) ($categories[(string) ($clip['category'] ?? '')] ?? ''),
                        'likes' => max(0, (int) ($clip['like_count'] ?? 0)),
                    ];
                }
                $active = $payload[0] ?? null;
            ?>
            <?php if ($active): ?>
            <article class="device device-phone" data-phone data-copied="<?= e(t('videos.copied')) ?>" data-copy-fail="<?= e(t('videos.copy_fail')) ?>" data-follow="<?= e(t('videos.follow')) ?>" data-following="<?= e(t('videos.following')) ?>" data-like="<?= e(t('videos.like')) ?>" data-liked="<?= e(t('videos.liked')) ?>" data-save="<?= e(t('videos.save')) ?>" data-saved="<?= e(t('videos.saved')) ?>">
                <h3><?= e(t('videos.vertical')) ?></h3>
                <div class="phone-shell">
                    <i class="phone-side phone-silent" aria-hidden="true"></i>
                    <i class="phone-side phone-volup" aria-hidden="true"></i>
                    <i class="phone-side phone-voldown" aria-hidden="true"></i>
                    <i class="phone-side phone-power" aria-hidden="true"></i>
                    <div class="phone-screen" data-phone-screen>
                        <iframe data-tiktok-frame title="<?= e(t('videos.tiktok_title', ['user' => $active['username']])) ?>" src="<?= e($active['embed']) ?>" allow="autoplay; fullscreen; encrypted-media; picture-in-picture" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                        <div class="phone-island" aria-hidden="true"></div>
                        <span class="tiktok-logo" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M14.4 3.2c.5 2.6 1.9 4.4 4.4 4.9v2.7a7 7 0 0 1-4.3-1.4v6.4a5.5 5.5 0 1 1-5.5-5.5c.3 0 .7 0 1 .1v2.7a2.8 2.8 0 1 0 2 2.7V3.2h2.4z"/></svg></span>
                        <div class="phone-status" aria-hidden="true">
                            <span data-phone-time>9:41</span>
                            <span class="phone-glyphs">
                                <svg viewBox="0 0 18 12" aria-hidden="true"><rect x="0" y="7" width="3" height="5" rx="0.6"/><rect x="4.5" y="5" width="3" height="7" rx="0.6"/><rect x="9" y="2.5" width="3" height="9.5" rx="0.6"/><rect x="13.5" y="0" width="3" height="12" rx="0.6"/></svg>
                                <svg viewBox="0 0 16 12" aria-hidden="true"><path d="M8 3.2c2 0 3.8.8 5.1 2.1l1.2-1.3A8.8 8.8 0 0 0 8 1.2 8.8 8.8 0 0 0 1.7 4l1.2 1.3A7 7 0 0 1 8 3.2z"/><path d="M8 6.4c1.1 0 2.1.4 2.8 1.2l1.2-1.3A5.6 5.6 0 0 0 8 4.6a5.6 5.6 0 0 0-4 1.7l1.2 1.3A3.8 3.8 0 0 1 8 6.4z"/><circle cx="8" cy="10.2" r="1.5"/></svg>
                                <svg viewBox="0 0 25 12" aria-hidden="true"><rect x="0.6" y="1" width="20" height="10" rx="2" fill="none" stroke="currentColor" stroke-width="1.2"/><rect x="2" y="2.4" width="15" height="7.2" rx="1"/><path d="M22 4.2v3.6c.8-.3 1.6-1 1.6-1.8s-.8-1.5-1.6-1.8z"/></svg>
                            </span>
                        </div>
                        <button type="button" class="clip-nav clip-prev" data-tiktok-prev aria-label="<?= e(t('videos.previous')) ?>">‹</button>
                        <button type="button" class="clip-nav clip-next" data-tiktok-next aria-label="<?= e(t('videos.next')) ?>">›</button>
                        <button type="button" class="phone-toggle" data-tiktok-toggle data-play="<?= e(t('videos.play')) ?>" data-pause="<?= e(t('videos.pause')) ?>" aria-label="<?= e(t('videos.pause')) ?>"><span class="mac-icon mac-icon-play" aria-hidden="true"></span><span class="mac-icon mac-icon-pause" aria-hidden="true"></span></button>
                        <div class="phone-fallback" data-tiktok-fallback hidden>
                            <p><?= e(t('videos.embed_failed')) ?></p>
                            <a data-tiktok-open href="<?= e($active['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('videos.open_tiktok')) ?></a>
                        </div>
                        <div class="phone-loading" data-tiktok-loading hidden><?= e(t('videos.loading')) ?></div>
                        <div class="phone-shade" data-tiktok-likezone aria-hidden="true"></div>
                        <div class="phone-burst" data-tiktok-burst aria-hidden="true"></div>
                        <div class="phone-rail">
                            <button type="button" class="phone-avatar" data-tiktok-follow aria-pressed="false" aria-label="<?= e(t('videos.follow')) ?>">
                                <img data-tiktok-avatar alt=""<?= $active['avatar'] !== '' ? ' src="' . e($active['avatar']) . '"' : ' hidden' ?>>
                                <span class="phone-letter" data-tiktok-letter<?= $active['avatar'] !== '' ? ' hidden' : '' ?>><?= e(strtoupper(substr((string) $active['username'], 0, 1))) ?></span>
                                <span class="phone-plus" data-tiktok-follow-label aria-hidden="true">+</span>
                            </button>
                            <button type="button" data-tiktok-like aria-pressed="false" aria-label="<?= e(t('videos.like')) ?>">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-6.7-4.2-6.7-8.6A3.8 3.8 0 0 1 12 9.6a3.8 3.8 0 0 1 6.7 2.8C18.7 16.8 12 21 12 21z"/></svg>
                                <em data-tiktok-likes title="<?= e(t('videos.display_count')) ?>"><?= (int) $active['likes'] ?></em>
                            </button>
                            <button type="button" data-tiktok-comments aria-expanded="false" aria-label="<?= e(t('videos.comments')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5.5h14a1 1 0 0 1 1 1V15a1 1 0 0 1-1 1H9.2L5 19.2V5.5z"/></svg></button>
                            <button type="button" data-tiktok-save aria-pressed="false" aria-label="<?= e(t('videos.save')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3.5h10a1 1 0 0 1 1 1V21l-6-3.2L6 21V4.5a1 1 0 0 1 1-1z"/></svg></button>
                            <button type="button" data-tiktok-share aria-label="<?= e(t('videos.share')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4.2 20.2 11 14 17.8v-3.4c-4.4.2-7.4 1.8-9.6 5.2.8-5.2 3.4-9.4 9.6-10.2V4.2z"/></svg></button>
                        </div>
                        <div class="phone-caption">
                            <strong data-tiktok-user>@<?= e($active['username']) ?></strong>
                            <p data-tiktok-caption><?= e(video_visible_caption((string) $active['caption'])) ?></p>
                            <p class="phone-event" data-tiktok-category><?= e($active['category']) ?></p>
                        </div>
                        <span class="phone-home" aria-hidden="true"></span>
                        <div class="phone-drawer" data-tiktok-drawer hidden>
                            <div class="phone-drawer-head">
                                <strong><?= e(t('videos.comments')) ?></strong>
                                <button type="button" data-tiktok-drawer-close aria-label="<?= e(t('videos.close_comments')) ?>">×</button>
                            </div>
                            <p><?= e(t('videos.comments_empty')) ?></p>
                        </div>
                    </div>
                </div>
                <div class="phone-switch">
                    <button type="button" data-tiktok-prev aria-label="<?= e(t('videos.previous')) ?>">↑</button>
                    <ol data-tiktok-selector aria-label="<?= e(t('videos.playlist')) ?>">
                        <?php foreach ($payload as $i => $clip): ?>
                        <li><button type="button" data-tiktok-pick="<?= $i ?>" class="<?= $i === 0 ? 'is-active' : '' ?>" aria-label="<?= e('@' . $clip['username']) ?>"><?= $i + 1 ?></button></li>
                        <?php endforeach; ?>
                    </ol>
                    <button type="button" data-tiktok-next aria-label="<?= e(t('videos.next')) ?>">↓</button>
                </div>
                <script type="application/json" data-tiktok-list><?= json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
            </article>
            <?php endif; ?>
            <?php endif; ?>
        </div>
        <p class="videos-toast" data-videos-toast role="status" hidden></p>
    </div>
</section>
    <?php
}
