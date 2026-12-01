<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/admin-layout.php';
require_once dirname(__DIR__) . '/includes/videos.php';

admin_boot(['videos.view', 'videos.manage']);

function videos_finish(string $path): void
{
    $ajax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    if ($ajax) {
        json_response(['ok' => true, 'redirect' => url($path)]);
    }
    header('Location: ' . (preg_match('#^https?://#i', $path) ? $path : url($path)));
    exit;
}

$tab = request_str('tab') === 'tiktok' ? 'tiktok' : 'horizontal';
$editFilm = null;
$editClip = null;
$filmId = request_int('edit_video');
$clipId = request_int('edit_tiktok');
if ($filmId > 0) {
    $editFilm = find_horizontal_video($filmId);
    $tab = 'horizontal';
}
if ($clipId > 0) {
    $editClip = find_tiktok_video($clipId);
    $tab = 'tiktok';
}

if (is_post()) {
    $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > 0 && $_POST === [] && $_FILES === []) {
        flash_set('error', 'The upload is larger than the server allows. Raise upload_max_filesize and post_max_size, then try again.');
        videos_finish('admin/videos.php');
    }
    require_csrf();
    require_permission('videos.manage');
    $action = posted('action');
    try {
        if ($action === 'delete_horizontal') {
            $row = find_horizontal_video(request_int('id'));
            if (!$row) {
                throw new InvalidArgumentException('Video not found.');
            }
            db()->prepare('DELETE FROM horizontal_videos WHERE id = ?')->execute([(int) $row['id']]);
            delete_upload((string) ($row['video_path'] ?? ''));
            delete_upload((string) ($row['poster_path'] ?? ''));
            log_audit('video.delete', 'horizontal_video', (int) $row['id'], (string) ($row['title'] ?? ''));
            flash_set('success', 'Video deleted.');
            videos_finish('admin/videos.php?tab=horizontal');
        }
        if ($action === 'delete_tiktok') {
            $row = find_tiktok_video(request_int('id'));
            if (!$row) {
                throw new InvalidArgumentException('TikTok video not found.');
            }
            db()->prepare('DELETE FROM tiktok_videos WHERE id = ?')->execute([(int) $row['id']]);
            delete_upload((string) ($row['avatar_path'] ?? ''));
            log_audit('video.delete', 'tiktok_video', (int) $row['id'], (string) ($row['video_id'] ?? ''));
            flash_set('success', 'TikTok video deleted.');
            videos_finish('admin/videos.php?tab=tiktok');
        }
        if ($action === 'save_horizontal') {
            $id = posted('id') !== '' ? (int) posted('id') : 0;
            $existing = $id > 0 ? find_horizontal_video($id) : null;
            if ($id > 0 && !$existing) {
                throw new InvalidArgumentException('Video not found.');
            }
            $title = posted('title');
            if ($title === '' || strlen($title) > 180) {
                throw new InvalidArgumentException('A title is required.');
            }
            $description = posted('description');
            if (strlen($description) > 4000) {
                throw new InvalidArgumentException('The description is too long.');
            }
            $visibility = posted_visibility($existing);
            $published = published_flag_for_visibility($visibility);
            $order = max(0, min(9999, (int) posted('display_order')));
            $duration = posted('duration_seconds') === '' ? null : max(0, (int) posted('duration_seconds'));
            $previousVideo = (string) ($existing['video_path'] ?? '');
            $previousPoster = (string) ($existing['poster_path'] ?? '');
            $videoPath = $previousVideo;
            $posterPath = $previousPoster;
            $uploaded = [];
            try {
            if (!empty($_FILES['video']['name'])) {
                $upload = store_video_upload($_FILES['video']);
                if (!$upload['ok']) {
                    throw new InvalidArgumentException((string) $upload['error']);
                }
                $uploaded[] = (string) $upload['path'];
                $videoPath = (string) $upload['path'];
            }
            if ($videoPath === '' || video_safe_file($videoPath, 'video-files') === null) {
                throw new InvalidArgumentException('Upload an MP4 video.');
            }
            if (posted('remove_poster') === '1') {
                $posterPath = '';
            }
            if (!empty($_FILES['poster']['name'])) {
                $poster = store_upload($_FILES['poster'], 'video-posters');
                if (!$poster['ok']) {
                    throw new InvalidArgumentException((string) $poster['error']);
                }
                $uploaded[] = (string) $poster['path'];
                $posterPath = (string) $poster['path'];
            }
            if ($posterPath !== '' && video_safe_file($posterPath, 'video-posters') === null) {
                throw new InvalidArgumentException('The poster image is not available. Upload it again.');
            }
            $params = [
                $title,
                $description !== '' ? $description : null,
                $videoPath,
                $posterPath !== '' ? $posterPath : null,
                posted_video_category(),
                posted_video_event_id(),
                $duration,
                $order,
                $published,
                $visibility,
            ];
            if ($existing) {
                $params[] = (int) $existing['id'];
                db()->prepare('UPDATE horizontal_videos SET title=?, description=?, video_path=?, poster_path=?, category=?, event_id=?, duration_seconds=?, display_order=?, published=?, visibility=? WHERE id=?')->execute($params);
                $uploaded = [];
                log_audit('video.save', 'horizontal_video', (int) $existing['id'], $title);
                flash_set('success', 'Video updated.');
            } else {
                db()->prepare('INSERT INTO horizontal_videos (title, description, video_path, poster_path, category, event_id, duration_seconds, display_order, published, visibility) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute($params);
                $uploaded = [];
                log_audit('video.save', 'horizontal_video', (int) db()->lastInsertId(), $title);
                flash_set('success', 'Video added.');
            }
            if ($previousVideo !== '' && $previousVideo !== $videoPath) {
                delete_upload($previousVideo);
            }
            if ($previousPoster !== '' && $previousPoster !== $posterPath) {
                delete_upload($previousPoster);
            }
            videos_finish('admin/videos.php?tab=horizontal');
            } catch (Throwable $saveError) {
                discard_new_uploads($uploaded);
                throw $saveError;
            }
        }
        if ($action === 'save_tiktok') {
            $id = posted('id') !== '' ? (int) posted('id') : 0;
            $existing = $id > 0 ? find_tiktok_video($id) : null;
            if ($id > 0 && !$existing) {
                throw new InvalidArgumentException('TikTok video not found.');
            }
            $parsed = parse_tiktok_video_url(posted('original_url'));
            $dup = db()->prepare('SELECT id FROM tiktok_videos WHERE video_id = ? AND id != ?');
            $dup->execute([$parsed['video_id'], $existing ? (int) $existing['id'] : 0]);
            if ($dup->fetch()) {
                throw new InvalidArgumentException('That TikTok video is already in the list.');
            }
            $username = posted('username');
            if ($username === '') {
                $username = $parsed['username'];
            }
            $username = ltrim($username, '@');
            if ($username === '' || strlen($username) > 80 || !preg_match('/^[A-Za-z0-9._]+$/', $username) || $username === '.' || $username === '..' || str_contains($username, '..')) {
                throw new InvalidArgumentException('Enter a TikTok username using letters, numbers, dots, or underscores.');
            }
            $caption = posted('caption');
            if (strlen($caption) > 2000) {
                throw new InvalidArgumentException('The caption is too long.');
            }
            $visibility = posted_visibility($existing);
            $published = published_flag_for_visibility($visibility);
            $order = max(0, min(9999, (int) posted('display_order')));
            $likes = max(0, min(2147483647, (int) posted('like_count')));
            $previousAvatar = (string) ($existing['avatar_path'] ?? '');
            $avatar = $previousAvatar;
            $uploaded = [];
            try {
            if (posted('remove_avatar') === '1') {
                $avatar = '';
            }
            if (!empty($_FILES['avatar']['name'])) {
                $upload = store_upload($_FILES['avatar'], 'video-avatars');
                if (!$upload['ok']) {
                    throw new InvalidArgumentException((string) $upload['error']);
                }
                $uploaded[] = (string) $upload['path'];
                $avatar = (string) $upload['path'];
            }
            if ($avatar !== '' && video_safe_file($avatar, 'video-avatars') === null) {
                throw new InvalidArgumentException('The profile image is not available. Upload it again.');
            }
            $params = [
                $parsed['video_id'],
                $parsed['url'],
                $username,
                $avatar !== '' ? $avatar : null,
                $caption !== '' ? $caption : null,
                posted_video_category(),
                posted_video_event_id(),
                $likes,
                $order,
                $published,
                $visibility,
            ];
            if ($existing) {
                $params[] = (int) $existing['id'];
                db()->prepare('UPDATE tiktok_videos SET video_id=?, original_url=?, username=?, avatar_path=?, caption=?, category=?, event_id=?, like_count=?, display_order=?, published=?, visibility=? WHERE id=?')->execute($params);
                $uploaded = [];
                log_audit('video.save', 'tiktok_video', (int) $existing['id'], $parsed['video_id']);
                flash_set('success', 'TikTok video updated.');
            } else {
                db()->prepare('INSERT INTO tiktok_videos (video_id, original_url, username, avatar_path, caption, category, event_id, like_count, display_order, published, visibility) VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute($params);
                $uploaded = [];
                log_audit('video.save', 'tiktok_video', (int) db()->lastInsertId(), $parsed['video_id']);
                flash_set('success', 'TikTok video added.');
            }
            if ($previousAvatar !== '' && $previousAvatar !== $avatar) {
                delete_upload($previousAvatar);
            }
            videos_finish('admin/videos.php?tab=tiktok');
            } catch (Throwable $saveError) {
                discard_new_uploads($uploaded);
                throw $saveError;
            }
        }
    } catch (InvalidArgumentException $e) {
        flash_set('error', $e->getMessage());
        videos_finish('admin/videos.php?tab=' . (str_contains($action, 'tiktok') ? 'tiktok' : 'horizontal'));
    } catch (Throwable $e) {
        app_log($e->getMessage());
        flash_set('error', 'Unable to save changes. Please try again.');
        videos_finish('admin/videos.php');
    }
}

$films = table_exists(db(), 'horizontal_videos')
    ? db()->query('SELECT * FROM horizontal_videos ORDER BY display_order ASC, id DESC')->fetchAll()
    : [];
$clips = table_exists(db(), 'tiktok_videos')
    ? db()->query('SELECT * FROM tiktok_videos ORDER BY display_order ASC, id DESC')->fetchAll()
    : [];
$events = video_event_options();
$categories = video_categories();

admin_header('Videos', 'videos');
admin_page_head('Horizontal videos are hosted here. TikTok entries stay on TikTok and only the official player is embedded.');
?>

<div class="row-actions" style="margin-bottom:1rem">
    <a class="btn btn-sm<?= $tab === 'horizontal' ? '' : ' btn-ghost' ?>" href="<?= e(url('admin/videos.php?tab=horizontal')) ?>">Hosted videos</a>
    <a class="btn btn-sm<?= $tab === 'tiktok' ? '' : ' btn-ghost' ?>" href="<?= e(url('admin/videos.php?tab=tiktok')) ?>">TikTok videos</a>
</div>

<?php if ($tab === 'horizontal'): ?>
<?php if (can('videos.manage')): ?>
<div class="panel">
    <h2><?= $editFilm ? 'Edit hosted video' : 'Add hosted video' ?></h2>
    <form method="post" enctype="multipart/form-data" data-loading data-upload-progress>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_horizontal">
        <input type="hidden" name="id" value="<?= e((string) ($editFilm['id'] ?? '')) ?>">
        <div class="form-grid">
            <div class="form-group"><label>Title</label><input name="title" required maxlength="180" value="<?= e($editFilm['title'] ?? '') ?>"></div>
            <div class="form-group"><label>Display order</label><input type="number" name="display_order" min="0" max="9999" value="<?= e((string) ($editFilm['display_order'] ?? 0)) ?>"></div>
            <div class="form-group full"><label>Description</label><textarea name="description" maxlength="4000"><?= e($editFilm['description'] ?? '') ?></textarea></div>
            <div class="form-group"><label>MP4 video<?= $editFilm ? '' : '' ?></label><input type="file" name="video" accept="video/mp4,.mp4"<?= $editFilm ? '' : ' required' ?>></div>
            <div class="form-group"><label>Poster image</label><input type="file" name="poster" accept="image/jpeg,image/png,image/webp,image/gif"></div>
            <div class="form-group"><label>Category</label>
                <select name="category">
                    <?php foreach ($categories as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= (($editFilm['category'] ?? 'class') === $key) ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label>Event</label>
                <select name="event_id">
                    <option value="">None</option>
                    <?php foreach ($events as $event): ?>
                    <option value="<?= (int) $event['id'] ?>"<?= ((int) ($editFilm['event_id'] ?? 0) === (int) $event['id']) ? ' selected' : '' ?>><?= e((string) $event['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label>Duration in seconds</label><input type="number" name="duration_seconds" min="0" value="<?= e((string) ($editFilm['duration_seconds'] ?? '')) ?>" placeholder="Optional"></div>
            <?= visibility_select($editFilm) ?>
            <?php if (!empty($editFilm['poster_path'])): ?>
            <div class="form-group"><label><input type="checkbox" name="remove_poster" value="1"> Remove current poster</label></div>
            <?php endif; ?>
        </div>
        <div class="upload-progress" data-upload-status hidden>
            <div class="upload-progress-track" aria-hidden="true"><span class="upload-progress-bar"></span></div>
            <p class="upload-progress-meta" aria-live="polite"></p>
        </div>
        <div class="form-actions" style="margin-top:1rem">
            <button class="btn" type="submit"><?= $editFilm ? 'Save video' : 'Add video' ?></button>
            <?php if ($editFilm): ?><a class="btn btn-ghost" href="<?= e(url('admin/videos.php?tab=horizontal')) ?>">Cancel</a><?php endif; ?>
        </div>
    </form>
    <?php if ($editFilm): ?>
    <p class="muted">Detected file is stored on this site. Replacing the MP4 removes the previous file.</p>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if (!$films): ?>
    <?php admin_empty('No hosted videos yet.', 'Upload an MP4 and a poster, then publish it to the public site.'); ?>
<?php else: ?>
<div class="table-wrap">
    <table>
        <thead><tr><th>Title</th><th>Order</th><th>Visibility</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($films as $row): ?>
            <tr>
                <td><?= e((string) $row['title']) ?></td>
                <td><?= (int) $row['display_order'] ?></td>
                <td><?= admin_visibility_badge($row) ?></td>
                <td>
                    <?php if (can('videos.manage')): ?>
                    <div class="row-actions">
                        <a class="btn btn-sm btn-ghost" href="?tab=horizontal&edit_video=<?= (int) $row['id'] ?>">Edit</a>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete_horizontal"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button class="btn btn-sm btn-danger" data-confirm="This action cannot be undone." data-confirm-title="Delete video?">Delete</button></form>
                    </div>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php else: ?>
<?php if (can('videos.manage')): ?>
<div class="panel">
    <h2><?= $editClip ? 'Edit TikTok video' : 'Add TikTok video' ?></h2>
    <form method="post" enctype="multipart/form-data" data-loading>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_tiktok">
        <input type="hidden" name="id" value="<?= e((string) ($editClip['id'] ?? '')) ?>">
        <div class="form-grid">
            <div class="form-group full"><label>TikTok URL</label><input name="original_url" required value="<?= e($editClip['original_url'] ?? '') ?>" placeholder="https://www.tiktok.com/@name/video/1234567890"></div>
            <?php if ($editClip): ?>
            <div class="form-group full"><p class="muted">Video ID: <?= e((string) $editClip['video_id']) ?>. The player URL is built from this ID and is not entered by hand.</p></div>
            <?php endif; ?>
            <div class="form-group"><label>Username</label><input name="username" maxlength="80" value="<?= e($editClip['username'] ?? '') ?>" placeholder="Filled from the link if empty"></div>
            <div class="form-group"><label>Display order</label><input type="number" name="display_order" min="0" max="9999" value="<?= e((string) ($editClip['display_order'] ?? 0)) ?>"></div>
            <div class="form-group full"><label>Caption</label><textarea name="caption" maxlength="2000"><?= e($editClip['caption'] ?? '') ?></textarea></div>
            <div class="form-group"><label>Profile image</label><input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif"></div>
            <div class="form-group"><label>Display like count</label><input type="number" name="like_count" min="0" value="<?= e((string) ($editClip['like_count'] ?? 0)) ?>"><p class="muted">Shown beside the heart. This is not a TikTok count.</p></div>
            <div class="form-group"><label>Category</label>
                <select name="category">
                    <?php foreach ($categories as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= (($editClip['category'] ?? 'class') === $key) ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label>Event</label>
                <select name="event_id">
                    <option value="">None</option>
                    <?php foreach ($events as $event): ?>
                    <option value="<?= (int) $event['id'] ?>"<?= ((int) ($editClip['event_id'] ?? 0) === (int) $event['id']) ? ' selected' : '' ?>><?= e((string) $event['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?= visibility_select($editClip) ?>
            <?php if (!empty($editClip['avatar_path'])): ?>
            <div class="form-group"><label><input type="checkbox" name="remove_avatar" value="1"> Remove profile image</label></div>
            <?php endif; ?>
        </div>
        <div class="form-actions" style="margin-top:1rem">
            <button class="btn" type="submit"><?= $editClip ? 'Save TikTok video' : 'Add TikTok video' ?></button>
            <?php if ($editClip): ?><a class="btn btn-ghost" href="<?= e(url('admin/videos.php?tab=tiktok')) ?>">Cancel</a><?php endif; ?>
        </div>
    </form>
</div>
<?php endif; ?>
<?php if (!$clips): ?>
    <?php admin_empty('No TikTok videos yet.', 'Paste a tiktok.com video link. Short links without a numeric video ID are rejected.'); ?>
<?php else: ?>
<div class="table-wrap">
    <table>
        <thead><tr><th>Username</th><th>Video ID</th><th>Order</th><th>Visibility</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($clips as $row): ?>
            <tr>
                <td>@<?= e((string) $row['username']) ?></td>
                <td><?= e((string) $row['video_id']) ?></td>
                <td><?= (int) $row['display_order'] ?></td>
                <td><?= admin_visibility_badge($row) ?></td>
                <td>
                    <?php if (can('videos.manage')): ?>
                    <div class="row-actions">
                        <a class="btn btn-sm btn-ghost" href="?tab=tiktok&edit_tiktok=<?= (int) $row['id'] ?>">Edit</a>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete_tiktok"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button class="btn btn-sm btn-danger" data-confirm="This action cannot be undone." data-confirm-title="Delete TikTok video?">Delete</button></form>
                    </div>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php endif; ?>
<?php admin_footer(); ?>
