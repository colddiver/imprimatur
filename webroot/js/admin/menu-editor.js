/*
 * Drag-and-drop menu editor. It edits the same text the server reads ("Label | page:ID",
 * two spaces of indent for a submenu), kept in the form's textarea, so saving works the same
 * with or without it. "Edit as text" shows the textarea itself.
 */
(function () {
    'use strict';

    var builder = document.getElementById('menu-builder');
    var textBox = document.getElementById('menu-text');
    var textarea = document.getElementById('entries');
    if (!builder || !textarea || typeof Sortable === 'undefined') {
        return;
    }
    var pages = JSON.parse(builder.getAttribute('data-pages') || '[]');

    function parse(text) {
        var root = [];
        text.split(/\r?\n/).forEach(function (line) {
            if (!line.trim() || line.indexOf('|') === -1) {
                return;
            }
            var depth = Math.floor((line.length - line.replace(/^ +/, '').length) / 2);
            var parts = line.trim().split('|');
            var entry = {label: parts[0].trim(), target: parts.slice(1).join('|').trim(), children: []};
            if (depth > 0 && root.length) {
                root[root.length - 1].children.push(entry);
            } else {
                root.push(entry);
            }
        });
        return root;
    }

    function el(tag, attrs, children) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (key) {
            if (key === 'text') {
                node.textContent = attrs[key];
            } else {
                node.setAttribute(key, attrs[key]);
            }
        });
        (children || []).forEach(function (child) { node.appendChild(child); });
        return node;
    }

    function row(entry, nested) {
        var label = el('input', {'class': 'form-control form-control-sm', 'aria-label': 'Label', placeholder: 'Label'});
        label.value = entry.label;
        var select = el('select', {'class': 'form-select form-select-sm', 'aria-label': 'Goes to'});
        select.appendChild(el('option', {value: 'url', text: 'Web address…'}));
        pages.forEach(function (page) {
            select.appendChild(el('option', {value: 'page:' + page.id, text: page.title}));
        });
        var url = el('input', {'class': 'form-control form-control-sm', 'aria-label': 'Web address', placeholder: 'https://…', type: 'url'});
        if (/^page:\d+$/.test(entry.target)) {
            select.value = entry.target;
        } else {
            select.value = 'url';
            url.value = entry.target;
        }
        url.hidden = select.value !== 'url';
        select.addEventListener('change', function () {
            url.hidden = select.value !== 'url';
            if (!label.value && select.value !== 'url') {
                label.value = select.options[select.selectedIndex].text;
            }
            sync();
        });
        var remove = el('button', {type: 'button', 'class': 'btn btn-sm btn-outline-danger', 'aria-label': 'Remove', text: '×'});
        remove.addEventListener('click', function () {
            li.remove();
            sync();
        });
        var li = el('li', {'class': 'menu-entry'}, [
            el('div', {'class': 'd-flex gap-2 align-items-center'}, [
                el('span', {'class': 'tree-handle', title: 'Drag to move', 'aria-hidden': 'true', text: '⠿'}),
                label, select, url, remove
            ])
        ]);
        li.entryFields = {label: label, select: select, url: url};
        if (!nested) {
            var children = el('ul', {'class': 'menu-list menu-children'});
            entry.children.forEach(function (child) { children.appendChild(row(child, true)); });
            li.appendChild(children);
            sortable(children, true);
        }
        [label, url].forEach(function (input) { input.addEventListener('input', sync); });
        return li;
    }

    function serialize(list, depth) {
        var out = '';
        Array.prototype.forEach.call(list.children, function (li) {
            var f = li.entryFields;
            var target = f.select.value === 'url' ? f.url.value.trim() : f.select.value;
            if (f.label.value.trim() || target) {
                out += '  '.repeat(depth) + f.label.value.trim() + ' | ' + target + '\n';
            }
            var children = li.querySelector(':scope > ul');
            if (children) {
                out += serialize(children, depth + 1);
            }
        });
        return out;
    }

    var top;
    function sync() {
        textarea.value = serialize(top, 0);
    }

    function sortable(list, nested) {
        Sortable.create(list, {
            group: 'menu',
            handle: '.tree-handle',
            animation: 150,
            fallbackOnBody: true,
            swapThreshold: 0.65,
            emptyInsertThreshold: 10,
            // Two levels at most: an entry with a submenu can't go inside another.
            onMove: function (event) {
                var hasChildren = event.dragged.querySelector(':scope > ul > li');
                return !(hasChildren && event.to.classList.contains('menu-children'));
            },
            onEnd: function (event) {
                // An entry dropped into a submenu loses its own (empty) submenu list.
                if (event.to.classList.contains('menu-children')) {
                    var own = event.item.querySelector(':scope > ul');
                    if (own && !own.children.length) {
                        own.remove();
                    }
                } else if (!event.item.querySelector(':scope > ul')) {
                    var list = el('ul', {'class': 'menu-list menu-children'});
                    event.item.appendChild(list);
                    sortable(list, true);
                }
                sync();
            }
        });
    }

    function build() {
        builder.innerHTML = '';
        top = el('ul', {'class': 'menu-list'});
        parse(textarea.value).forEach(function (entry) { top.appendChild(row(entry, false)); });
        sortable(top, false);
        var add = el('button', {type: 'button', 'class': 'btn btn-sm btn-outline-secondary', text: 'Add an entry'});
        add.addEventListener('click', function () {
            top.appendChild(row({label: '', target: pages.length ? 'page:' + pages[0].id : '', children: []}, false));
            sync();
        });
        var toText = el('button', {type: 'button', 'class': 'btn btn-sm btn-link', text: 'Edit as text'});
        toText.addEventListener('click', function () {
            builder.hidden = true;
            textBox.hidden = false;
        });
        builder.appendChild(top);
        builder.appendChild(el('div', {'class': 'd-flex gap-2 mt-2'}, [add, toText]));
        builder.appendChild(el('p', {'class': 'form-text', text: 'Drag entries by ⠿ to reorder them, or under another entry to make a submenu.'}));
    }

    var toBuilder = el('button', {type: 'button', 'class': 'btn btn-sm btn-link px-0 mb-3', text: 'Back to drag and drop'});
    toBuilder.addEventListener('click', function () {
        build();
        textBox.hidden = true;
        builder.hidden = false;
    });
    textBox.appendChild(toBuilder);

    build();
    textBox.hidden = true;
    builder.hidden = false;
}());
