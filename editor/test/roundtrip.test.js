// Markdown → editor → Markdown. Every fixture must come back as its .expected.md (the editor's
// canonical form: quoted attribute values, a blank line between blocks), and a second pass must
// change nothing. tests/TestCase/Markdown/EditorRoundTripTest.php checks that the PHP renderer
// renders each fixture and its .expected.md to the same HTML: the editor never changes a page.
import './dom.js';
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync, readdirSync, writeFileSync} from 'node:fs';
import {newRoot} from './dom.js';
import {createEditor} from '../src/editor.js';

const dir = new URL('./fixtures/', import.meta.url);
const roundTrip = async (markdown) => {
    const editor = await createEditor({root: newRoot(), markdown});
    const out = editor.markdown();
    await editor.destroy();
    return out;
};

for (const file of readdirSync(dir).filter((f) => f.endsWith('.md') && !f.endsWith('.expected.md'))) {
    test(`round trip: ${file}`, async () => {
        const input = readFileSync(new URL(file, dir), 'utf8');
        const expectedFile = new URL(file.replace(/\.md$/, '.expected.md'), dir);
        const out = await roundTrip(input);
        if (process.env.UPDATE_EXPECTED) {
            writeFileSync(expectedFile, out);
        }
        assert.equal(out, readFileSync(expectedFile, 'utf8'));
        assert.equal(await roundTrip(out), out, 'a second pass changes nothing');
    });
}
