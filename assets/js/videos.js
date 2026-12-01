(() => {
    const root = document.querySelector('[data-videos]');
    if (!root) return;

    const toast = root.querySelector('[data-videos-toast]');
    let toastTimer = 0;
    const showToast = (message) => {
        if (!toast) return;
        toast.textContent = message;
        toast.hidden = false;
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(() => {
            toast.hidden = true;
        }, 2200);
    };

    const fitPhone = () => {
        const phone = root.querySelector('.phone-shell');
        const macShell = root.querySelector('[data-mac-screen]');
        const foot = root.querySelector('.mac-foot');
        if (!phone) return;
        if (window.innerWidth <= 980 || !macShell) {
            phone.style.height = '';
            return;
        }
        const height = macShell.getBoundingClientRect().height + (foot ? foot.getBoundingClientRect().height : 0);
        phone.style.height = Math.max(260, Math.round(height * 0.9)) + 'px';
    };
    fitPhone();
    window.addEventListener('resize', fitPhone);

    const mac = root.querySelector('[data-mac]');
    if (mac) {
        const video = mac.querySelector('[data-mac-video]');
        const display = mac.querySelector('.mac-display');
        const plays = Array.from(mac.querySelectorAll('[data-mac-play]'));
        const time = mac.querySelector('[data-mac-time]');
        const duration = mac.querySelector('[data-mac-duration]');
        const seek = mac.querySelector('[data-mac-seek]');
        const mute = mac.querySelector('[data-mac-mute]');
        const volume = mac.querySelector('[data-mac-volume]');
        const theater = mac.querySelector('[data-mac-theater]');
        const full = mac.querySelector('[data-mac-full]');
        const screen = mac.querySelector('[data-mac-screen]');
        const loading = mac.querySelector('[data-mac-loading]');
        const error = mac.querySelector('[data-mac-error]');
        if (error) error.dataset.default = error.textContent;
        const copy = mac.querySelector('[data-mac-copy]');
        const download = mac.querySelector('[data-mac-download]');
        const items = Array.from(mac.querySelectorAll('[data-mac-item]'));
        let seeking = false;

        const clock = (value) => {
            if (!Number.isFinite(value) || value < 0) return '0:00';
            const minutes = Math.floor(value / 60);
            const seconds = Math.floor(value % 60);
            return minutes + ':' + String(seconds).padStart(2, '0');
        };
        const paintPlay = () => {
            const playing = !video.paused && !video.ended;
            display.classList.toggle('is-playing', playing);
            plays.forEach((button) => {
                const label = playing ? (button.getAttribute('data-pause') || 'Pause') : (button.getAttribute('data-play') || 'Play');
                button.setAttribute('aria-label', label);
            });
        };
        const togglePlay = () => {
            if (video.paused || video.ended) {
                const attempt = video.play();
                if (attempt && typeof attempt.catch === 'function') attempt.catch(() => {});
            } else {
                video.pause();
            }
        };
        const paintMute = () => {
            const silent = video.muted || video.volume === 0;
            mute.setAttribute('aria-pressed', silent ? 'true' : 'false');
            mute.setAttribute('aria-label', silent ? 'Unmute' : 'Mute');
            if (!seeking && volume) volume.value = String(video.muted ? 0 : video.volume);
        };
        const paintTime = () => {
            time.textContent = clock(video.currentTime);
            if (Number.isFinite(video.duration) && video.duration > 0) {
                duration.textContent = clock(video.duration);
                if (!seeking) seek.value = String(Math.round((video.currentTime / video.duration) * 1000));
            }
        };

        plays.forEach((button) => {
            button.addEventListener('click', (event) => {
                event.stopPropagation();
                togglePlay();
            });
        });
        video.addEventListener('click', togglePlay);
        video.addEventListener('play', paintPlay);
        video.addEventListener('pause', paintPlay);
        video.addEventListener('ended', paintPlay);
        video.addEventListener('timeupdate', paintTime);
        video.addEventListener('loadedmetadata', paintTime);
        video.addEventListener('durationchange', paintTime);
        video.addEventListener('volumechange', paintMute);
        video.addEventListener('waiting', () => { loading.hidden = false; });
        video.addEventListener('canplay', () => {
            loading.hidden = true;
            if (error && error.dataset.picture !== '1') error.hidden = true;
        });
        video.addEventListener('playing', () => { loading.hidden = true; });
        video.addEventListener('error', () => {
            loading.hidden = true;
            if (error) {
                error.dataset.picture = '';
                if (error.dataset.default) error.textContent = error.dataset.default;
                error.hidden = false;
            }
        });
        let sawPicture = false;
        const notePicture = () => {
            if (video.videoWidth > 1) {
                sawPicture = true;
                if (error && error.dataset.picture === '1') {
                    error.dataset.picture = '';
                    error.hidden = true;
                    if (error.dataset.default) error.textContent = error.dataset.default;
                }
                return;
            }
            if (sawPicture || !error || video.currentTime < 0.4) return;
            error.dataset.picture = '1';
            error.hidden = false;
            error.textContent = error.getAttribute('data-no-picture') || error.dataset.default || '';
        };
        const grabPreview = () => {
            const item = items.find((entry) => entry.classList.contains('is-active'));
            const thumb = item ? item.querySelector('.mac-thumb') : null;
            if (!thumb || video.videoWidth < 2 || video.readyState < 2) return;
            const key = video.currentSrc || item.getAttribute('data-src') || '';
            if (thumb.dataset.preview === key) return;
            const width = 160;
            const height = Math.max(1, Math.round(width * video.videoHeight / video.videoWidth));
            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            const ctx = canvas.getContext('2d', { alpha: false });
            if (!ctx) return;
            try {
                ctx.drawImage(video, 0, 0, width, height);
            } catch (err) {
                return;
            }
            const sample = ctx.getImageData(0, 0, Math.min(8, width), Math.min(8, height)).data;
            let bright = 0;
            for (let i = 0; i < sample.length; i += 4) bright += sample[i] + sample[i + 1] + sample[i + 2];
            if (bright < 40 && video.currentTime < 1) return;
            const img = document.createElement('img');
            img.alt = '';
            img.decoding = 'async';
            img.src = canvas.toDataURL('image/jpeg', 0.72);
            thumb.dataset.preview = key;
            thumb.replaceWith(img);
        };
        video.addEventListener('loadedmetadata', notePicture);
        video.addEventListener('loadeddata', () => { notePicture(); grabPreview(); });
        video.addEventListener('seeked', grabPreview);
        video.addEventListener('timeupdate', () => { notePicture(); grabPreview(); });
        const stopSeeking = () => {
            if (!seeking) return;
            seeking = false;
            paintTime();
        };
        seek.addEventListener('pointerdown', () => { seeking = true; });
        seek.addEventListener('input', () => {
            if (!Number.isFinite(video.duration) || video.duration <= 0) return;
            const next = (Number(seek.value) / 1000) * video.duration;
            time.textContent = clock(next);
            video.currentTime = next;
        });
        seek.addEventListener('change', stopSeeking);
        seek.addEventListener('pointerup', stopSeeking);
        seek.addEventListener('pointercancel', stopSeeking);
        seek.addEventListener('blur', stopSeeking);
        window.addEventListener('pointerup', stopSeeking);
        mute.addEventListener('click', () => {
            video.muted = !video.muted;
            if (!video.muted && video.volume === 0) video.volume = 1;
        });
        volume?.addEventListener('input', () => {
            video.volume = Number(volume.value);
            video.muted = video.volume === 0;
        });
        theater.addEventListener('click', () => {
            const on = !root.classList.contains('is-theater');
            root.classList.toggle('is-theater', on);
            theater.setAttribute('aria-pressed', on ? 'true' : 'false');
            theater.textContent = on ? theater.getAttribute('data-exit') : theater.getAttribute('data-label');
        });
        const syncFull = () => {
            const on = document.fullscreenElement === screen;
            full.setAttribute('aria-pressed', on ? 'true' : 'false');
            full.textContent = on ? full.getAttribute('data-exit') : full.getAttribute('data-label');
        };
        full.addEventListener('click', () => {
            const showFullError = () => {
                error.hidden = false;
                error.textContent = 'Fullscreen is not available in this browser.';
            };
            if (!document.fullscreenEnabled || typeof screen.requestFullscreen !== 'function') {
                showFullError();
                return;
            }
            if (document.fullscreenElement) document.exitFullscreen();
            else screen.requestFullscreen().catch(showFullError);
        });
        document.addEventListener('fullscreenchange', syncFull);
        display.addEventListener('keydown', (event) => {
            if (event.target.closest('input, textarea, a, button')) return;
            if (event.key === ' ' || event.key === 'k') {
                event.preventDefault();
                togglePlay();
            } else if (event.key === 'ArrowRight') {
                event.preventDefault();
                video.currentTime = Math.min(video.duration || video.currentTime, video.currentTime + 5);
            } else if (event.key === 'ArrowLeft') {
                event.preventDefault();
                video.currentTime = Math.max(0, video.currentTime - 5);
            } else if (event.key === 'm') {
                mute.click();
            } else if (event.key === 'f') {
                full.click();
            } else if (event.key === 't') {
                theater.click();
            }
        });

        const loadItem = (button) => {
            video.pause();
            seeking = false;
            error.hidden = true;
            if (error.dataset.default) error.textContent = error.dataset.default;
            seek.value = '0';
            time.textContent = '0:00';
            video.poster = button.getAttribute('data-poster') || '';
            video.src = button.getAttribute('data-src') || '';
            sawPicture = false;
            video.load();
            const title = button.getAttribute('data-title') || '';
            const description = button.getAttribute('data-description') || '';
            copy.innerHTML = '<strong></strong>' + (description ? '<p></p>' : '');
            copy.querySelector('strong').textContent = title;
            if (description) copy.querySelector('p').textContent = description;
            items.forEach((item) => item.classList.toggle('is-active', item === button));
            if (download) {
                const href = button.getAttribute('data-download') || '';
                if (href) download.href = href;
            }
            paintPlay();
            paintTime();
        };
        items.forEach((button) => {
            button.addEventListener('click', () => loadItem(button));
        });
        const stepItem = (delta) => {
            if (items.length < 2) return;
            const current = Math.max(0, items.findIndex((item) => item.classList.contains('is-active')));
            loadItem(items[(current + delta + items.length) % items.length]);
        };
        mac.querySelectorAll('[data-mac-prev]').forEach((button) => {
            if (items.length < 2) button.hidden = true;
            button.addEventListener('click', (event) => {
                event.stopPropagation();
                stepItem(-1);
            });
        });
        mac.querySelectorAll('[data-mac-next]').forEach((button) => {
            if (items.length < 2) button.hidden = true;
            button.addEventListener('click', (event) => {
                event.stopPropagation();
                stepItem(1);
            });
        });
        paintPlay();
        paintMute();
    }

    const phone = root.querySelector('[data-phone]');
    if (!phone) return;
    const listNode = phone.querySelector('[data-tiktok-list]');
    let clips = [];
    try {
        clips = JSON.parse(listNode?.textContent || '[]');
    } catch (err) {
        clips = [];
    }
    if (!clips.length) return;

    const frame = phone.querySelector('[data-tiktok-frame]');
    const toggle = phone.querySelector('[data-tiktok-toggle]');
    const fallback = phone.querySelector('[data-tiktok-fallback]');
    const loading = phone.querySelector('[data-tiktok-loading]');
    const user = phone.querySelector('[data-tiktok-user]');
    const caption = phone.querySelector('[data-tiktok-caption]');
    const category = phone.querySelector('[data-tiktok-category]');
    const avatar = phone.querySelector('[data-tiktok-avatar]');
    const letter = phone.querySelector('[data-tiktok-letter]');
    const phoneTime = phone.querySelector('[data-phone-time]');
    if (phoneTime) {
        const now = new Date();
        phoneTime.textContent = now.getHours() + ':' + String(now.getMinutes()).padStart(2, '0');
    }
    const likes = phone.querySelector('[data-tiktok-likes]');
    const follow = phone.querySelector('[data-tiktok-follow]');
    const followLabel = phone.querySelector('[data-tiktok-follow-label]');
    const like = phone.querySelector('[data-tiktok-like]');
    const save = phone.querySelector('[data-tiktok-save]');
    const share = phone.querySelector('[data-tiktok-share]');
    const comments = phone.querySelector('[data-tiktok-comments]');
    const drawer = phone.querySelector('[data-tiktok-drawer]');
    const burst = phone.querySelector('[data-tiktok-burst]');
    const picks = Array.from(phone.querySelectorAll('[data-tiktok-pick]'));
    const screen = phone.querySelector('[data-phone-screen]');
    let index = 0;
    let wantPlaying = false;
    const paintToggle = () => {
        if (!toggle) return;
        screen.classList.toggle('is-playing', wantPlaying);
        toggle.setAttribute('aria-label', wantPlaying ? (toggle.getAttribute('data-pause') || 'Pause') : (toggle.getAttribute('data-play') || 'Play'));
    };
    const commandPlayer = (type) => {
        if (!frame.contentWindow || !embedOk(frame.getAttribute('src') || '')) return;
        frame.contentWindow.postMessage({ type: type, value: null, 'x-tiktok-player': true }, 'https://www.tiktok.com');
    };
    window.addEventListener('message', (event) => {
        if (event.origin !== 'https://www.tiktok.com') return;
        let data = event.data;
        if (typeof data === 'string') {
            try { data = JSON.parse(data); } catch (err) { return; }
        }
        if (!data || data['x-tiktok-player'] !== true) return;
        if (data.type === 'onPlayerReady') {
            frame.dataset.ready = '1';
            commandPlayer(wantPlaying ? 'play' : 'pause');
        } else if (data.type === 'onStateChange') {
            const playing = Number(data.value) === 1;
            const paused = Number(data.value) === 2 || Number(data.value) === 0;
            if (playing || paused) {
                wantPlaying = playing;
                paintToggle();
            }
        }
    });

    const store = {
        get(key) {
            try { return localStorage.getItem(key) === '1'; } catch (err) { return false; }
        },
        set(key, on) {
            try {
                if (on) localStorage.setItem(key, '1');
                else localStorage.removeItem(key);
            } catch (err) { /* local only */ }
        },
    };

    const embedOk = (value) => /^https:\/\/www\.tiktok\.com\/player\/v1\/\d{8,30}\?controls=0&description=0&music_info=0&rel=0$/.test(value || '');
    const pageOk = (value) => /^https:\/\/(?:www\.)?tiktok\.com\/@[A-Za-z0-9._]{2,24}\/video\/\d{8,30}$/.test(value || '');
    let loadTimer = 0;
    const showClip = (next) => {
        index = (next + clips.length) % clips.length;
        const clip = clips[index];
        fallback.hidden = true;
        window.clearTimeout(loadTimer);
        frame.title = clip.username ? 'TikTok video by @' + clip.username : 'TikTok video';
        if (!embedOk(clip.embed)) {
            loading.hidden = true;
            fallback.hidden = false;
            frame.removeAttribute('src');
        } else if (frame.getAttribute('src') !== clip.embed) {
            loading.hidden = false;
            frame.dataset.ready = '';
            frame.src = clip.embed;
            loadTimer = window.setTimeout(() => { loading.hidden = true; }, 12000);
        } else if (frame.dataset.ready === '1') {
            loading.hidden = true;
        }
        user.textContent = clip.username ? '@' + clip.username : '';
        const rawCaption = (clip.caption || '').trim();
        caption.textContent = /tiktok\.com/i.test(rawCaption) || /^https?:\/\//i.test(rawCaption) ? '' : rawCaption;
        category.textContent = clip.category || '';
        category.hidden = !clip.category;
        const initial = (clip.username || 'L').replace(/[^A-Za-z0-9]/g, '').slice(0, 1).toUpperCase() || 'L';
        if (letter) letter.textContent = initial;
        if (clip.avatar) {
            avatar.src = clip.avatar;
            avatar.hidden = false;
            if (letter) letter.hidden = true;
        } else {
            avatar.removeAttribute('src');
            avatar.hidden = true;
            if (letter) letter.hidden = false;
        }
        const page = pageOk(clip.url) ? clip.url : '';
        phone.querySelectorAll('[data-tiktok-open]').forEach((link) => {
            if (page) {
                link.href = page;
                link.hidden = false;
            } else {
                link.removeAttribute('href');
                link.hidden = true;
            }
        });
        like.classList.remove('is-pop');
        burst.classList.remove('is-on');
        const followed = store.get('luchador-follow-' + clip.id);
        const liked = store.get('luchador-like-' + clip.id);
        const saved = store.get('luchador-save-' + clip.id);
        follow.setAttribute('aria-pressed', followed ? 'true' : 'false');
        follow.setAttribute('aria-label', followed ? phone.getAttribute('data-following') : phone.getAttribute('data-follow'));
        if (followLabel) followLabel.textContent = followed ? '✓' : '+';
        like.setAttribute('aria-pressed', liked ? 'true' : 'false');
        like.setAttribute('aria-label', liked ? phone.getAttribute('data-liked') : phone.getAttribute('data-like'));
        likes.textContent = String((clip.likes || 0) + (liked ? 1 : 0));
        save.setAttribute('aria-pressed', saved ? 'true' : 'false');
        save.setAttribute('aria-label', saved ? phone.getAttribute('data-saved') : phone.getAttribute('data-save'));
        drawer.hidden = true;
        comments.setAttribute('aria-expanded', 'false');
        wantPlaying = false;
        paintToggle();
        picks.forEach((pick) => pick.classList.toggle('is-active', Number(pick.getAttribute('data-tiktok-pick')) === index));
    };

    const popHeart = () => {
        like.classList.remove('is-pop');
        void like.offsetWidth;
        like.classList.add('is-pop');
        burst.classList.remove('is-on');
        void burst.offsetWidth;
        burst.classList.add('is-on');
    };
    const setLiked = (on) => {
        const clip = clips[index];
        store.set('luchador-like-' + clip.id, on);
        like.setAttribute('aria-pressed', on ? 'true' : 'false');
        likes.textContent = String((clip.likes || 0) + (on ? 1 : 0));
        if (on) popHeart();
    };

    follow.addEventListener('click', () => {
        const clip = clips[index];
        const on = follow.getAttribute('aria-pressed') !== 'true';
        store.set('luchador-follow-' + clip.id, on);
        follow.setAttribute('aria-pressed', on ? 'true' : 'false');
        follow.setAttribute('aria-label', on ? phone.getAttribute('data-following') : phone.getAttribute('data-follow'));
        if (followLabel) followLabel.textContent = on ? '✓' : '+';
    });
    like.addEventListener('click', () => setLiked(like.getAttribute('aria-pressed') !== 'true'));
    save.addEventListener('click', () => {
        const clip = clips[index];
        const on = save.getAttribute('aria-pressed') !== 'true';
        store.set('luchador-save-' + clip.id, on);
        save.setAttribute('aria-pressed', on ? 'true' : 'false');
        save.setAttribute('aria-label', on ? phone.getAttribute('data-saved') : phone.getAttribute('data-save'));
    });
    const copyLink = async (url) => {
        if (!pageOk(url)) return false;
        if (navigator.clipboard && navigator.clipboard.writeText) {
            try {
                await navigator.clipboard.writeText(url);
                return true;
            } catch (err) { /* try the older copy command */ }
        }
        const field = document.createElement('textarea');
        field.value = url;
        field.setAttribute('readonly', '');
        field.style.position = 'fixed';
        field.style.left = '-9999px';
        document.body.appendChild(field);
        field.select();
        let ok = false;
        try { ok = document.execCommand('copy'); } catch (err) { ok = false; }
        field.remove();
        return ok;
    };
    share.addEventListener('click', async () => {
        const url = clips[index].url;
        const ok = await copyLink(url);
        showToast(phone.getAttribute(ok ? 'data-copied' : 'data-copy-fail') || (ok ? 'Copied' : 'Could not copy'));
    });
    comments.addEventListener('click', () => {
        const open = drawer.hidden;
        drawer.hidden = !open;
        comments.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    phone.querySelector('[data-tiktok-drawer-close]')?.addEventListener('click', () => {
        drawer.hidden = true;
        comments.setAttribute('aria-expanded', 'false');
        comments.focus();
    });
    phone.querySelectorAll('[data-tiktok-prev]').forEach((button) => {
        if (clips.length < 2) button.hidden = true;
        button.addEventListener('click', () => showClip(index - 1));
    });
    phone.querySelectorAll('[data-tiktok-next]').forEach((button) => {
        if (clips.length < 2) button.hidden = true;
        button.addEventListener('click', () => showClip(index + 1));
    });
    picks.forEach((pick) => pick.addEventListener('click', () => showClip(Number(pick.getAttribute('data-tiktok-pick')))));

    let lastTap = 0;
    let gestureStart = 0;
    let gestureMoved = false;
    const likeZones = phone.querySelectorAll('[data-tiktok-likezone], .phone-caption');
    likeZones.forEach((zone) => {
        zone.addEventListener('pointerdown', (event) => {
            gestureStart = event.clientY;
            gestureMoved = false;
        });
        zone.addEventListener('pointermove', (event) => {
            if (Math.abs(event.clientY - gestureStart) > 16) gestureMoved = true;
        });
        zone.addEventListener('pointerup', (event) => {
            if (gestureMoved || event.target.closest('a, button')) return;
            const now = Date.now();
            if (now - lastTap < 280) {
                event.preventDefault();
                setLiked(true);
                lastTap = 0;
            } else {
                lastTap = now;
            }
        });
    });

    let startY = 0;
    screen.addEventListener('touchstart', (event) => {
        if (event.target.closest('button, a, .phone-drawer')) return;
        startY = event.changedTouches[0].clientY;
    }, { passive: true });
    screen.addEventListener('touchend', (event) => {
        if (event.target.closest('button, a, .phone-drawer')) return;
        const dy = event.changedTouches[0].clientY - startY;
        if (Math.abs(dy) < 48) return;
        showClip(index + (dy < 0 ? 1 : -1));
    }, { passive: true });
    let wheelAt = 0;
    screen.addEventListener('wheel', (event) => {
        if (clips.length < 2) return;
        event.preventDefault();
        const now = Date.now();
        if (now - wheelAt < 650 || Math.abs(event.deltaY) < 12) return;
        wheelAt = now;
        showClip(index + (event.deltaY > 0 ? 1 : -1));
    }, { passive: false });

    frame.addEventListener('load', () => {
        frame.dataset.ready = '1';
        loading.hidden = true;
        window.clearTimeout(loadTimer);
    });
    frame.addEventListener('error', () => {
        loading.hidden = true;
        fallback.hidden = false;
    });

    const vinyl = phone.querySelector('[data-tiktok-vinyl]');
    if (vinyl && 'IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
            vinyl.classList.toggle('is-paused', !entries.some((entry) => entry.isIntersecting));
        }, { threshold: 0.2 });
        observer.observe(phone);
    }
    showClip(0);
})();
