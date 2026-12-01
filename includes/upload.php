<?php

declare(strict_types=1);

function upload_allowed_types(): array
{
    return [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
}

function upload_max_bytes(): int
{
    return 20 * 1024 * 1024;
}

function upload_bytes_label(int $bytes): string
{
    return (string) (int) round($bytes / (1024 * 1024)) . ' MB';
}

function upload_max_label(): string
{
    return upload_bytes_label(upload_max_bytes());
}

function uploaded_file_list(string $key): array
{
    if (empty($_FILES[$key]) || !isset($_FILES[$key]['name'])) {
        return [];
    }
    $names = $_FILES[$key]['name'];
    if (!is_array($names)) {
        return [$_FILES[$key]];
    }
    $files = [];
    foreach ($names as $i => $name) {
        if ($name === '' || (int) ($_FILES[$key]['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $files[] = [
            'name' => (string) $name,
            'type' => (string) ($_FILES[$key]['type'][$i] ?? ''),
            'tmp_name' => (string) ($_FILES[$key]['tmp_name'][$i] ?? ''),
            'error' => (int) ($_FILES[$key]['error'][$i] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int) ($_FILES[$key]['size'][$i] ?? 0),
        ];
    }
    return $files;
}

function store_upload(array $file, string $folder, int $maxBytes = 0): array
{
    $maxBytes = $maxBytes > 0 ? $maxBytes : upload_max_bytes();
    $tooLarge = 'The file is too large. Maximum size is ' . upload_bytes_label($maxBytes) . '.';
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'No file was uploaded.'];
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'error' => $tooLarge];
    }
    if ($error !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'The file could not be uploaded.'];
    }
    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        return ['ok' => false, 'error' => $tooLarge];
    }

    $tmp = $file['tmp_name'] ?? '';
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Invalid upload.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    $allowed = upload_allowed_types();
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, WEBP, and GIF images are allowed.'];
    }
    if (@getimagesize($tmp) === false) {
        return ['ok' => false, 'error' => 'The file is not a valid image.'];
    }

    $ext = $allowed[$mime];
    $original = (string) ($file['name'] ?? '');
    $originalExt = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $extMap = ['jpeg' => 'jpg', 'jpg' => 'jpg', 'png' => 'png', 'webp' => 'webp', 'gif' => 'gif'];
    if (!isset($extMap[$originalExt]) || $extMap[$originalExt] !== $ext) {
        // MIME is source of truth; extension mismatch is still rejected.
        return ['ok' => false, 'error' => 'The file type does not match the file extension.'];
    }

    $folder = preg_replace('/[^a-z0-9_-]/i', '', $folder) ?: 'misc';
    $dir = APP_ROOT . '/uploads/' . $folder;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Upload folder could not be created.'];
    }
    if (in_array($folder, ['payments', 'gallery', 'video-files', 'video-posters', 'video-avatars'], true)) {
        $deny = $dir . '/.htaccess';
        if (!is_file($deny)) {
            @file_put_contents($deny, "Require all denied\n");
        }
    }

    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest = $dir . '/' . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        return ['ok' => false, 'error' => 'The file could not be saved.'];
    }

    normalize_image_orientation($dest);

    return [
        'ok' => true,
        'path' => 'uploads/' . $folder . '/' . $name,
        'filename' => $name,
    ];
}

function image_exif_orientation(string $path): int
{
    if (!is_file($path) || !function_exists('exif_read_data')) {
        return 1;
    }
    $exif = @exif_read_data($path);
    $orientation = (int) ($exif['Orientation'] ?? 1);
    return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
}

/** @param \GdImage $image @return \GdImage|false */
function image_apply_exif_orientation($image, int $orientation)
{
    switch ($orientation) {
        case 2:
            imageflip($image, IMG_FLIP_HORIZONTAL);
            return $image;
        case 3:
            return imagerotate($image, 180, 0);
        case 4:
            imageflip($image, IMG_FLIP_VERTICAL);
            return $image;
        case 5:
            imageflip($image, IMG_FLIP_HORIZONTAL);
            return imagerotate($image, 270, 0);
        case 6:
            return imagerotate($image, 270, 0);
        case 7:
            imageflip($image, IMG_FLIP_HORIZONTAL);
            return imagerotate($image, 90, 0);
        case 8:
            return imagerotate($image, 90, 0);
        default:
            return $image;
    }
}

