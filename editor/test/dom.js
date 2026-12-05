// A browser for the tests: jsdom's window as Node's globals, enough for ProseMirror and Milkdown.
import {JSDOM} from 'jsdom';

const dom = new JSDOM('<!doctype html><html><body></body></html>', {pretendToBeVisual: true});
const {window} = dom;
for (const key of Object.getOwnPropertyNames(window)) {
    if (!(key in globalThis)) {
        try {
            const value = window[key];
            globalThis[key] = typeof value === 'function' && /^[a-z]/.test(key) ? value.bind(window) : value;
        } catch {
            // Some accessors throw outside the window; none is needed.
        }
    }
}
// Node has its own Event classes, which jsdom refuses.
for (const key of ['Event', 'CustomEvent', 'EventTarget', 'KeyboardEvent', 'MouseEvent']) {
    globalThis[key] = window[key];
}
for (const key of ['addEventListener', 'removeEventListener', 'dispatchEvent']) {
    globalThis[key] = window[key].bind(window);
}
globalThis.window = window;
globalThis.document = window.document;

export function newRoot() {
    const root = document.createElement('div');
    document.body.appendChild(root);
    return root;
}
