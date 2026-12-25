// The public contact form's spam check: the ALTCHA widget (<altcha-widget>), which fetches a
// challenge from /_contact/challenge and solves it in the browser (proof of work) before the
// form is sent. Loaded only on pages with a contact form. Built to webroot/js/site/contact.js.
import 'altcha';
// Its texts follow <html lang>: English is built in; add a language here with the site's others
// (resources/locales/).
import 'altcha/i18n/fr-fr';
