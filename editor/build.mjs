// Bundles the editor for the admin (webroot/js/admin/editor/editor.js and editor.css), and the
// public contact form's spam check (webroot/js/site/contact.js, the ALTCHA widget), and the
// live map (webroot/js/site/map.js and map.css, Leaflet), loaded only on pages with a map.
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
    entryPoints: ['src/map.js'],
    bundle: true,
    minify: true,
    sourcemap: false,
    format: 'iife',
    target: ['es2020'],
    outfile: '../webroot/js/site/map.js',
    // Leaflet's few small images (layer switcher, default marker) go inside map.css.
    loader: {'.png': 'dataurl'},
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
