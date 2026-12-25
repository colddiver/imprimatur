<?php
/**
 * A map with one or more pins: the still image made when the page was rendered, which
 * js/theme.js turns into the live map (Leaflet, /js/site/map.js) when it comes into view, and the
 * places listed under it, numbered like the pins when there are several, each linked to
 * OpenStreetMap. Without JavaScript, the image and the links. When maps are off or the image
 * couldn't be made, the list of links alone.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed>|null $map image, width, height, center, zoom, pins (lat, lon, label,
 *   link), live (tiles, script, style; null when maps are off), attribution, attributionUrl
 * @var string $themeUrl
 */
if (empty($map)) {
    return;
}
$pins = $map['pins'];
$hasImage = $map['image'] !== null;
$numbered = $hasImage && count($pins) > 1;
$names = implode(', ', array_filter(array_column($pins, 'label')));
$live = $hasImage && $map['live'] !== null ? [
    'name' => __d('bootstrap_theme', 'Map'),
    'tiles' => $map['live']['tiles'],
    'script' => $map['live']['script'],
    'style' => $map['live']['style'],
    'center' => $map['center'],
    'zoom' => $map['zoom'],
    'pins' => array_map(fn(array $p): array => ['lat' => $p['lat'], 'lon' => $p['lon'], 'label' => $p['label']], $pins),
] : null;
?>
<figure class="map my-4"<?= $live ? ' data-map="' . h((string)json_encode($live, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"' : '' ?>>
<?php if ($hasImage) : ?>
    <div class="map-frame">
        <img class="map-image" src="<?= h($map['image']) ?>" width="<?= (int)$map['width'] ?>" height="<?= (int)$map['height'] ?>" alt="<?= h($names !== '' ? __d('bootstrap_theme', 'Map: {0}', $names) : __d('bootstrap_theme', 'Map')) ?>" loading="lazy" decoding="async">
    </div>
<?php endif; ?>
    <figcaption class="map-caption">
<?php if (count($pins) === 1 && $hasImage) : ?>
        <a href="<?= h($pins[0]['link']) ?>"><?= h($pins[0]['label'] !== '' ? __d('bootstrap_theme', '{0} on OpenStreetMap', $pins[0]['label']) : __d('bootstrap_theme', 'Open the map on OpenStreetMap')) ?></a>
<?php else : ?>
        <ol class="map-places list-unstyled">
<?php foreach ($pins as $i => $pin) : ?>
            <li>
<?php if ($numbered) : ?>
                <span class="map-number" aria-hidden="true"><?= $i + 1 ?></span>
<?php else : ?>
                <svg width="16" height="16" aria-hidden="true" focusable="false"><use href="<?= h($themeUrl) ?>icons.svg#geo-alt"></use></svg>
<?php endif; ?>
                <a href="<?= h($pin['link']) ?>"><?= h($pin['label']) ?></a>
            </li>
<?php endforeach; ?>
        </ol>
<?php endif; ?>
<?php if ($hasImage && $map['attribution'] !== '') : ?>
        <span class="map-credit"><?= __d('bootstrap_theme', 'Map data {0}', $map['attributionUrl'] !== '' ? '<a href="' . h($map['attributionUrl']) . '">' . h($map['attribution']) . '</a>' : h($map['attribution'])) ?></span>
<?php endif; ?>
    </figcaption>
</figure>
