// The Markdown for a new component, from its definition (ComponentRegistry) and its settings.
// The editor parses it like any other Markdown, so what it inserts is exactly what is stored.

// An empty value is a flag that is on, written bare: {disabled}.
const attributesText = (attributes) => {
    const parts = Object.entries(attributes || {})
        .filter(([, v]) => v !== null && v !== undefined)
        .map(([k, v]) => (v === '' ? k : `${k}="${String(v).replace(/"/g, '&quot;')}"`));
    return parts.length ? `{${parts.join(' ')}}` : '';
};
const labelText = (label) => (label ? `[${String(label).replace(/[\[\]\n]/g, ' ').trim()}]` : '');

export function componentSnippet(name, def, {label = '', attributes = {}} = {}, components = {}) {
    const head = name + labelText(label) + attributesText(attributes);
    if (def.leaf) {
        return `::${head}\n`;
    }
    if (def.children) {
        const child = components[def.children] || {};
        const childLabel = child.label === 'none' ? '' : '[First]';
        return `::::${head}\n:::${def.children}${childLabel}\nText.\n:::\n::::\n`;
    }
    if (def.images) {
        return `:::${head}\n:::\n`;
    }
    return `:::${head}\nText.\n:::\n`;
}
