<?php
/**
 * @var \App\View\AppView $this
 * @var list<array<string, mixed>> $children item entries: label, html
 */
$id = 'acc-' . substr(md5(serialize(array_column($children, 'label'))), 0, 8);
?>
<div class="accordion my-4" id="<?= $id ?>">
<?php foreach ($children as $i => $item) : ?>
    <div class="accordion-item">
        <h3 class="accordion-header">
            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                data-bs-target="#<?= $id . '-' . $i ?>" aria-expanded="false" aria-controls="<?= $id . '-' . $i ?>">
                <?= h((string)$item['label']) ?>
            </button>
        </h3>
        <div id="<?= $id . '-' . $i ?>" class="accordion-collapse collapse">
            <div class="accordion-body"><?= $item['html'] ?></div>
        </div>
    </div>
<?php endforeach; ?>
</div>