/** @return array{0:\GdImage,1:string}|null */
function image_load_gd(string $path): ?array
{
    if (!extension_loaded('gd') || !is_file($path)) {
        return null;
    }
    $info = @getimagesize($path);
    if ($info === false) {
        return null;
    }
    $mime = (string) ($info['mime'] ?? '');
    $image = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($path),
        'image/png' => @imagecreatefrompng($path),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
        'image/gif' => @imagecreatefromgif($path),
        default => false,
    };
    if ($image === false) {
        return null;
    }
    return [$image, $mime];
}

/** @param \GdImage $image */
function image_save_gd($image, string $path, string $mime): bool
{
    return match ($mime) {
        'image/jpeg' => imagejpeg($image, $path, 90),
        'image/png' => imagepng($image, $path, 6),
        'image/webp' => function_exists('imagewebp') ? imagewebp($image, $path, 90) : false,
        'image/gif' => imagegif($image, $path),
        default => false,
    };
}

/** Bake EXIF orientation into pixels so photos display upright everywhere. */
function normalize_image_orientation(string $path): bool
{
    $orientation = image_exif_orientation($path);
    if ($orientation <= 1) {
        return false;
    }
    $loaded = image_load_gd($path);
    if ($loaded === null) {
        return false;
    }
    [$image, $mime] = $loaded;
    $oriented = image_apply_exif_orientation($image, $orientation);
    if ($oriented === false) {
        imagedestroy($image);
        return false;
    }
    if ($oriented !== $image) {
        imagedestroy($image);
        $image = $oriented;
    }
    $ok = image_save_gd($image, $path, $mime);
    imagedestroy($image);
    return $ok;
}

/** Rotate an image file 90, 180, or 270 degrees clockwise. */
function rotate_image_file(string $path, int $degreesClockwise = 90): bool
{
    $degreesClockwise = ((int) $degreesClockwise) % 360;
    if (!in_array($degreesClockwise, [90, 180, 270], true)) {
        return false;
    }
    $loaded = image_load_gd($path);
    if ($loaded === null) {
        return false;
    }
    [$image, $mime] = $loaded;
    // GD imagerotate uses counter-clockwise degrees.
    $rotated = imagerotate($image, 360 - $degreesClockwise, 0);
    imagedestroy($image);
    if ($rotated === false) {
        return false;
    }
    $ok = image_save_gd($rotated, $path, $mime);
    imagedestroy($rotated);
    if ($ok) {
        @touch($path);
    }
    return $ok;
}

function video_upload_max_bytes(): int
{
    return 1024 * 1024 * 1024;
}

function upload_is_mp4(string $tmp): bool
{
    $handle = @fopen($tmp, 'rb');
    if ($handle === false) {
        return false;
    }
    $head = fread($handle, 64);
    fclose($handle);
    if (!is_string($head) || strlen($head) < 16 || substr($head, 4, 4) !== 'ftyp') {
        return false;
    }
    $box = unpack('N', substr($head, 0, 4));
    $boxSize = (int) ($box[1] ?? 0);
    // A real ftyp box starts at byte 0. Text that merely mentions "ftyp" is not an MP4.
    if ($boxSize < 16 || $boxSize > 4096) {
        return false;
    }
    $brands = ['isom', 'iso2', 'iso4', 'iso5', 'iso6', 'mp41', 'mp42', 'avc1', 'dash', 'M4V ', 'MSNV', 'mp71'];
    $major = substr($head, 8, 4);
    if (in_array($major, $brands, true)) {
        return true;
    }
    $compat = substr($head, 16, min($boxSize, strlen($head)) - 16);
    foreach ($brands as $brand) {
        if (str_contains($compat, $brand)) {
            return true;
        }
    }
    return false;
}

