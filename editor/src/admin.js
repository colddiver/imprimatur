// The WYSIWYG editor on the admin's page form. It takes over the Markdown textarea
// (textarea[data-editor]) and writes Markdown back into it, so the form, the server and the
// fallback without JavaScript stay the same. "Markdown" switches to the textarea itself.
import {callCommand, insert} from '@milkdown/kit/utils';
import {
    toggleStrongCommand, toggleEmphasisCommand, wrapInHeadingCommand, turnIntoTextCommand,
    wrapInBulletListCommand, wrapInOrderedListCommand, wrapInBlockquoteCommand, insertImageCommand,
    toggleLinkCommand, insertHrCommand,
} from '@milkdown/kit/preset/commonmark';
import {undoCommand, redoCommand} from '@milkdown/kit/plugin/history';
import {createEditor} from './editor.js';
import {componentSnippet} from './snippets.js';
import './editor.css';

const el = (tag, attrs = {}, children = []) => {
    const node = document.createElement(tag);
    for (const [key, value] of Object.entries(attrs)) {
        if (key === 'text') {
            node.textContent = value;
        } else if (key.startsWith('on')) {
            node.addEventListener(key.slice(2), value);
        } else if (value !== false && value !== null && value !== undefined) {
            node.setAttribute(key, value === true ? '' : value);
        }
    }
    for (const child of [children].flat()) {
        if (child) {
            node.append(child);
        }
    }
    return node;
};

/**
 * A small modal form (Bootstrap's look, native <dialog>). fields: [{name, label, type: text|select,
 * options: [[value, text]], value, required, help}]. Resolves with the values, or null.
 */
export function ask(title, fields) {
    return new Promise((resolve) => {
        const inputs = {};
        const body = fields.map((field) => {
            const id = 'ed-field-' + field.name + '-' + Math.random().toString(36).slice(2, 7);
            let input;
            if (field.type === 'select') {
                input = el('select', {class: 'form-select', id, name: field.name});
                for (const [value, text] of field.options) {
                    input.append(el('option', {value, text, selected: String(field.value ?? '') === String(value)}));
                }
            } else {
                input = el('input', {class: 'form-control', id, name: field.name, type: field.inputType || 'text', required: field.required});
                input.value = field.value ?? '';
            }
            inputs[field.name] = input;
            return el('div', {class: 'mb-3'}, [
                el('label', {class: 'form-label', for: id, text: field.label}),
                input,
                field.help ? el('div', {class: 'form-text', text: field.help}) : null,
            ]);
        });
        const dialog = el('dialog', {class: 'ed-dialog border-0 rounded-3 shadow p-0'});
        const form = el('form', {method: 'dialog', class: 'p-3'}, [
            el('h2', {class: 'h5 mb-3', text: title}),
            ...body,
            el('div', {class: 'd-flex gap-2 justify-content-end'}, [
                el('button', {type: 'button', class: 'btn btn-outline-secondary', text: 'Cancel', onclick: () => dialog.close('cancel')}),
                el('button', {type: 'submit', class: 'btn btn-primary', value: 'ok', text: 'OK'}),
            ]),
        ]);
        dialog.append(form);
        dialog.addEventListener('close', () => {
            const values = {};
            for (const [name, input] of Object.entries(inputs)) {
                values[name] = input.value.trim();
            }
            dialog.remove();
            resolve(dialog.returnValue === 'ok' ? values : null);
        });
        document.body.append(dialog);
        dialog.showModal?.();
        (Object.values(inputs)[0])?.focus();
    });
}

// What a link or media attribute can point to, for the forms.
const linkOptions = (context) => [
    ['', '(none)'],
    ...context.pages.map((p) => [`page:${p.id}`, `${p.title}${p.path ? ' · ' + p.path : ''}`]),
    ['url', 'A web address…'],
];
const mediaOptions = (context, filter = () => true) => [
    ['', '(none)'],
    ...Object.entries(context.media).filter(([, m]) => filter(m)).map(([name, m]) => [`media:${name}`, name + (m.alt ? ` · ${m.alt}` : '')]),
];

