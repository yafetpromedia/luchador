<?php

declare(strict_types=1);

function gallery_download_audiences(): array
{
    return [
        'none' => 'Nobody',
        'class' => 'Class only',
        'public' => 'Anyone who can see it',
    ];
}

function gallery_download_for(array $row): string
{
    $value = strtolower(trim((string) ($row['download_for'] ?? '')));
    return isset(gallery_download_audiences()[$value]) ? $value : 'class';
}

function gallery_download_label(array|string $rowOrKey): string
{
    $key = is_array($rowOrKey) ? gallery_download_for($rowOrKey) : strtolower(trim($rowOrKey));
    return gallery_download_audiences()[$key] ?? gallery_download_audiences()['class'];
}

function posted_download_for(?array $existing = null): string
{
    $raw = strtolower(trim(posted('download_for')));
    if (isset(gallery_download_audiences()[$raw])) {
        return $raw;
    }
    return $existing ? gallery_download_for($existing) : 'class';
}

function find_gallery_photo(int $id): ?array
{
    if ($id < 1 || !table_exists(db(), 'gallery')) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM gallery WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Highest pin slot for public gallery (spots 1–N). */
function gallery_max_spot(): int
{
    return 8;
}

function gallery_public_limit(): int
{
    return 12;
}

function gallery_order_sql(): string
{
    $tail = column_exists(db(), 'gallery', 'display_order') ? 'display_order ASC, id DESC' : 'id DESC';
    if (!column_exists(db(), 'gallery', 'taken_on')) {
        return $tail;
    }
    // Newest photo date first, then the admin display order.
    return '(taken_on IS NULL) ASC, taken_on DESC, ' . $tail;
}

function gallery_display_order(array $row): int
{
    $order = (int) ($row['display_order'] ?? 0);
    $max = gallery_max_spot();
    return ($order >= 1 && $order <= $max) ? $order : 0;
}

/** Pin a photo into homepage/gallery slots 1–N, or clear with 0. */
function set_gallery_display_order(int $id, int $order): void
{
    if ($id < 1 || !table_exists(db(), 'gallery') || !column_exists(db(), 'gallery', 'display_order')) {
        throw new InvalidArgumentException('Photo ordering is not available yet.');
    }
    $order = max(0, min(gallery_max_spot(), $order));
    $row = find_gallery_photo($id);
    if (!$row) {
        throw new InvalidArgumentException('Photo not found.');
    }
    if ($order >= 1) {
        db()->prepare('UPDATE gallery SET display_order = 0 WHERE display_order = ? AND id != ?')
            ->execute([$order, $id]);
    }
    db()->prepare('UPDATE gallery SET display_order = ? WHERE id = ?')->execute([$order, $id]);
}

function update_gallery_taken_on(int $id, ?string $takenOn): void
{
    $row = find_gallery_photo($id);
    if (!$row) {
        throw new InvalidArgumentException('Photo not found.');
    }
    $takenOn = trim((string) $takenOn);
    if ($takenOn === '') {
        $value = null;
    } else {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $takenOn);
        if (!$dt || $dt->format('Y-m-d') !== $takenOn) {
            throw new InvalidArgumentException('Enter a valid photo date.');
        }
        $value = $takenOn;
    }
    db()->prepare('UPDATE gallery SET taken_on = ? WHERE id = ?')->execute([$value, $id]);
}

function can_view_gallery_photo(array $row): bool
{
    if (is_logged_in() && function_exists('has_staff_portal_access') && has_staff_portal_access()) {
        return true;
    }
    if (is_logged_in() && !is_student()) {
        return true;
    }
    $visibility = content_visibility_of($row);
    if ($visibility === 'public') {
        return true;
    }
    if ($visibility === 'private') {
        return is_logged_in();
    }
    return false;
}

function can_download_gallery_photo(array $row): bool
{
    if (!can_view_gallery_photo($row)) {
        return false;
    }
    if (is_logged_in() && function_exists('has_staff_portal_access') && has_staff_portal_access()) {
        return true;
    }
    if (is_logged_in() && !is_student()) {
        return true;
    }
    $policy = gallery_download_for($row);
    if ($policy === 'none') {
        return false;
    }
    if ($policy === 'public') {
        return true;
    }
    return is_logged_in();
}

function gallery_photo_url(int $id, bool $download = false, string $size = 'view'): string
{
    if ($download) {
        return url('gallery-photo.php?id=' . $id . '&download=1');
    }
    $size = in_array($size, ['thumb', 'view', 'full'], true) ? $size : 'view';
    $query = 'gallery-photo.php?id=' . $id;
    if ($size !== 'full') {
        $query .= '&size=' . $size;
    }
    return url($query);
}