function store_video_upload(array $file): array
{
    $maxBytes = video_upload_max_bytes();
    $tooLarge = 'The video is too large. Maximum size is ' . upload_bytes_label($maxBytes) . '.';
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'No video was uploaded.'];
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'error' => $tooLarge];
    }
    if ($error !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'The video could not be uploaded.'];
    }
    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        return ['ok' => false, 'error' => $tooLarge];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Invalid upload.'];
    }
    $originalExt = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if ($originalExt !== 'mp4') {
        return ['ok' => false, 'error' => 'Only MP4 videos are allowed.'];
    }
    $sample = fopen($tmp, 'rb');
    $head = $sample ? fread($sample, 4096) : false;
    if (is_resource($sample)) {
        fclose($sample);
    }
    $mime = is_string($head) && $head !== '' ? (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($head) : '';
    $mimeOk = in_array($mime, ['video/mp4', 'application/mp4', 'application/octet-stream'], true);
    if (!$mimeOk || !upload_is_mp4($tmp)) {
        return ['ok' => false, 'error' => 'The file is not a valid MP4 video.'];
    }

    $dir = APP_ROOT . '/uploads/video-files';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Upload folder could not be created.'];
    }
    $deny = $dir . '/.htaccess';
    if (!is_file($deny)) {
        @file_put_contents($deny, "Require all denied\n");
    }
    $name = bin2hex(random_bytes(16)) . '.mp4';
    $dest = $dir . '/' . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        return ['ok' => false, 'error' => 'The video could not be saved.'];
    }
    @chmod($dest, 0644);
    video_faststart($dest);
    return ['ok' => true, 'path' => 'uploads/video-files/' . $name, 'filename' => $name];
}

/** Move the MP4 index to the front so playback can start without rewriting the picture. */
function video_faststart(string $path): bool
{
    if (!is_file($path) || is_link($path)) {
        return false;
    }
    $size = filesize($path);
    if ($size === false || $size < 16) {
        return false;
    }
    $in = fopen($path, 'rb');
    if ($in === false) {
        return false;
    }
    $boxes = [];
    $offset = 0;
    while ($offset + 8 <= $size) {
        if (fseek($in, $offset) !== 0) {
            break;
        }
        $header = fread($in, 8);
        if (!is_string($header) || strlen($header) < 8) {
            break;
        }
        $boxSize = unpack('N', substr($header, 0, 4))[1];
        $type = substr($header, 4, 4);
        $headerLen = 8;
        if ($boxSize === 1) {
            $extended = fread($in, 8);
            if (!is_string($extended) || strlen($extended) < 8) {
                break;
            }
            $hi = unpack('N', substr($extended, 0, 4))[1];
            $lo = unpack('N', substr($extended, 4, 4))[1];
            $boxSize = ($hi * 4294967296) + $lo;
            $headerLen = 16;
        } elseif ($boxSize === 0) {
            $boxSize = $size - $offset;
        }
        if ($boxSize < $headerLen || $offset + $boxSize > $size) {
            fclose($in);
            return false;
        }
        $boxes[] = ['type' => $type, 'offset' => $offset, 'size' => $boxSize];
        $offset += $boxSize;
    }
    $moov = null;
    $mdat = null;
    foreach ($boxes as $box) {
        if ($box['type'] === 'moov' && $moov === null) {
            $moov = $box;
        }
        if ($box['type'] === 'mdat' && $mdat === null) {
            $mdat = $box;
        }
    }
    if ($moov === null || $mdat === null || $moov['offset'] < $mdat['offset']) {
        fclose($in);
        return false;
    }
    if (fseek($in, $moov['offset']) !== 0) {
        fclose($in);
        return false;
    }
    $moovBytes = fread($in, $moov['size']);
    if (!is_string($moovBytes) || strlen($moovBytes) !== $moov['size']) {
        fclose($in);
        return false;
    }
    $moovBytes = video_shift_chunk_offsets($moovBytes, $moov['size']);
    $tmp = $path . '.fast';
    $out = fopen($tmp, 'wb');
    if ($out === false) {
        fclose($in);
        return false;
    }
    $copy = static function ($source, $target, int $from, int $length): bool {
        if ($length < 1 || fseek($source, $from) !== 0) {
            return $length < 1;
        }
        $left = $length;
        while ($left > 0) {
            $chunk = fread($source, (int) min(1048576, $left));
            if (!is_string($chunk) || $chunk === '') {
                return false;
            }
            if (fwrite($target, $chunk) === false) {
                return false;
            }
            $left -= strlen($chunk);
        }
        return true;
    };
    $ok = true;
    foreach ($boxes as $box) {
        if ($box['type'] === 'ftyp' && !$copy($in, $out, $box['offset'], $box['size'])) {
            $ok = false;
            break;
        }
    }
    if ($ok && fwrite($out, $moovBytes) === false) {
        $ok = false;
    }
    if ($ok) {
        foreach ($boxes as $box) {
            if ($box['type'] === 'ftyp' || $box['type'] === 'moov') {
                continue;
            }
            if (!$copy($in, $out, $box['offset'], $box['size'])) {
                $ok = false;
                break;
            }
        }
    }
    fclose($out);
    fclose($in);
    if (!$ok) {
        @unlink($tmp);
        return false;
    }
    $backup = $path . '.bak';
    if (!rename($path, $backup)) {
        @unlink($tmp);
        return false;
    }
    if (!rename($tmp, $path)) {
        @rename($backup, $path);
        @unlink($tmp);
        return false;
    }
    @unlink($backup);
    @chmod($path, 0644);
    return true;
}