// The settings form of a component, from its definition in ComponentRegistry.
export async function editComponent(context, {name, label, attributes}) {
    const def = context.components[name];
    if (!def) {
        return null;
    }
    const fields = [];
    if (def.label !== 'none') {
        fields.push({name: '__label', label: def.label === 'required' ? 'Label' : 'Label (optional)', value: label, required: def.label === 'required'});
    }
    for (const [key, spec] of Object.entries(def.attributes || {})) {
        const value = attributes[key] ?? '';
        const label = key + (spec.required ? (spec.requiredUnless ? ` (unless ${spec.requiredUnless})` : '') : ' (optional)');
        if (spec.type === 'flag') {
            // Written bare ({disabled}), which reads back as an empty value; "false" is off.
            const on = key in attributes && attributes[key] !== 'false';
            fields.push({name: key, label: key, type: 'select', value: on ? 'true' : '', options: [['', 'no'], ['true', 'yes']]});
        } else if (spec.type === 'enum') {
            fields.push({name: key, label, type: 'select', value, options: [['', '(default)'], ...spec.values.map((v) => [v, v])]});
        } else if (spec.type === 'media') {
            fields.push({name: key, label, type: 'select', value, options: mediaOptions(context)});
        } else if (spec.type === 'price') {
            // The prices an Admin allowed (Admin → Payments); a key no longer there stays listed.
            const prices = (context.prices || []).map((p) => [p.key, `${p.key} · ${p.label}`]);
            if (value && !prices.some(([k]) => k === value)) {
                prices.push([value, `${value} (not in Payments)`]);
            }
            fields.push({name: key, label, type: 'select', value, options: [['', '(choose a price)'], ...prices]});
        } else if (spec.type === 'page') {
            const pages = linkOptions(context).filter(([v]) => v !== 'url');
            pages[0] = ['', '(this page)'];
            fields.push({name: key, label, type: 'select', value, options: pages});
        } else if (spec.type === 'link') {
            const known = linkOptions(context).some(([v]) => v === value);
            fields.push({name: key, label, type: 'select', value: value && !known ? 'url' : value, options: linkOptions(context)});
            fields.push({name: key + '__url', label: `${key}: web address (when “A web address…”)`, value: known ? '' : value, inputType: 'url'});
        } else {
            fields.push({name: key, label, value});
        }
    }
    const values = await ask(`${name} settings`, fields);
    if (values === null) {
        return null;
    }
    const out = {};
    for (const [key, spec] of Object.entries(def.attributes || {})) {
        let value = values[key];
        if (spec.type === 'link' && value === 'url') {
            value = values[key + '__url'];
        }
        if (spec.type === 'flag') {
            if (value === 'true') {
                out[key] = '';
            }
        } else if (value) {
            out[key] = value;
        }
    }
    return {label: values.__label ?? '', attributes: out};
}

