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
