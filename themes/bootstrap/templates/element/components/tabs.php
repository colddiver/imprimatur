<?php
/**
 * @var \App\View\AppView $this
 * @var list<array<string, mixed>> $children tab entries: label, html
 */
$id = 'tabs-' . substr(md5(serialize(array_column($children, 'label'))), 0, 8);
?>
<div class="tabs my-4">
    <ul class="nav nav-tabs" role="tablist">
<?php foreach ($children as $i => $tab) : ?>
        <li class="nav-item" role="presentation">
            <button class="nav-link<?= $i === 0 ? ' active' : '' ?>" id="<?= $id . '-' . $i ?>-tab" data-bs-toggle="tab"
                data-bs-target="#<?= $id . '-' . $i ?>" type="button" role="tab" aria-controls="<?= $id . '-' . $i ?>"
                aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"><?= h((string)$tab['label']) ?></button>
        </li>
<?php endforeach; ?>
    </ul>
    <div class="tab-content border border-top-0 rounded-bottom p-3">
<?php foreach ($children as $i => $tab) : ?>
        <div class="tab-pane fade<?= $i === 0 ? ' show active' : '' ?>" id="<?= $id . '-' . $i ?>" role="tabpanel"
            aria-labelledby="<?= $id . '-' . $i ?>-tab" tabindex="0"><?= $tab['html'] ?></div>
<?php endforeach; ?>
    </div>
</div>