function gallery_lightbox_attrs(array $item, bool $includeCategory = false): string
{
    $id = (int) ($item['id'] ?? 0);
    $src = $id > 0 ? gallery_photo_url($id, false, 'view') : url((string) ($item['image_path'] ?? ''));
    $caption = trim((string) (($item['caption'] ?? '') !== '' ? $item['caption'] : ($item['title'] ?? '')));
    $html = 'href="' . e($src) . '" data-lightbox data-caption="' . e($caption) . '"';
    $taken = trim((string) ($item['taken_on'] ?? ''));
    if ($taken !== '') {
        $html .= ' data-date="' . e(format_date($taken)) . '"';
    }
    if ($includeCategory) {
        $html .= ' data-category="' . e((string) ($item['category'] ?? 'class')) . '"';
    }
    if ($id > 0 && can_download_gallery_photo($item)) {
        $html .= ' data-download="' . e(gallery_photo_url($id, true)) . '"';
    }
    return $html;
}

function gallery_photo_tile(array $item, bool $includeCategory = false, bool $editorial = false): string
{
    $id = (int) ($item['id'] ?? 0);
    if ($id < 1 && trim((string) ($item['image_path'] ?? '')) === '') {
        return '';
    }
    $alt = (string) ($item['title'] ?? '');
    $img = '<img src="' . e(gallery_photo_url($id, false, 'thumb')) . '" alt="' . e($alt) . '" loading="lazy" decoding="async">';
    if (!$editorial) {
        return '<a ' . gallery_lightbox_attrs($item, $includeCategory) . '>' . $img . '</a>';
    }
    $caption = trim((string) ($item['caption'] ?? ''));
    $label = $caption !== '' ? $caption : $alt;
    $date = trim((string) ($item['taken_on'] ?? ''));
    $meta = '<span class="film-cap"><strong>' . e($label) . '</strong>';
    if ($date !== '') {
        $meta .= '<em>' . e(format_date($date)) . '</em>';
    }
    $meta .= '</span>';
    return '<a class="film-shot" ' . gallery_lightbox_attrs($item, $includeCategory) . '>' . $img . $meta . '</a>';
}

/**
 * 4 rows × 3 columns (12 photos). Extra photos open in View more popup.
 */
function gallery_grid_html(array $items, bool $includeCategory = false, int $previewLimit = 12, bool $editorial = false): string
{
    if ($editorial) {
        return gallery_editorial_html($items, $includeCategory);
    }
    $tiles = [];
    foreach ($items as $item) {
        $tile = gallery_photo_tile($item, $includeCategory);
        if ($tile !== '') {
            $tiles[] = $tile;
        }
    }
    if ($tiles === []) {
        return '';
    }

    $previewLimit = max(1, $previewLimit);
    $preview = array_slice($tiles, 0, $previewLimit);
    $extra = array_slice($tiles, $previewLimit);
    $extraCount = count($extra);

    $html = '<div class="gallery-grid-wrap" data-download-label="' . e(t('gallery.download')) . '">';
    $html .= '<div class="masonry" data-gallery-grid>' . implode('', $preview) . '</div>';

    if ($extraCount > 0) {
        $moreLabel = str_replace('{n}', (string) $extraCount, t('gallery.view_more'));
        $html .= '<div class="event-album-actions">';
        $html .= '<button type="button" class="btn btn-ghost" data-album-more-open data-gallery-more-btn>' . e($moreLabel) . '</button>';
        $html .= '</div>';
        $html .= '<div class="album-more" hidden data-album-more data-gallery-more role="dialog" aria-modal="true" aria-label="' . e(t('gallery.more_photos')) . '">';
        $html .= '<div class="album-more-backdrop" data-album-more-close tabindex="-1"></div>';
        $html .= '<div class="album-more-panel">';
        $html .= '<div class="album-more-head">';
        $html .= '<strong>' . e(t('gallery.more_photos')) . '</strong>';
        $html .= '<button type="button" class="album-more-close" data-album-more-close aria-label="' . e(t('gallery.close_photos')) . '">';
        $html .= '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';
        $html .= '</button></div>';
        $html .= '<div class="masonry album-more-grid">' . implode('', $extra) . '</div>';
        $html .= '</div></div>';
    }

    $html .= '</div>';
    return $html;
}

