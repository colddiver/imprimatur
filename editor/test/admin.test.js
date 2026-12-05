// The editor on the admin page form: mounting over the textarea, the component blocks, the
// rule that only a real edit changes the text, inserting components and the Markdown switch.
import './dom.js';
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {insert} from '@milkdown/kit/utils';

globalThis.window.__IMPRIMATUR_EDITOR_TEST__ = true;
// esbuild bundles the CSS for the browser; Node can't import it.
const {registerHooks} = await import('node:module');
registerHooks({
    load(url, context, next) {
        return url.endsWith('.css') ? {format: 'module', source: '', shortCircuit: true} : next(url, context);
    },
});
const {mountAll} = await import('../src/admin.js');
const {componentSnippet} = await import('../src/snippets.js');
const {createEditor} = await import('../src/editor.js');
const {newRoot} = await import('./dom.js');

// ComponentRegistry::COMPONENTS, as the page form passes it (kept in step by
// tests/TestCase/Markdown/EditorRoundTripTest.php).
const components = JSON.parse(readFileSync(new URL('./fixtures/components.json', import.meta.url), 'utf8'));
const settle = () => new Promise((r) => setTimeout(r, 400)); // The listener is debounced.

function form(markdown) {
    document.body.innerHTML = '';
    const textarea = document.createElement('textarea');
    textarea.dataset.editor = JSON.stringify({
        components,
        pages: [{id: 2, title: 'About', path: '/about/'}],
        media: {shot: {url: '/admin/media/1', alt: 'Screenshot', image: true}},
    });
    textarea.value = markdown;
    document.body.append(textarea);
    return textarea;
}

test('mounts over the textarea and shows components as blocks', async () => {
    const textarea = form(':::callout[Note]{variant=warning}\nCareful.\n:::\n\n![](media:shot)\n');
    const [mounted] = await mountAll();
    assert.equal(textarea.hidden, true);
    const block = document.querySelector('.ed-component[data-component="callout"]');
    assert.ok(block, 'the callout is a block');
    assert.match(block.querySelector('.ed-component-title').textContent, /callout “Note” · variant: warning/);
    assert.equal(block.querySelector('.ed-component-body').textContent, 'Careful.');
    assert.equal(document.querySelector('img.ed-image').getAttribute('src'), '/admin/media/1');
    await mounted.editor.destroy();
});

test('opening a page changes nothing until it is edited', async () => {
    const original = ':::callout{variant=warning}\nCareful.\n:::\n';
    const textarea = form(original);
    const [mounted] = await mountAll();
    await settle();
    assert.equal(textarea.value, original, 'not reformatted');
    assert.equal(mounted.isEdited(), false);

    mounted.editor.editor.action(insert('More text.'));
    await settle();
    assert.equal(mounted.isEdited(), true);
    assert.match(textarea.value, /More text\./);
    assert.match(textarea.value, /variant="warning"/, 'the edited page is in the editor\'s form');
    await mounted.editor.destroy();
});

test('the Markdown switch keeps what was typed', async () => {
    const textarea = form('Hello.\n');
    const [mounted] = await mountAll();
    mounted.toggleSource();
    assert.equal(textarea.hidden, false);
    textarea.value = 'Typed *by hand*,   with   spaces.\n';
    mounted.toggleSource();
    await settle();
    assert.equal(textarea.hidden, true);
    assert.equal(textarea.value, 'Typed *by hand*,   with   spaces.\n');
    assert.match(mounted.editor.markdown(), /^Typed \*by hand\*,/, 'the editor shows the typed text');
    await mounted.editor.destroy();
});

test('every component can be inserted, and comes back as written', async () => {
    for (const [name, def] of Object.entries(components)) {
        if (def.parent) {
            continue;
        }
        const settings = {label: def.label === 'none' ? '' : 'Label', attributes: {}};
        for (const [key, spec] of Object.entries(def.attributes)) {
            settings.attributes[key] = spec.type === 'enum' ? spec.values[0] : spec.type === 'media' ? 'media:shot' : spec.type === 'link' ? 'page:2' : spec.type === 'flag' ? '' : 'x';
        }
        const snippet = componentSnippet(name, def, settings, components);
        const editor = await createEditor({root: newRoot(), markdown: ''});
        editor.editor.action(insert(snippet));
        const out = editor.markdown();
        await editor.destroy();
        assert.match(out, new RegExp(`^:{2,4}${name}`, 'm'), name);
        for (const [key, value] of Object.entries(settings.attributes)) {
            const written = value === '' ? new RegExp(`[{ ]${key}[ }]`) : `${key}="${value}"`;
            assert.ok(typeof written === 'string' ? out.includes(written) : written.test(out), `${name} keeps ${key}`);
        }
        if (settings.label) {
            assert.ok(out.includes(`${name}[Label]`), `${name} keeps its label`);
        }
    }
});

test('a payment button\'s price is chosen from the prices allowed in Payments', async () => {
    document.body.innerHTML = '';
    const {editComponent} = await import('../src/admin.js');
    const context = {components, pages: [], media: {}, prices: [{key: 'tip', label: 'Support · any amount (CAD)'}, {key: 'monthly', label: 'Support · CA$5 a month'}]};
    const pending = editComponent(context, {name: 'payment', label: 'Support us', attributes: {price: 'gone', for: 'tip'}});
    const select = document.querySelector('dialog select[name="price"]');
    assert.deepEqual([...select.options].map((o) => o.value), ['', 'tip', 'monthly', 'gone'], 'a key no longer allowed stays visible');
    assert.equal(select.value, 'gone');
    select.value = 'monthly';
    const dialog = document.querySelector('dialog');
    dialog.returnValue = 'ok';
    dialog.dispatchEvent(new window.Event('close'));
    assert.deepEqual(await pending, {label: 'Support us', attributes: {price: 'monthly', for: 'tip'}});
});
