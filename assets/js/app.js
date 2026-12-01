(() => {
    let lockCount = 0;
    let scrollY = 0;
    let lastFocus = null;

    const lockScroll = () => {
        lockCount += 1;
        if (lockCount !== 1) return;
        scrollY = window.scrollY;
        document.body.style.position = 'fixed';
        document.body.style.top = `-${scrollY}px`;
        document.body.style.left = '0';
        document.body.style.right = '0';
        document.body.style.width = '100%';
    };

    const unlockScroll = () => {
        lockCount = Math.max(0, lockCount - 1);
        if (lockCount !== 0) return;
        document.body.style.position = '';
        document.body.style.top = '';
        document.body.style.left = '';
        document.body.style.right = '';
        document.body.style.width = '';
        window.scrollTo(0, scrollY);
    };

    const nav = document.querySelector('[data-nav]');
    const navToggle = document.querySelector('[data-nav-toggle]');
    const navClose = document.querySelector('[data-nav-close]');
    const navBackdrop = document.querySelector('[data-nav-backdrop]');
    const sidebar = document.querySelector('[data-sidebar]');
    const sideToggle = document.querySelector('[data-sidebar-toggle]');
    const sideBackdrop = document.querySelector('[data-sidebar-backdrop]');

    const closeNav = () => {
        if (!document.body.classList.contains('nav-open')) return;
        document.body.classList.remove('nav-open');
        navToggle?.setAttribute('aria-expanded', 'false');
        unlockScroll();
        navToggle?.focus();
    };

    const closeSidebar = () => {
        if (!document.body.classList.contains('sidebar-open')) return;
        document.body.classList.remove('sidebar-open');
        sideToggle?.setAttribute('aria-expanded', 'false');
        unlockScroll();
        sideToggle?.focus();
    };

    navToggle?.addEventListener('click', () => {
        const open = !document.body.classList.contains('nav-open');
        if (open) {
            closeSidebar();
            lastFocus = document.activeElement;
            document.body.classList.add('nav-open');
            navToggle.setAttribute('aria-expanded', 'true');
            lockScroll();
            navClose?.focus();
        } else {
            closeNav();
        }
    });
    navClose?.addEventListener('click', closeNav);
    navBackdrop?.addEventListener('click', closeNav);
    nav?.querySelectorAll('a').forEach((link) => link.addEventListener('click', closeNav));

    sideToggle?.addEventListener('click', () => {
        const open = !document.body.classList.contains('sidebar-open');
        if (open) {
            closeNav();
            lastFocus = document.activeElement;
            document.body.classList.add('sidebar-open');
            sideToggle.setAttribute('aria-expanded', 'true');
            lockScroll();
            sidebar?.querySelector('a')?.focus();
        } else {
            closeSidebar();
        }
    });
    sideBackdrop?.addEventListener('click', closeSidebar);
    sidebar?.querySelectorAll('a').forEach((link) => link.addEventListener('click', closeSidebar));

    const lightboxLinks = Array.from(document.querySelectorAll('[data-lightbox]'));
    if (lightboxLinks.length) {
        const lightbox = document.createElement('div');
        lightbox.className = 'lightbox';
        lightbox.setAttribute('role', 'dialog');
        lightbox.setAttribute('aria-modal', 'true');
        lightbox.setAttribute('aria-label', 'Photograph');
        const downloadLabel = document.querySelector('[data-download-label]')?.getAttribute('data-download-label') || 'Download';
        const downloadIcon = '<svg class="lightbox-download-icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>';
        lightbox.innerHTML = '<button class="lightbox-close" type="button" aria-label="Close">' +
            '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>' +
            '<a class="lightbox-download" hidden download>' + downloadIcon + '<span>' + downloadLabel + '</span></a>' +
            (lightboxLinks.length > 1
                ? '<button class="lightbox-nav lightbox-prev" type="button" aria-label="Previous">' +
                  '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m15 18-6-6 6-6"/></svg></button>' +
                  '<button class="lightbox-nav lightbox-next" type="button" aria-label="Next">' +
                  '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m9 18 6-6-6-6"/></svg></button>'
                : '') +
            '<div class="lightbox-stage"><div class="lightbox-spinner" aria-hidden="true"></div><img alt=""></div>' +
            '<div class="lightbox-meta"><span class="lightbox-count"></span><span class="lightbox-date"></span></div>' +
            '<p class="lightbox-caption"></p>';
        document.body.appendChild(lightbox);
        const lightboxImg = lightbox.querySelector('img');
        const caption = lightbox.querySelector('.lightbox-caption');
        const countEl = lightbox.querySelector('.lightbox-count');
        const dateEl = lightbox.querySelector('.lightbox-date');
        const downloadBtn = lightbox.querySelector('.lightbox-download');
        let index = 0;
        let loadToken = 0;
        let touchX = 0;
        let touchY = 0;

        const visibleLinks = () => lightboxLinks.filter((link) => !link.classList.contains('is-hidden'));

        const setLoading = (on) => {
            lightbox.classList.toggle('is-loading', !!on);
        };

        const show = (i) => {
            const links = visibleLinks();
            if (!links.length) return;
            index = (i + links.length) % links.length;
            const link = links[index];
            const nextSrc = link.getAttribute('href') || '';
            const thumbEl = link.querySelector('img');
            const thumbSrc = thumbEl?.currentSrc || thumbEl?.getAttribute('src') || '';
            const token = ++loadToken;
            setLoading(true);
            lightboxImg.alt = thumbEl?.getAttribute('alt') || '';
            caption.textContent = link.getAttribute('data-caption') || '';
            if (countEl) countEl.textContent = (index + 1) + ' / ' + links.length;
            if (dateEl) dateEl.textContent = link.getAttribute('data-date') || '';
            if (thumbSrc) {
                lightboxImg.src = thumbSrc;
            }
            const loader = new Image();
            loader.onload = () => {
                if (token !== loadToken) return;
                lightboxImg.src = nextSrc;
                setLoading(false);
            };
            loader.onerror = () => {
                if (token === loadToken) setLoading(false);
            };
            loader.src = nextSrc;
            if (loader.complete && loader.naturalWidth > 0 && token === loadToken) {
                lightboxImg.src = nextSrc;
                setLoading(false);
            }
            const downloadHref = link.getAttribute('data-download');
            if (downloadBtn) {
                if (downloadHref) {
                    downloadBtn.href = downloadHref;
                    downloadBtn.hidden = false;
                } else {
                    downloadBtn.removeAttribute('href');
                    downloadBtn.hidden = true;
                }
            }
            const preload = (offset) => {
                const current = visibleLinks();
                const other = current[(index + offset + current.length) % current.length];
                const href = other?.getAttribute('href');
                if (!href) return;
                const img = new Image();
                img.src = href;
            };
            if (links.length > 1) {
                preload(1);
                preload(-1);
            }
        };

        const closeLightbox = () => {
            if (!lightbox.classList.contains('is-open')) return;
            lightbox.classList.remove('is-open');
            document.body.classList.remove('lightbox-open');
            if (!document.body.classList.contains('album-more-open')) unlockScroll();
            lastFocus?.focus?.();
        };

        const openLightbox = (i) => {
            lastFocus = document.activeElement;
            show(i);
            lightbox.classList.add('is-open');
            document.body.classList.add('lightbox-open');
            lockScroll();
            lightbox.querySelector('.lightbox-close')?.focus();
        };

        lightbox.addEventListener('click', (event) => {
            if (event.target === lightbox || event.target.closest('.lightbox-close')) closeLightbox();
        });
        lightbox.querySelector('.lightbox-prev')?.addEventListener('click', (event) => {
            event.stopPropagation();
            show(index - 1);
        });
        lightbox.querySelector('.lightbox-next')?.addEventListener('click', (event) => {
            event.stopPropagation();
            show(index + 1);
        });
        downloadBtn?.addEventListener('click', (event) => {
            event.stopPropagation();
        });
        document.addEventListener('keydown', (event) => {
            if (!lightbox.classList.contains('is-open')) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                closeLightbox();
            }
            if (event.key === 'ArrowLeft') {
                event.preventDefault();
                show(index - 1);
            }
            if (event.key === 'ArrowRight') {
                event.preventDefault();
                show(index + 1);
            }
        });
        lightbox.addEventListener('touchstart', (event) => {
            const point = event.changedTouches[0];
            touchX = point.clientX;
            touchY = point.clientY;
        }, { passive: true });
        lightbox.addEventListener('touchend', (event) => {
            if (!lightbox.classList.contains('is-open')) return;
            const point = event.changedTouches[0];
            const dx = point.clientX - touchX;
            const dy = point.clientY - touchY;
            if (Math.abs(dx) < 48 || Math.abs(dx) < Math.abs(dy)) return;
            show(index + (dx < 0 ? 1 : -1));
        }, { passive: true });
        lightboxLinks.forEach((link) => {
            link.addEventListener('click', (event) => {
                event.preventDefault();
                const links = visibleLinks();
                const next = links.indexOf(link);
                openLightbox(next < 0 ? 0 : next);
            });
        });
    }

    document.querySelectorAll('[data-album-more]').forEach((modal) => {
        const openBtn = modal.parentElement?.querySelector('[data-album-more-open]');
        const closeAlbumMore = () => {
            if (modal.hasAttribute('hidden')) return;
            modal.setAttribute('hidden', '');
            document.body.classList.remove('album-more-open');
            unlockScroll();
            openBtn?.focus();
        };
        const openAlbumMore = () => {
            closeNav();
            closeSidebar();
            lastFocus = document.activeElement;
            modal.removeAttribute('hidden');
            document.body.classList.add('album-more-open');
            lockScroll();
            packGalleries();
            modal.querySelector('[data-album-more-close]')?.focus();
        };
        openBtn?.addEventListener('click', openAlbumMore);
        modal.querySelectorAll('[data-album-more-close]').forEach((el) => {
            el.addEventListener('click', closeAlbumMore);
        });
        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            if (document.body.classList.contains('lightbox-open')) return;
            if (!modal.hasAttribute('hidden')) closeAlbumMore();
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeNav();
            closeSidebar();
        }
    });

    document.querySelector('[data-culture-expand-all]')?.addEventListener('click', () => {
        document.querySelectorAll('[data-culture-graph] details').forEach((el) => {
            el.open = true;
        });
    });
    document.querySelector('[data-culture-collapse-all]')?.addEventListener('click', () => {
        document.querySelectorAll('[data-culture-graph] details').forEach((el) => {
            el.open = false;
        });
    });

    const countdownRoots = document.querySelectorAll('[data-countdown]');
    countdownRoots.forEach((root) => {
        const target = new Date(root.getAttribute('data-countdown') || '');
        if (Number.isNaN(target.getTime())) return;
        const live = root.querySelector('[data-countdown-live]');
        const done = root.querySelector('[data-countdown-done]');
        const nodes = {
            days: root.querySelector('[data-days]'),
            hours: root.querySelector('[data-hours]'),
            minutes: root.querySelector('[data-minutes]'),
            seconds: root.querySelector('[data-seconds]')
        };
        const pad = (value) => String(value).padStart(2, '0');
        const tick = () => {
            const diff = target.getTime() - Date.now();
            if (diff <= 0) {
                if (nodes.days) nodes.days.textContent = '0';
                if (nodes.hours) nodes.hours.textContent = '00';
                if (nodes.minutes) nodes.minutes.textContent = '00';
                if (nodes.seconds) nodes.seconds.textContent = '00';
                root.classList.add('is-done');
                if (live) live.hidden = true;
                if (done) done.hidden = false;
                return false;
            }
            const days = Math.floor(diff / 86400000);
            const hours = Math.floor((diff % 86400000) / 3600000);
            const minutes = Math.floor((diff % 3600000) / 60000);
            const seconds = Math.floor((diff % 60000) / 1000);
            if (nodes.days) nodes.days.textContent = String(days);
            if (nodes.hours) nodes.hours.textContent = pad(hours);
            if (nodes.minutes) nodes.minutes.textContent = pad(minutes);
            if (nodes.seconds) nodes.seconds.textContent = pad(seconds);
            return true;
        };
        if (tick()) {
            const id = window.setInterval(() => {
                if (!tick()) window.clearInterval(id);
            }, 1000);
        }
    });

    window.luchadorScroll = { lock: lockScroll, unlock: unlockScroll };

    const packMasonry = (grid) => {
        if (!grid || grid.clientWidth < 1) return;
        const shots = Array.from(grid.querySelectorAll(':scope > .film-shot'));
        const visible = shots.filter((shot) => !shot.classList.contains('is-hidden'));
        shots.forEach((shot) => {
            if (shot.classList.contains('is-hidden')) {
                shot.style.position = '';
                shot.style.left = '';
                shot.style.top = '';
                shot.style.width = '';
            }
        });
        if (!visible.length) {
            grid.classList.remove('is-masonry');
            grid.style.height = '';
            return;
        }
        const gap = 12;
        const width = grid.clientWidth;
        let cols = 3;
        if (width <= 520) cols = grid.classList.contains('album-more-film') ? 2 : 1;
        else if (width <= 800) cols = 2;
        const colWidth = (width - gap * (cols - 1)) / cols;
        const heights = new Array(cols).fill(0);
        const shotHeight = (shot) => {
            const img = shot.querySelector('img');
            if (img && img.naturalWidth > 0) {
                return colWidth * (img.naturalHeight / img.naturalWidth);
            }
            return shot.offsetHeight > 8 ? shot.offsetHeight : colWidth * 0.75;
        };
        grid.classList.add('is-masonry');
        visible.forEach((shot, index) => {
            shot.style.position = 'absolute';
            shot.style.width = colWidth + 'px';
            let col = 0;
            for (let i = 1; i < cols; i += 1) {
                if (heights[i] < heights[col]) col = i;
            }
            shot.style.left = (col * (colWidth + gap)) + 'px';
            shot.style.top = heights[col] + 'px';
            if (!shot.dataset.risen) {
                shot.style.animationDelay = Math.min(index, 14) * 50 + 'ms';
                shot.dataset.risen = '1';
            }
            heights[col] += shotHeight(shot) + gap;
        });
        grid.style.height = Math.max(0, Math.max(...heights) - gap) + 'px';
    };
    const packGalleries = () => {
        document.querySelectorAll('.film-masonry').forEach((grid) => {
            if (grid.closest('[hidden]')) return;
            packMasonry(grid);
        });
    };
    const revealShots = () => {
        const shots = Array.from(document.querySelectorAll('.film-masonry .film-shot'));
        if (!shots.length || !('IntersectionObserver' in window)) {
            shots.forEach((shot) => shot.classList.add('is-in'));
            return;
        }
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                entry.target.classList.add('is-in');
                observer.unobserve(entry.target);
            });
        }, { threshold: 0.12 });
        shots.forEach((shot) => observer.observe(shot));
    };
    if (document.querySelector('.film-masonry')) {
        packGalleries();
        revealShots();
        window.addEventListener('resize', packGalleries);
        document.querySelectorAll('.film-masonry img').forEach((img) => {
            if (!img.complete) img.addEventListener('load', packGalleries);
        });
    }

    const galleryFilters = document.querySelector('[data-gallery-filters]');
    if (galleryFilters) {
        const items = Array.from(document.querySelectorAll('[data-gallery-grid] a, [data-gallery-more] a'));
        const moreBtn = document.querySelector('[data-gallery-more-btn]');
        const moreLabelTemplate = moreBtn?.textContent || '';
        const refreshMoreBtn = () => {
            if (!moreBtn) return;
            const hiddenExtras = document.querySelectorAll('[data-gallery-more] a:not(.is-hidden)');
            const count = hiddenExtras.length;
            moreBtn.hidden = count < 1;
            if (count > 0 && moreLabelTemplate.includes('(')) {
                moreBtn.textContent = moreLabelTemplate.replace(/\(\d+\)/, '(' + count + ')');
            }
        };
        galleryFilters.addEventListener('click', (event) => {
            const btn = event.target.closest('[data-gallery-filter]');
            if (!btn) return;
            const cat = btn.getAttribute('data-gallery-filter');
            galleryFilters.querySelectorAll('[data-gallery-filter]').forEach((chip) => {
                chip.classList.toggle('is-active', chip === btn);
            });
            items.forEach((item) => {
                const show = cat === 'all' || item.getAttribute('data-category') === cat;
                item.classList.toggle('is-hidden', !show);
            });
            const empty = document.querySelector('[data-gallery-empty]');
            if (empty) {
                empty.hidden = items.some((item) => !item.classList.contains('is-hidden'));
            }
            refreshMoreBtn();
            packGalleries();
        });
        refreshMoreBtn();
    }

    if (document.body.classList.contains('onepage')) {
        const navLinks = Array.from(document.querySelectorAll('.site-nav a[href^="#"]'));
        const setCurrent = (id) => {
            navLinks.forEach((link) => {
                if (link.getAttribute('href') === '#' + id) {
                    link.setAttribute('aria-current', 'page');
                } else {
                    link.removeAttribute('aria-current');
                }
            });
        };
        const syncNav = () => {
            if (window.scrollY < 120) {
                setCurrent('home');
                return;
            }
            let current = 'home';
            navLinks.forEach((link) => {
                const id = (link.getAttribute('href') || '').replace('#', '');
                const section = id ? document.getElementById(id) : null;
                if (!section) return;
                const top = section.getBoundingClientRect().top;
                if (top <= 120) current = id;
            });
            setCurrent(current);
        };
        navLinks.forEach((link) => {
            link.addEventListener('click', (event) => {
                const id = (link.getAttribute('href') || '').replace('#', '');
                if (id !== 'home') return;
                event.preventDefault();
                window.scrollTo({ top: 0, behavior: 'smooth' });
                setCurrent('home');
                history.replaceState(null, '', '#home');
            });
        });
        window.addEventListener('scroll', syncNav, { passive: true });
        syncNav();
    }

    document.querySelectorAll('[data-copy]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const value = btn.getAttribute('data-copy') || '';
            if (!value) return;
            const label = btn.textContent;
            try {
                await navigator.clipboard.writeText(value);
                btn.textContent = 'Copied';
            } catch (err) {
                const input = document.createElement('input');
                input.value = value;
                document.body.appendChild(input);
                input.select();
                document.execCommand('copy');
                input.remove();
                btn.textContent = 'Copied';
            }
            window.setTimeout(() => {
                btn.textContent = label;
            }, 1600);
        });
    });

    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const guestReadKey = 'luchador_notif_read';
    const guestDismissKey = 'luchador_notif_dismissed';
    const guestReads = () => {
        try {
            const raw = JSON.parse(localStorage.getItem(guestReadKey) || '[]');
            return Array.isArray(raw) ? raw.map(Number) : [];
        } catch (err) {
            return [];
        }
    };
    const storeGuestReads = (ids) => {
        localStorage.setItem(guestReadKey, JSON.stringify([...new Set(ids)].slice(-200)));
    };
    const guestDismissed = () => {
        try {
            const raw = JSON.parse(localStorage.getItem(guestDismissKey) || '[]');
            return Array.isArray(raw) ? raw.map(Number) : [];
        } catch (err) {
            return [];
        }
    };
    const storeGuestDismissed = (ids) => {
        localStorage.setItem(guestDismissKey, JSON.stringify([...new Set(ids)].slice(-200)));
    };

    document.querySelectorAll('[data-notifications]').forEach((root) => {
        const toggle = root.querySelector('.notif-toggle');
        const panel = root.querySelector('.notif-panel');
        const list = root.querySelector('[data-notif-list]');
        const countEl = root.querySelector('.notif-count');
        const readAll = root.querySelector('[data-notif-read-all]');
        const bootEl = root.querySelector('[data-notif-bootstrap]');
        let state = { items: [], unread: 0, latest_id: 0, authenticated: false, poll: '', stream: '', portal: root.getAttribute('data-portal') || 'public' };
        try {
            if (bootEl?.textContent) state = Object.assign(state, JSON.parse(bootEl.textContent));
        } catch (err) { /* keep defaults */ }

        const applyGuestReads = () => {
            if (state.authenticated) return;
            const dismissed = new Set(guestDismissed());
            const read = new Set(guestReads());
            state.items = (state.items || [])
                .filter((item) => !dismissed.has(Number(item.id)))
                .map((item) => Object.assign({}, item, { read: item.read || read.has(Number(item.id)) }));
            state.unread = state.items.filter((item) => !item.read).length;
        };

        const emptyText = root.getAttribute('data-empty') || 'No notifications yet.';
        const notifLabel = root.getAttribute('data-label') || 'Notifications';
        const unreadTpl = root.getAttribute('data-unread') || 'Notifications, {n} unread';
        const deleteLabel = root.getAttribute('data-delete') || 'Delete';

        const setCount = (n) => {
            if (!countEl) return;
            countEl.textContent = n > 99 ? '99+' : String(n);
            countEl.hidden = n < 1;
            toggle?.setAttribute('aria-label', n > 0 ? unreadTpl.replace('{n}', String(n)) : notifLabel);
        };

        const render = () => {
            applyGuestReads();
            const unread = (state.items || []).filter((item) => !item.read).length;
            state.unread = state.authenticated ? (state.unread || unread) : unread;
            setCount(state.unread || 0);
            if (!list) return;
            if (!state.items?.length) {
                list.innerHTML = '<p class="notif-empty"></p>';
                list.querySelector('.notif-empty').textContent = emptyText;
                return;
            }
            list.innerHTML = state.items.map((item) => {
                const href = item.url || '#';
                return `<div class="notif-item${item.read ? ' is-read' : ' is-unread'}" data-notif-id="${item.id}">` +
                    `<a class="notif-item-main" href="${href}" data-notif-open>` +
                    `<span class="notif-item-title"></span>` +
                    (item.body ? `<span class="notif-item-body"></span>` : '') +
                    `<span class="notif-item-when"></span></a>` +
                    `<button type="button" class="notif-item-delete" data-notif-delete aria-label="${deleteLabel}" title="${deleteLabel}">×</button>` +
                    `</div>`;
            }).join('');
            [...list.querySelectorAll('.notif-item')].forEach((el, i) => {
                const item = state.items[i];
                el.querySelector('.notif-item-title').textContent = item.title || '';
                const body = el.querySelector('.notif-item-body');
                if (body) body.textContent = item.body || '';
                el.querySelector('.notif-item-when').textContent = item.when || '';
            });
        };

        const toast = (item) => {
            if (panel && !panel.hidden) return;
            document.querySelector('.notif-toast')?.remove();
            const el = document.createElement('div');
            el.className = 'notif-toast';
            el.textContent = item.title || 'New notification';
            document.body.appendChild(el);
            window.setTimeout(() => el.remove(), 4200);
        };

        const post = async (body) => {
            if (!state.authenticated || !state.poll) return null;
            const response = await fetch(state.poll + (state.poll.includes('?') ? '&' : '?') + 'portal=' + encodeURIComponent(state.portal), {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(Object.assign({ _csrf: csrf, portal: state.portal }, body))
            });
            if (!response.ok) return null;
            try {
                return await response.json();
            } catch (err) {
                return null;
            }
        };

        const refresh = async (announce) => {
            if (!state.poll) return;
            const url = state.poll + (state.poll.includes('?') ? '&' : '?') + 'portal=' + encodeURIComponent(state.portal);
            const response = await fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) return;
            const data = await response.json();
            const prev = state.latest_id || 0;
            const nextItems = data.items || [];
            const newest = nextItems.find((item) => Number(item.id) > prev);
            state = Object.assign(state, data);
            render();
            if (announce && newest && Number(newest.id) > prev) toast(newest);
        };

        const markRead = async (id) => {
            if (!id) return;
            const item = (state.items || []).find((row) => Number(row.id) === Number(id));
            const alreadyRead = !!(item && item.read);
            if (state.authenticated) {
                const data = await post({ action: 'read', id: Number(id) });
                if (data) {
                    state = Object.assign(state, data);
                    render();
                    return;
                }
            } else {
                storeGuestReads(guestReads().concat(Number(id)));
            }
            if (!alreadyRead) {
                state.items = (state.items || []).map((row) => Number(row.id) === Number(id) ? Object.assign({}, row, { read: true }) : row);
                state.unread = Math.max(0, (state.unread || 0) - 1);
            }
            render();
        };

        const deleteNotif = async (id) => {
            if (!id) return;
            if (state.authenticated) {
                const data = await post({ action: 'delete', id: Number(id) });
                if (data) {
                    state = Object.assign(state, data);
                    render();
                    return;
                }
            } else {
                storeGuestDismissed(guestDismissed().concat(Number(id)));
                storeGuestReads(guestReads().concat(Number(id)));
            }
            const wasUnread = (state.items || []).some((row) => Number(row.id) === Number(id) && !row.read);
            state.items = (state.items || []).filter((row) => Number(row.id) !== Number(id));
            if (wasUnread) state.unread = Math.max(0, (state.unread || 0) - 1);
            render();
        };

        const placePanel = () => {
            if (!panel || !toggle) return;
            const compact = window.matchMedia('(max-width: 720px)').matches;
            panel.classList.toggle('is-sheet', compact);
            if (!compact) {
                panel.style.top = '';
                panel.style.maxHeight = '';
                return;
            }
            if (panel.hidden) return;
            const rect = toggle.getBoundingClientRect();
            const top = Math.round(rect.bottom + 8);
            const dock = document.querySelector('.student-dock');
            let dockH = 0;
            if (dock) {
                const display = window.getComputedStyle(dock).display;
                if (display !== 'none') {
                    dockH = dock.getBoundingClientRect().height;
                }
            }
            const bottomGap = Math.max(12, Math.round(dockH) + 12);
            panel.style.top = `${top}px`;
            panel.style.maxHeight = `${Math.max(140, window.innerHeight - top - bottomGap)}px`;
        };

        toggle?.addEventListener('click', (event) => {
            event.stopPropagation();
            const open = panel.hidden;
            panel.hidden = !open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                window.requestAnimationFrame(placePanel);
            }
        });
        window.addEventListener('resize', placePanel);
        document.addEventListener('click', (event) => {
            if (!root.contains(event.target)) {
                panel.hidden = true;
                toggle?.setAttribute('aria-expanded', 'false');
            }
        });
        list?.addEventListener('click', (event) => {
            const deleteBtn = event.target.closest('[data-notif-delete]');
            if (deleteBtn) {
                event.preventDefault();
                event.stopPropagation();
                const wrap = deleteBtn.closest('[data-notif-id]');
                const id = Number(wrap?.getAttribute('data-notif-id'));
                deleteNotif(id).catch(() => {});
                return;
            }
            const open = event.target.closest('[data-notif-open]');
            if (!open) return;
            const wrap = open.closest('[data-notif-id]');
            const id = Number(wrap?.getAttribute('data-notif-id'));
            const href = open.getAttribute('href') || '#';
            event.preventDefault();
            markRead(id).finally(() => {
                if (!href || href === '#' || href.endsWith('#')) {
                    render();
                    return;
                }
                window.location.href = href;
            });
        });
        readAll?.addEventListener('click', async () => {
            if (state.authenticated) {
                const data = await post({ action: 'read_all' });
                if (data) {
                    state = Object.assign(state, data);
                    render();
                    return;
                }
            } else {
                storeGuestReads((state.items || []).map((item) => Number(item.id)));
            }
            state.items = (state.items || []).map((item) => Object.assign({}, item, { read: true }));
            state.unread = 0;
            render();
        });

        render();

        const startPoll = () => {
            window.setInterval(() => {
                if (document.hidden) return;
                refresh(true).catch(() => {});
            }, 8000);
        };

        if (state.stream && window.EventSource) {
            try {
                const connect = () => {
                    const es = new EventSource(state.stream + (state.stream.includes('?') ? '&' : '?') + 'portal=' + encodeURIComponent(state.portal) + '&since=' + encodeURIComponent(state.latest_id || 0));
                    es.addEventListener('notifications', () => {
                        refresh(true).catch(() => {});
                    });
                };
                connect();
            } catch (err) { /* poll still runs */ }
        }
        startPoll();
    });

    document.querySelectorAll('.stu-file input[type="file"]').forEach((input) => {
        const nameEl = input.closest('.stu-file')?.querySelector('[data-file-name]');
        if (!nameEl) return;
        const empty = nameEl.getAttribute('data-empty') || nameEl.textContent.trim();
        input.addEventListener('change', () => {
            const file = input.files && input.files[0];
            nameEl.textContent = file ? file.name : empty;
        });
    });

    document.querySelectorAll('[data-kind-switch]').forEach((select) => {
        const root = select.closest('form');
        if (!root) return;
        const apply = () => {
            const kind = select.value;
            root.querySelectorAll('[data-kind-panel]').forEach((panel) => {
                const keys = (panel.getAttribute('data-kind-panel') || '').split(',').map((key) => key.trim());
                panel.hidden = keys.length > 0 && !keys.includes(kind);
            });
        };
        select.addEventListener('change', apply);
        apply();
    });

    document.querySelectorAll('[data-password-toggle]').forEach((btn) => {
        const field = btn.closest('.password-field')?.querySelector('input');
        if (!field) return;
        const showIcon = btn.querySelector('[data-show]');
        const hideIcon = btn.querySelector('[data-hide]');
        btn.addEventListener('click', () => {
            const hide = field.type === 'text';
            field.type = hide ? 'password' : 'text';
            btn.setAttribute('aria-pressed', hide ? 'false' : 'true');
            btn.setAttribute('aria-label', hide ? 'Show password' : 'Hide password');
            if (showIcon) showIcon.hidden = !hide;
            if (hideIcon) hideIcon.hidden = hide;
        });
    });

    document.querySelectorAll('[data-calendar]').forEach((root) => {
        const days = [...root.querySelectorAll('[data-cal-day]')];
        const items = [...root.querySelectorAll('[data-cal-item]')];
        const panel = root.querySelector('[data-cal-panel]');
        const heading = root.querySelector('[data-cal-heading]');
        const empty = root.querySelector('[data-cal-empty]');
        const emptyMonth = root.querySelector('[data-cal-empty-month]');
        const nextMonth = root.querySelector('[data-cal-next-month]');
        const clear = root.querySelector('[data-cal-clear]');
        const monthName = root.getAttribute('data-cal-month') || '';

        const apply = (day, href) => {
            days.forEach((el) => el.classList.toggle('is-selected', Number(el.getAttribute('data-cal-day')) === day));
            let shown = 0;
            items.forEach((item) => {
                const match = day < 1 || Number(item.getAttribute('data-cal-item')) === day;
                item.hidden = !match;
                if (match) shown += 1;
            });
            const isBubble = panel?.hasAttribute('data-cal-bubble');
            if (panel) {
                if (isBubble) {
                    panel.hidden = day < 1 && items.length === 0;
                    panel.classList.toggle('is-day', day > 0);
                    panel.classList.toggle('is-month', day < 1);
                } else {
                    panel.hidden = day < 1;
                }
            }
            if (heading) {
                heading.textContent = day > 0 ? (monthName + ' ' + day) : (isBubble ? 'This month' : '');
            }
            if (clear) {
                clear.hidden = day < 1;
            }
            if (empty) {
                empty.hidden = !(day > 0 && shown === 0);
            }
            if (emptyMonth) {
                emptyMonth.hidden = day > 0 || items.length > 0;
            }
            if (nextMonth) {
                nextMonth.hidden = day > 0 || items.length > 0;
            }
            if (href) {
                try {
                    const url = new URL(href, window.location.href);
                    history.replaceState(null, '', url.pathname + url.search + url.hash);
                } catch (err) { /* keep current URL */ }
            }
        };

        root.addEventListener('click', (e) => {
            const clearLink = e.target.closest('[data-cal-clear]');
            if (clearLink && root.contains(clearLink)) {
                e.preventDefault();
                apply(0, clearLink.getAttribute('href'));
                return;
            }
            const dayEl = e.target.closest('[data-cal-day]');
            if (!dayEl || !root.contains(dayEl)) return;
            e.preventDefault();
            const picked = Number(dayEl.getAttribute('data-cal-day'));
            if (dayEl.classList.contains('is-selected')) {
                apply(0, clear ? clear.getAttribute('href') : dayEl.getAttribute('href'));
                return;
            }
            apply(picked, dayEl.getAttribute('href'));
        });
    });

    document.addEventListener('click', (event) => {
        document.querySelectorAll('details.lang-switch[open]').forEach((el) => {
            if (!el.contains(event.target)) {
                el.removeAttribute('open');
            }
        });
    });

    document.querySelectorAll('.vote-choice').forEach((choice) => {
        const input = choice.querySelector('input');
        if (!input) return;
        const sync = () => {
            const scope = choice.closest('form') || document;
            if (input.type === 'radio') {
                scope.querySelectorAll('.vote-choice').forEach((peer) => {
                    const peerInput = peer.querySelector('input');
                    peer.classList.toggle('is-selected', !!(peerInput && peerInput.checked));
                });
                return;
            }
            choice.classList.toggle('is-selected', input.checked);
        };
        input.addEventListener('change', sync);
        sync();
    });

    const voteSuccess = document.querySelector('[data-vote-success]');
    if (voteSuccess) {
        let successFocus = null;
        const openVoteSuccess = () => {
            successFocus = document.activeElement;
            voteSuccess.hidden = false;
            requestAnimationFrame(() => {
                voteSuccess.classList.add('is-open');
                document.body.classList.add('vote-prompt-open');
                lockScroll();
                voteSuccess.querySelector('[data-vote-success-dismiss]')?.focus();
            });
        };
        const closeVoteSuccess = () => {
            if (voteSuccess.hasAttribute('hidden')) return;
            voteSuccess.classList.remove('is-open');
            document.body.classList.remove('vote-prompt-open');
            unlockScroll();
            window.setTimeout(() => {
                voteSuccess.hidden = true;
                if (successFocus && typeof successFocus.focus === 'function') {
                    successFocus.focus();
                }
            }, 280);
        };
        voteSuccess.querySelectorAll('[data-vote-success-dismiss]').forEach((el) => {
            el.addEventListener('click', closeVoteSuccess);
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && voteSuccess.classList.contains('is-open')) {
                closeVoteSuccess();
            }
        });
        window.setTimeout(openVoteSuccess, 180);
        window.setTimeout(closeVoteSuccess, 4200);
    }

    const votePrompt = document.querySelector('[data-vote-prompt]');
    if (votePrompt) {
        const pollId = votePrompt.getAttribute('data-poll-id') || '0';
        const dismissKey = 'luchador_vote_dismiss_' + pollId;
        let promptFocus = null;

        const wasDismissed = () => {
            try {
                return sessionStorage.getItem(dismissKey) === '1';
            } catch (err) {
                return false;
            }
        };

        const markDismissed = () => {
            try {
                sessionStorage.setItem(dismissKey, '1');
            } catch (err) { /* ignore */ }
        };

        const openVotePrompt = () => {
            if (!votePrompt.hasAttribute('hidden') && votePrompt.classList.contains('is-open')) return;
            promptFocus = document.activeElement;
            votePrompt.hidden = false;
            requestAnimationFrame(() => {
                votePrompt.classList.add('is-open');
                document.body.classList.add('vote-prompt-open');
                lockScroll();
                votePrompt.querySelector('.vote-pick, .btn, [data-vote-prompt-dismiss]')?.focus();
            });
        };

        const closeVotePrompt = (persist = true) => {
            if (votePrompt.hasAttribute('hidden')) return;
            if (persist) markDismissed();
            votePrompt.classList.remove('is-open');
            document.body.classList.remove('vote-prompt-open');
            unlockScroll();
            window.setTimeout(() => {
                votePrompt.hidden = true;
                if (promptFocus && typeof promptFocus.focus === 'function') {
                    promptFocus.focus();
                }
            }, 280);
        };

        votePrompt.querySelectorAll('[data-vote-prompt-dismiss]').forEach((el) => {
            el.addEventListener('click', () => closeVotePrompt(true));
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && votePrompt.classList.contains('is-open')) {
                closeVotePrompt(true);
            }
        });

        const autoMode = votePrompt.getAttribute('data-auto-open') || '';
        if (autoMode === 'login') {
            try { sessionStorage.removeItem(dismissKey); } catch (err) { /* ignore */ }
            window.setTimeout(openVotePrompt, 420);
        } else if (autoMode === 'home' && !wasDismissed()) {
            window.setTimeout(openVotePrompt, 520);
        }
    }
})();