/**
 * Spotted photos stay in spot order on the page. Photos without a spot
 * open from View more. With no spots, the first 12 stay on the page.
 *
 * @return array{0: array, 1: array}
 */
function gallery_public_groups(array $items): array
{
    $spots = [];
    $rest = [];
    foreach ($items as $item) {
        if (gallery_display_order($item) >= 1) {
            $spots[] = $item;
        } else {
            $rest[] = $item;
        }
    }
    usort($spots, static function (array $a, array $b): int {
        $order = gallery_display_order($a) <=> gallery_display_order($b);
        return $order !== 0 ? $order : ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
    });
    if ($spots !== []) {
        return [$spots, $rest];
    }
    $limit = gallery_public_limit();
    return [array_slice($rest, 0, $limit), array_slice($rest, $limit)];
}

function gallery_editorial_html(array $items, bool $includeCategory): string
{
    [$shown, $extra] = gallery_public_groups($items);
    $tiles = [];
    foreach ($shown as $item) {
        $tile = gallery_photo_tile($item, $includeCategory, true);
        if ($tile !== '') {
            $tiles[] = $tile;
        }
    }
    $more = [];
    foreach ($extra as $item) {
        $tile = gallery_photo_tile($item, $includeCategory, true);
        if ($tile !== '') {
            $more[] = $tile;
        }
    }
    if ($tiles === [] && $more === []) {
        return '';
    }

    $html = '<div class="gallery-grid-wrap film" data-download-label="' . e(t('gallery.download')) . '">';
    $html .= '<div class="film-masonry" data-gallery-grid>' . implode('', $tiles) . '</div>';
    if ($more !== []) {
        $moreLabel = str_replace('{n}', (string) count($more), t('gallery.view_more'));
        $html .= '<div class="event-album-actions">';
        $html .= '<button type="button" class="btn btn-ghost" data-album-more-open data-gallery-more-btn>' . e($moreLabel) . '</button>';
        $html .= '</div>';
        $html .= '<div class="album-more" hidden data-album-more data-gallery-more role="dialog" aria-modal="true" aria-label="' . e(t('gallery.more_photos')) . '">';
        $html .= '<div class="album-more-backdrop" data-album-more-close tabindex="-1"></div>';
        $html .= '<div class="album-more-panel">';
        $html .= '<div class="album-more-head"><strong>' . e(t('gallery.more_photos')) . '</strong>';
        $html .= '<button type="button" class="album-more-close" data-album-more-close aria-label="' . e(t('gallery.close_photos')) . '">';
        $html .= '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';
        $html .= '</button></div>';
        $html .= '<div class="film-masonry album-more-film">' . implode('', $more) . '</div>';
        $html .= '</div></div>';
    }
    $html .= '<p class="film-empty" hidden data-gallery-empty>' . e(t('gallery.empty_filter')) . '</p>';
    $html .= '</div>';
    return $html;
}

/** Max width/height for display derivatives. Full originals stay for download. */
function gallery_photo_size_max(string $size): int
{
    return match ($size) {
        'thumb' => 640,
        'view' => 1600,
        default => 0,
    };
}

function gallery_cache_dir(): string
{
    $dir = APP_ROOT . '/uploads/gallery/cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $deny = $dir . '/.htaccess';
    if (is_dir($dir) && !is_file($deny)) {
        @file_put_contents($deny, "Require all denied\n");
    }
    return $dir;
}

/**
 * Build or reuse a smaller JPEG for fast grid/lightbox viewing.
 * Returns absolute path to derivative, or null to stream the original.
 */
