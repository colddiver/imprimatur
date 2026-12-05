// Milkdown nodes for the generic directive syntax (remark-directive): Imprimatur's components.
// The editor keeps each directive's name, label and attributes as written, so the Markdown it
// gives back reads the same to the PHP renderer (editor/test checks this on every build).
import {$node, $remark} from '@milkdown/kit/utils';
import remarkDirective from 'remark-directive';

export const remarkDirectivePlugin = $remark('remarkDirective', () => remarkDirective);

// remark-directive escapes a colon before a letter in text (so "word:thing" isn't read as a
// directive), also inside link and image addresses, where no directive can start: page:2 would
// come back as page\:2 on every save. Same meaning, noisy diffs; keep the addresses as written.
const ADDRESSES = ['destinationLiteral', 'destinationRaw', 'titleQuote', 'titleApostrophe'];
export const remarkDirectiveAddresses = $remark('remarkDirectiveAddresses', () => function () {
    for (const extension of this.data('toMarkdownExtensions') || []) {
        for (const rule of extension.unsafe || []) {
            if (rule.character === ':' && (rule.inConstruct || []).includes('phrasing')) {
                rule.notInConstruct = [...new Set([...(rule.notInConstruct || []), ...ADDRESSES])];
            }
        }
    }
});

const labelText = (children) => (children || []).map((c) => c.value ?? labelText(c.children)).join('');

// A label is plain text to Imprimatur's renderer: "Look **here**" shows the asterisks. Keep it
// exactly as written, from the source, rather than rebuilding it from parsed inline nodes.
export const remarkDirectiveRawLabels = $remark('remarkDirectiveRawLabels', () => () => (tree, file) => {
    const source = String(file.value ?? file);
    const raw = (children) => {
        const first = children?.[0]?.position?.start?.offset;
        const last = children?.[children.length - 1]?.position?.end?.offset;
        return first === undefined || last === undefined ? labelText(children) : source.slice(first, last);
    };
    const visit = (node) => {
        if (node.type === 'leafDirective' || node.type === 'textDirective') {
            node.data = {...node.data, rawLabel: raw(node.children)};
        } else if (node.type === 'containerDirective' && node.children?.[0]?.data?.directiveLabel) {
            node.data = {...node.data, rawLabel: raw(node.children[0].children)};
        }
        (node.children || []).forEach(visit);
    };
    visit(tree);
});

// The label goes back as raw text: nothing in it is escaped or reformatted.
const rawLabel = (label) => (label ? [{type: 'html', value: label}] : []);
const attrs = (node) => ({
    name: node.name,
    label: '',
    attributes: JSON.stringify(node.attributes || {}),
});

// :::name[label]{attrs} … ::: — a block holding other blocks.
export const containerDirective = $node('containerDirective', () => ({
    group: 'block',
    content: 'block*',
    defining: true,
    isolating: true,
    attrs: {name: {default: ''}, label: {default: ''}, attributes: {default: '{}'}},
    parseDOM: [{tag: 'section[data-directive]', getAttrs: (dom) => ({
        name: dom.getAttribute('data-directive'),
        label: dom.getAttribute('data-label') || '',
        attributes: dom.getAttribute('data-attributes') || '{}',
    })}],
    toDOM: (node) => ['section', {
        'data-directive': node.attrs.name,
        'data-label': node.attrs.label,
        'data-attributes': node.attrs.attributes,
        class: 'directive directive-' + node.attrs.name,
    }, 0],
    parseMarkdown: {
        match: (node) => node.type === 'containerDirective',
        runner: (state, node, type) => {
            const children = [...(node.children || [])];
            let label = '';
            if (children[0]?.data?.directiveLabel) {
                const labelNode = children.shift();
                label = node.data?.rawLabel ?? labelText(labelNode.children);
            }
            state.openNode(type, {...attrs(node), label});
            state.next(children);
            state.closeNode();
        },
    },
    toMarkdown: {
        match: (node) => node.type.name === 'containerDirective',
        runner: (state, node) => {
            state.openNode('containerDirective', undefined, {
                name: node.attrs.name,
                attributes: JSON.parse(node.attrs.attributes),
            });
            if (node.attrs.label) {
                state.addNode('paragraph', rawLabel(node.attrs.label), undefined, {data: {directiveLabel: true}});
            }
            state.next(node.content);
            state.closeNode();
        },
    },
}));

// ::name[label]{attrs} — one line, no content (button, video).
export const leafDirective = $node('leafDirective', () => ({
    group: 'block',
    atom: true,
    selectable: true,
    attrs: {name: {default: ''}, label: {default: ''}, attributes: {default: '{}'}},
    parseDOM: [{tag: 'div[data-leaf-directive]', getAttrs: (dom) => ({
        name: dom.getAttribute('data-leaf-directive'),
        label: dom.getAttribute('data-label') || '',
        attributes: dom.getAttribute('data-attributes') || '{}',
    })}],
    toDOM: (node) => ['div', {
        'data-leaf-directive': node.attrs.name,
        'data-label': node.attrs.label,
        'data-attributes': node.attrs.attributes,
        class: 'directive directive-' + node.attrs.name,
    }],
    parseMarkdown: {
        match: (node) => node.type === 'leafDirective',
        runner: (state, node, type) => {
            state.addNode(type, {...attrs(node), label: node.data?.rawLabel ?? labelText(node.children)});
        },
    },
    toMarkdown: {
        match: (node) => node.type.name === 'leafDirective',
        runner: (state, node) => {
            state.addNode('leafDirective', rawLabel(node.attrs.label), undefined, {
                name: node.attrs.name,
                attributes: JSON.parse(node.attrs.attributes),
            });
        },
    },
}));

// :name[label]{attrs} inside text. Imprimatur has no inline components, but remark reads
// "word:thing" as one, so it must come back exactly as written.
export const textDirective = $node('textDirective', () => ({
    group: 'inline',
    inline: true,
    atom: true,
    attrs: {name: {default: ''}, label: {default: ''}, attributes: {default: '{}'}, hasLabel: {default: false}},
    parseDOM: [{tag: 'span[data-text-directive]'}],
    toDOM: (node) => ['span', {'data-text-directive': node.attrs.name}, ':' + node.attrs.name + (node.attrs.label ? '[' + node.attrs.label + ']' : '')],
    parseMarkdown: {
        match: (node) => node.type === 'textDirective',
        runner: (state, node, type) => {
            state.addNode(type, {...attrs(node), label: node.data?.rawLabel ?? labelText(node.children), hasLabel: (node.children || []).length > 0});
        },
    },
    toMarkdown: {
        match: (node) => node.type.name === 'textDirective',
        runner: (state, node) => {
            state.addNode('textDirective', rawLabel(node.attrs.label), undefined, {
                name: node.attrs.name,
                attributes: JSON.parse(node.attrs.attributes),
            });
        },
    },
}));

export const directives = [remarkDirectivePlugin, remarkDirectiveAddresses, remarkDirectiveRawLabels, containerDirective, leafDirective, textDirective].flat();
