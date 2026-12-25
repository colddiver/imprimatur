/*
 * The header's menu button and dropdowns, without Bootstrap's 80 KB bundle (loaded only on pages
 * with tabs or an accordion). Uses Bootstrap's classes: .show opens a collapse or dropdown.
 * Without this script the menu's parent links still go to their page.
 */
(function () {
    'use strict';

    function closeDropdowns(except) {
        document.querySelectorAll('[data-nav-dropdown][aria-expanded="true"]').forEach(function (toggle) {
            if (toggle !== except) {
                toggle.setAttribute('aria-expanded', 'false');
                toggle.nextElementSibling.classList.remove('show');
            }
        });
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-nav-toggle]');
        if (button) {
            var target = document.getElementById(button.getAttribute('data-nav-toggle'));
            var open = target.classList.toggle('show');
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
            return;
        }

        var toggle = event.target.closest('[data-nav-dropdown]');
        if (toggle) {
            event.preventDefault();
            var menu = toggle.nextElementSibling;
            var opening = !menu.classList.contains('show');
            closeDropdowns(toggle);
            menu.classList.toggle('show', opening);
            toggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
            if (opening) {
                var first = menu.querySelector('a');
                if (first && event.detail === 0) {
                    first.focus(); // Opened with the keyboard: move into the menu.
                }
            }
            return;
        }

        if (!event.target.closest('.dropdown-menu')) {
            closeDropdowns(null);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }
        var open = document.querySelector('[data-nav-dropdown][aria-expanded="true"]');
        if (open) {
            closeDropdowns(null);
            open.focus();
        }
    });
}());

/*
 * The lightbox: a link marked data-lightbox (gallery images, big figures) opens its image full
 * size in a <dialog>, with the caption, and previous/next through the other images of the same
 * gallery (buttons, arrow keys). Esc, the close button or a click beside the image closes it, and
 * focus goes back to the link. Without this script the link opens the image file itself.
 */
(function () {
    'use strict';

    // In the page's language, from the script tag (templates/element/document.php).
    var texts = JSON.parse((document.currentScript && document.currentScript.getAttribute('data-texts')) || '{}');
    var dialog = null;
    var items = [];
    var index = 0;
    var opener = null;

    function build() {
        dialog = document.createElement('dialog');
        dialog.className = 'lightbox';
        dialog.setAttribute('aria-label', texts.image || 'Image');
        dialog.innerHTML =
            '<figure class="lightbox-figure"><img class="lightbox-image" alt="">' +
            '<figcaption class="lightbox-caption"></figcaption></figure>' +
            '<p class="lightbox-count" aria-live="polite"></p>' +
            '<button type="button" class="lightbox-button lightbox-prev">&#8249;</button>' +
            '<button type="button" class="lightbox-button lightbox-next">&#8250;</button>' +
            '<button type="button" class="lightbox-button lightbox-close">&#215;</button>';
        document.body.appendChild(dialog);
        dialog.querySelector('.lightbox-prev').setAttribute('aria-label', texts.previous || 'Previous image');
        dialog.querySelector('.lightbox-next').setAttribute('aria-label', texts.next || 'Next image');
        dialog.querySelector('.lightbox-close').setAttribute('aria-label', texts.close || 'Close');

        dialog.querySelector('.lightbox-prev').addEventListener('click', function () { show(index - 1); });
        dialog.querySelector('.lightbox-next').addEventListener('click', function () { show(index + 1); });
        dialog.querySelector('.lightbox-close').addEventListener('click', function () { dialog.close(); });
        dialog.addEventListener('click', function (event) {
            // A click on the backdrop or the empty space around the image.
            if (event.target === dialog || event.target.classList.contains('lightbox-figure')) {
                dialog.close();
            }
        });
        dialog.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowLeft') {
                show(index - 1);
            } else if (event.key === 'ArrowRight') {
                show(index + 1);
            }
        });
        dialog.addEventListener('close', function () {
            document.documentElement.classList.remove('lightbox-open');
            if (opener) {
                opener.focus();
            }
        });
    }

    function show(i) {
        index = (i + items.length) % items.length;
        var link = items[index];
        var thumb = link.querySelector('img');
        var caption = link.closest('figure') && link.closest('figure').querySelector('figcaption');
        var image = dialog.querySelector('.lightbox-image');
        image.src = link.href;
        image.alt = thumb ? thumb.alt : '';
        dialog.querySelector('.lightbox-caption').textContent = caption ? caption.textContent.trim() : '';
        var several = items.length > 1;
        dialog.querySelector('.lightbox-count').textContent = several ? (index + 1) + ' / ' + items.length : '';
        dialog.querySelector('.lightbox-prev').hidden = !several;
        dialog.querySelector('.lightbox-next').hidden = !several;
    }

    document.addEventListener('click', function (event) {
        var link = event.target.closest('a[data-lightbox]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }
        if (typeof HTMLDialogElement === 'undefined') {
            return; // A very old browser: the link opens the image.
        }
        event.preventDefault();
        if (!dialog) {
            build();
        }
        var gallery = link.closest('.gallery');
        items = gallery ? Array.prototype.slice.call(gallery.querySelectorAll('a[data-lightbox]')) : [link];
        opener = link;
        show(items.indexOf(link));
        document.documentElement.classList.add('lightbox-open');
        dialog.showModal();
        dialog.querySelector('.lightbox-close').focus();
    });
}());

/*
 * Embedded videos (YouTube, Vimeo): nothing loads from the video site until the visitor clicks
 * the panel; then the player replaces it and starts. Without this script the panel is a link to
 * the video's page.
 */
(function () {
    'use strict';

    document.addEventListener('click', function (event) {
        var start = event.target.closest('.embed-start');
        if (!start || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }
        var frame = start.closest('[data-embed]');
        event.preventDefault();
        var iframe = document.createElement('iframe');
        iframe.src = frame.getAttribute('data-embed');
        iframe.title = frame.getAttribute('data-embed-title');
        iframe.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
        iframe.allowFullscreen = true;
        iframe.referrerPolicy = 'strict-origin-when-cross-origin';
        frame.replaceChildren(iframe);
        iframe.focus();
    });
}());

/*
 * Maps: the still image made at publish turns into the live map (the app's /js/site/map.js and
 * map.css, Leaflet) when it comes into view; tiles then come from the tile server. Without this
 * script, or if the live map can't load, the still image and the places' links remain.
 */
(function () {
    'use strict';

    var maps = document.querySelectorAll('[data-map]');
    var loading = null;

    function load(data) {
        if (!loading) {
            loading = new Promise(function (resolve, reject) {
                var style = document.createElement('link');
                style.rel = 'stylesheet';
                style.href = data.style;
                document.head.appendChild(style);
                var script = document.createElement('script');
                script.src = data.script;
                script.onload = resolve;
                script.onerror = reject;
                document.head.appendChild(script);
            });
        }
        return loading;
    }

    function live(figure) {
        var data = JSON.parse(figure.getAttribute('data-map'));
        load(data).then(function () {
            window.ImprimaturMap.mount(figure.querySelector('.map-frame'), data);
        }, function () {});
    }

    if (!maps.length) {
        return;
    }
    if (!('IntersectionObserver' in window)) {
        maps.forEach(live);
        return;
    }
    var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                observer.unobserve(entry.target);
                live(entry.target);
            }
        });
    }, {rootMargin: '300px 0px'});
    maps.forEach(function (figure) {
        observer.observe(figure);
    });
}());