async function mount(textarea) {
    const context = JSON.parse(textarea.dataset.editor || '{}');
    context.pages ??= [];
    context.media ??= {};
    context.components ??= {};
    context.prices ??= [];

    const root = el('div', {class: 'ed-content form-control'});
    let editor;
    let edited = false;
    const run = (command, payload) => {
        editor.editor.action(callCommand(command.key, payload));
        editor.view().focus();
    };

    context.editComponent = async (attrs, save) => {
        const result = await editComponent(context, attrs);
        if (result) {
            save(result);
        }
    };

    const button = (text, title, onclick) => el('button', {type: 'button', class: 'btn btn-sm btn-outline-secondary', title, 'aria-label': title, text, onclick});
    const insertComponent = el('select', {class: 'form-select form-select-sm w-auto', 'aria-label': 'Insert a component'}, [
        el('option', {value: '', text: 'Insert a component…'}),
        ...Object.entries(context.components).filter(([, d]) => !d.parent).map(([name]) => el('option', {value: name, text: name})),
    ]);
    insertComponent.addEventListener('change', async () => {
        const name = insertComponent.value;
        insertComponent.value = '';
        if (!name) {
            return;
        }
        const def = context.components[name];
        let settings = {label: '', attributes: {}};
        if (def.label !== 'none' || Object.keys(def.attributes || {}).length) {
            settings = await editComponent(context, {name, label: '', attributes: {}});
            if (!settings) {
                return;
            }
        }
        editor.editor.action(insert(componentSnippet(name, def, settings, context.components)));
        editor.view().focus();
    });

    const markdownToggle = button('Markdown', 'Edit the Markdown itself', () => toggleSource());
    const toolbar = el('div', {class: 'ed-toolbar btn-toolbar gap-1 mb-1', role: 'toolbar', 'aria-label': 'Formatting'}, [
        el('div', {class: 'btn-group'}, [
            button('B', 'Bold (Ctrl+B)', () => run(toggleStrongCommand)),
            button('I', 'Italic (Ctrl+I)', () => run(toggleEmphasisCommand)),
        ]),
        el('div', {class: 'btn-group'}, [
            button('¶', 'Paragraph', () => run(turnIntoTextCommand)),
            button('H2', 'Heading', () => run(wrapInHeadingCommand, 2)),
            button('H3', 'Subheading', () => run(wrapInHeadingCommand, 3)),
        ]),
        el('div', {class: 'btn-group'}, [
            button('•', 'Bulleted list', () => run(wrapInBulletListCommand)),
            button('1.', 'Numbered list', () => run(wrapInOrderedListCommand)),
            button('❝', 'Quote', () => run(wrapInBlockquoteCommand)),
            button('―', 'Divider', () => run(insertHrCommand)),
        ]),
        el('div', {class: 'btn-group'}, [
            button('Link', 'Link the selected text', async () => {
                const values = await ask('Link', [
                    {name: 'target', label: 'To', type: 'select', value: '', options: linkOptions(context).slice(1)},
                    {name: 'url', label: 'Web address (when “A web address…”)', inputType: 'url'},
                ]);
                if (values) {
                    const href = values.target === 'url' ? values.url : values.target;
                    if (href) {
                        run(toggleLinkCommand, {href});
                    }
                }
            }),
            button('Image', 'Insert an image from the library', async () => {
                const values = await ask('Image from the library', [
                    {name: 'src', label: 'Image', type: 'select', value: '', options: mediaOptions(context, (m) => m.image).slice(1), required: true},
                    {name: 'alt', label: 'Alt text (leave empty to use the library\'s)', help: 'What the image shows, for people who can\'t see it.'},
                ]);
                if (values?.src) {
                    run(insertImageCommand, {src: values.src, alt: values.alt});
                }
            }),
        ]),
        insertComponent,
        el('div', {class: 'btn-group ms-auto'}, [
            button('↶', 'Undo (Ctrl+Z)', () => run(undoCommand)),
            button('↷', 'Redo (Ctrl+Shift+Z)', () => run(redoCommand)),
            markdownToggle,
        ]),
    ]);

    const wrapper = el('div', {class: 'ed'}, [toolbar, root]);
    textarea.before(wrapper);
    textarea.hidden = true;

    // Only an actual edit replaces the text: opening a page and saving its title alone keeps
    // the Markdown exactly as written, with no reformatting to review. The baseline is the
    // editor's own form of the text as loaded; back at it (undo), the original text returns.
    let original = textarea.value;
    let baseline = null;
    editor = await createEditor({
        root,
        markdown: original,
        context,
        onChange: (md) => {
            if (baseline === null) {
                return;
            }
            edited = md !== baseline;
            textarea.value = edited ? md : original;
        },
    });
    baseline = editor.markdown();

    let source = false;
    function toggleSource() {
        source = !source;
        if (source) {
            if (edited) {
                textarea.value = editor.markdown();
            }
            textarea.hidden = false;
            root.hidden = true;
            toolbar.querySelectorAll('button, select').forEach((b) => { b.disabled = b !== markdownToggle; });
            markdownToggle.textContent = 'Visual';
            markdownToggle.title = 'Back to the visual editor';
            textarea.focus();
        } else {
            original = textarea.value;
            baseline = null;
            editor.setMarkdown(original);
            // Loading the text isn't an edit: the textarea keeps exactly what was typed.
            baseline = editor.markdown();
            edited = false;
            textarea.value = original;
            textarea.hidden = true;
            root.hidden = false;
            toolbar.querySelectorAll('button, select').forEach((b) => { b.disabled = false; });
            markdownToggle.textContent = 'Markdown';
            markdownToggle.title = 'Edit the Markdown itself';
        }
    }

    return {editor, toggleSource, isEdited: () => edited};
}

export async function mountAll() {
    const mounted = [];
    for (const textarea of document.querySelectorAll('textarea[data-editor]')) {
        mounted.push(await mount(textarea));
    }
    return mounted;
}

if (typeof window !== 'undefined' && !window.__IMPRIMATUR_EDITOR_TEST__) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => mountAll());
    } else {
        mountAll();
    }
}