function gallery_photo_derivative(string $fullPath, string $relative, string $size): ?string
{
    $max = gallery_photo_size_max($size);
    if ($max < 1 || !is_file($fullPath) || !extension_loaded('gd')) {
        return null;
    }

    $mtime = (int) filemtime($fullPath);
    $orientation = image_exif_orientation($fullPath);
    $key = substr(hash('sha256', $relative . '|' . $size . '|' . $mtime . '|o' . $orientation . '|v2'), 0, 40);
    $cachePath = gallery_cache_dir() . '/' . $key . '.jpg';
    if (is_file($cachePath) && filesize($cachePath) > 0) {
        return $cachePath;
    }

    $loaded = image_load_gd($fullPath);
    if ($loaded === null) {
        return null;
    }
    [$source, $mime] = $loaded;
    $oriented = image_apply_exif_orientation($source, $orientation);
    if ($oriented === false) {
        imagedestroy($source);
        return null;
    }
    if ($oriented !== $source) {
        imagedestroy($source);
        $source = $oriented;
    }

    $width = imagesx($source);
    $height = imagesy($source);
    if ($width < 1 || $height < 1) {
        imagedestroy($source);
        return null;
    }
    if ($width <= $max && $height <= $max && $mime === 'image/jpeg' && $orientation <= 1) {
        imagedestroy($source);
        return null;
    }

    $scale = min(1, $max / max($width, $height));
    $newW = max(1, (int) round($width * $scale));
    $newH = max(1, (int) round($height * $scale));
    $canvas = imagecreatetruecolor($newW, $newH);
    if ($canvas === false) {
        imagedestroy($source);
        return null;
    }
    $white = imagecolorallocate($canvas, 255, 255, 255);
    if ($white !== false) {
        imagefill($canvas, 0, 0, $white);
    }
    imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newW, $newH, $width, $height);
    imagedestroy($source);

    $ok = imagejpeg($canvas, $cachePath, 82);
    imagedestroy($canvas);
    if (!$ok || !is_file($cachePath)) {
        return null;
    }
    return $cachePath;
}

function gallery_rotate_photo(int $id, int $degrees = 90): bool
{
    $row = find_gallery_photo($id);
    if (!$row) {
        return false;
    }
    $relative = str_replace('\\', '/', trim((string) ($row['image_path'] ?? '')));
    if ($relative === '' || str_contains($relative, '..') || !str_starts_with($relative, 'uploads/gallery/')) {
        return false;
    }
    $full = APP_ROOT . '/' . $relative;
    if (!is_file($full)) {
        return false;
    }
    return rotate_image_file($full, $degrees);
}

function gallery_download_filename(array $row, string $ext): string
{
    $title = preg_replace('/[^a-zA-Z0-9]+/', '-', (string) ($row['title'] ?? 'photo')) ?? 'photo';
    $title = trim($title, '-') ?: 'photo';
    $ext = strtolower($ext);
    if ($ext === '') {
        $ext = 'jpg';
    }
    return $title . '-' . (int) ($row['id'] ?? 0) . '.' . $ext;
}

function stream_gallery_photo(int $id, bool $download = false, string $size = 'full'): void
{
    $row = find_gallery_photo($id);
    if (!$row) {
        http_response_code(404);
        echo 'Photo not found.';
        exit;
    }
    if (!can_view_gallery_photo($row)) {
        if (!is_logged_in()) {
            require_login();
        }
        deny_access('You cannot view this photo.');
    }
    if ($download && !can_download_gallery_photo($row)) {
        deny_access('You cannot download this photo.');
    }

    $relative = str_replace('\\', '/', trim((string) ($row['image_path'] ?? '')));
    if ($relative === '' || str_contains($relative, '..') || !str_starts_with($relative, 'uploads/gallery/')) {
        http_response_code(404);
        echo 'Photo not found.';
        exit;
    }
    $full = APP_ROOT . '/' . $relative;
    if (!is_file($full)) {
        http_response_code(404);
        echo 'Photo not found.';
        exit;
    }

    $size = $download ? 'full' : (in_array($size, ['thumb', 'view', 'full'], true) ? $size : 'view');
    $servePath = $full;
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($full);
    $allowed = upload_allowed_types();
    $ext = isset($allowed[$mime]) ? $allowed[$mime] : strtolower(pathinfo($full, PATHINFO_EXTENSION));

    if ($size !== 'full') {
        $derivative = gallery_photo_derivative($full, $relative, $size);
        if ($derivative !== null) {
            $servePath = $derivative;
            $mime = 'image/jpeg';
            $ext = 'jpg';
        }
    }

    if (!isset($allowed[$mime]) && $mime !== 'image/jpeg') {
        $mime = 'application/octet-stream';
    }

    $length = filesize($servePath);
    header('Content-Type: ' . $mime);
    if ($length !== false) {
        header('Content-Length: ' . (string) $length);
    }
    header('X-Content-Type-Options: nosniff');
    if ($download) {
        header('Content-Disposition: attachment; filename="' . gallery_download_filename($row, $ext) . '"');
        header('Cache-Control: private, no-store');
    } else {
        header('Content-Disposition: inline; filename="' . gallery_download_filename($row, $ext) . '"');
        $cache = content_visibility_of($row) === 'public' ? 'public, max-age=604800' : 'private, max-age=86400';
        header('Cache-Control: ' . $cache);
    }
    readfile($servePath);
    exit;
}
