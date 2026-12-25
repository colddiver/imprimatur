// The live map of the `map` component (webroot/js/site/map.js and map.css). A page first shows
// the map as a still image made at publish; the theme loads this file on pages with a map, when
// one comes into view, and calls ImprimaturMap.mount() on the map's frame. Tiles come from the
// site's tile server (MAP_TILE_URL), straight to the visitor's browser.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import './map.css';

function pinIcon(number) {
    const span = document.createElement('span');
    span.className = 'imp-map-pin';
    if (number !== null) {
        span.textContent = String(number);
    }
    return L.divIcon({className: 'imp-map-pin-wrap', html: span, iconSize: [30, 30], iconAnchor: [15, 15], tooltipAnchor: [16, 0]});
}

/**
 * @param {HTMLElement} frame Replaced by the map, same size.
 * @param {{name?: string, tiles: string, center: [number, number], zoom: number,
 *          pins: {lat: number, lon: number, label: string}[]}} data
 */
function mount(frame, data) {
    const element = document.createElement('div');
    element.className = 'imp-map-live';
    element.tabIndex = 0;
    element.setAttribute('aria-label', data.name || 'Map');
    frame.replaceChildren(element);

    const map = L.map(element, {scrollWheelZoom: false, zoomSnap: 1});
    // The map data's credit is in the theme's caption under the map, so not repeated inside it.
    L.tileLayer(data.tiles, {maxZoom: 19}).addTo(map);
    if (data.pins.length > 1) {
        // The live map may not have the still image's shape (taller on a phone): fit the pins to it.
        map.fitBounds(data.pins.map((pin) => [pin.lat, pin.lon]), {padding: [40, 40], maxZoom: data.zoom});
    } else {
        map.setView(data.center, data.zoom);
    }

    const numbered = data.pins.length > 1;
    data.pins.forEach((pin, i) => {
        const marker = L.marker([pin.lat, pin.lon], {icon: pinIcon(numbered ? i + 1 : null), title: pin.label, alt: pin.label});
        if (pin.label) {
            marker.bindTooltip(pin.label, {direction: 'right', permanent: !numbered});
        }
        marker.addTo(map);
    });
    // Scrolling the page never gets stuck in the map: wheel zoom only once the map has been clicked.
    map.once('click', () => map.scrollWheelZoom.enable());
    element.focus({preventScroll: true});
    return map;
}

window.ImprimaturMap = {mount};
