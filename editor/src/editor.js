// The editor itself, without the admin page around it (admin.js): Milkdown with CommonMark,
// GFM and Imprimatur's components. Also what the round-trip tests drive, in jsdom.
import {Editor, rootCtx, defaultValueCtx, editorViewCtx, remarkStringifyOptionsCtx} from '@milkdown/kit/core';
import {commonmark, imageSchema, remarkPreserveEmptyLinePlugin} from '@milkdown/kit/preset/commonmark';
import {gfm} from '@milkdown/kit/preset/gfm';
import {history} from '@milkdown/kit/plugin/history';
import {listener, listenerCtx} from '@milkdown/kit/plugin/listener';
import {clipboard} from '@milkdown/kit/plugin/clipboard';
import {$view, getMarkdown, replaceAll} from '@milkdown/kit/utils';
import {directives, containerDirective, leafDirective} from './directive.js';

// Milkdown writes an empty paragraph as "<br />" to keep blank lines. Raw HTML is off in
// Imprimatur, so that would show up as text on the page.
const commonmarkPlugins = commonmark.flat().filter((p) => ![remarkPreserveEmptyLinePlugin].flat().includes(p));

/**
 * @param {object} options
 * @param {HTMLElement} options.root
 * @param {string} options.markdown
 * @param {object} [options.context] components (ComponentRegistry), media ({name: {url, alt, image}}),
 *   editComponent(attrs, save, remove): opens the component form.
 * @param {(markdown: string) => void} [options.onChange]
 */
export async function createEditor({root, markdown, context = {}, onChange}) {
    const views = context.withViews === false ? [] : [
        $view(containerDirective, () => componentView(context, true)),
        $view(leafDirective, () => componentView(context, false)),
        $view(imageSchema.node, () => imageView(context)),
    ];
    const editor = await Editor.make()
        .config((ctx) => {
            ctx.set(rootCtx, root);
            ctx.set(defaultValueCtx, markdown);
            // The forms people and agents write: "-" bullets and rules.
            ctx.update(remarkStringifyOptionsCtx, (options) => ({...options, bullet: '-', rule: '-'}));
            if (onChange) {
                ctx.get(listenerCtx).markdownUpdated((_ctx, md, previous) => {
                    if (md !== previous) {
                        onChange(md);
                    }
                });
            }
        })
        .use(commonmarkPlugins)
        .use(gfm)
        .use(history)
        .use(listener)
        .use(clipboard)
        .use(directives)
        .use(views.flat())
        .create();

    return {
        editor,
        markdown: () => editor.action(getMarkdown()),
        setMarkdown: (md) => editor.action(replaceAll(md, true)),
        view: () => editor.action((ctx) => ctx.get(editorViewCtx)),
        destroy: () => editor.destroy(),
    };
}

const parseAttributes = (json) => {
    try {
        return JSON.parse(json || '{}');
    } catch {
        return {};
    }
};

// A component as a block with a header: its name, label and settings, and buttons to change or
// remove it. Containers hold their content below the header, editable like the rest.
function componentView(context, container) {
    return (node, view, getPos) => {
        const dom = document.createElement(container ? 'section' : 'div');
        dom.className = 'ed-component' + (container ? '' : ' ed-component-leaf');
        dom.dataset.component = node.attrs.name;

        const header = document.createElement('div');
        header.className = 'ed-component-header';
        header.contentEditable = 'false';
        const title = document.createElement('span');
        title.className = 'ed-component-title';
        const edit = document.createElement('button');
        edit.type = 'button';
        edit.className = 'btn btn-sm btn-link p-0 ed-component-edit';
        edit.textContent = 'Settings';
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn btn-sm btn-link p-0 text-danger';
        remove.textContent = 'Remove';
        header.append(title, edit, remove);
        dom.appendChild(header);

        let contentDOM;
        if (container) {
            contentDOM = document.createElement('div');
            contentDOM.className = 'ed-component-body';
            dom.appendChild(contentDOM);
        }

        let current = node;
        const describe = () => {
            const def = context.components?.[current.attrs.name];
            const attributes = parseAttributes(current.attrs.attributes);
            const parts = Object.entries(attributes).map(([k, v]) => `${k}: ${v}`);
            title.textContent = (def ? current.attrs.name : current.attrs.name + ' (unknown component)')
                + (current.attrs.label ? ` “${current.attrs.label}”` : '')
                + (parts.length ? ` · ${parts.join(', ')}` : '');
            edit.hidden = !def || (def.label === 'none' && !Object.keys(def.attributes || {}).length);
        };
        describe();

        edit.addEventListener('click', () => {
            context.editComponent?.(
                {name: current.attrs.name, label: current.attrs.label, attributes: parseAttributes(current.attrs.attributes)},
                ({label, attributes}) => {
                    const pos = getPos();
                    if (typeof pos !== 'number') {
                        return;
                    }
                    view.dispatch(view.state.tr.setNodeMarkup(pos, undefined, {
                        ...current.attrs,
                        label: label ?? '',
                        attributes: JSON.stringify(attributes),
                    }));
                    view.focus();
                },
            );
        });
        remove.addEventListener('click', () => {
            const pos = getPos();
            if (typeof pos === 'number') {
                view.dispatch(view.state.tr.delete(pos, pos + current.nodeSize));
                view.focus();
            }
        });

        return {
            dom,
            contentDOM,
            update: (updated) => {
                if (updated.type !== current.type) {
                    return false;
                }
                current = updated;
                dom.dataset.component = updated.attrs.name;
                describe();
                return true;
            },
            // Clicks in the header are the buttons', not the editor's.
            stopEvent: (event) => header.contains(event.target),
            ignoreMutation: (mutation) => header.contains(mutation.target),
        };
    };
}

// Library images (media:<name>) shown with their preview in the admin.
function imageView(context) {
    return (node) => {
        const img = document.createElement('img');
        const set = (n) => {
            const src = String(n.attrs.src || '');
            const name = src.startsWith('media:') ? src.slice(6) : null;
            const media = name ? context.media?.[name] : null;
            img.src = media ? media.url : (name ? '' : src);
            img.alt = n.attrs.alt || '';
            img.title = name ? `media:${name}` + (n.attrs.alt ? '' : ' (no alt text here: the library\'s is used)') : src;
            img.className = 'ed-image' + (name && !media ? ' ed-image-missing' : '');
        };
        set(node);

        return {
            dom: img,
            update: (updated) => {
                if (updated.type !== node.type) {
                    return false;
                }
                set(updated);
                return true;
            },
        };
    };
}