function video_shift_chunk_offsets(string $data, int $delta): string
{
    $containers = ['moov' => true, 'trak' => true, 'mdia' => true, 'minf' => true, 'stbl' => true, 'edts' => true];
    $length = strlen($data);
    $position = 0;
    while ($position + 8 <= $length) {
        $size = unpack('N', substr($data, $position, 4))[1];
        $type = substr($data, $position + 4, 4);
        if ($size < 8 || $position + $size > $length) {
            break;
        }
        if ($type === 'stco' || $type === 'co64') {
            $count = unpack('N', substr($data, $position + 12, 4))[1];
            $width = $type === 'co64' ? 8 : 4;
            $at = $position + 16;
            for ($index = 0; $index < $count; $index++) {
                if ($at + $width > $position + $size) {
                    break;
                }
                if ($width === 4) {
                    $value = unpack('N', substr($data, $at, 4))[1] + $delta;
                    $data = substr_replace($data, pack('N', $value % 4294967296), $at, 4);
                } else {
                    $hi = unpack('N', substr($data, $at, 4))[1];
                    $lo = unpack('N', substr($data, $at + 4, 4))[1];
                    $value = ($hi * 4294967296) + $lo + $delta;
                    $data = substr_replace($data, pack('NN', intdiv($value, 4294967296), $value % 4294967296), $at, 8);
                }
                $at += $width;
            }
        } elseif (isset($containers[$type])) {
            $inner = video_shift_chunk_offsets(substr($data, $position + 8, $size - 8), $delta);
            $data = substr_replace($data, $inner, $position + 8, $size - 8);
        }
        $position += $size;
    }
    return $data;
}

function delete_upload(?string $relativePath): void
{
    if (!$relativePath) {
        return;
    }
    $relativePath = str_replace('\\', '/', $relativePath);
    if (str_contains($relativePath, '..') || !str_starts_with($relativePath, 'uploads/')) {
        return;
    }
    $full = APP_ROOT . '/' . $relativePath;
    if (is_file($full)) {
        @unlink($full);
    }
}

function media_url(?string $path, string $fallback = ''): string
{
    if ($path) {
        return url($path);
    }
    return $fallback;
}
