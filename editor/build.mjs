// Bundles the editor for the admin (webroot/js/admin/editor/editor.js and editor.css), and the
// public contact form's spam check (webroot/js/site/contact.js, the ALTCHA widget).
// Run by the image's assets stage (and by hand during development: npm run build).
import {build} from 'esbuild';

await build({
    entryPoints: ['src/contact.js'],
    bundle: true,
    minify: true,
    sourcemap: false,
    format: 'iife',
    target: ['es2020'],
    outfile: '../webroot/js/site/contact.js',
    legalComments: 'linked',
    logLevel: 'info',
});

await build({
    entryPoints: ['src/admin.js'],
    bundle: true,
    minify: true,
    sourcemap: false,
    format: 'iife',
    target: ['es2020'],
    outfile: '../webroot/js/admin/editor/editor.js',
    legalComments: 'linked',
    logLevel: 'info',
});
