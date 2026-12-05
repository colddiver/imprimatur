/*
 * Drag and drop in the page tree (SortableJS). A drop sends the new order of every list it
 * touched to /admin/pages/arrange, then reloads to show the changeset's badges. The "Move"
 * button stays for keyboard users.
 */
(function () {
    'use strict';

    var tree = document.getElementById('page-tree');
    if (!tree || typeof Sortable === 'undefined') {
        return;
    }
    var status = document.getElementById('tree-status');
    var csrf = tree.getAttribute('data-csrf');

    function order(list) {
        return Array.prototype.map.call(list.children, function (li) {
            return li.getAttribute('data-id');
        });
    }

    function send(list) {
        return fetch('/admin/pages/arrange', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf, 'Accept': 'application/json'},
            body: JSON.stringify({parent_id: list.getAttribute('data-parent') || null, order: order(list)})
        }).then(function (response) {
            return response.json().then(function (body) {
                if (!response.ok) {
                    throw new Error(body.error || 'The move wasn\'t saved.');
                }
            });
        });
    }

    // One list after the other, the destination last, so a page moved between lists ends up
    // under its new parent.
    function save(lists) {
        status.textContent = 'Saving…';
        status.classList.remove('d-none');
        lists.reduce(function (chain, list) {
            return chain.then(function () { return send(list); });
        }, Promise.resolve()).then(function () {
            window.location.reload();
        }).catch(function (error) {
            status.textContent = error.message;
            status.classList.add('text-danger');
            window.setTimeout(function () { window.location.reload(); }, 2500);
        });
    }

    tree.querySelectorAll('ul.tree-list').forEach(function (list) {
        Sortable.create(list, {
            group: 'pages',
            handle: '.tree-handle',
            animation: 150,
            fallbackOnBody: true,
            swapThreshold: 0.65,
            emptyInsertThreshold: 12,
            onEnd: function (event) {
                if (event.from === event.to && event.oldIndex === event.newIndex) {
                    return;
                }
                save(event.from === event.to ? [event.to] : [event.from, event.to]);
            }
        });
    });
}());
